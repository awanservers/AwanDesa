<?php

namespace App\Http\Controllers;

use App\Models\Pengaduan;
use App\Services\PengaduanService;
use App\Support\CetakDaftar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Panel pengaduan warga (v0.4.0 task 4): daftar dan detail berizin
 * pengaduan.lihat, ubah status dan catatan internal berizin
 * pengaduan.ubah. Data pengadu (nama, HP) tidak pernah tampil
 * publik; foto lampiran di disk privat hanya disajikan lewat rute
 * berizin ini. Perubahan status dan catatan tercatat di audit log
 * tanpa menyalin isi catatan internal ke log. Logikanya di
 * PengaduanService, dipakai bersama API Android (kontrak §5.7).
 */
class PengaduanController extends Controller
{
    public function __construct(private PengaduanService $layanan) {}

    /**
     * Daftar pengaduan: yang berstatus baru didahulukan (perlu
     * ditangani), lalu terbaru. Nomor HP dan isi pengaduan tidak
     * dikirim ke daftar, hanya ada di detail.
     */
    public function index(Request $request): Response
    {
        $filter = $this->layanan->filter($request);
        $halaman = $this->layanan->kueri($filter)
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('Pengaduan/Index', [
            'pengaduan' => [
                'data' => collect($halaman->items())
                    ->map(fn (Pengaduan $p): array => $this->layanan->barisDaftar($p))
                    ->all(),
                'links' => $halaman->linkCollection()->all(),
                'total' => $halaman->total(),
                'per_page' => $halaman->perPage(),
                'current_page' => $halaman->currentPage(),
                'last_page' => $halaman->lastPage(),
            ],
            'filter' => $filter,
            'kategori' => $this->layanan->pilihan(Pengaduan::KATEGORI),
            'status' => $this->layanan->pilihan(Pengaduan::STATUS),
            'jumlah' => $this->layanan->jumlah(),
            'izin' => [
                'ubah' => $request->user()->can('pengaduan.ubah'),
            ],
        ]);
    }

    /**
     * Cetak daftar pengaduan hasil filter yang sama dengan daftar:
     * kop desa, kertas terang A4/F4. Nomor HP, isi pengaduan, dan
     * catatan internal tidak ikut tercetak.
     */
    public function cetak(Request $request): Response
    {
        $filter = $this->layanan->filter($request);
        $data = $this->layanan->dataCetak($filter);
        CetakDaftar::audit(
            $request, 'pengaduan_dicetak', count($data['baris']), $filter,
        );

        return CetakDaftar::halaman([
            ...$data,
            'kembali_href' => '/admin/pengaduan',
            'kembali_label' => 'Kembali ke daftar pengaduan',
        ]);
    }

    /**
     * Detail pengaduan: isi lengkap, nama dan HP pengadu dengan
     * tautan hubungi balik (telepon dan WhatsApp), foto lampiran
     * lewat rute berizin, status, dan catatan internal.
     */
    public function show(Request $request, Pengaduan $pengaduan): Response
    {
        $detail = $this->layanan->detail(
            $pengaduan,
            "/admin/pengaduan/{$pengaduan->id}/foto",
        );
        // Props panel tidak berubah: ada_foto bahan app saja.
        unset($detail['ada_foto']);

        return Inertia::render('Pengaduan/Detail', [
            'pengaduan' => $detail,
            'status' => $this->layanan->pilihan(Pengaduan::STATUS),
            'izin' => [
                'ubah' => $request->user()->can('pengaduan.ubah'),
                'hapus' => $request->user()->can('pengaduan.hapus'),
            ],
        ]);
    }

    /** Foto lampiran dari disk privat lewat rute berizin. */
    public function foto(Pengaduan $pengaduan): StreamedResponse
    {
        return $this->layanan->foto($pengaduan);
    }

    /**
     * Ubah status (baru/diproses/selesai, boleh kembali) dan
     * catatan tindak lanjut internal. Hanya perubahan nyata yang
     * ditulis dan diaudit; isi catatan tidak disalin ke audit log.
     */
    public function update(
        Request $request,
        Pengaduan $pengaduan,
    ): RedirectResponse {
        $data = $this->layanan->validasiPerbarui($request);
        $berubah = $this->layanan->perbarui(
            $request->user(), $pengaduan, $data,
        );

        // Detail wajib pengaduan.lihat; pengubah tanpa izin itu
        // diarahkan ke beranda, bukan halaman yang menolaknya.
        $tujuan = $request->user()->can('pengaduan.lihat')
            ? redirect()->route('pengaduan.show', $pengaduan)
            : redirect()->route('beranda');

        return $tujuan->with(
            'status',
            $berubah
                ? 'Pengaduan berhasil diperbarui.'
                : 'Tidak ada perubahan pada pengaduan ini.',
        );
    }

    /**
     * Hapus pengaduan (mis. spam) beserta foto lampirannya.
     * Berizin pengaduan.hapus dan tercatat di audit log tanpa
     * menyalin nama, HP, atau isi pengaduan ke log.
     */
    public function destroy(
        Request $request,
        Pengaduan $pengaduan,
    ): RedirectResponse {
        $this->layanan->hapus($request->user(), $pengaduan);

        return redirect()->route('pengaduan.index')
            ->with('status', 'Pengaduan berhasil dihapus.');
    }
}
