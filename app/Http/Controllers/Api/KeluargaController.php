<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Keluarga;
use App\Services\KeluargaService;
use App\Support\Audit;
use App\Support\CariNomor;
use App\Support\CetakDaftar;
use App\Support\ResponsApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;

/**
 * Keluarga aplikasi Android (kontrak §5.3): daftar, cari, cetak,
 * autocomplete anggota, dan tambah/ubah/hapus. Semua aturan
 * memakai KeluargaService yang sama dengan panel (KK unik,
 * kepala + wilayah + anggota wajib); izin per aksi dicek
 * middleware izin.api di rute.
 */
class KeluargaController extends Controller
{
    public function __construct(private KeluargaService $layanan) {}

    /** Daftar + filter panel; KK tersamar (kontrak §4). */
    public function index(Request $request): JsonResponse
    {
        return $this->daftar($request, $this->filterDari($request), null);
    }

    /**
     * Cari lewat POST body: kata kunci nama kepala/alamat
     * sebagian atau nomor KK lengkap persis. Nomor penuh tidak
     * masuk URL/log/audit dan hasil tetap tersamar
     * (invarian §8 nomor 1).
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
     * Cetak PDF daftar sesuai filter panel, KK tersamar
     * (kontrak §5.3, §7). Data dan kop persis halaman cetak
     * panel lewat KeluargaService::dataCetak + CetakDaftar::pdf.
     */
    public function cetak(Request $request): HttpResponse
    {
        $filter = $this->filterDari($request);
        $data = $this->layanan->dataCetak($filter, null);
        CetakDaftar::audit(
            $request, 'keluarga_dicetak', count($data['baris']), $filter,
        );

        return CetakDaftar::pdf(
            $data, 'daftar-keluarga-'.now()->format('Ymd-His').'.pdf',
        );
    }

    /**
     * Autocomplete calon anggota formulir: sama dengan panel,
     * NIK tersamar dan pencarian NIK persis hanya untuk
     * pemegang penduduk.lihat (anti-oracle). Izin tambah/ubah
     * keluarga dicek di service seperti panel.
     */
    public function cariAnggota(Request $request): JsonResponse
    {
        return ResponsApi::sukses($this->layanan->cariAnggota($request));
    }

    public function store(Request $request): JsonResponse
    {
        $keluarga = $this->layanan->buat($request);

        return ResponsApi::sukses(
            $this->detailApi($request, $keluarga),
            'Keluarga berhasil ditambahkan.',
            201,
        );
    }

    /** Detail + anggota; KK utuh hanya di sini, teraudit. */
    public function show(Request $request, Keluarga $keluarga): JsonResponse
    {
        Audit::catat($request->user(), 'keluarga_dilihat', $keluarga, []);

        return ResponsApi::sukses($this->detailApi($request, $keluarga));
    }

    public function update(Request $request, Keluarga $keluarga): JsonResponse
    {
        $keluarga = $this->layanan->ubah($request, $keluarga);

        return ResponsApi::sukses(
            $this->detailApi($request, $keluarga),
            'Data keluarga berhasil diperbarui.',
        );
    }

    public function destroy(Request $request, Keluarga $keluarga): JsonResponse
    {
        $this->layanan->hapus($request, $keluarga);

        return ResponsApi::sukses(null, 'Data keluarga berhasil dihapus.');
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
            // Nomor KK lengkap di query tidak dipakai mencari
            // (anti-oracle dan tidak tinggal di URL); jalur
            // sahnya POST /cari.
            'q' => CariNomor::nomorLengkap($q) ? '' : $q,
            'dusun_id' => CariNomor::teks($request->input('dusun_id')),
            'rw_id' => CariNomor::teks($request->input('rw_id')),
            'rt_id' => CariNomor::teks($request->input('rt_id')),
        ];
    }

    /** @param  array<string, string>  $filter */
    private function daftar(Request $request, array $filter, ?string $nomor): JsonResponse
    {
        $paginasi = ResponsApi::parameterPaginasi($request);
        $halaman = $this->layanan->kueriDaftar($filter, $nomor)
            ->paginate(
                $paginasi['per_halaman'], ['*'], 'page', $paginasi['halaman'],
            );

        return ResponsApi::daftar(
            $halaman,
            fn (Keluarga $k): array => $this->layanan->barisDaftar($k),
        );
    }

    /**
     * Detail service; NIK anggota tersamar hanya untuk
     * pemegang penduduk.lihat, sama seperti panel.
     *
     * @return array<string, mixed>
     */
    private function detailApi(Request $request, Keluarga $keluarga): array
    {
        return $this->layanan->detail(
            $keluarga, $request->user()->can('penduduk.lihat'),
        );
    }
}
