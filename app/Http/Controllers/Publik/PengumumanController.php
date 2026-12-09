<?php

namespace App\Http\Controllers\Publik;

use App\Models\Pengumuman;
use App\Support\IsiArtikel;
use App\Support\WaktuKonten;
use App\Support\WaktuSurat;
use Illuminate\View\View;

/**
 * Pengumuman publik (fase 3 task 7): hanya yang aktif lewat scope
 * aktif() — yang belum mulai atau sudah kedaluwarsa tidak tampil.
 * Isi dirender IsiArtikel (escape dulu, penekanan sederhana aman).
 */
class PengumumanController extends KontrolerPublik
{
    private const PER_HALAMAN = 10;

    public function __invoke(): View
    {
        $pengumuman = Pengumuman::aktif()
            // Terbaru lebih dulu; tanpa tanggal mulai (selalu tampil)
            // di belakang yang bertanggal. IS NULL portabel
            // MySQL/SQLite, urutan null bawaan keduanya berbeda.
            ->orderByRaw('mulai_tampil_pada IS NULL')
            ->orderByDesc('mulai_tampil_pada')
            ->orderByDesc('id')
            ->paginate(self::PER_HALAMAN)
            ->withQueryString();
        $this->pastikanHalamanDalamJangkauan($pengumuman);

        return view('publik.pengumuman', [
            ...$this->dataLayout('pengumuman'),
            'pengumuman' => collect($pengumuman->items())
                ->map(fn (Pengumuman $p): array => [
                    'judul' => $p->judul,
                    'isi_html' => IsiArtikel::render($p->isi),
                    'mulai' => WaktuKonten::tampil($p->mulai_tampil_pada),
                    'mulai_iso' => $p->mulai_tampil_pada === null
                        ? null
                        : WaktuSurat::keJakarta($p->mulai_tampil_pada)->toIso8601String(),
                    'berakhir' => WaktuKonten::tampil($p->berakhir_tampil_pada),
                    'berakhir_iso' => $p->berakhir_tampil_pada === null
                        ? null
                        : WaktuSurat::keJakarta($p->berakhir_tampil_pada)->toIso8601String(),
                ])->all(),
            'paginator' => $pengumuman,
        ]);
    }
}
