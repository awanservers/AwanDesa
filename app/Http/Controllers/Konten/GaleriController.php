<?php

namespace App\Http\Controllers\Konten;

use App\Http\Controllers\Controller;
use App\Models\Galeri;
use App\Services\KontenGaleriService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Galeri foto kegiatan website publik di menu Konten panel.
 * Aturan foto/keterangan/urutan/audit ada di KontenGaleriService
 * bersama API Android; controller ini hanya halaman Inertia dan
 * redirect. Izin dicek per aksi di rute
 * (konten.lihat/tambah/ubah/hapus).
 */
class GaleriController extends Controller
{
    public function __construct(private KontenGaleriService $layanan) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Konten/Galeri/Index', [
            'galeri' => $this->layanan->daftarGaleri(),
            'izin' => $this->layanan->izin($request),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Konten/Galeri/Form', [
            'galeri' => null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $hasil = $this->layanan->buatGaleri($request->user(), $request);

        return redirect()->route('konten.galeri.index')
            ->with('status', $hasil['pesan']);
    }

    public function edit(Request $request, Galeri $galeri): Response
    {
        return Inertia::render('Konten/Galeri/Form', [
            'galeri' => $this->layanan->barisGaleri($galeri),
        ]);
    }

    public function update(Request $request, Galeri $galeri): RedirectResponse
    {
        $hasil = $this->layanan->perbaruiGaleri(
            $request->user(), $request, $galeri,
        );

        return redirect()->route('konten.galeri.index')
            ->with('status', $hasil['pesan']);
    }

    public function destroy(Request $request, Galeri $galeri): RedirectResponse
    {
        $pesan = $this->layanan->hapusGaleri($request->user(), $galeri);

        return redirect()->route('konten.galeri.index')
            ->with('status', $pesan);
    }
}
