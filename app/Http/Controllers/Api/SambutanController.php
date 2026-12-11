<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\KontenSambutanService;
use App\Support\ResponsApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Sambutan kepala desa + foto sampul beranda aplikasi Android
 * (kontrak §5.6): baca dengan konten.lihat, simpan dengan
 * konten.ubah (bukan tambah, baris pengaturan desa tunggal).
 * Foto sampul multipart pada POST yang sama, termasuk
 * hapus_foto_sampul, sama panel. Semua aturan memakai
 * KontenSambutanService bersama panel.
 */
class SambutanController extends Controller
{
    public function __construct(private KontenSambutanService $layanan) {}

    /** Sambutan, nama kepala desa, dan foto sampul saat ini. */
    public function show(Request $request): JsonResponse
    {
        return ResponsApi::sukses($this->layanan->dataSambutan($request));
    }

    /** Simpan sambutan + foto sampul (konten.ubah). */
    public function store(Request $request): JsonResponse
    {
        $pesan = $this->layanan->simpanSambutan($request->user(), $request);

        return ResponsApi::sukses(
            $this->layanan->dataSambutan($request),
            $pesan,
        );
    }
}
