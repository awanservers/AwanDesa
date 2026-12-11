<?php

namespace App\Http\Controllers\Konten;

use App\Http\Controllers\Controller;
use App\Services\KontenSambutanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sambutan kepala desa dan foto sampul beranda di pengaturan
 * konten. Aturan simpan/foto/audit ada di KontenSambutanService
 * bersama API Android; controller ini hanya halaman Inertia dan
 * redirect. Halaman dibuka dengan konten.lihat; menyimpan
 * adalah aksi ubah (konten.ubah). Izin dicek per aksi di rute.
 */
class SambutanController extends Controller
{
    public function __construct(private KontenSambutanService $layanan) {}

    public function index(Request $request): Response
    {
        return Inertia::render(
            'Konten/Sambutan',
            $this->layanan->dataSambutan($request),
        );
    }

    public function update(Request $request): RedirectResponse
    {
        $pesan = $this->layanan->simpanSambutan($request->user(), $request);

        return redirect()->route('konten.sambutan.index')
            ->with('status', $pesan);
    }
}
