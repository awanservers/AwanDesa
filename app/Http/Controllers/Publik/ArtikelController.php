<?php

namespace App\Http\Controllers\Publik;

use App\Models\Artikel;
use App\Models\KategoriArtikel;
use App\Support\FotoKonten;
use App\Support\IsiArtikel;
use App\Support\SeoPublik;
use App\Support\WaktuKonten;
use App\Support\WaktuSurat;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Artikel publik (fase 3 task 6): daftar berkategori dengan
 * pagination dan detail per slug. Semua query lewat scope
 * Artikel::terbit() sehingga draf, artikel terjadwal, dan terbit
 * tanpa tanggal tidak tampil di daftar maupun lewat URL langsung
 * (404). Waktu tampil jam Jakarta lewat WaktuKonten.
 */
class ArtikelController extends KontrolerPublik
{
    private const PER_HALAMAN = 10;

    public function index(Request $request): View
    {
        $slugKategori = $request->query('kategori');
        $kategoriAktif = null;
        if (is_string($slugKategori) && $slugKategori !== '') {
            // Slug kategori tidak dikenal adalah alamat yang salah,
            // bukan daftar kosong.
            $kategoriAktif = KategoriArtikel::query()
                ->where('slug', $slugKategori)
                ->firstOrFail();
        }

        $artikel = Artikel::terbit()
            ->with('kategori')
            ->when($kategoriAktif !== null, fn ($q) => $q
                ->where('kategori_artikel_id', $kategoriAktif->id))
            ->orderByDesc('diterbitkan_pada')
            ->orderByDesc('id')
            ->paginate(self::PER_HALAMAN)
            ->withQueryString();
        $this->pastikanHalamanDalamJangkauan($artikel);

        return view('publik.artikel', [
            ...$this->dataLayout('artikel', $kategoriAktif === null ? [] : [[
                'nama' => $kategoriAktif->nama,
                'url' => route('publik.artikel', [
                    'kategori' => $kategoriAktif->slug,
                ]),
            ]]),
            'artikel' => $this->petakan($artikel),
            'paginator' => $artikel,
            'kategori_aktif' => $kategoriAktif,
            // Saringan hanya menawarkan kategori yang benar-benar
            // punya artikel terbit; kategori berisi draf saja tidak
            // diumumkan ke publik.
            'daftar_kategori' => KategoriArtikel::query()
                ->withCount(['artikel' => fn ($q) => $q->terbit()])
                ->orderBy('urutan')->orderBy('nama')
                ->get()
                ->filter(fn (KategoriArtikel $k): bool => $k->artikel_count > 0)
                ->map(fn (KategoriArtikel $k): array => [
                    'nama' => $k->nama,
                    'slug' => $k->slug,
                    'jumlah' => $k->artikel_count,
                ])->values()->all(),
        ]);
    }

    public function show(string $slug): View
    {
        $artikel = Artikel::terbit()
            ->with('kategori')
            ->where('slug', $slug)
            ->firstOrFail();

        $lainnya = Artikel::terbit()
            ->with('kategori')
            ->whereKeyNot($artikel->id)
            ->when($artikel->kategori_artikel_id !== null, fn ($q) => $q
                ->where('kategori_artikel_id', $artikel->kategori_artikel_id))
            ->orderByDesc('diterbitkan_pada')
            ->orderByDesc('id')
            ->limit(3)
            ->get();

        // Sidebar detail: artikel terbaru lain dan kategori yang
        // benar-benar punya artikel terbit (sama aturan saringan).
        $terbaru = Artikel::terbit()
            ->with('kategori')
            ->whereKeyNot($artikel->id)
            ->orderByDesc('diterbitkan_pada')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        // Breadcrumb Artikel > Kategori > Judul dan JSON-LD
        // Article dari data yang sama dengan tampilan detail.
        $remahTambahan = [];
        if ($artikel->kategori !== null) {
            $remahTambahan[] = [
                'nama' => $artikel->kategori->nama,
                'url' => route('publik.artikel', [
                    'kategori' => $artikel->kategori->slug,
                ]),
            ];
        }
        $remahTambahan[] = [
            'nama' => $artikel->judul,
            'url' => route('publik.artikel.detail', $artikel->slug),
        ];
        $layout = $this->dataLayout('artikel', $remahTambahan);
        $layout['json_ld'][] = SeoPublik::artikel(
            $layout['desa'],
            $layout['logo_url'],
            $artikel->judul,
            $this->ringkasanTampil($artikel),
            route('publik.artikel.detail', $artikel->slug),
            $artikel->kategori?->nama,
            FotoKonten::url($artikel->foto_sampul_path),
            $artikel->diterbitkan_pada,
            $artikel->updated_at,
            $artikel->penulis_nama,
            $artikel->penulis_jabatan,
        );

        return view('publik.artikel-detail', [
            ...$layout,
            'artikel' => [
                'judul' => $artikel->judul,
                'slug' => $artikel->slug,
                'kategori' => $artikel->kategori?->nama,
                'kategori_slug' => $artikel->kategori?->slug,
                // Tampil polos di detail: penanda ** tidak bocor.
                'ringkasan' => $artikel->ringkasan === null
                    ? null
                    : trim(str_replace('*', '', $artikel->ringkasan)),
                'deskripsi' => $this->ringkasanTampil($artikel),
                // Aman: IsiArtikel meng-escape teks operator dulu,
                // baru merender penanda **tebal** dan *miring*.
                'isi_html' => IsiArtikel::render($artikel->isi),
                'foto_url' => FotoKonten::url($artikel->foto_sampul_path),
                // Snapshot penulis; null pada artikel lama, tampilan
                // jatuh ke Pemerintah Desa.
                'penulis_nama' => trim((string) $artikel->penulis_nama) ?: null,
                'penulis_jabatan' => trim((string) $artikel->penulis_jabatan) ?: null,
                'terbit' => WaktuKonten::tampil($artikel->diterbitkan_pada),
                'terbit_iso' => $artikel->diterbitkan_pada === null
                    ? null
                    : WaktuSurat::keJakarta($artikel->diterbitkan_pada)
                        ->toIso8601String(),
                // Perkiraan kasar 200 kata per menit, minimal 1 menit.
                'menit_baca' => max(1, (int) ceil(
                    str_word_count(strip_tags((string) $artikel->isi)) / 200
                )),
            ],
            'artikel_lain' => $lainnya
                ->map(fn (Artikel $a): array => $this->ringkas($a))->all(),
            'artikel_terbaru' => $terbaru
                ->map(fn (Artikel $a): array => $this->ringkas($a))->all(),
            'daftar_kategori' => KategoriArtikel::query()
                ->withCount(['artikel' => fn ($q) => $q->terbit()])
                ->orderBy('urutan')->orderBy('nama')
                ->get()
                ->filter(fn (KategoriArtikel $k): bool => $k->artikel_count > 0)
                ->map(fn (KategoriArtikel $k): array => [
                    'nama' => $k->nama,
                    'slug' => $k->slug,
                    'jumlah' => $k->artikel_count,
                ])->values()->all(),
        ]);
    }

    /**
     * Petakan hasil pagination menjadi array tampilan tanpa mengubah
     * paginatornya, agar tautan halaman tetap dari paginator asli.
     *
     * @param  LengthAwarePaginator<int, Artikel>  $paginator
     * @return list<array<string, mixed>>
     */
    private function petakan(LengthAwarePaginator $paginator): array
    {
        return collect($paginator->items())
            ->map(fn (Artikel $a): array => $this->ringkas($a))->all();
    }

    /** @return array<string, mixed> */
    private function ringkas(Artikel $artikel): array
    {
        return [
            'judul' => $artikel->judul,
            'slug' => $artikel->slug,
            'kategori' => $artikel->kategori?->nama,
            'ringkasan' => $this->ringkasanTampil($artikel),
            'foto_url' => FotoKonten::url($artikel->foto_sampul_path),
            'terbit' => WaktuKonten::tampil($artikel->diterbitkan_pada),
            'terbit_iso' => $artikel->diterbitkan_pada === null
                ? null
                : WaktuSurat::keJakarta($artikel->diterbitkan_pada)
                    ->toIso8601String(),
        ];
    }

    private function ringkasanTampil(Artikel $artikel): string
    {
        // Penanda penekanan tidak ikut tampil di ringkasan polos,
        // baik ringkasan isian operator maupun turunan isi.
        if ($artikel->ringkasan !== null && trim($artikel->ringkasan) !== '') {
            return trim(str_replace('*', '', $artikel->ringkasan));
        }

        $polos = str_replace('*', '', (string) $artikel->isi);

        return Str::limit(trim($polos), 160);
    }
}
