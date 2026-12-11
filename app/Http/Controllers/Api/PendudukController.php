<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Keluarga;
use App\Models\Penduduk;
use App\Models\PeristiwaPenduduk;
use App\Services\PendudukService;
use App\Services\PeristiwaService;
use App\Support\Audit;
use App\Support\CariNomor;
use App\Support\CetakDaftar;
use App\Support\PathFoto;
use App\Support\ResponsApi;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Penduduk inti aplikasi Android (kontrak §5.2): daftar, cari,
 * detail, tambah/ubah/hapus satuan, foto privat, dan peristiwa.
 * Semua aturan memakai PendudukService/PeristiwaService yang sama
 * dengan panel; izin per aksi dicek middleware izin.api di rute.
 * Cetak PDF dan ekspor CSV memakai generator panel yang sama;
 * import massal web saja.
 */
class PendudukController extends Controller
{
    public function __construct(
        private PendudukService $layanan,
        private PeristiwaService $peristiwa,
    ) {}

    /** Daftar + filter panel; NIK/KK tersamar (kontrak §4). */
    public function index(Request $request): JsonResponse
    {
        return $this->daftar($request, $this->filterDari($request), null);
    }

    /**
     * Cari lewat POST body: kata kunci nama sebagian atau NIK
     * lengkap persis. Nomor penuh tidak masuk URL/log/audit dan
     * hasil tetap tersamar (invarian §8 nomor 1).
     */
    public function cari(Request $request): JsonResponse
    {
        $q = trim(CariNomor::teks($request->input('q')));
        $nomor = CariNomor::nomorLengkap($q) ? $q : null;
        $filter = $this->filterDari($request);
        $filter['q'] = $nomor === null ? $q : '';

        return $this->daftar($request, $filter, $nomor);
    }

    /**
     * Autocomplete keluarga formulir: sama dengan panel, KK
     * tersamar, nomor KK hanya cocok persis 16 digit
     * (anti-oracle). Izin tambah/ubah dicek seperti panel.
     */
    public function cariKeluarga(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()->can('penduduk.tambah')
                || $request->user()->can('penduduk.ubah'),
            403,
        );
        $q = trim(CariNomor::teks($request->input('q')));

        return ResponsApi::sukses($this->layanan->cariKeluarga($q));
    }

    /**
     * Cetak PDF daftar sesuai filter panel, NIK tersamar
     * (kontrak §5.2, §7). Data dan kop persis halaman cetak
     * panel lewat PendudukService::dataCetak + CetakDaftar::pdf.
     */
    public function cetak(Request $request): HttpResponse
    {
        $filter = $this->filterDari($request);
        $data = $this->layanan->dataCetak($filter, null);
        CetakDaftar::audit(
            $request, 'penduduk_dicetak', count($data['baris']), $filter,
        );

        return CetakDaftar::pdf(
            $data, 'daftar-penduduk-'.now()->format('Ymd-His').'.pdf',
        );
    }

    /**
     * Ekspor CSV sesuai filter panel (kontrak §5.2). Aksi
     * sensitif 🔒: jendela konfirmasi sandi token ini dicek
     * middleware konfirmasi.sandi.api di rute (428 bila belum).
     * Audit sama panel tanpa NIK utuh di log.
     */
    public function ekspor(Request $request): StreamedResponse
    {
        return $this->layanan->eksporCsv(
            $request, $this->filterDari($request), null,
        );
    }

    public function store(Request $request): JsonResponse
    {
        $penduduk = $this->layanan->buat($request);

        return ResponsApi::sukses(
            $this->detailApi($penduduk),
            "Penduduk {$penduduk->nama} berhasil ditambahkan.",
            201,
        );
    }

    /** Detail satu penduduk; NIK/KK utuh hanya di sini, teraudit. */
    public function show(Request $request, Penduduk $penduduk): JsonResponse
    {
        Audit::catat($request->user(), 'penduduk_dilihat', $penduduk, []);

        return ResponsApi::sukses($this->detailApi($penduduk));
    }

    /** Foto privat berizin penduduk.lihat di rute. */
    public function foto(Penduduk $penduduk): BinaryFileResponse|StreamedResponse
    {
        return $this->layanan->foto($penduduk);
    }

    public function update(Request $request, Penduduk $penduduk): JsonResponse
    {
        $penduduk = $this->layanan->ubah($request, $penduduk);

        return ResponsApi::sukses(
            $this->detailApi($penduduk),
            'Data penduduk berhasil diperbarui.',
        );
    }

    public function destroy(Request $request, Penduduk $penduduk): JsonResponse
    {
        $this->layanan->hapus($request, $penduduk);

        return ResponsApi::sukses(null, 'Data penduduk berhasil dihapus.');
    }

    /** Riwayat peristiwa + bahan formulir catat, seperti panel. */
    public function peristiwaIndex(Request $request, Penduduk $penduduk): JsonResponse
    {
        Audit::catat($request->user(), 'peristiwa_dilihat', $penduduk, []);
        $riwayat = $penduduk->peristiwa()->with('pencatat:id,name')->get();
        $adalahKepala = Keluarga::query()
            ->where('kepala_keluarga_id', $penduduk->id)->exists();
        $calonPengganti = $adalahKepala && $penduduk->keluarga_id !== null
            ? Penduduk::query()->aktif()
                ->where('keluarga_id', $penduduk->keluarga_id)
                ->whereKeyNot($penduduk->id)->orderBy('nama')
                ->get(['id', 'nama'])
                ->map(fn (Penduduk $p): array => ['id' => $p->id, 'nama' => $p->nama])
                ->all()
            : [];

        return ResponsApi::sukses([
            'penduduk' => [
                'id' => $penduduk->id,
                'nama' => $penduduk->nama,
                'status_aktif' => $penduduk->status_aktif,
                'tanggal_lahir' => $penduduk->tanggal_lahir?->format('Y-m-d'),
                'keluarga_id' => $penduduk->keluarga_id,
                'versi' => $penduduk->versi,
            ],
            'riwayat' => $riwayat
                ->map(fn (PeristiwaPenduduk $p): array => $p->ringkas())->all(),
            'sudah_lahir' => $riwayat->contains(
                fn (PeristiwaPenduduk $p): bool => $p->jenis === 'lahir'
                    && $p->dibatalkan_pada === null,
            ),
            'adalah_kepala' => $adalahKepala,
            'calon_pengganti' => $calonPengganti,
        ]);
    }

    public function peristiwaStore(Request $request, Penduduk $penduduk): JsonResponse
    {
        $masukan = $this->peristiwa->validasiMasukanCatat($request);
        $peristiwa = $this->peristiwa->catat(
            $penduduk, $masukan['jenis'],
            Carbon::parse($masukan['tanggal']), $masukan['data'],
        );
        $peristiwa->load('pencatat:id,name');

        return ResponsApi::sukses([
            'peristiwa' => $peristiwa->ringkas(),
            'penduduk' => $this->ringkasPenduduk($penduduk->refresh()),
        ], 'Peristiwa '.strtolower(PeristiwaPenduduk::LABEL[$peristiwa->jenis])
            .' berhasil dicatat.', 201);
    }

    public function peristiwaKoreksi(
        Request $request, Penduduk $penduduk, PeristiwaPenduduk $peristiwa,
    ): JsonResponse {
        abort_unless($peristiwa->penduduk_id === $penduduk->id, 404);
        $masukan = $this->peristiwa->validasiMasukanKoreksi($request);
        $peristiwa = $this->peristiwa->koreksi(
            $peristiwa, $masukan['data'], $masukan['alasan'],
            $request->user(),
        );
        $peristiwa->load('pencatat:id,name');

        return ResponsApi::sukses([
            'peristiwa' => $peristiwa->ringkas(),
            'penduduk' => $this->ringkasPenduduk($penduduk->refresh()),
        ], 'Koreksi riwayat berhasil disimpan dan tercatat di audit log.');
    }

    /**
     * Filter daftar nama sama dengan panel (kontrak §3). Nilai
     * nomor sensitif tidak pernah dibaca dari query.
     *
     * @return array<string, string>
     */
    private function filterDari(Request $request): array
    {
        $q = trim(CariNomor::teks($request->input('q')));

        return [
            // NIK lengkap di query tidak dipakai mencari (anti-oracle
            // dan tidak tinggal di URL); jalur sahnya POST /cari.
            'q' => CariNomor::nomorLengkap($q) ? '' : $q,
            'dusun_id' => CariNomor::teks($request->input('dusun_id')),
            'rw_id' => CariNomor::teks($request->input('rw_id')),
            'rt_id' => CariNomor::teks($request->input('rt_id')),
            'status_domisili_id' => CariNomor::teks($request->input('status_domisili_id')),
            'status_aktif' => CariNomor::teks($request->input('status_aktif')),
        ];
    }

    /** @param  array<string, string>  $filter */
    private function daftar(Request $request, array $filter, ?string $nomor): JsonResponse
    {
        $paginasi = ResponsApi::parameterPaginasi($request);
        $halaman = $this->layanan->kueriDaftar($filter, $nomor)
            ->with(['dusun', 'rw', 'rt', 'statusDomisili', 'hubunganKeluarga'])
            ->orderBy('nama')
            ->paginate(
                $paginasi['per_halaman'], ['*'], 'page', $paginasi['halaman'],
            );

        return ResponsApi::daftar($halaman, fn (Penduduk $p): array => [
            ...$this->layanan->barisDaftar($p),
            'ada_foto' => PathFoto::sah($p->foto, 'penduduk/foto/'),
        ]);
    }

    /**
     * Detail panel ditambah id kategori/wilayah dan keluarga
     * terpilih agar app bisa membangun formulir ubah dari detail
     * + endpoint pilihan (kontrak §5).
     *
     * @return array<string, mixed>
     */
    private function detailApi(Penduduk $penduduk): array
    {
        $penduduk->load([
            'keluarga.kepalaKeluarga:id,nama', 'keluarga.dusun:id,nama',
            'keluarga.rw:id,nama', 'keluarga.rt:id,nama',
            'dusun', 'rw', 'rt', 'agama', 'pendidikan', 'pekerjaan',
            'statusPerkawinan', 'hubunganKeluarga', 'statusDomisili',
            'golonganDarah', 'disabilitas',
        ]);

        return [
            ...$this->layanan->detail($penduduk, PathFoto::sah($penduduk->foto, 'penduduk/foto/')
                ? route('api.v1.penduduk.foto', $penduduk->id) : null),
            'nomor_kk_masked' => Penduduk::samarkan($penduduk->keluarga?->nomor_kk),
            'keluarga_terpilih' => $penduduk->keluarga === null
                ? null : $this->layanan->ringkasKeluarga($penduduk->keluarga),
            'agama_id' => $penduduk->agama_id,
            'pendidikan_id' => $penduduk->pendidikan_id,
            'pekerjaan_id' => $penduduk->pekerjaan_id,
            'status_perkawinan_id' => $penduduk->status_perkawinan_id,
            'hubungan_keluarga_id' => $penduduk->hubungan_keluarga_id,
            'status_domisili_id' => $penduduk->status_domisili_id,
            'golongan_darah_id' => $penduduk->golongan_darah_id,
            'disabilitas_id' => $penduduk->disabilitas_id,
            'dusun_id' => $penduduk->dusun_id,
            'rw_id' => $penduduk->rw_id,
            'rt_id' => $penduduk->rt_id,
        ];
    }

    /** @return array<string, mixed> */
    private function ringkasPenduduk(Penduduk $penduduk): array
    {
        return [
            'id' => $penduduk->id,
            'nama' => $penduduk->nama,
            'status_aktif' => $penduduk->status_aktif,
            'keluarga_id' => $penduduk->keluarga_id,
            'versi' => $penduduk->versi,
        ];
    }
}
