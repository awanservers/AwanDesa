<?php

namespace App\Http\Controllers\Konten;

use App\Http\Controllers\Controller;
use App\Models\Agenda;
use App\Services\KontenAgendaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Agenda kegiatan desa di menu Konten panel. Aturan waktu/
 * validasi/audit ada di KontenAgendaService bersama API Android;
 * controller ini hanya halaman Inertia dan redirect. Izin dicek
 * per aksi di rute (konten.lihat/tambah/ubah/hapus).
 */
class AgendaController extends Controller
{
    public function __construct(private KontenAgendaService $layanan) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Konten/Agenda/Index', [
            'agenda' => $this->layanan->daftarAgenda(),
            'izin' => $this->layanan->izin($request),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Konten/Agenda/Form', [
            'agenda' => null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $hasil = $this->layanan->buatAgenda($request->user(), $request);

        return redirect()->route('konten.agenda.index')
            ->with('status', $hasil['pesan']);
    }

    public function edit(Request $request, Agenda $agenda): Response
    {
        $detail = $this->layanan->detailAgenda($agenda);

        return Inertia::render('Konten/Agenda/Form', [
            'agenda' => [
                'id' => $detail['id'],
                'judul' => $detail['judul'],
                'mulai_pada' => $detail['mulai_pada'],
                'selesai_pada' => $detail['selesai_pada'],
                'lokasi' => $detail['lokasi'],
                'keterangan' => $detail['keterangan'],
            ],
        ]);
    }

    public function update(Request $request, Agenda $agenda): RedirectResponse
    {
        $hasil = $this->layanan->perbaruiAgenda(
            $request->user(), $request, $agenda,
        );

        return redirect()->route('konten.agenda.index')
            ->with('status', $hasil['pesan']);
    }

    public function destroy(Request $request, Agenda $agenda): RedirectResponse
    {
        $pesan = $this->layanan->hapusAgenda($request->user(), $agenda);

        return redirect()->route('konten.agenda.index')
            ->with('status', $pesan);
    }
}
