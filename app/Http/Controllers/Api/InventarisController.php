<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AsetDesa;
use App\Models\PeminjamanAset;
use App\Services\InventarisService;
use App\Support\CetakDaftar;
use App\Support\GalatApi;
use App\Support\InventarisMassalKeSatuan;
use App\Support\IzinApi;
use App\Support\KodeQr;
use App\Support\ResponsApi;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Inventaris aplikasi Android (kontrak §5.8): daftar, ekspor,
 * cetak, label QR, scan kode, tambah/ubah, hapuskan/pulihkan,
 * pinjam/kembali, foto, hapus permanen 🔒. Semua aturan memakai
 * InventarisService yang sama dengan panel; izin per aksi
 * dicek middleware izin.api di rute. Nilai aset hanya untuk
 * akun berizin inventaris.
 */
class InventarisController extends Controller
{
    public function __construct(private InventarisService $layanan) {}

    /** Daftar + filter satuan/massal/status sama panel. */
    public function index(Request $request): JsonResponse
    {
        $filter = $this->layanan->filter($request);
        $paginasi = ResponsApi::parameterPaginasi($request);
        $halaman = $this->layanan->kueri($filter)
            ->paginate(
                $paginasi['per_halaman'], ['*'], 'page', $paginasi['halaman'],
            );

        return ResponsApi::daftar(
            $halaman,
            fn (AsetDesa $a): array => $this->layanan->baris(
                $a, "/api/v1/inventaris/{$a->id}/foto",
            ),
        );
    }

    /** Ekspor CSV sesuai filter (inventaris.ekspor). */
    public function ekspor(Request $request): StreamedResponse
    {
        return $this->layanan->ekspor(
            $request, $this->layanan->filter($request),
        );
    }

    /**
     * Cetak PDF laporan aset aktif sesuai filter, kop dan total
     * sama halaman cetak panel (kontrak §5.8, §7).
     */
    public function cetak(Request $request): HttpResponse
    {
        $data = $this->layanan->dataCetak(
            $this->layanan->filter($request),
        );
        $this->layanan->auditSaring(
            $request, 'inventaris_dicetak',
            $data['total']['jumlah_aset'], $data['filter'],
        );

        $rupiah = fn (int $nilai): string => 'Rp'
            .number_format($nilai, 0, ',', '.');

        return CetakDaftar::pdf([
            'judul' => 'Laporan Inventaris Aset Desa',
            'orientasi' => 'mendatar',
            'saring' => $data['saring'],
            'keterangan_jumlah' => $data['total']['jumlah_aset']
                .' aset aktif · '.$data['total']['total_unit']
                .' unit · '.$rupiah($data['total']['total_nilai']),
            'kolom' => [
                ['kunci' => 'kode', 'label' => 'Kode'],
                ['kunci' => 'nama', 'label' => 'Nama'],
                ['kunci' => 'kategori', 'label' => 'Kategori'],
                ['kunci' => 'pencatatan', 'label' => 'Pencatatan'],
                ['kunci' => 'jumlah', 'label' => 'Jumlah', 'rata' => 'tengah'],
                ['kunci' => 'kondisi', 'label' => 'Kondisi'],
                ['kunci' => 'lokasi', 'label' => 'Lokasi'],
                ['kunci' => 'tahun', 'label' => 'Tahun', 'rata' => 'tengah'],
                ['kunci' => 'nilai', 'label' => 'Nilai Perolehan', 'rata' => 'kanan'],
            ],
            'baris' => collect($data['aset'])
                ->map(fn (array $a): array => [
                    'kode' => $a['kode'],
                    'nama' => $a['nama'],
                    'kategori' => $a['kategori_label'],
                    'pencatatan' => $a['pencatatan_label'],
                    'jumlah' => $a['jumlah'].' '.$a['satuan'],
                    'kondisi' => $a['kondisi_label'],
                    'lokasi' => $a['lokasi'] ?? '-',
                    'tahun' => $a['tahun_perolehan'] ?? '-',
                    'nilai' => $rupiah((int) $a['nilai_perolehan']),
                ])->all(),
        ], 'laporan-inventaris-'.now()->format('Ymd-His').'.pdf');
    }

    /** Tambah aset, multipart bila ada foto (inventaris.tambah). */
    public function store(Request $request): JsonResponse
    {
        $aset = $this->layanan->buat($request);

        return ResponsApi::sukses(
            $this->detailTulis($request, $aset),
            "Aset {$aset->kode} {$aset->nama} berhasil ditambahkan.",
            201,
        );
    }

    /** Detail + riwayat peminjaman (inventaris.lihat). */
    public function show(AsetDesa $aset): JsonResponse
    {
        return ResponsApi::sukses($this->detailApi($aset));
    }

    /**
     * Ubah aset (inventaris.ubah). Massal jumlah >1 menjadi
     * satuan ditolak 409 (invarian §8 nomor 6), panel 422.
     */
    public function update(Request $request, AsetDesa $aset): JsonResponse
    {
        try {
            $berubah = $this->layanan->perbarui($request, $aset);
        } catch (InventarisMassalKeSatuan $e) {
            throw new GalatApi(
                $e->getMessage(),
                'massal_tidak_bisa_satuan',
                409,
                ['pencatatan' => [$e->getMessage()]],
            );
        }

        return ResponsApi::sukses(
            $this->detailTulis($request, $aset->refresh()),
            $berubah
                ? 'Data aset berhasil diperbarui.'
                : 'Tidak ada perubahan pada aset ini.',
        );
    }

    /** Hapuskan beralasan (inventaris.ubah). */
    public function hapuskan(Request $request, AsetDesa $aset): JsonResponse
    {
        $this->layanan->hapuskan($request, $aset);

        return ResponsApi::sukses(
            $this->detailTulis($request, $aset->refresh()),
            "Aset {$aset->kode} berhasil dihapuskan dari daftar aktif.",
        );
    }

    /** Pulihkan aset dihapuskan (inventaris.ubah). */
    public function pulihkan(Request $request, AsetDesa $aset): JsonResponse
    {
        $this->layanan->pulihkan($request, $aset);

        return ResponsApi::sukses(
            $this->detailTulis($request, $aset->refresh()),
            "Aset {$aset->kode} berhasil dipulihkan ke daftar aktif.",
        );
    }

    /** Foto aset privat berizin inventaris.lihat. */
    public function foto(AsetDesa $aset): StreamedResponse
    {
        return $this->layanan->foto($aset);
    }

    /**
     * Hapus permanen 🔒 konfirmasi sandi (inventaris.hapus),
     * tercatat audit panel.
     */
    public function destroy(Request $request, AsetDesa $aset): JsonResponse
    {
        $this->layanan->hapusPermanen($request, $aset);

        return ResponsApi::sukses(null, 'Aset berhasil dihapus permanen.');
    }

    /**
     * PDF label QR aset aktif terfilter, satu lembar banyak
     * label (inventaris.lihat). QR sama panel: URL detail
     * panel, wajib login, nilai tidak ikut.
     */
    public function label(Request $request): HttpResponse
    {
        $filter = $this->layanan->filter($request);
        $filter['status'] = AsetDesa::STATUS_AKTIF;

        return $this->pdfLabel(
            $this->layanan->kueri($filter)->get(),
            'label-inventaris-'.now()->format('Ymd-His').'.pdf',
        );
    }

    /** PDF label QR satu aset/kelompok massal. */
    public function labelSatu(AsetDesa $aset): HttpResponse
    {
        return $this->pdfLabel(
            collect([$aset]),
            'label-'.$aset->kode.'.pdf',
        );
    }

    /**
     * Detail aset dari hasil scan label (inventaris.lihat):
     * kode tercetak, id, atau URL label lama dikenali.
     */
    public function kode(string $kode): JsonResponse
    {
        $aset = $this->layanan->cariKode($kode);
        if ($aset === null) {
            throw new GalatApi(
                'Kode label tidak dikenal. Periksa labelnya atau cari aset dari daftar.',
                'kode_label_tidak_dikenal',
                404,
            );
        }

        return ResponsApi::sukses($this->detailApi($aset));
    }

    /** Pinjamkan aset (inventaris.ubah); pinjam dobel ditolak. */
    public function pinjamkan(Request $request, AsetDesa $aset): JsonResponse
    {
        $pinjam = $this->layanan->pinjamkan($request, $aset);

        return ResponsApi::sukses(
            $this->detailTulis($request, $aset->refresh()),
            "Aset {$aset->kode} dipinjamkan ke {$pinjam->nama_peminjam}.",
        );
    }

    /** Catat pengembalian + riwayat (inventaris.ubah). */
    public function kembalikan(
        Request $request,
        AsetDesa $aset,
        PeminjamanAset $peminjaman,
    ): JsonResponse {
        $this->layanan->kembalikan($request, $aset, $peminjaman);

        return ResponsApi::sukses(
            $this->detailTulis($request, $aset->refresh()),
            "Pengembalian aset {$aset->kode} berhasil dicatat.",
        );
    }

    /** @param  Collection<int, AsetDesa>  $aset */
    private function pdfLabel($aset, string $namaBerkas): HttpResponse
    {
        $data = $this->layanan->dataLabel($aset);
        $data['aset'] = collect($data['aset'])
            ->map(fn (array $a): array => [
                ...$a,
                'qr_data_uri' => KodeQr::dataUri($a['url_detail']),
            ])->all();

        return Pdf::loadView('cetak.label', $data)
            ->setPaper('a4', 'portrait')
            ->download($namaBerkas);
    }

    /**
     * Balasan aksi tulis: detail penuh hanya bila akun juga
     * punya inventaris.lihat; tanpa itu nilai perolehan dan
     * riwayat peminjaman (nomor HP) tidak ikut.
     *
     * @return array<string, mixed>
     */
    private function detailTulis(Request $request, AsetDesa $aset): array
    {
        if (IzinApi::punya($request->user(), 'inventaris.lihat')) {
            return $this->detailApi($aset);
        }

        return [
            'id' => $aset->id,
            'kode' => $aset->kode,
            'nama' => $aset->nama,
            'status' => $aset->status,
        ];
    }

    /** @return array<string, mixed> */
    private function detailApi(AsetDesa $aset): array
    {
        return [
            ...$this->layanan->detail(
                $aset, "/api/v1/inventaris/{$aset->id}/foto",
            ),
            'kategori_pilihan' => $this->layanan->pilihan(AsetDesa::KATEGORI),
            'pencatatan_pilihan' => $this->layanan->pilihan(AsetDesa::PENCATATAN),
            'kondisi_pilihan' => $this->layanan->pilihan(AsetDesa::KONDISI),
        ];
    }
}
