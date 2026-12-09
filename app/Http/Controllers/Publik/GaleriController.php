<?php

namespace App\Http\Controllers\Publik;

use App\Models\Galeri;
use App\Support\FotoKonten;
use Illuminate\View\View;

/**
 * Galeri publik (fase 3 task 6): foto kegiatan desa urut tampil
 * operator, terbaru lebih dulu bila urutannya sama (sama seperti
 * galeri pilihan beranda), dengan pagination.
 */
class GaleriController extends KontrolerPublik
{
    /**
     * Sebelas foto per halaman: foto pertama tampil selebar dua
     * kolom pada kisi tiga kolom, jadi 11 foto mengisi tepat empat
     * baris tanpa sisa menggantung.
     */
    private const PER_HALAMAN = 11;

    public function __invoke(): View
    {
        $galeri = Galeri::query()
            ->orderBy('urutan')
            ->orderByDesc('id')
            ->paginate(self::PER_HALAMAN)
            ->withQueryString();
        $this->pastikanHalamanDalamJangkauan($galeri);

        return view('publik.galeri', [
            ...$this->dataLayout('galeri'),
            'galeri' => collect($galeri->items())
                ->map(fn (Galeri $g): array => [
                    'foto_url' => FotoKonten::url($g->foto_path),
                    'keterangan' => $g->keterangan,
                ])->all(),
            'paginator' => $galeri,
        ]);
    }
}
