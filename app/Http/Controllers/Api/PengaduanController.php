<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Pengaduan;
use App\Services\PengaduanService;
use App\Support\CetakDaftar;
use App\Support\IzinApi;
use App\Support\ResponsApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pengaduan aplikasi Android (kontrak §5.7): daftar, cetak,
 * detail + foto privat, ubah status/catatan, hapus spam. Semua
 * aturan memakai PengaduanService yang sama dengan panel; izin
 * per aksi dicek middleware izin.api di rute. App tidak membuat
 * pengaduan: masuknya tetap form publik web.
 */
class PengaduanController extends Controller
{
    public function __construct(private PengaduanService $layanan) {}

    /**
     * Daftar + filter status/kategori/kata panel, baru
     * didahulukan. Nomor HP, isi, dan catatan internal tidak
     * ikut di daftar, sama dengan panel.
     */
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
            fn (Pengaduan $p): array => $this->layanan->barisDaftar($p),
        );
    }

    /**
     * Cetak PDF daftar sesuai filter panel; nomor HP, isi, dan
     * catatan internal tidak tercetak (kontrak §5.7, §7).
     */
    public function cetak(Request $request): HttpResponse
    {
        $filter = $this->layanan->filter($request);
        $data = $this->layanan->dataCetak($filter);
        CetakDaftar::audit(
            $request, 'pengaduan_dicetak', count($data['baris']), $filter,
        );

        return CetakDaftar::pdf(
            $data, 'daftar-pengaduan-'.now()->format('Ymd-His').'.pdf',
        );
    }

    /**
     * Detail termasuk foto terlampir lewat endpoint berizin
     * (tanpa data lokasi, path foto tidak dikirim) dan pilihan
     * status untuk formulir tindak lanjut app.
     */
    public function show(Pengaduan $pengaduan): JsonResponse
    {
        return ResponsApi::sukses([
            ...$this->layanan->detail(
                $pengaduan,
                "/api/v1/pengaduan/{$pengaduan->id}/foto",
            ),
            'status_pilihan' => $this->layanan->pilihan(Pengaduan::STATUS),
        ]);
    }

    /** Foto lampiran privat berizin pengaduan.lihat. */
    public function foto(Pengaduan $pengaduan): StreamedResponse
    {
        return $this->layanan->foto($pengaduan);
    }

    /** Ubah status + catatan tindak lanjut (pengaduan.ubah). */
    public function update(Request $request, Pengaduan $pengaduan): JsonResponse
    {
        $data = $this->layanan->validasiPerbarui($request);
        $berubah = $this->layanan->perbarui(
            $request->user(), $pengaduan, $data,
        );

        // Balasan tulis tidak boleh membocorkan detail (HP/isi)
        // ke akun ubah-saja tanpa pengaduan.lihat.
        $pengaduan->refresh();
        $data = IzinApi::punya($request->user(), 'pengaduan.lihat')
            ? $this->layanan->detail(
                $pengaduan,
                "/api/v1/pengaduan/{$pengaduan->id}/foto",
            )
            : [
                'id' => $pengaduan->id,
                'status' => $pengaduan->status,
                'status_label' => $pengaduan->labelStatus(),
            ];

        return ResponsApi::sukses(
            $data,
            $berubah
                ? 'Pengaduan berhasil diperbarui.'
                : 'Tidak ada perubahan pada pengaduan ini.',
        );
    }

    /** Hapus spam beserta fotonya, teraudit (pengaduan.hapus). */
    public function destroy(Request $request, Pengaduan $pengaduan): JsonResponse
    {
        $this->layanan->hapus($request->user(), $pengaduan);

        return ResponsApi::sukses(null, 'Pengaduan berhasil dihapus.');
    }
}
