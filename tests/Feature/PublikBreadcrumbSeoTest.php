<?php

namespace Tests\Feature;

use App\Models\Artikel;
use App\Models\KategoriArtikel;
use App\Models\PengaturanDesa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * v0.3.5: breadcrumb visual halaman publik dalam (bukan beranda)
 * dan data terstruktur JSON-LD untuk SEO: BreadcrumbList yang sama
 * persis dengan breadcrumb visual, Article di detail artikel, dan
 * WebSite + GovernmentOrganization di beranda. URL absolut, JSON
 * valid dan aman dari breakout </script>, tanpa data pribadi.
 */
class PublikBreadcrumbSeoTest extends TestCase
{
    use RefreshDatabase;

    private function desa(array $atribut = []): PengaturanDesa
    {
        return PengaturanDesa::factory()->terpasang()->create(array_merge([
            'nama_desa' => 'Sukamaju',
            'kecamatan' => 'Cianjur',
            'kabupaten' => 'Kabupaten Cianjur',
            'provinsi' => 'Jawa Barat',
            'alamat' => 'Jl. Raya Sukamaju No. 1',
            'kode_pos' => '43281',
            'telepon' => '0263-123456',
            'email' => 'pemdes@sukamaju.desa.id',
        ], $atribut));
    }

    /**
     * Semua blok JSON-LD di halaman, sudah di-decode. Gagal bila ada
     * blok yang JSON-nya tidak valid.
     *
     * @return list<array<string, mixed>>
     */
    private function jsonLd(string $isi): array
    {
        preg_match_all(
            '#<script type="application/ld\+json">(.*?)</script>#s',
            $isi,
            $cocok,
        );

        return array_map(function (string $blok): array {
            $terdecode = json_decode(trim($blok), true);
            $this->assertIsArray($terdecode, 'Blok JSON-LD tidak valid: '.$blok);

            return $terdecode;
        }, $cocok[1]);
    }

    /** @param list<array<string, mixed>> $blok */
    private function cariTipe(array $blok, string $tipe): ?array
    {
        foreach ($blok as $satu) {
            $graf = $satu['@graph'] ?? [$satu];
            foreach ($graf as $simpul) {
                if (($simpul['@type'] ?? null) === $tipe) {
                    return $simpul;
                }
            }
        }

        return null;
    }

    public function test_beranda_tanpa_breadcrumb_tapi_ada_website_dan_organisasi(): void
    {
        $this->desa(['logo_path' => 'logo/logo-desa.jpg']);

        $isi = $this->get('/')->assertOk()->getContent();

        $this->assertStringNotContainsString('aria-label="Breadcrumb"', $isi);
        $blok = $this->jsonLd($isi);
        $this->assertNull($this->cariTipe($blok, 'BreadcrumbList'));

        $situs = $this->cariTipe($blok, 'WebSite');
        $this->assertNotNull($situs);
        $this->assertSame('Desa Sukamaju', $situs['name']);
        $this->assertSame(url('/'), $situs['url']);

        $organisasi = $this->cariTipe($blok, 'GovernmentOrganization');
        $this->assertNotNull($organisasi);
        $this->assertSame('Pemerintah Desa Sukamaju', $organisasi['name']);
        $this->assertSame(url('/'), $organisasi['url']);
        $this->assertStringStartsWith('http', $organisasi['logo']);
        $this->assertSame('pemdes@sukamaju.desa.id', $organisasi['email']);
        $this->assertSame('0263-123456', $organisasi['telephone']);
    }

    public function test_halaman_dalam_breadcrumb_visual_dan_json_ld_sama(): void
    {
        $this->desa();

        $halaman = [
            '/profil' => 'Profil',
            '/artikel' => 'Artikel',
            '/galeri' => 'Galeri',
            '/agenda' => 'Agenda',
            '/pengumuman' => 'Pengumuman',
            '/statistik' => 'Statistik',
            '/kontak' => 'Kontak',
        ];

        foreach ($halaman as $jalur => $label) {
            $isi = $this->get($jalur)->assertOk()->getContent();

            $this->assertStringContainsString('aria-label="Breadcrumb"', $isi, $jalur);
            $this->assertStringContainsString(
                '<a href="'.route('publik.beranda').'">Beranda</a>', $isi, $jalur);
            $this->assertStringContainsString(
                '<span aria-current="page">'.$label.'</span>', $isi, $jalur);

            $remah = $this->cariTipe($this->jsonLd($isi), 'BreadcrumbList');
            $this->assertNotNull($remah, $jalur);
            $this->assertSame(
                [
                    ['@type' => 'ListItem', 'position' => 1,
                        'name' => 'Beranda', 'item' => route('publik.beranda')],
                    ['@type' => 'ListItem', 'position' => 2,
                        'name' => $label, 'item' => url($jalur)],
                ],
                $remah['itemListElement'],
                $jalur,
            );
        }
    }

    public function test_daftar_artikel_berkategori_breadcrumb_tiga_tingkat(): void
    {
        $this->desa();
        $kategori = KategoriArtikel::factory()->create([
            'nama' => 'Kegiatan', 'slug' => 'kegiatan',
        ]);
        Artikel::factory()->terbit()->create([
            'kategori_artikel_id' => $kategori->id,
        ]);

        $isi = $this->get('/artikel?kategori=kegiatan')
            ->assertOk()->getContent();

        $this->assertStringContainsString(
            '<a href="'.route('publik.artikel').'">Artikel</a>', $isi);
        $this->assertStringContainsString(
            '<span aria-current="page">Kegiatan</span>', $isi);

        $remah = $this->cariTipe($this->jsonLd($isi), 'BreadcrumbList');
        $this->assertSame(
            ['Beranda', 'Artikel', 'Kegiatan'],
            array_column($remah['itemListElement'], 'name'),
        );
        $this->assertSame(
            route('publik.artikel', ['kategori' => 'kegiatan']),
            $remah['itemListElement'][2]['item'],
        );
    }

    public function test_detail_artikel_breadcrumb_dan_json_ld_article(): void
    {
        $this->desa();
        $kategori = KategoriArtikel::factory()->create([
            'nama' => 'Kegiatan', 'slug' => 'kegiatan',
        ]);
        $artikel = Artikel::factory()->terbit()->create([
            'kategori_artikel_id' => $kategori->id,
            'judul' => 'Gotong Royong Membersihkan Jalan Desa',
            'slug' => 'gotong-royong-jalan-desa',
            'ringkasan' => 'Warga bergotong royong membersihkan jalan desa.',
            'foto_sampul_path' => 'konten/artikel/sampul.jpg',
            'diterbitkan_pada' => now('UTC')->subDays(2),
        ]);

        $isi = $this->get('/artikel/gotong-royong-jalan-desa')
            ->assertOk()->getContent();

        $this->assertStringContainsString(
            '<a href="'.route('publik.artikel', ['kategori' => 'kegiatan']).'">Kegiatan</a>',
            $isi);
        $this->assertStringContainsString(
            '<span aria-current="page">Gotong Royong Membersihkan Jalan Desa</span>',
            $isi);

        $blok = $this->jsonLd($isi);
        $remah = $this->cariTipe($blok, 'BreadcrumbList');
        $this->assertSame(
            ['Beranda', 'Artikel', 'Kegiatan',
                'Gotong Royong Membersihkan Jalan Desa'],
            array_column($remah['itemListElement'], 'name'),
        );
        $this->assertSame(
            route('publik.artikel.detail', 'gotong-royong-jalan-desa'),
            $remah['itemListElement'][3]['item'],
        );

        $terstruktur = $this->cariTipe($blok, 'Article');
        $this->assertNotNull($terstruktur);
        $this->assertSame(
            'Gotong Royong Membersihkan Jalan Desa', $terstruktur['headline']);
        $this->assertSame(
            'Warga bergotong royong membersihkan jalan desa.',
            $terstruktur['description']);
        $this->assertSame('Kegiatan', $terstruktur['articleSection']);
        $this->assertSame(
            $artikel->diterbitkan_pada->copy()->setTimezone('Asia/Jakarta')
                ->toIso8601String(),
            $terstruktur['datePublished'],
        );
        $this->assertSame('Organization', $terstruktur['author']['@type']);
        $this->assertSame(
            'Pemerintah Desa Sukamaju', $terstruktur['author']['name']);
        $this->assertSame(
            'Pemerintah Desa Sukamaju', $terstruktur['publisher']['name']);
        $this->assertSame(
            route('publik.artikel.detail', 'gotong-royong-jalan-desa'),
            $terstruktur['mainEntityOfPage']['@id'],
        );
        $this->assertCount(1, $terstruktur['image']);
        $this->assertStringStartsWith('http', $terstruktur['image'][0]);
        $this->assertStringEndsWith(
            '/storage/konten/artikel/sampul.jpg', $terstruktur['image'][0]);
    }

    public function test_detail_tanpa_kategori_dan_foto_tetap_valid(): void
    {
        $this->desa();
        Artikel::factory()->terbit()->create([
            'judul' => 'Pengumuman Layanan',
            'slug' => 'pengumuman-layanan',
            'foto_sampul_path' => null,
        ]);

        $isi = $this->get('/artikel/pengumuman-layanan')
            ->assertOk()->getContent();

        $blok = $this->jsonLd($isi);
        $remah = $this->cariTipe($blok, 'BreadcrumbList');
        $this->assertSame(
            ['Beranda', 'Artikel', 'Pengumuman Layanan'],
            array_column($remah['itemListElement'], 'name'),
        );

        $terstruktur = $this->cariTipe($blok, 'Article');
        $this->assertArrayNotHasKey('image', $terstruktur);
        $this->assertArrayNotHasKey('articleSection', $terstruktur);
    }

    public function test_judul_artikel_jahat_tidak_membobol_script_json_ld(): void
    {
        $this->desa();
        $judul = 'Judul </script><script>alert(1)</script> "Kutip"';
        Artikel::factory()->terbit()->create([
            'judul' => $judul,
            'slug' => 'judul-jahat',
        ]);

        $isi = $this->get('/artikel/judul-jahat')->assertOk()->getContent();

        $this->assertStringNotContainsString(
            '</script><script>alert(1)</script>', $isi);
        $terstruktur = $this->cariTipe($this->jsonLd($isi), 'Article');
        $this->assertSame($judul, $terstruktur['headline']);
    }
}
