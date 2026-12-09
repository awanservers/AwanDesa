<?php

namespace App\Http\Controllers\Publik;

use App\Models\Agenda;
use App\Support\WaktuKonten;
use App\Support\WaktuSurat;
use Illuminate\View\View;

/**
 * Agenda publik (fase 3 task 7): agenda mendatang/berlangsung
 * lebih dulu (scope mendatang), lalu agenda lampau terbaru lebih
 * dulu dengan pagination. Waktu ditampilkan jam Jakarta lewat
 * WaktuKonten dari kolom UTC.
 */
class AgendaController extends KontrolerPublik
{
    private const LAMPAU_PER_HALAMAN = 10;

    public function __invoke(): View
    {
        $lampau = Agenda::lampau()
            ->orderByDesc('mulai_pada')
            ->orderByDesc('id')
            ->paginate(self::LAMPAU_PER_HALAMAN, ['*'], 'lampau')
            ->withQueryString();
        $this->pastikanHalamanDalamJangkauan($lampau);

        return view('publik.agenda', [
            ...$this->dataLayout('agenda'),
            'mendatang' => Agenda::mendatang()
                ->orderBy('mulai_pada')
                ->orderBy('id')
                ->get()
                ->map(fn (Agenda $a): array => $this->baris($a))
                ->all(),
            'lampau' => collect($lampau->items())
                ->map(fn (Agenda $a): array => $this->baris($a))
                ->all(),
            'paginator' => $lampau,
        ]);
    }

    /** @return array<string, mixed> */
    private function baris(Agenda $agenda): array
    {
        return [
            'judul' => $agenda->judul,
            'lokasi' => $agenda->lokasi,
            'keterangan' => $agenda->keterangan,
            'mulai' => WaktuKonten::tampil($agenda->mulai_pada),
            'mulai_iso' => WaktuSurat::keJakarta($agenda->mulai_pada)->toIso8601String(),
            'selesai' => WaktuKonten::tampil($agenda->selesai_pada),
            'selesai_iso' => $agenda->selesai_pada === null
                ? null
                : WaktuSurat::keJakarta($agenda->selesai_pada)->toIso8601String(),
        ];
    }
}
