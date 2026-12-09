<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Review task 7 fase 3: public/robots.txt tidak masuk paket update
 * (path di luar daftar izinkan UpdateService, server lama menolak
 * paket yang memuatnya), jadi instalasi lama robots-nya tetap
 * mengizinkan /admin. Migrasi best-effort menulis isi kanonisnya
 * saat update menjalankan migrate; kegagalan tulis tidak boleh
 * menggagalkan migrasi/update.
 */
class RobotsTxtMigrasiTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRASI = '2026_12_10_020000_tulis_robots_txt_publik';

    private const KANONIS = "User-agent: *\n"
        ."Allow: /\n"
        ."Disallow: /admin\n"
        ."Disallow: /login\n"
        ."Disallow: /pemulihan-admin\n"
        ."Disallow: /install\n"
        ."Disallow: /verifikasi/\n";

    private string $path;

    private ?string $isiAwal = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = base_path('public/robots.txt');
        $this->isiAwal = is_file($this->path)
            ? (string) file_get_contents($this->path)
            : null;
    }

    protected function tearDown(): void
    {
        // Tes menyentuh berkas repo sungguhan: pulihkan apa adanya.
        if (is_dir($this->path)) {
            rmdir($this->path);
        }
        if ($this->isiAwal !== null) {
            file_put_contents($this->path, $this->isiAwal);
        } elseif (is_file($this->path)) {
            unlink($this->path);
        }

        parent::tearDown();
    }

    public function test_migrasi_update_menulis_robots_kanonis_menggantikan_yang_lama(): void
    {
        // Robots instalasi lama: mengizinkan semua, termasuk /admin.
        file_put_contents($this->path, "User-agent: *\nDisallow:\n");
        DB::table('migrations')->where('migration', self::MIGRASI)->delete();

        // Jalur yang sama dengan update: UpdateService menjalankan
        // Artisan migrate sesudah berkas paket terpasang.
        $kode = Artisan::call('migrate', ['--force' => true]);

        $this->assertSame(0, $kode);
        $this->assertSame(self::KANONIS, file_get_contents($this->path));
        $this->assertDatabaseHas('migrations', ['migration' => self::MIGRASI]);
    }

    public function test_migrasi_robots_membuat_berkas_bila_belum_ada(): void
    {
        unlink($this->path);

        $this->jalankanUp();

        $this->assertSame(self::KANONIS, file_get_contents($this->path));
    }

    public function test_migrasi_robots_idempoten_tidak_menulis_ulang_bila_sama(): void
    {
        file_put_contents($this->path, self::KANONIS);
        $mtimeLama = time() - 3600;
        touch($this->path, $mtimeLama);
        clearstatcache(true, $this->path);

        $this->jalankanUp();
        $this->jalankanUp();

        clearstatcache(true, $this->path);
        $this->assertSame(self::KANONIS, file_get_contents($this->path));
        $this->assertSame($mtimeLama, filemtime($this->path));
    }

    public function test_kegagalan_tulis_robots_tidak_menggagalkan_migrasi(): void
    {
        // Tujuan berupa folder: tulis pasti gagal, juga sebagai root
        // (chmod baca-saja tidak menghalangi root di VM tes).
        unlink($this->path);
        mkdir($this->path);
        DB::table('migrations')->where('migration', self::MIGRASI)->delete();

        $kode = Artisan::call('migrate', ['--force' => true]);

        $this->assertSame(0, $kode);
        $this->assertDatabaseHas('migrations', ['migration' => self::MIGRASI]);
        $this->assertDirectoryExists($this->path);
    }

    private function jalankanUp(): void
    {
        $migrasi = require database_path('migrations/'.self::MIGRASI.'.php');
        $migrasi->up();
    }
}
