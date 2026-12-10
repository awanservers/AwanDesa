<?php

namespace App\Http\Controllers\Publik;

use App\Http\Controllers\Controller;
use App\Models\Artikel;
use Illuminate\Http\Response;

/**
 * sitemap.xml (fase 3 task 7): hanya URL publik — halaman tetap
 * website desa dan artikel yang sudah terbit lewat scope terbit()
 * (draf dan terjadwal tidak masuk). Panel /admin dan /login tidak
 * pernah dicantumkan; robots.txt melarangnya diindeks.
 */
class SitemapController extends Controller
{
    /** Nama rute halaman tetap publik, urut navigasi. */
    private const HALAMAN_TETAP = [
        'publik.beranda', 'publik.profil', 'publik.artikel',
        'publik.galeri', 'publik.agenda', 'publik.pengumuman',
        'publik.statistik', 'publik.kontak', 'publik.pengaduan',
    ];

    public function __invoke(): Response
    {
        $url = [];
        foreach (self::HALAMAN_TETAP as $nama) {
            $url[] = ['loc' => route($nama), 'lastmod' => null];
        }

        Artikel::terbit()
            ->orderByDesc('diterbitkan_pada')
            ->orderByDesc('id')
            ->each(function (Artikel $artikel) use (&$url): void {
                $url[] = [
                    'loc' => route('publik.artikel.detail', $artikel->slug),
                    'lastmod' => ($artikel->updated_at ?? $artikel->diterbitkan_pada)
                        ?->format('Y-m-d'),
                ];
            });

        return response()
            ->view('publik.sitemap', ['daftar_url' => $url])
            ->header('Content-Type', 'application/xml; charset=UTF-8')
            // Sitemap hanya URL publik; cache satu jam meringankan
            // shared hosting dari crawler tanpa menahan artikel
            // baru terlalu lama.
            ->header('Cache-Control', 'public, max-age=3600');
    }
}
