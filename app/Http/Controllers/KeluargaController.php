<?php

namespace App\Http\Controllers;

use App\Models\Keluarga;
use App\Models\Penduduk;
use App\Models\User;
use App\Services\KeluargaService;
use App\Support\Audit;
use App\Support\CariNomor;
use App\Support\CetakDaftar;
use App\Support\OpsiWilayah;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Data keluarga. Nomor KK boleh kosong dan satu alamat boleh memuat
 * beberapa KK, tetapi nomor KK yang diisi harus unik. Keluarga
 * baru/ubahan wajib berkepala (anggota aktif keluarga ini),
 * berwilayah lengkap, dan minimal kepala sebagai anggota; data
 * lama yang belum lengkap tetap bisa dibuka dan dilengkapi lewat
 * Ubah. Nomor KK tersamar di daftar, utuh hanya di detail berizin.
 */
class KeluargaController extends Controller
{
    public function __construct(private KeluargaService $layanan) {}

    public function index(Request $request): Response|RedirectResponse
    {
        // Tautan lama dengan nomor KK utuh di URL dialihkan ke URL
        // bersih bertoken sesi agar nomor tidak tinggal di riwayat.
        if (CariNomor::nomorLengkap(CariNomor::teks($request->query('q')))) {
            return $this->alihkanCariNomor(
                $request, trim(CariNomor::teks($request->query('q'))),
            );
        }
        $filter = $this->filter($request);
        $kedaluwarsa = CariNomor::kedaluwarsa($request, 'keluarga');
        $halaman = $this->layanan->kueriDaftar(
            $filter, $this->nomorCari($request), $kedaluwarsa,
        )
            ->paginate(25)
            ->appends($this->parameterUrl($filter));
        $user = $request->user();

        return Inertia::render('Keluarga/Index', [
            'keluarga' => [
                'data' => collect($halaman->items())
                    ->map(fn (Keluarga $k): array => $this->layanan->barisDaftar($k))->all(),
                'links' => $halaman->linkCollection()->all(),
                'total' => $halaman->total(),
                'per_page' => $halaman->perPage(),
                'current_page' => $halaman->currentPage(),
                'last_page' => $halaman->lastPage(),
            ],
            'filter' => $filter,
            'cari_kedaluwarsa' => $kedaluwarsa,
            'wilayah' => OpsiWilayah::daftar(),
            'izin' => [
                'tambah' => $user->can('keluarga.tambah'),
                'ubah' => $user->can('keluarga.ubah'),
                'hapus' => $user->can('keluarga.hapus'),
            ],
        ]);
    }

    /**
     * Terima kata cari lewat POST: nomor KK lengkap disimpan di
     * sesi dan URL daftar hanya membawa token acak; nama kepala
     * atau alamat sebagian tetap di URL seperti biasa.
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

        return redirect()->route('keluarga.index', $parameter);
    }

    private function alihkanCariNomor(
        Request $request,
        string $nomorKk,
        string $rute = 'keluarga.index',
    ): RedirectResponse {
        $parameter = [
            'cari' => CariNomor::simpan($request, 'keluarga', $nomorKk),
            ...$this->parameterFilter($request),
        ];
        if ($rute === 'keluarga.index'
            && is_numeric($request->input('page'))) {
            $parameter['page'] = (int) $request->input('page');
        }

        return redirect()->route($rute, $parameter);
    }

    /** @return array<string, string> filter non-sensitif dari masukan */
    private function parameterFilter(Request $request): array
    {
        $parameter = [];
        foreach (['dusun_id', 'rw_id', 'rt_id'] as $kunci) {
            $nilai = CariNomor::teks($request->input($kunci));
            if ($nilai !== '') {
                $parameter[$kunci] = $nilai;
            }
        }

        return $parameter;
    }

    /**
     * Cetak daftar keluarga hasil filter yang sama dengan daftar:
     * kop desa, kertas terang A4/F4, nomor KK hanya tersamar.
     */
    public function cetak(Request $request): Response|RedirectResponse
    {
        // Tautan lama q nomor KK utuh dialihkan bertoken.
        if (CariNomor::nomorLengkap(CariNomor::teks($request->query('q')))) {
            return $this->alihkanCariNomor(
                $request,
                trim(CariNomor::teks($request->query('q'))),
                'keluarga.cetak',
            );
        }
        $filter = $this->filter($request);
        $data = $this->layanan->dataCetak(
            $filter, $this->nomorCari($request),
            CariNomor::kedaluwarsa($request, 'keluarga'),
        );
        CetakDaftar::audit(
            $request, 'keluarga_dicetak', count($data['baris']),
            array_diff_key($filter, ['cari' => true, 'cari_label' => true]),
        );

        return CetakDaftar::halaman([
            ...$data,
            'kembali_href' => '/admin/keluarga',
            'kembali_label' => 'Kembali ke daftar keluarga',
        ]);
    }

    /**
     * Filter tampil aman: q hanya kata sebagian; pencarian nomor
     * KK lengkap tampil sebagai cari_label tersamar plus token.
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
                && CariNomor::ambil($request, 'keluarga', $token) !== null
                ? $token : '',
            'cari_label' => $nomor !== null
                ? (Penduduk::samarkan($nomor) ?? '') : '',
            'dusun_id' => CariNomor::teks($request->query('dusun_id')),
            'rw_id' => CariNomor::teks($request->query('rw_id')),
            'rt_id' => CariNomor::teks($request->query('rt_id')),
        ];
    }

    /** Nomor KK lengkap yang dicari, dari token sesi atau tautan lama. */
    private function nomorCari(Request $request): ?string
    {
        $dariToken = CariNomor::ambil(
            $request, 'keluarga', $request->query('cari'),
        );
        if ($dariToken !== null) {
            return $dariToken;
        }
        $q = trim(CariNomor::teks($request->query('q')));

        return CariNomor::nomorLengkap($q) ? $q : null;
    }

    /**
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

    public function create(Request $request): Response
    {
        return Inertia::render('Keluarga/Form', $this->propsForm(null, $request->user()));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->layanan->buat($request);

        return redirect()->route('keluarga.index')
            ->with('status', 'Keluarga berhasil ditambahkan.');
    }

    public function show(Request $request, Keluarga $keluarga): Response
    {
        Audit::catat($request->user(), 'keluarga_dilihat', $keluarga, []);
        // NIK tersamar hanya untuk pemegang penduduk.lihat, sama
        // seperti autocomplete; keluarga.lihat saja tidak cukup.
        $bolehNik = $request->user()->can('penduduk.lihat');
        $detail = $this->layanan->detail($keluarga, $bolehNik);
        // Bahan formulir API, bukan props halaman panel.
        unset($detail['anggota_ids']);
        $detail['anggota'] = array_map(function (array $a): array {
            unset($a['hubungan_keluarga_id']);

            return $a;
        }, $detail['anggota']);

        return Inertia::render('Keluarga/Detail', [
            'keluarga' => $detail,
            'izin' => [
                'ubah' => $request->user()->can('keluarga.ubah'),
                'hapus' => $request->user()->can('keluarga.hapus'),
                'penduduk_lihat' => $bolehNik,
            ],
        ]);
    }

    public function edit(Request $request, Keluarga $keluarga): Response
    {
        Audit::catat($request->user(), 'keluarga_dilihat', $keluarga, []);

        return Inertia::render('Keluarga/Form', $this->propsForm($keluarga, $request->user()));
    }

    /**
     * Autocomplete calon anggota: penduduk aktif yang belum
     * berkeluarga atau anggota keluarga yang sedang diubah.
     * Aturan anti-oracle di KeluargaService::cariAnggota.
     */
    public function cariAnggota(Request $request): JsonResponse
    {
        return response()->json($this->layanan->cariAnggota($request));
    }

    public function update(Request $request, Keluarga $keluarga): RedirectResponse
    {
        $this->layanan->ubah($request, $keluarga);

        return redirect()->route('keluarga.index')
            ->with('status', 'Data keluarga berhasil diperbarui.');
    }

    public function destroy(Request $request, Keluarga $keluarga): RedirectResponse
    {
        $this->layanan->hapus($request, $keluarga);

        return redirect()->route('keluarga.index')
            ->with('status', 'Data keluarga berhasil dihapus.');
    }

    /** @return array<string, mixed> */
    private function propsForm(?Keluarga $keluarga, User $user): array
    {
        $anggota = $keluarga === null
            ? collect()
            : $keluarga->anggota()
                ->orderByRaw(
                    'CASE WHEN id = ? THEN 0 ELSE 1 END',
                    [$keluarga->kepala_keluarga_id ?? 0],
                )
                ->orderBy('nama')->get();
        $anggotaIds = $anggota->pluck('id')
            ->map(fn ($id): int => (int) $id)->all();
        $bolehNik = $user->can('penduduk.lihat');

        return [
            'keluarga' => $keluarga === null ? null : [
                ...$keluarga->only(KeluargaService::KOLOM),
                'id' => $keluarga->id,
                'versi' => $keluarga->versi,
                'anggota_ids' => $anggotaIds,
            ],
            'wilayah' => OpsiWilayah::daftar(),
            // Anggota terpilih selalu dikirim agar tetap tampil;
            // calon lain lewat autocomplete pencarian server.
            'anggota_terpilih' => $anggota
                ->map(fn (Penduduk $p): array => [
                    'id' => $p->id,
                    'nama' => $p->nama,
                    'nik_masked' => $bolehNik ? $p->nikMasked() : null,
                    'anggota' => true,
                ])->all(),
        ];
    }
}
