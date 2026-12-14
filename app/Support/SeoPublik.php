<?php

namespace App\Support;

use App\Models\PengaturanDesa;
use Carbon\CarbonInterface;

/**
 * Data terstruktur SEO website publik (v0.3.5): breadcrumb visual
 * dan JSON-LD (BreadcrumbList, Article, WebSite +
 * GovernmentOrganization) dibangun dari sumber yang sama agar
 * yang dilihat pengunjung dan mesin pencari tidak pernah beda.
 * Semua URL absolut; hanya identitas/kontak kantor desa dan isi
 * artikel terbit yang masuk, tidak ada data pribadi warga.
 */
class SeoPublik
{
    /** Label dan rute tiap halaman publik untuk breadcrumb. */
    private const HALAMAN = [
        'profil' => ['Profil', 'publik.profil'],
        'artikel' => ['Artikel', 'publik.artikel'],
        'galeri' => ['Galeri', 'publik.galeri'],
        'agenda' => ['Agenda', 'publik.agenda'],
        'pengumuman' => ['Pengumuman', 'publik.pengumuman'],
        'statistik' => ['Statistik', 'publik.statistik'],
        'kontak' => ['Kontak', 'publik.kontak'],
        'pengaduan' => ['Pengaduan', 'publik.pengaduan'],
    ];

    /**
     * Jejak breadcrumb halaman dalam: Beranda > Halaman, lalu
     * tingkat tambahan (kategori, judul artikel). Butir terakhir
     * adalah halaman saat ini: URL-nya tetap dicatat untuk
     * JSON-LD, tetapi tampilan visual tidak menautkannya.
     * Beranda tidak punya breadcrumb (array kosong).
     *
     * @param  list<array{nama: string, url: string}>  $tambahan
     * @return list<array{nama: string, url: string}>
     */
    public static function remah(string $halamanAktif, array $tambahan = []): array
    {
        if (! isset(self::HALAMAN[$halamanAktif])) {
            return [];
        }

        [$label, $rute] = self::HALAMAN[$halamanAktif];

        return [
            ['nama' => 'Beranda', 'url' => route('publik.beranda')],
            ['nama' => $label, 'url' => route($rute)],
            ...$tambahan,
        ];
    }

    /**
     * JSON-LD BreadcrumbList dari jejak yang sama dengan tampilan.
     *
     * @param  list<array{nama: string, url: string}>  $remah
     * @return array<string, mixed>|null
     */
    public static function breadcrumbList(array $remah): ?array
    {
        if (count($remah) < 2) {
            return null;
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(
                fn (array $satu, int $indeks): array => [
                    '@type' => 'ListItem',
                    'position' => $indeks + 1,
                    'name' => $satu['nama'],
                    'item' => $satu['url'],
                ],
                $remah,
                array_keys($remah),
            ),
        ];
    }

    /**
     * JSON-LD beranda: WebSite dan GovernmentOrganization
     * pemerintah desa dalam satu @graph. Kontak hanya yang terisi
     * operator (data kantor desa, memang publik di footer).
     *
     * @return array<string, mixed>
     */
    public static function situs(?PengaturanDesa $desa, ?string $logoUrl): array
    {
        $namaDesa = $desa?->nama_desa ? 'Desa '.$desa->nama_desa : 'Website Desa';
        $organisasi = [
            '@type' => 'GovernmentOrganization',
            '@id' => route('publik.beranda').'#pemerintah-desa',
            'name' => 'Pemerintah '.$namaDesa,
            'url' => route('publik.beranda'),
        ];
        if ($logoUrl) {
            $organisasi['logo'] = url($logoUrl);
        }
        if ($desa?->telepon) {
            $organisasi['telephone'] = $desa->telepon;
        }
        if ($desa?->email) {
            $organisasi['email'] = $desa->email;
        }
        if ($desa?->alamat) {
            $organisasi['address'] = array_filter([
                '@type' => 'PostalAddress',
                'streetAddress' => $desa->alamat,
                'addressLocality' => $desa->kecamatan
                    ? 'Kecamatan '.$desa->kecamatan : null,
                'addressRegion' => $desa->provinsi,
                'postalCode' => $desa->kode_pos,
                'addressCountry' => 'ID',
            ]);
        }

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'WebSite',
                    '@id' => route('publik.beranda').'#website',
                    'name' => $namaDesa,
                    'url' => route('publik.beranda'),
                    'inLanguage' => 'id-ID',
                    'publisher' => [
                        '@id' => route('publik.beranda').'#pemerintah-desa',
                    ],
                ],
                $organisasi,
            ],
        ];
    }

    /**
     * JSON-LD Article detail artikel: penulis snapshot artikel
     * bila ada (Person + jabatan), selain itu Pemerintah Desa
     * seperti artikel lama; penerbit selalu Pemerintah Desa.
     * Tanggal terbit jam Jakarta, gambar sampul absolut bila ada.
     *
     * @return array<string, mixed>
     */
    public static function artikel(
        ?PengaturanDesa $desa,
        ?string $logoUrl,
        string $judul,
        string $deskripsi,
        string $urlArtikel,
        ?string $kategori,
        ?string $fotoUrl,
        ?CarbonInterface $diterbitkanPada,
        ?CarbonInterface $diperbaruiPada,
        ?string $penulisNama = null,
        ?string $penulisJabatan = null,
    ): array {
        $namaDesa = $desa?->nama_desa ? 'Desa '.$desa->nama_desa : 'Website Desa';
        $penerbit = [
            '@type' => 'GovernmentOrganization',
            'name' => 'Pemerintah '.$namaDesa,
            'url' => route('publik.beranda'),
        ];
        if ($logoUrl) {
            $penerbit['logo'] = [
                '@type' => 'ImageObject',
                'url' => url($logoUrl),
            ];
        }

        $artikel = [
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $judul,
            'description' => $deskripsi,
            'inLanguage' => 'id-ID',
            'mainEntityOfPage' => [
                '@type' => 'WebPage',
                '@id' => $urlArtikel,
            ],
            'author' => trim((string) $penulisNama) !== ''
                ? array_filter([
                    '@type' => 'Person',
                    'name' => trim((string) $penulisNama),
                    'jobTitle' => trim((string) $penulisJabatan) ?: null,
                ])
                : [
                    '@type' => 'Organization',
                    'name' => 'Pemerintah '.$namaDesa,
                    'url' => route('publik.beranda'),
                ],
            'publisher' => $penerbit,
        ];
        if ($kategori) {
            $artikel['articleSection'] = $kategori;
        }
        if ($fotoUrl) {
            $artikel['image'] = [url($fotoUrl)];
        }
        if ($diterbitkanPada) {
            $artikel['datePublished'] = WaktuSurat::keJakarta($diterbitkanPada)
                ->toIso8601String();
        }
        if ($diperbaruiPada) {
            $artikel['dateModified'] = WaktuSurat::keJakarta($diperbaruiPada)
                ->toIso8601String();
        }

        return $artikel;
    }
}
