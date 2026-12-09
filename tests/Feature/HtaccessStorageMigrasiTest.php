<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Gelombang final fase 3: storage/.htaccess paket lama hanya
 * meloloskan logo, jadi foto konten publik dijawab 403 pada mode
 * document-root-akar sebelum rewrite ke public/ jalan. Paket
 * update tidak membawa storage/.htaccess, jadi migrasi
 * best-effort menulis ulang isi kanonisnya saat update
 * menjalankan migrate — hanya bila isi sekarang persis kanonis
 * lama yang dikenal; kustomisasi admin tidak ditimpa dan
 * kegagalan tulis tidak menggagalkan migrasi/update.
 */
class HtaccessStorageMigrasiTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRASI = '2026_12_10_030000_perluas_htaccess_storage_foto_konten';

    /** Isi kanonis lama (pengecualian logo saja). */
    private const LAMA = <<<'HTACCESS'
        SetHandler none
        <IfModule mod_authz_core.c>
            <If "%{REQUEST_URI} =~ m#(?i)(^|/)storage/logo/[A-Za-z0-9]+\.(png|jpg|webp)$#">
                Require all granted
            </If>
            <Else>
                Require all denied
            </Else>
        </IfModule>
        <IfModule !mod_authz_core.c>
            Order deny,allow
            Deny from all
        </IfModule>
        HTACCESS."\n";

    /** Isi kanonis baru (logo + foto konten); sama dengan zip rilis. */
    private const BARU = <<<'HTACCESS'
        SetHandler none
        <IfModule mod_authz_core.c>
            <If "%{REQUEST_URI} =~ m#(?i)(^|/)storage/(logo/[A-Za-z0-9]+|konten/(artikel|galeri|beranda)/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})\.(jpg|png|webp)$#">
                Require all granted
            </If>
            <Else>
                Require all denied
            </Else>
        </IfModule>
        <IfModule !mod_authz_core.c>
            Order deny,allow
            Deny from all
        </IfModule>
        HTACCESS."\n";

    private string $path;

    private ?string $isiAwal = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = base_path('storage/.htaccess');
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

    public function test_migrasi_update_menulis_ulang_kanonis_lama_ke_baru(): void
    {
        // Instalasi lama dari zip rilis sebelumnya.
        file_put_contents($this->path, self::LAMA);
        DB::table('migrations')->where('migration', self::MIGRASI)->delete();

        // Jalur yang sama dengan update: UpdateService menjalankan
        // Artisan migrate sesudah berkas paket terpasang.
        $kode = Artisan::call('migrate', ['--force' => true]);

        $this->assertSame(0, $kode);
        $this->assertSame(self::BARU, file_get_contents($this->path));
        $this->assertDatabaseHas('migrations', ['migration' => self::MIGRASI]);
    }

    public function test_migrasi_mengenali_kanonis_lama_berakhir_baris_crlf(): void
    {
        file_put_contents(
            $this->path,
            str_replace("\n", "\r\n", self::LAMA),
        );

        $this->jalankanUp();

        $this->assertSame(self::BARU, file_get_contents($this->path));
    }

    public function test_migrasi_tidak_menimpa_kustomisasi_admin(): void
    {
        // Kanonis lama plus tambahan admin, dan isi yang sama
        // sekali lain: keduanya bukan kanonis lama yang dikenal.
        foreach ([
            self::LAMA."# tambahan admin hosting\n",
            "# aturan sendiri\nRequire all denied\n",
        ] as $kustom) {
            file_put_contents($this->path, $kustom);

            $this->jalankanUp();

            $this->assertSame($kustom, file_get_contents($this->path));
        }
    }

    public function test_migrasi_tidak_membuat_berkas_bila_belum_ada(): void
    {
        // Instalasi segar menerima berkas ini dari zip rilis;
        // lingkungan pengembangan memang tidak memilikinya.
        if (is_file($this->path)) {
            unlink($this->path);
        }

        $this->jalankanUp();

        $this->assertFileDoesNotExist($this->path);
    }

    public function test_migrasi_idempoten_tidak_menulis_ulang_bila_sudah_baru(): void
    {
        file_put_contents($this->path, self::BARU);
        $mtimeLama = time() - 3600;
        touch($this->path, $mtimeLama);
        clearstatcache(true, $this->path);

        $this->jalankanUp();
        $this->jalankanUp();

        clearstatcache(true, $this->path);
        $this->assertSame(self::BARU, file_get_contents($this->path));
        $this->assertSame($mtimeLama, filemtime($this->path));
    }

    public function test_tujuan_tidak_dapat_ditulis_tidak_menggagalkan_migrasi(): void
    {
        // Tujuan berupa folder: bukan berkas kanonis lama, jadi
        // migrasi melewatinya tanpa galat (chmod baca-saja tidak
        // menghalangi root di VM tes, jadi kegagalan tulis murni
        // tidak dapat dipaksakan di sini; jalur tulisnya sendiri
        // best-effort dengan @ dan try/catch).
        if (is_file($this->path)) {
            unlink($this->path);
        }
        mkdir($this->path);
        DB::table('migrations')->where('migration', self::MIGRASI)->delete();

        $kode = Artisan::call('migrate', ['--force' => true]);

        $this->assertSame(0, $kode);
        $this->assertDatabaseHas('migrations', ['migration' => self::MIGRASI]);
        $this->assertDirectoryExists($this->path);
    }

    public function test_isi_baru_sama_dengan_yang_ditulis_skrip_rilis(): void
    {
        // Penjaga anti-drift: pola yang ditulis migrasi ke
        // instalasi lama harus pola yang sama dengan yang ditulis
        // scripts/build-release.sh ke zip instalasi segar.
        $skrip = (string) file_get_contents(
            base_path('scripts/build-release.sh'),
        );
        $this->assertSame(
            1,
            preg_match(
                '/cat > "\$PAKET\/storage\/\.htaccess" <<\'HTACCESS\'\n(.*?)\nHTACCESS\n/s',
                $skrip,
                $cocok,
            ),
        );
        $this->assertSame(self::BARU, $cocok[1]."\n");
    }

    private function jalankanUp(): void
    {
        $migrasi = require database_path('migrations/'.self::MIGRASI.'.php');
        $migrasi->up();
    }
}
