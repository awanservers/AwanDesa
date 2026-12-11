<?php

namespace App\Http\Controllers\Konten;

use App\Http\Controllers\Controller;
use App\Models\Artikel;
use App\Services\KontenArtikelService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Artikel website publik di menu Konten panel. Izin dicek per aksi
 * di rute (konten.lihat/tambah/ubah/hapus; admin lolos semua).
 * Seluruh logika ada di KontenArtikelService yang sama dengan API
 * Android (kontrak §5.6); controller ini hanya halaman Inertia
 * dan pengalihan.
 */
class ArtikelController extends Controller
{
    public function __construct(private KontenArtikelService $layanan) {}

    public function index(Request $request): Response
    {
        $artikel = $this->layanan->kueriArtikel([
            'q' => '', 'status' => '', 'kategori_artikel_id' => null,
        ])->get()
            ->map(fn (Artikel $a): array => $this->layanan->barisArtikel($a))
            ->all();

        return Inertia::render('Konten/Artikel/Index', [
            'artikel' => $artikel,
            'izin' => $this->layanan->izin($request),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Konten/Artikel/Form', [
            'artikel' => null,
            'kategori' => $this->layanan->opsiKategori(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $hasil = $this->layanan->buatArtikel($request->user(), $request);

        return redirect()->route('konten.artikel.index')
            ->with('status', $hasil['pesan']);
    }

    public function edit(Request $request, Artikel $artikel): Response
    {
        return Inertia::render('Konten/Artikel/Form', [
            // Props panel persis seperti sebelumnya; field tambahan
            // bahan app disisihkan.
            'artikel' => Arr::except($this->layanan->detailArtikel($artikel), [
                'terbit_publik', 'diterbitkan_pada_tampil',
            ]),
            'kategori' => $this->layanan->opsiKategori(),
        ]);
    }

    public function update(Request $request, Artikel $artikel): RedirectResponse
    {
        $hasil = $this->layanan->perbaruiArtikel(
            $request->user(), $request, $artikel,
        );

        return redirect()->route('konten.artikel.index')
            ->with('status', $hasil['pesan']);
    }

    public function destroy(Request $request, Artikel $artikel): RedirectResponse
    {
        $pesan = $this->layanan->hapusArtikel($request->user(), $artikel);

        return redirect()->route('konten.artikel.index')
            ->with('status', $pesan);
    }
}
