<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agenda;
use App\Services\KontenAgendaService;
use App\Support\ResponsApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Agenda konten aplikasi Android (kontrak §5.6): daftar dengan
 * status mendatang/lampau, detail formulir ubah, buat/ubah/hapus.
 * Semua aturan memakai KontenAgendaService yang sama dengan
 * panel; izin per aksi dicek middleware izin.api di rute.
 */
class AgendaController extends Controller
{
    public function __construct(private KontenAgendaService $layanan) {}

    /** Daftar agenda terbaru didahulukan, sama panel. */
    public function index(Request $request): JsonResponse
    {
        return ResponsApi::sukses([
            'agenda' => $this->layanan->daftarAgenda(),
            'izin' => $this->layanan->izin($request),
        ]);
    }

    /** Detail satu agenda untuk formulir ubah app. */
    public function show(Request $request, Agenda $agenda): JsonResponse
    {
        return ResponsApi::sukses([
            ...$this->layanan->detailAgenda($agenda),
            'izin' => $this->layanan->izin($request),
        ]);
    }

    /** Tambah agenda (konten.tambah). */
    public function store(Request $request): JsonResponse
    {
        $hasil = $this->layanan->buatAgenda($request->user(), $request);

        return ResponsApi::sukses(
            $this->layanan->detailAgenda($hasil['agenda']->refresh()),
            $hasil['pesan'],
            201,
        );
    }

    /** Ubah agenda (konten.ubah). */
    public function update(Request $request, Agenda $agenda): JsonResponse
    {
        $hasil = $this->layanan->perbaruiAgenda(
            $request->user(), $request, $agenda,
        );

        return ResponsApi::sukses(
            $this->layanan->detailAgenda($hasil['agenda']->refresh()),
            $hasil['pesan'],
        );
    }

    /** Hapus agenda (konten.hapus). */
    public function destroy(Request $request, Agenda $agenda): JsonResponse
    {
        $pesan = $this->layanan->hapusAgenda($request->user(), $agenda);

        return ResponsApi::sukses(null, $pesan);
    }
}
