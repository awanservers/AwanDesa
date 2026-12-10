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

        foreach ([16, 32, 180] as $ukuran) {
            $respons = $this->get("/ikon/favicon-{$ukuran}.png")
                ->assertOk()
                ->assertHeader('Content-Type', 'image/png');
            $gambar = imagecreatefromstring($respons->getContent());
            $this->assertSame($ukuran, imagesx($gambar));
            $this->assertSame($ukuran, imagesy($gambar));
        }
        $this->get('/ikon/apple-touch-icon.png')->assertOk();
        $this->get('/ikon/favicon-999.png')->assertNotFound();

        // Berkas statis bawaan untuk peramban yang menebak alamat.
        foreach (['favicon.ico', 'favicon-16x16.png', 'favicon-32x32.png',
            'apple-touch-icon.png'] as $berkas) {
            $this->assertFileExists(public_path($berkas));
            $this->assertGreaterThan(0, filesize(public_path($berkas)));
        }

        $this->get('/')->assertOk()
            ->assertSee('/ikon/favicon-32.png', false)
            ->assertSee('/ikon/apple-touch-icon.png', false);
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
}
