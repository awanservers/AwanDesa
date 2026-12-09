<?php

namespace App\Http\Controllers\Konten;

use App\Http\Controllers\Controller;
use App\Models\Pengumuman;
use App\Support\Audit;
use App\Support\WaktuKonten;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pengumuman website publik di menu Konten panel, dengan masa
 * tampil. Sisi masa tampil yang kosong berarti tanpa batas di sisi
 * itu; berakhir tidak boleh sebelum mulai tampil. Isian masa
 * tampil adalah jam dinding Jakarta, disimpan UTC (WaktuKonten).
 * Pengumuman yang
 * belum mulai atau sudah kedaluwarsa tidak tampil publik (scope
 * aktif() pada model). Izin dicek per aksi di rute.
 */
class PengumumanController extends Controller
{
    use KontenBersama;

    public function index(Request $request): Response
    {
        $pengumuman = Pengumuman::query()
            ->orderByDesc('id')
            ->get()
            ->map(fn (Pengumuman $p): array => [
                'id' => $p->id,
                'judul' => $p->judul,
                'isi' => $p->isi,
                'mulai_tampil_pada' => WaktuKonten::tampil(
                    $p->mulai_tampil_pada,
                ),
                'berakhir_tampil_pada' => WaktuKonten::tampil(
                    $p->berakhir_tampil_pada,
                ),
                'status_tampil' => $this->statusTampil($p),
            ])->all();

        return Inertia::render('Konten/Pengumuman/Index', [
            'pengumuman' => $pengumuman,
            'izin' => $this->izinKonten($request),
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
        $pengumuman = Pengumuman::create($this->validasi($request));

        Audit::catat($request->user(), 'pengumuman_dibuat', $pengumuman, array_map(
            fn ($nilai): array => [null, $nilai],
            $this->potretAudit($pengumuman),
        ));

        return redirect()->route('konten.pengumuman.index')
            ->with('status', "Pengumuman {$pengumuman->judul} berhasil ditambahkan.");
    }

    public function edit(Request $request, Pengumuman $pengumuman): Response
    {
        return Inertia::render('Konten/Pengumuman/Form', [
            'pengumuman' => [
                'id' => $pengumuman->id,
                'judul' => $pengumuman->judul,
                'isi' => $pengumuman->isi,
                'mulai_tampil_pada' => WaktuKonten::keFormulir(
                    $pengumuman->mulai_tampil_pada,
                ),
                'berakhir_tampil_pada' => WaktuKonten::keFormulir(
                    $pengumuman->berakhir_tampil_pada,
                ),
            ],
        ]);
    }

    public function update(Request $request, Pengumuman $pengumuman): RedirectResponse
    {
        $sebelum = $this->potretAudit($pengumuman);
        $pengumuman->update($this->validasi($request));

        $perubahan = [];
        foreach ($this->potretAudit($pengumuman->fresh()) as $kolom => $nilai) {
            if ($sebelum[$kolom] !== $nilai) {
                $perubahan[$kolom] = [$sebelum[$kolom], $nilai];
            }
        }
        if ($perubahan !== []) {
            Audit::catat($request->user(), 'pengumuman_diubah', $pengumuman, $perubahan);
        }

        return redirect()->route('konten.pengumuman.index')
            ->with('status', "Pengumuman {$pengumuman->judul} berhasil diperbarui.");
    }

    public function destroy(Request $request, Pengumuman $pengumuman): RedirectResponse
    {
        $judul = $pengumuman->judul;
        $potret = $this->potretAudit($pengumuman);
        $pengumuman->delete();
        Audit::catat($request->user(), 'pengumuman_dihapus', $pengumuman, array_map(
            fn ($nilai): array => [$nilai, null],
            $potret,
        ));

        return redirect()->route('konten.pengumuman.index')
            ->with('status', "Pengumuman {$judul} berhasil dihapus.");
    }

    private function statusTampil(Pengumuman $pengumuman): string
    {
        if ($pengumuman->mulai_tampil_pada !== null
            && $pengumuman->mulai_tampil_pada->isFuture()) {
            return 'belum_tampil';
        }
        if ($pengumuman->berakhir_tampil_pada !== null
            && $pengumuman->berakhir_tampil_pada->isPast()) {
            return 'kedaluwarsa';
        }

        return 'aktif';
    }

    /** @return array<string, mixed> */
    private function validasi(Request $request): array
    {
        $data = $request->validate([
            'judul' => ['required', 'string', 'max:200'],
            'isi' => ['required', 'string', 'max:20000'],
            'mulai_tampil_pada' => WaktuKonten::aturanFormulir(false),
            // Berakhir tepat saat mulai sah; sebelum mulai ditolak.
            // Aturan ini hanya mengikat bila kedua sisi diisi.
            'berakhir_tampil_pada' => [
                ...WaktuKonten::aturanFormulir(false),
                'after_or_equal:mulai_tampil_pada',
            ],
        ], [
            'judul.required' => 'Judul pengumuman wajib diisi.',
            'judul.max' => 'Judul pengumuman maksimal 200 karakter.',
            'isi.required' => 'Isi pengumuman wajib diisi.',
            'isi.max' => 'Isi pengumuman terlalu panjang.',
            'mulai_tampil_pada.date_format' => 'Mulai tampil tidak valid.',
            'berakhir_tampil_pada.date_format' => 'Berakhir tampil tidak valid.',
            'berakhir_tampil_pada.after_or_equal' => 'Berakhir tampil tidak boleh sebelum mulai tampil.',
        ]);

        $judul = trim($data['judul']);
        if ($judul === '') {
            throw ValidationException::withMessages([
                'judul' => 'Judul pengumuman wajib diisi.',
            ]);
        }
        $isi = trim($data['isi']);
        if ($isi === '') {
            throw ValidationException::withMessages([
                'isi' => 'Isi pengumuman wajib diisi.',
            ]);
        }

        return [
            'judul' => $judul,
            'isi' => $isi,
            'mulai_tampil_pada' => WaktuKonten::dariFormulir(
                $data['mulai_tampil_pada'] ?? null,
            ),
            'berakhir_tampil_pada' => WaktuKonten::dariFormulir(
                $data['berakhir_tampil_pada'] ?? null,
            ),
        ];
    }

    /** @return array<string, mixed> */
    private function potretAudit(Pengumuman $pengumuman): array
    {
        return [
            'judul' => $pengumuman->judul,
            'isi' => $this->ringkasTeks($pengumuman->isi),
            'mulai_tampil_pada' => $this->teksWaktu($pengumuman->mulai_tampil_pada),
            'berakhir_tampil_pada' => $this->teksWaktu($pengumuman->berakhir_tampil_pada),
        ];
    }
}
