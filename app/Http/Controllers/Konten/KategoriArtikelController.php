<?php

namespace App\Http\Controllers\Konten;

use App\Http\Controllers\Controller;
use App\Models\KategoriArtikel;
use App\Services\KontenArtikelService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Kategori artikel website publik di menu Konten panel. Seluruh
 * logika ada di KontenArtikelService yang sama dengan API Android
 * (kontrak §5.6); controller ini hanya halaman Inertia dan
 * pengalihan.
 */
class KategoriArtikelController extends Controller
{
    public function __construct(private KontenArtikelService $layanan) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Konten/Kategori', [
            'kategori' => $this->layanan->daftarKategori(),
            'izin' => $this->layanan->izin($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $hasil = $this->layanan->buatKategori($request->user(), $request);

        return redirect()->route('konten.kategori.index')
            ->with('status', $hasil['pesan']);
    }

    public function update(Request $request, KategoriArtikel $kategori): RedirectResponse
    {
        $hasil = $this->layanan->perbaruiKategori(
            $request->user(), $request, $kategori,
        );

        return redirect()->route('konten.kategori.index')
            ->with('status', $hasil['pesan']);
    }

    public function destroy(Request $request, KategoriArtikel $kategori): RedirectResponse
    {
        $pesan = $this->layanan->hapusKategori($request->user(), $kategori);

        return redirect()->route('konten.kategori.index')
            ->with('status', $pesan);
    }
}
