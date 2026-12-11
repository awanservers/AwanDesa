<?php

namespace App\Http\Controllers\Konten;

use App\Http\Controllers\Controller;
use App\Models\Pengumuman;
use App\Services\KontenPengumumanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pengumuman website publik di menu Konten panel, dengan masa
 * tampil. Aturan masa tampil/validasi/audit ada di
 * KontenPengumumanService bersama API Android; controller ini
 * hanya halaman Inertia dan redirect. Izin dicek per aksi di
 * rute.
 */
class PengumumanController extends Controller
{
    public function __construct(private KontenPengumumanService $layanan) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Konten/Pengumuman/Index', [
            'pengumuman' => $this->layanan->daftarPengumuman(),
            'izin' => $this->layanan->izin($request),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Konten/Pengumuman/Form', [
            'pengumuman' => null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $hasil = $this->layanan->buatPengumuman($request->user(), $request);

        return redirect()->route('konten.pengumuman.index')
            ->with('status', $hasil['pesan']);
    }

    public function edit(Request $request, Pengumuman $pengumuman): Response
    {
        $detail = $this->layanan->detailPengumuman($pengumuman);

        return Inertia::render('Konten/Pengumuman/Form', [
            'pengumuman' => [
                'id' => $detail['id'],
                'judul' => $detail['judul'],
                'isi' => $detail['isi'],
                'mulai_tampil_pada' => $detail['mulai_tampil_pada'],
                'berakhir_tampil_pada' => $detail['berakhir_tampil_pada'],
            ],
        ]);
    }

    public function update(Request $request, Pengumuman $pengumuman): RedirectResponse
    {
        $hasil = $this->layanan->perbaruiPengumuman(
            $request->user(), $request, $pengumuman,
        );

        return redirect()->route('konten.pengumuman.index')
            ->with('status', $hasil['pesan']);
    }

    public function destroy(Request $request, Pengumuman $pengumuman): RedirectResponse
    {
        $pesan = $this->layanan->hapusPengumuman($request->user(), $pengumuman);

        return redirect()->route('konten.pengumuman.index')
            ->with('status', $pesan);
    }
}
