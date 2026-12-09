<?php

namespace App\Http\Controllers\Konten;

use App\Http\Controllers\Controller;
use App\Models\Agenda;
use App\Support\Audit;
use App\Support\WaktuKonten;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Agenda kegiatan desa di menu Konten panel. Waktu selesai boleh
 * kosong (agenda sesaat); bila diisi tidak boleh sebelum waktu
 * mulai. Isian waktu adalah jam dinding Jakarta, disimpan UTC
 * (WaktuKonten). Izin dicek per aksi di rute
 * (konten.lihat/tambah/ubah/hapus).
 */
class AgendaController extends Controller
{
    use KontenBersama;

    public function index(Request $request): Response
    {
        // Kolom waktu tersimpan UTC; now() UTC membandingkan
        // instannya, tampilan dikembalikan ke jam Jakarta.
        $sekarang = now('UTC');
        $agenda = Agenda::query()
            ->orderByDesc('mulai_pada')->orderByDesc('id')
            ->get()
            ->map(fn (Agenda $a): array => [
                'id' => $a->id,
                'judul' => $a->judul,
                'mulai_pada' => WaktuKonten::tampil($a->mulai_pada),
                'selesai_pada' => WaktuKonten::tampil($a->selesai_pada),
                'lokasi' => $a->lokasi,
                'keterangan' => $a->keterangan,
                // Sama dengan scope mendatang(): tanpa selesai,
                // agenda lampau begitu waktu mulainya lewat.
                'mendatang' => $a->mulai_pada->greaterThanOrEqualTo($sekarang)
                    || ($a->selesai_pada !== null
                        && $a->selesai_pada->greaterThanOrEqualTo($sekarang)),
            ])->all();

        return Inertia::render('Konten/Agenda/Index', [
            'agenda' => $agenda,
            'izin' => $this->izinKonten($request),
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
        $agenda = Agenda::create($this->validasi($request));

        Audit::catat($request->user(), 'agenda_dibuat', $agenda, array_map(
            fn ($nilai): array => [null, $nilai],
            $this->potretAudit($agenda),
        ));

        return redirect()->route('konten.agenda.index')
            ->with('status', "Agenda {$agenda->judul} berhasil ditambahkan.");
    }

    public function edit(Request $request, Agenda $agenda): Response
    {
        return Inertia::render('Konten/Agenda/Form', [
            'agenda' => [
                'id' => $agenda->id,
                'judul' => $agenda->judul,
                'mulai_pada' => WaktuKonten::keFormulir($agenda->mulai_pada),
                'selesai_pada' => WaktuKonten::keFormulir($agenda->selesai_pada),
                'lokasi' => $agenda->lokasi,
                'keterangan' => $agenda->keterangan,
            ],
        ]);
    }

    public function update(Request $request, Agenda $agenda): RedirectResponse
    {
        $sebelum = $this->potretAudit($agenda);
        $agenda->update($this->validasi($request));

        $perubahan = [];
        foreach ($this->potretAudit($agenda->fresh()) as $kolom => $nilai) {
            if ($sebelum[$kolom] !== $nilai) {
                $perubahan[$kolom] = [$sebelum[$kolom], $nilai];
            }
        }
        if ($perubahan !== []) {
            Audit::catat($request->user(), 'agenda_diubah', $agenda, $perubahan);
        }

        return redirect()->route('konten.agenda.index')
            ->with('status', "Agenda {$agenda->judul} berhasil diperbarui.");
    }

    public function destroy(Request $request, Agenda $agenda): RedirectResponse
    {
        $judul = $agenda->judul;
        $potret = $this->potretAudit($agenda);
        $agenda->delete();
        Audit::catat($request->user(), 'agenda_dihapus', $agenda, array_map(
            fn ($nilai): array => [$nilai, null],
            $potret,
        ));

        return redirect()->route('konten.agenda.index')
            ->with('status', "Agenda {$judul} berhasil dihapus.");
    }

    /** @return array<string, mixed> */
    private function validasi(Request $request): array
    {
        $data = $request->validate([
            'judul' => ['required', 'string', 'max:200'],
            'mulai_pada' => WaktuKonten::aturanFormulir(true),
            // Selesai tepat saat mulai sah; sebelum mulai ditolak.
            'selesai_pada' => [...WaktuKonten::aturanFormulir(false), 'after_or_equal:mulai_pada'],
            'lokasi' => ['nullable', 'string', 'max:255'],
            'keterangan' => ['nullable', 'string', 'max:5000'],
        ], [
            'judul.required' => 'Judul agenda wajib diisi.',
            'judul.max' => 'Judul agenda maksimal 200 karakter.',
            'mulai_pada.required' => 'Waktu mulai wajib diisi.',
            'mulai_pada.date_format' => 'Waktu mulai tidak valid.',
            'selesai_pada.date_format' => 'Waktu selesai tidak valid.',
            'selesai_pada.after_or_equal' => 'Waktu selesai tidak boleh sebelum waktu mulai.',
            'lokasi.max' => 'Lokasi maksimal 255 karakter.',
            'keterangan.max' => 'Keterangan maksimal 5000 karakter.',
        ]);

        $judul = trim($data['judul']);
        if ($judul === '') {
            throw ValidationException::withMessages([
                'judul' => 'Judul agenda wajib diisi.',
            ]);
        }

        return [
            'judul' => $judul,
            'mulai_pada' => WaktuKonten::dariFormulir($data['mulai_pada']),
            'selesai_pada' => WaktuKonten::dariFormulir(
                $data['selesai_pada'] ?? null,
            ),
            'lokasi' => $this->teksOpsional($data['lokasi'] ?? null),
            'keterangan' => $this->teksOpsional($data['keterangan'] ?? null),
        ];
    }

    /** @return array<string, mixed> */
    private function potretAudit(Agenda $agenda): array
    {
        return [
            'judul' => $agenda->judul,
            'mulai_pada' => $this->teksWaktu($agenda->mulai_pada),
            'selesai_pada' => $this->teksWaktu($agenda->selesai_pada),
            'lokasi' => $agenda->lokasi,
            'keterangan' => $this->ringkasTeks($agenda->keterangan),
        ];
    }
}
