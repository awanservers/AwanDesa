<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\KategoriArtikel;
use App\Services\KontenArtikelService;
use App\Support\ResponsApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Kategori artikel aplikasi Android (kontrak §5.6). Semua aturan
 * memakai KontenArtikelService yang sama dengan panel; izin per
 * aksi dicek middleware izin.api di rute. Kategori yang dihapus
 * membuat artikelnya tanpa kategori, tidak ikut terhapus.
 */
class KategoriArtikelController extends Controller
{
    public function __construct(private KontenArtikelService $layanan) {}

    /** Daftar kategori + jumlah artikel, urutan panel. */
    public function index(Request $request): JsonResponse
    {
        return ResponsApi::sukses([
            'kategori' => $this->layanan->daftarKategori(),
            'izin' => $this->layanan->izin($request),
        ]);
    }

    /** Detail satu kategori untuk formulir ubah app. */
    public function show(KategoriArtikel $kategori): JsonResponse
    {
        return ResponsApi::sukses($this->layanan->barisKategori($kategori));
    }

    /** Tambah kategori (konten.tambah); urutan kosong = terakhir. */
    public function store(Request $request): JsonResponse
    {
        $hasil = $this->layanan->buatKategori($request->user(), $request);

        return ResponsApi::sukses(
            $this->layanan->barisKategori($hasil['kategori']->refresh()),
            $hasil['pesan'],
            201,
        );
    }

    /** Ubah nama/urutan kategori (konten.ubah); slug tetap. */
    public function update(Request $request, KategoriArtikel $kategori): JsonResponse
    {
        $hasil = $this->layanan->perbaruiKategori(
            $request->user(), $request, $kategori,
        );

        return ResponsApi::sukses(
            $this->layanan->barisKategori($hasil['kategori']->refresh()),
            $hasil['pesan'],
        );
    }

    /** Hapus kategori (konten.hapus); artikelnya tanpa kategori. */
    public function destroy(Request $request, KategoriArtikel $kategori): JsonResponse
    {
        $pesan = $this->layanan->hapusKategori($request->user(), $kategori);

        return ResponsApi::sukses(null, $pesan);
    }
}
