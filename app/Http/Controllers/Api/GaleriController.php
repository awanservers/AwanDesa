<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Galeri;
use App\Services\KontenGaleriService;
use App\Support\ResponsApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Galeri foto konten aplikasi Android (kontrak §5.6): daftar urut
 * tampil, detail formulir ubah, buat/ubah/hapus termasuk foto
 * multipart. Semua aturan memakai KontenGaleriService yang sama
 * dengan panel; izin per aksi dicek middleware izin.api di rute.
 */
class GaleriController extends Controller
{
    public function __construct(private KontenGaleriService $layanan) {}

    /** Daftar foto urut tampil, sama panel. */
    public function index(Request $request): JsonResponse
    {
        return ResponsApi::sukses([
            'galeri' => $this->layanan->daftarGaleri(),
            'izin' => $this->layanan->izin($request),
        ]);
    }

    /** Detail satu foto untuk formulir ubah app. */
    public function show(Galeri $galeri): JsonResponse
    {
        return ResponsApi::sukses($this->layanan->barisGaleri($galeri));
    }

    /** Tambah foto (konten.tambah); foto multipart wajib. */
    public function store(Request $request): JsonResponse
    {
        $hasil = $this->layanan->buatGaleri($request->user(), $request);

        return ResponsApi::sukses(
            $this->layanan->barisGaleri($hasil['galeri']->refresh()),
            $hasil['pesan'],
            201,
        );
    }

    /**
     * Ubah keterangan/urutan/foto (konten.ubah); ganti foto
     * dikirim app sebagai POST _method=PUT multipart, sama panel.
     */
    public function update(Request $request, Galeri $galeri): JsonResponse
    {
        $hasil = $this->layanan->perbaruiGaleri(
            $request->user(), $request, $galeri,
        );

        return ResponsApi::sukses(
            $this->layanan->barisGaleri($hasil['galeri']->refresh()),
            $hasil['pesan'],
        );
    }

    /** Hapus foto beserta berkasnya (konten.hapus). */
    public function destroy(Request $request, Galeri $galeri): JsonResponse
    {
        $pesan = $this->layanan->hapusGaleri($request->user(), $galeri);

        return ResponsApi::sukses(null, $pesan);
    }
}
