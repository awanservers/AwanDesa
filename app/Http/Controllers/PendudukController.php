<?php

namespace App\Http\Controllers;

use App\Models\Keluarga;
use App\Models\Penduduk;
use App\Models\PeristiwaPenduduk;
use App\Services\PendudukService;
use App\Support\Audit;
use App\Support\CariNomor;
use App\Support\CetakDaftar;
use App\Support\KategoriReferensi;
use App\Support\OpsiWilayah;
use App\Support\PathFoto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Data penduduk. Izin penduduk.* dicek per aksi pada rute; NIK tersamar
 * di daftar dan hanya utuh pada detail berizin (tercatat audit);
 * semua mutasi atomik bersama auditnya dan memakai kunci optimistis.
 */
class PendudukController extends Controller
{
    public function __construct(private PendudukService $layanan) {}

    public function index(Request $request): Response|RedirectResponse
    {
        // Tautan lama dengan NIK utuh di URL dialihkan ke URL bersih
        // bertoken sesi, agar nomor tidak tinggal di riwayat peramban.
        if (CariNomor::nomorLengkap(CariNomor::teks($request->query('q')))) {
            return $this->alihkanCariNomor(
                $request, trim(CariNomor::teks($request->query('q'))),
            );
        }
        $filter = $this->filter($request);
        $kedaluwarsa = CariNomor::kedaluwarsa($request, 'penduduk');
        $halaman = $this->layanan->kueriDaftar(
            $filter, $this->nomorCari($request), $kedaluwarsa,
        )
            ->with(['dusun', 'rw', 'rt', 'statusDomisili', 'hubunganKeluarga'])
            ->orderBy('nama')
            ->paginate(25)
            ->appends($this->parameterUrl($filter));

        $user = $request->user();

        return Inertia::render('Penduduk/Index', [
            'penduduk' => [
                'data' => collect($halaman->items())
                    ->map(fn (Penduduk $p): array => $this->layanan->barisDaftar($p))->all(),
                'links' => $halaman->linkCollection()->all(),
                'total' => $halaman->total(),
                'per_page' => $halaman->perPage(),
                'current_page' => $halaman->currentPage(),
                'last_page' => $halaman->lastPage(),
            ],
            'filter' => $filter,
            'cari_kedaluwarsa' => $kedaluwarsa,
            'wilayah' => OpsiWilayah::daftar(),
            'kategori' => KategoriReferensi::pilihan(),
            'izin' => [
                'tambah' => $user->can('penduduk.tambah'),
                'ubah' => $user->can('penduduk.ubah'),
                'hapus' => $user->can('penduduk.hapus'),
                'ekspor' => $user->can('penduduk.ekspor'),
                'import' => $user->can('penduduk.import'),
            ],
        ]);
    }

    /**
     * Terima kata cari lewat POST: NIK lengkap disimpan di sesi dan
     * URL daftar hanya membawa token acak, nama sebagian tetap di
     * URL seperti biasa. Filter lain ikut dibawa.
     */
    public function cari(Request $request): RedirectResponse
    {
        $q = trim(CariNomor::teks($request->input('q')));
        if (CariNomor::nomorLengkap($q)) {
            return $this->alihkanCariNomor($request, $q);
        }
        $parameter = $this->parameterFilter($request);
        if ($q !== '') {
            $parameter = ['q' => $q, ...$parameter];
        }

        return redirect()->route('penduduk.index', $parameter);
    }

    private function alihkanCariNomor(
        Request $request,
        string $nik,
        string $rute = 'penduduk.index',
    ): RedirectResponse {
        $parameter = [
            'cari' => CariNomor::simpan($request, 'penduduk', $nik),
            ...$this->parameterFilter($request),
        ];
        if ($rute === 'penduduk.index'
            && is_numeric($request->input('page'))) {
            $parameter['page'] = (int) $request->input('page');
        }

        return redirect()->route($rute, $parameter);
    }

    /** @return array<string, string> filter non-sensitif dari masukan */
    private function parameterFilter(Request $request): array
    {
        $parameter = [];
        foreach (['dusun_id', 'rw_id', 'rt_id', 'status_domisili_id', 'status_aktif'] as $kunci) {
            $nilai = CariNomor::teks($request->input($kunci));
            if ($nilai !== '') {
                $parameter[$kunci] = $nilai;
            }
        }

        return $parameter;
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Penduduk/Form', $this->propsForm(null));
    }

    public function store(Request $request): RedirectResponse
    {
        $penduduk = $this->layanan->buat($request);

        return redirect()->route('penduduk.index')
            ->with('status', "Penduduk {$penduduk->nama} berhasil ditambahkan.");
    }

    public function show(Request $request, Penduduk $penduduk): Response
    {
        $penduduk->load([
            'keluarga', 'dusun', 'rw', 'rt', 'agama', 'pendidikan',
            'pekerjaan', 'statusPerkawinan', 'hubunganKeluarga',
            'statusDomisili', 'golonganDarah', 'disabilitas',
        ]);
        // Detail memuat NIK dan nomor KK utuh; setiap lihat tercatat.
        Audit::catat($request->user(), 'penduduk_dilihat', $penduduk, []);

        return Inertia::render('Penduduk/Detail', [
            'penduduk' => $this->layanan->detail($penduduk, PathFoto::sah($penduduk->foto, 'penduduk/foto/')
                ? route('penduduk.foto', $penduduk->id) : null),
            'riwayat' => $penduduk->peristiwa()->with('pencatat:id,name')->get()
                ->map(fn (PeristiwaPenduduk $p): array => $p->ringkas())->all(),
            'izin' => [
                'ubah' => $request->user()->can('penduduk.ubah'),
                'hapus' => $request->user()->can('penduduk.hapus'),
            ],
        ]);
    }

    public function edit(Request $request, Penduduk $penduduk): Response
    {
        Audit::catat($request->user(), 'penduduk_dilihat', $penduduk, []);

        return Inertia::render('Penduduk/Form', $this->propsForm($penduduk));
    }

    /** Sajikan foto dari disk privat; izin penduduk.lihat di rute. */
    public function foto(Penduduk $penduduk): BinaryFileResponse|StreamedResponse
    {
        return $this->layanan->foto($penduduk);
    }

    /**
     * Autocomplete keluarga untuk formulir penduduk: nomor KK tersamar,
     * pencarian nama kepala/alamat sebagian, nomor KK hanya persis
     * 16 digit. Maksimal 20 hasil.
     */
    public function cariKeluarga(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()->can('penduduk.tambah')
                || $request->user()->can('penduduk.ubah'),
            403,
        );
        // q dari badan POST agar nomor KK lengkap tidak masuk URL.
        $q = trim(CariNomor::teks($request->input('q')));

        return response()->json($this->layanan->cariKeluarga($q));
    }

    public function update(Request $request, Penduduk $penduduk): RedirectResponse
    {
        $this->layanan->ubah($request, $penduduk);

        return redirect()->route('penduduk.index')
            ->with('status', 'Data penduduk berhasil diperbarui.');
    }

    public function destroy(Request $request, Penduduk $penduduk): RedirectResponse
    {
        $this->layanan->hapus($request, $penduduk);

        return redirect()->route('penduduk.index')
            ->with('status', 'Data penduduk berhasil dihapus.');
    }

    public function ekspor(Request $request): StreamedResponse|RedirectResponse
    {
        // Tautan lama q NIK utuh dialihkan bertoken; token asing
        // tidak mengekspor semua data, melainkan pesan cari ulang.
        if (CariNomor::nomorLengkap(CariNomor::teks($request->query('q')))) {
            return $this->alihkanCariNomor(
                $request,
                trim(CariNomor::teks($request->query('q'))),
                'penduduk.ekspor',
            );
        }
        if (CariNomor::kedaluwarsa($request, 'penduduk')) {
            return redirect()->route('penduduk.index')
                ->with('status', CariNomor::PESAN_KEDALUWARSA);
        }

        return $this->layanan->eksporCsv(
            $request, $this->filter($request), $this->nomorCari($request),
        );
    }

    /**
     * Cetak daftar penduduk hasil filter yang sama dengan daftar:
     * kop desa, kertas terang A4/F4. NIK hanya tersamar seperti
     * daftar; alamat, telepon, dan nama orang tua tidak ikut.
     */
    public function cetak(Request $request): Response|RedirectResponse
    {
        if (CariNomor::nomorLengkap(CariNomor::teks($request->query('q')))) {
            return $this->alihkanCariNomor(
                $request,
                trim(CariNomor::teks($request->query('q'))),
                'penduduk.cetak',
            );
        }
        $filter = $this->filter($request);
        $data = $this->layanan->dataCetak(
            $filter, $this->nomorCari($request),
            CariNomor::kedaluwarsa($request, 'penduduk'),
        );
        CetakDaftar::audit(
            $request, 'penduduk_dicetak', count($data['baris']),
            array_diff_key($filter, ['cari' => true, 'cari_label' => true]),
        );

        return CetakDaftar::halaman([
            ...$data,
            'kembali_href' => '/admin/penduduk',
            'kembali_label' => 'Kembali ke daftar penduduk',
        ]);
    }

    /**
     * Filter tampil aman: q hanya nama sebagian; pencarian NIK
     * lengkap tampil sebagai cari_label tersamar plus token cari,
     * nomor utuhnya tidak pernah dikirim ke halaman.
     *
     * @return array<string, string>
     */
    private function filter(Request $request): array
    {
        $nomor = $this->nomorCari($request);
        $token = CariNomor::teks($request->query('cari'));

        return [
            'q' => $nomor !== null
                ? '' : trim(CariNomor::teks($request->query('q'))),
            'cari' => $nomor !== null
                && CariNomor::ambil($request, 'penduduk', $token) !== null
                ? $token : '',
            'cari_label' => $nomor !== null
                ? (Penduduk::samarkan($nomor) ?? '') : '',
            'dusun_id' => CariNomor::teks($request->query('dusun_id')),
            'rw_id' => CariNomor::teks($request->query('rw_id')),
            'rt_id' => CariNomor::teks($request->query('rt_id')),
            'status_domisili_id' => CariNomor::teks($request->query('status_domisili_id')),
            'status_aktif' => CariNomor::teks($request->query('status_aktif')),
        ];
    }

    /** NIK lengkap yang sedang dicari, dari token sesi atau tautan lama. */
    private function nomorCari(Request $request): ?string
    {
        $dariToken = CariNomor::ambil(
            $request, 'penduduk', $request->query('cari'),
        );
        if ($dariToken !== null) {
            return $dariToken;
        }
        $q = trim(CariNomor::teks($request->query('q')));

        return CariNomor::nomorLengkap($q) ? $q : null;
    }

    /**
     * Parameter URL pagination/cetak: tanpa label dan tanpa nomor.
     *
     * @param  array<string, string>  $filter
     * @return array<string, string>
     */
    private function parameterUrl(array $filter): array
    {
        return array_filter(
            array_diff_key($filter, ['cari_label' => true]),
            fn (string $nilai): bool => $nilai !== '',
        );
    }

    /** @return array<string, mixed> */
    private function propsForm(?Penduduk $penduduk): array
    {
        $sertakan = $penduduk === null ? [] : array_filter([
            $penduduk->agama_id, $penduduk->pendidikan_id,
            $penduduk->pekerjaan_id, $penduduk->status_perkawinan_id,
            $penduduk->hubungan_keluarga_id, $penduduk->status_domisili_id,
            $penduduk->golongan_darah_id, $penduduk->disabilitas_id,
        ]);

        return [
            'penduduk' => $penduduk === null ? null : [
                ...$penduduk->only(PendudukService::KOLOM),
                'id' => $penduduk->id,
                'versi' => $penduduk->versi,
                'tanggal_lahir' => $penduduk->tanggal_lahir?->format('Y-m-d'),
                'foto_url' => PathFoto::sah($penduduk->foto, 'penduduk/foto/')
                    ? route('penduduk.foto', $penduduk->id) : null,
            ],
            'wilayah' => OpsiWilayah::daftar(),
            'kategori' => KategoriReferensi::pilihan(array_values($sertakan)),
            // Hanya keluarga terpilih yang dikirim; pilihan lain lewat
            // autocomplete pencarian server (cariKeluarga).
            'keluarga_terpilih' => $this->keluargaTerpilih($penduduk),
        ];
    }

    /** @return array<string, mixed>|null */
    private function keluargaTerpilih(?Penduduk $penduduk): ?array
    {
        if ($penduduk?->keluarga_id === null) {
            return null;
        }
        $keluarga = Keluarga::query()->with([
            'kepalaKeluarga:id,nama', 'dusun:id,nama', 'rw:id,nama', 'rt:id,nama',
        ])->find($penduduk->keluarga_id);
        if ($keluarga === null) {
            return null;
        }

        return $this->layanan->ringkasKeluarga($keluarga);
    }
}
