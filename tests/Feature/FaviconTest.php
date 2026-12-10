<?php

namespace Tests\Feature;

use App\Models\PengaturanDesa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Favicon v0.7.0: ikon AwanDesa bawaan bila logo desa belum
 * ada, dari logo desa bila sudah diunggah; ukuran standar
 * 16/32/180 PNG dan berkas .ico statis tidak kosong.
 */
class FaviconTest extends TestCase
{
    use RefreshDatabase;

    public function test_favicon_bawaan_ukuran_standar_dan_tautan_di_publik_panel(): void
    {
        $this->withoutVite();
        PengaturanDesa::factory()->terpasang()->create(['logo_path' => null]);

        foreach ([16, 32, 48, 180] as $ukuran) {
            $respons = $this->get("/ikon/favicon-{$ukuran}.png")
                ->assertOk()
                ->assertHeader('Content-Type', 'image/png');
            $gambar = imagecreatefromstring($respons->getContent());
            $this->assertSame($ukuran, imagesx($gambar));
            $this->assertSame($ukuran, imagesy($gambar));
        }
        $this->get('/ikon/apple-touch-icon.png')->assertOk();
        $this->get('/ikon/favicon-999.png')->assertNotFound();

        // Sumber bawaan ikut paket update lewat resources/.
        $this->assertFileExists(resource_path('favicon/favicon-512.png'));
        $this->assertStringContainsString(
            "'resources/favicon'",
            (string) file_get_contents(base_path('scripts/buat-paket-update.php')));
        // Paket update membawa favicon statis berwarna agar berkas
        // putih lama di server tertimpa saat update terpasang.
        $pembuat = (string) file_get_contents(
            base_path('scripts/buat-paket-update.php'));
        foreach (['public/favicon.ico', 'public/favicon-512.png',
            'public/apple-touch-icon.png'] as $berkas) {
            $this->assertStringContainsString("'{$berkas}'", $pembuat);
        }
        // Berkas statis bawaan untuk peramban yang menebak alamat.
        foreach (['favicon.ico', 'favicon-16x16.png', 'favicon-32x32.png',
            'apple-touch-icon.png'] as $berkas) {
            $this->assertFileExists(public_path($berkas));
            $this->assertGreaterThan(0, filesize(public_path($berkas)));
        }

        // Tanpa tautan /favicon.ico: berkas statis lama menimpa
        // rute dinamis di Apache dan tampil putih polos di tab.
        $this->get('/')->assertOk()
            ->assertSee('/ikon/favicon-48.png', false)
            ->assertSee('/ikon/favicon-32.png', false)
            ->assertSee('/ikon/apple-touch-icon.png', false)
            ->assertDontSee('href="/favicon.ico', false);
        $this->get('/login')->assertOk()
            ->assertSee('/ikon/favicon-32.png', false)
            ->assertSee('/ikon/apple-touch-icon.png', false);
    }

    public function test_favicon_dari_logo_desa_bila_ada(): void
    {
        Storage::fake('public');
        // Logo merah persegi: favicon harus ikut merah.
        $gambar = imagecreatetruecolor(200, 100);
        imagefill($gambar, 0, 0, imagecolorallocate($gambar, 200, 30, 30));
        ob_start();
        imagepng($gambar);
        Storage::disk('public')->put('logo/desa.png', (string) ob_get_clean());
        PengaturanDesa::factory()->terpasang()->create([
            'logo_path' => 'logo/desa.png',
        ]);

        $respons = $this->get('/ikon/favicon-32.png')->assertOk();
        $ikon = imagecreatefromstring($respons->getContent());
        $rgb = imagecolorat($ikon, 16, 16);
        $this->assertGreaterThan(150, ($rgb >> 16) & 0xFF);
        $this->assertLessThan(80, ($rgb >> 8) & 0xFF);
    }

    public function test_favicon_logo_margin_putih_lebar_tidak_putih_polos(): void
    {
        Storage::fake('public');
        // Logo kecil di tengah latar putih lebar (kasus situs utama:
        // favicon tampak putih polos di tab terang).
        $gambar = imagecreatetruecolor(400, 400);
        imagefill($gambar, 0, 0, imagecolorallocate($gambar, 255, 255, 255));
        imagefilledrectangle($gambar, 170, 170, 230, 230,
            imagecolorallocate($gambar, 20, 120, 60));
        ob_start();
        imagepng($gambar);
        Storage::disk('public')->put('logo/desa.png', (string) ob_get_clean());
        PengaturanDesa::factory()->terpasang()->create([
            'logo_path' => 'logo/desa.png',
        ]);

        $ikon = imagecreatefromstring(
            $this->get('/ikon/favicon-32.png')->assertOk()->getContent());
        // Tengah hijau logo, pojok navy: tidak ada putih polos.
        $tengah = imagecolorsforindex($ikon, imagecolorat($ikon, 16, 16));
        $this->assertGreaterThan(80, $tengah['green']);
        $pojok = imagecolorsforindex($ikon, imagecolorat($ikon, 0, 0));
        $this->assertLessThan(80, $pojok['red']);
        $this->assertLessThan(100, $pojok['blue'] + $pojok['red']);

        // /favicon.ico dinamis juga berwarna, bukan berkas putih lama.
        $ico = $this->get('/favicon.ico')->assertOk()
            ->assertHeader('Content-Type', 'image/x-icon')->getContent();
        $png = substr($ico, 22);
        $ikonIco = imagecreatefromstring($png);
        $this->assertSame(32, imagesx($ikonIco));
        $tengahIco = imagecolorsforindex($ikonIco, imagecolorat($ikonIco, 16, 16));
        $this->assertGreaterThan(80, $tengahIco['green']);
    }
}
