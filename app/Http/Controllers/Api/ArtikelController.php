<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Artikel;
use App\Services\KontenArtikelService;
use App\Support\ResponsApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Artikel konten aplikasi Android (kontrak §5.6): daftar +
 * filter, detail formulir ubah, buat/ubah/hapus termasuk sampul
 * multipart. Semua aturan memakai KontenArtikelService yang sama
 * dengan panel; izin per aksi dicek middleware izin.api di rute.
 */
class ArtikelController extends Controller
{
    public function __construct(private KontenArtikelService $layanan) {}

    /** Daftar + filter kata/status/kategori, berpaginasi. */
    public function index(Request $request): JsonResponse
    {
        $filter = $this->layanan->filterArtikel($request);
        $paginasi = ResponsApi::parameterPaginasi($request);
        $halaman = $this->layanan->kueriArtikel($filter)
            ->paginate(
                $paginasi['per_halaman'], ['*'], 'page', $paginasi['halaman'],
            );

        return ResponsApi::daftar(
            $halaman,
            fn (Artikel $a): array => $this->layanan->barisArtikel($a),
        );
    }

    /**
     * Detail satu artikel untuk formulir ubah app, lengkap dengan
     * pilihan kategori dan status.
     */
    public function show(Request $request, Artikel $artikel): JsonResponse
    {
        return ResponsApi::sukses([
            ...$this->layanan->detailArtikel($artikel),
            'kategori_pilihan' => $this->layanan->opsiKategori(),
            'status_pilihan' => [
                ['nilai' => Artikel::STATUS_DRAF, 'label' => 'Draf'],
                ['nilai' => Artikel::STATUS_TERBIT, 'label' => 'Terbit'],
            ],
            'izin' => $this->layanan->izin($request),
        ]);
    }

    /** Buat draf/terbit, sampul multipart opsional (konten.tambah). */
    public function store(Request $request): JsonResponse
    {
        $hasil = $this->layanan->buatArtikel($request->user(), $request);

        return ResponsApi::sukses(
            $this->layanan->detailArtikel($hasil['artikel']->refresh()),
            $hasil['pesan'],
            201,
        );
    }

    /**
     * Ubah artikel (konten.ubah); ganti sampul dikirim app sebagai
     * POST _method=PUT multipart, sama panel.
     */
    public function update(Request $request, Artikel $artikel): JsonResponse
    {
        $hasil = $this->layanan->perbaruiArtikel(
            $request->user(), $request, $artikel,
        );

        return ResponsApi::sukses(
            $this->layanan->detailArtikel($hasil['artikel']->refresh()),
            $hasil['pesan'],
        );
    }

    /** Hapus artikel beserta berkas sampulnya (konten.hapus). */
    public function destroy(Request $request, Artikel $artikel): JsonResponse
    {
        $pesan = $this->layanan->hapusArtikel($request->user(), $artikel);

        return ResponsApi::sukses(null, $pesan);
    }
}
