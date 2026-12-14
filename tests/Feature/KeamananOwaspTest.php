<?php

namespace Tests\Feature;

use App\Services\PaketZip;
use App\Support\PathFoto;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use ZipArchive;

/**
 * Regresi audit OWASP Top 10 2026-12-14: paket restore plaintext
 * ditolak, zip bomb header-bohong tertahan batas byte aktual,
 * path foto non-gambar ditolak, kata sandi tidak di-flash ke sesi.
 */
class KeamananOwaspTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/awandesa-owasp-'.uniqid();
        mkdir($this->dir, 0775, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $berkas) {
            unlink($berkas);
        }
        rmdir($this->dir);
        parent::tearDown();
    }

    /** Buat paket zip manifest + satu entri, terenkripsi atau tidak. */
    private function buatPaket(string $isiEntri, bool $terenkripsi): string
    {
        $path = $this->dir.'/paket.zip';
        $manifest = json_encode([
            'jenis' => 'backup',
            'berkas' => ['database/users.json' => hash('sha256', $isiEntri)],
        ]);
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('database/users.json', $isiEntri);
        $zip->addFromString('manifest.json', $manifest);
        if ($terenkripsi) {
            $zip->setEncryptionName('database/users.json', ZipArchive::EM_AES_256, 'sandi-rahasia-123');
            $zip->setEncryptionName('manifest.json', ZipArchive::EM_AES_256, 'sandi-rahasia-123');
        }
        $zip->close();

        return $path;
    }

    public function test_paket_restore_plaintext_ditolak(): void
    {
        $path = $this->buatPaket('[]', false);

        $this->expectException(ValidationException::class);
        PaketZip::bukaTervalidasi($path, 'sandi-apa-pun-123', wajibTerenkripsi: true);
    }

    public function test_paket_restore_terenkripsi_diterima(): void
    {
        $path = $this->buatPaket('[]', true);

        ['zip' => $zip] = PaketZip::bukaTervalidasi($path, 'sandi-rahasia-123', wajibTerenkripsi: true);
        $zip->close();
        $this->addToAssertionCount(1);
    }

    public function test_zip_header_ukuran_bohong_tertahan_batas_byte_aktual(): void
    {
        config(['awandesa.backup_maks_total_byte' => 100000]);
        // Isi 200 KB, header nanti mengaku 100 byte.
        $isi = str_repeat('A', 200000);
        $path = $this->buatPaket($isi, false);

        // Patch ukuran tak-terkompresi di header lokal dan central
        // menjadi 100; stream tetap mengeluarkan 200.000 byte.
        $mentah = file_get_contents($path);
        $mentah = substr_replace($mentah, pack('V', 100), 22, 4);
        $posisiCentral = strpos($mentah, "PK\x01\x02");
        $this->assertNotFalse($posisiCentral);
        $mentah = substr_replace($mentah, pack('V', 100), $posisiCentral + 24, 4);
        file_put_contents($path, $mentah);

        $this->expectException(ValidationException::class);
        PaketZip::bukaTervalidasi($path);
    }

    public function test_path_foto_non_gambar_ditolak(): void
    {
        $this->assertFalse(PathFoto::sah('pengaduan/foto/jahat.html', 'pengaduan/foto/'));
        $this->assertFalse(PathFoto::sah('pengaduan/foto/jahat.svg', 'pengaduan/foto/'));
        $this->assertFalse(PathFoto::sah('pengaduan/foto/jahat.php', 'pengaduan/foto/'));
        $this->assertTrue(PathFoto::sah('pengaduan/foto/aman.jpg', 'pengaduan/foto/'));
        $this->assertTrue(PathFoto::sah('pengaduan/foto/aman.webp', 'pengaduan/foto/'));
    }

    public function test_kata_sandi_dan_token_tidak_diflash_ke_sesi(): void
    {
        $bootstrap = file_get_contents(base_path('bootstrap/app.php'));
        foreach (['kata_sandi', 'kata_sandi_confirmation', 'token', 'password_baru', 'password_saat_ini'] as $kunci) {
            $this->assertStringContainsString("'{$kunci}'", $bootstrap, "dontFlash belum memuat {$kunci}");
        }
    }
}
