<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Pengumuman;
use App\Services\KontenPengumumanService;
use App\Support\ResponsApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pengumuman konten aplikasi Android (kontrak §5.6): daftar
 * dengan status tampil aktif/belum_tampil/kedaluwarsa, detail
 * formulir ubah, buat/ubah/hapus. Semua aturan memakai
 * KontenPengumumanService yang sama dengan panel; izin per aksi
 * dicek middleware izin.api di rute.
 */
class PengumumanController extends Controller
{
    public function __construct(private KontenPengumumanService $layanan) {}

    /** Daftar pengumuman terbaru didahulukan, sama panel. */
    public function index(Request $request): JsonResponse
    {
        return ResponsApi::sukses([
            'pengumuman' => $this->layanan->daftarPengumuman(),
            'izin' => $this->layanan->izin($request),
        ]);
    }

    /** Detail satu pengumuman untuk formulir ubah app. */
    public function show(Request $request, Pengumuman $pengumuman): JsonResponse
    {
        return ResponsApi::sukses([
            ...$this->layanan->detailPengumuman($pengumuman),
            'izin' => $this->layanan->izin($request),
        ]);
    }

    /** Tambah pengumuman (konten.tambah). */
    public function store(Request $request): JsonResponse
    {
        $hasil = $this->layanan->buatPengumuman($request->user(), $request);

        return ResponsApi::sukses(
            $this->layanan->detailPengumuman($hasil['pengumuman']->refresh()),
            $hasil['pesan'],
            201,
        );
    }

    /** Ubah pengumuman (konten.ubah). */
    public function update(Request $request, Pengumuman $pengumuman): JsonResponse
    {
        $hasil = $this->layanan->perbaruiPengumuman(
            $request->user(), $request, $pengumuman,
        );

        return ResponsApi::sukses(
            $this->layanan->detailPengumuman($hasil['pengumuman']->refresh()),
            $hasil['pesan'],
        );
    }

    /** Hapus pengumuman (konten.hapus). */
    public function destroy(Request $request, Pengumuman $pengumuman): JsonResponse
    {
        $pesan = $this->layanan->hapusPengumuman($request->user(), $pengumuman);

        return ResponsApi::sukses(null, $pesan);
    }
}
