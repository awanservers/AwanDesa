<?php

namespace Tests\Feature;

use App\Models\PengaturanDesa;
use App\Models\User;
use App\Services\UpdateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use ZipArchive;

/**
 * Paket rilis cPanel: satu zip berisi aplikasi jadi (vendor produksi
 * dan aset ter-build) yang dapat diekstrak di public_html tanpa
 * Node/Composer di server, tanpa berkas pengembangan atau data.
 */
class ReleasePackageTest extends TestCase
{
    use RefreshDatabase;

    private static string $dirKeluar;

    private static string $zip;

    private static string $kunciPublik;

    private static string $kunciRahasia;

    /** @var list<string> */
    private static array $isi;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        self::$dirKeluar = sys_get_temp_dir().'/awandesa-rilis-'.bin2hex(random_bytes(6));
        mkdir(self::$dirKeluar, 0777, true);
        // Pasangan kunci sungguhan agar tanda tangan dengan kunci
        // rahasianya dapat diuji terhadap kunci publik tertanam.
        $pasangan = sodium_crypto_sign_keypair();
        self::$kunciRahasia = sodium_crypto_sign_secretkey($pasangan);
        self::$kunciPublik = base64_encode(sodium_crypto_sign_publickey($pasangan));

        self::$zip = self::bangun(self::$dirKeluar.'/a');
        $zip = new ZipArchive;
        self::assertTrue($zip->open(self::$zip) === true, 'Zip rilis tidak dapat dibuka.');
        self::$isi = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            self::$isi[] = (string) $zip->getNameIndex($i);
        }
        $zip->close();
    }

    public static function tearDownAfterClass(): void
    {
        self::hapusDir(self::$dirKeluar);
        parent::tearDownAfterClass();
    }

    private static function bangun(string $dirKeluar): string
    {
        mkdir($dirKeluar, 0777, true);
        $perintah = 'AWANDESA_RELEASE_OUTPUT_DIR='.escapeshellarg($dirKeluar)
            .' AWANDESA_UPDATE_PUBLIC_KEY='.escapeshellarg(self::$kunciPublik)
            .' SOURCE_DATE_EPOCH=1767225600'
            .' bash '.escapeshellarg(dirname(__DIR__, 2).'/scripts/build-release.sh').' 9.9.9 2>&1';
        exec($perintah, $keluaran, $kode);
        self::assertSame(0, $kode, "Skrip rilis gagal:\n".implode("\n", $keluaran));

        $zip = $dirKeluar.'/AwanDesa-v9.9.9.zip';
        self::assertFileExists($zip);

        return $zip;
    }

    private static function hapusDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir.'/'.$item;
            is_link($path) || is_file($path) ? @unlink($path) : self::hapusDir($path);
        }
        @rmdir($dir);
    }

    private function isiBerkasZip(string $nama): string
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open(self::$zip) === true);
        $isi = $zip->getFromName($nama);
        $zip->close();
        $this->assertIsString($isi, "Berkas {$nama} tidak ada di zip rilis.");

        return $isi;
    }

    public function test_paket_rilis_tidak_memuat_berkas_pengembangan(): void
    {
        $this->assertNotContains('.env', self::$isi);
        $terlarang = [
            'node_modules/', 'tests/', '.git/', '.github/',
            '.superpowers/', 'docs/superpowers/', 'database/database.sqlite',
            'database/factories/', 'vendor/phpunit/', 'vendor/bin/phpunit',
            'phpunit.xml', 'package.json', 'package-lock.json',
            'composer.lock', 'resources/js/', 'resources/css/',
            'storage/logs/laravel.log', 'bootstrap/cache/config.php',
        ];
        foreach ($terlarang as $awalan) {
            foreach (self::$isi as $entri) {
                $this->assertFalse(
                    $entri === $awalan || str_starts_with($entri, $awalan),
                    "Paket rilis memuat berkas terlarang: {$entri}"
                );
            }
        }
        // Data warga dan berkas unggahan tidak boleh ikut; folder
        // kosong dan .htaccess pelindungnya memang harus ada.
        foreach (self::$isi as $entri) {
            if (str_ends_with($entri, '/') || $entri === 'storage/app/public/.htaccess') {
                continue;
            }
            $this->assertStringStartsNotWith('storage/app/private/', $entri);
            $this->assertStringStartsNotWith('storage/app/public/', $entri);
        }

        foreach (self::$isi as $entri) {
            $nama = basename($entri);
            if ($nama !== '.env.example') {
                $this->assertStringStartsNotWith('.env', $nama, "Paket memuat {$entri}");
            }
            $this->assertDoesNotMatchRegularExpression(
                '/\.(key|pem)$/i', $entri, "Paket memuat kunci privat: {$entri}"
            );
        }
        $this->assertContains('.env.example', self::$isi);
        $this->assertContains('resources/views/app.blade.php', self::$isi);

        foreach ([
            'public/build/manifest.json', 'public/index.php', 'public/.htaccess',
            '.htaccess', 'vendor/autoload.php', 'artisan', 'VERSION',
            'CHECKSUMS.sha256', 'docs/panduan-instalasi.md',
            'docs/panduan-operator.md', 'storage/.htaccess', 'vendor/.htaccess',
            'lang/id/validation.php', 'lang/.htaccess',
            'public/storage',
        ] as $wajib) {
            $this->assertContains($wajib, self::$isi, "Paket rilis kehilangan {$wajib}");
        }
    }

    public function test_htaccess_akar_mengarahkan_ke_public_dan_menolak_env(): void
    {
        $htaccess = $this->isiBerkasZip('.htaccess');
        $this->assertStringContainsString('public/$1', $htaccess);
        $this->assertStringContainsString('.env', $htaccess);
        $this->assertStringContainsString('-Indexes', $htaccess);

        foreach (['storage/.htaccess', 'vendor/.htaccess'] as $nama) {
            $isi = $this->isiBerkasZip($nama);
            $this->assertMatchesRegularExpression('/denied|Deny from all/i', $isi);
        }

        // Unggahan publik tidak pernah dijalankan: handler mati,
        // pola skrip tidak peka huruf, ekstensi ganda dan .htaccess
        // ikut ditolak.
        $publik = $this->isiBerkasZip('storage/app/public/.htaccess');
        $this->assertStringContainsString('SetHandler none', $publik);
        $this->assertStringContainsString('RemoveHandler .php', $publik);
        $this->assertStringContainsString('(?i)', $publik);
        $this->assertStringContainsString('php[0-9]*', $publik);
        $this->assertStringContainsString('(\.|$)', $publik);
        $this->assertStringContainsString('htaccess', $publik);
        $this->assertMatchesRegularExpression('/denied|Deny from all/i', $publik);

        // Mode document root akar: URL gambar publik (logo dan foto
        // konten) lolos pemeriksaan storage agar rewrite ke public
        // dapat melayaninya, sisanya tetap ditolak. Pola diuji
        // sebagai regex sungguhan terhadap contoh URI, bukan hanya
        // dicocokkan teksnya.
        $storage = $this->isiBerkasZip('storage/.htaccess');
        $this->assertStringContainsString('SetHandler none', $storage);
        $this->assertStringContainsString('Require all granted', $storage);
        $this->assertStringContainsString('Require all denied', $storage);
        $this->assertSame(
            1,
            preg_match('/m#(.+?)#"/', $storage, $cocok),
            'Pola pengecualian storage/.htaccess tidak ditemukan.',
        );
        $pola = '#'.$cocok[1].'#';
        $uuid = '123e4567-e89b-12d3-a456-426614174000';
        foreach ([
            // Logo lama tetap lolos.
            '/storage/logo/AbC123.png',
            // Foto konten ketiga folder, ketiga ekstensi.
            "/storage/konten/artikel/{$uuid}.jpg",
            "/storage/konten/galeri/{$uuid}.png",
            "/storage/konten/beranda/{$uuid}.webp",
            // Instalasi subfolder dan huruf besar tetap lolos.
            "/desa/storage/konten/artikel/{$uuid}.JPG",
        ] as $uri) {
            $this->assertMatchesRegularExpression($pola, $uri, $uri);
        }
        foreach ([
            // Bukan UUID, folder konten lain, ekstensi skrip/ganda.
            '/storage/konten/artikel/bukan-uuid.jpg',
            "/storage/konten/lain/{$uuid}.jpg",
            "/storage/konten/artikel/{$uuid}.php",
            "/storage/konten/artikel/{$uuid}.jpg.php",
            "/storage/konten/artikel/{$uuid}.jpeg",
            // Segmen tambahan sesudah berkas.
            "/storage/konten/artikel/{$uuid}.jpg/ekstra",
            // Data privat dan log tidak pernah lolos.
            '/storage/app/private/penduduk/foto/rahasia.jpg',
            '/storage/logs/laravel.log',
            '/storage/.env',
        ] as $uri) {
            $this->assertDoesNotMatchRegularExpression($pola, $uri, $uri);
        }
    }

    public function test_workflow_rilis_pisah_izin_dan_versi_lewat_env(): void
    {
        $workflow = (string) file_get_contents(
            dirname(__DIR__, 2).'/.github/workflows/release.yml'
        );
        $this->assertStringContainsString('persist-credentials: false', $workflow);
        $this->assertStringContainsString('INPUT_VERSI: ${{ inputs.versi }}', $workflow);
        $this->assertStringContainsString("'^[0-9]+\\.[0-9]+\\.[0-9]+$'", $workflow);
        // Masukan pengguna tidak disisipkan ke skrip shell.
        $this->assertDoesNotMatchRegularExpression('/run:[^\n]*\$\{\{/', $workflow);
        // Izin tulis hanya satu, di job terbit sesudah job bangun.
        $this->assertSame(1, substr_count($workflow, 'contents: write'));
        $posisiTerbit = strpos($workflow, "\n  terbit:");
        $this->assertNotFalse($posisiTerbit);
        $this->assertGreaterThan($posisiTerbit, strpos($workflow, 'contents: write'));
        $this->assertStringContainsString('needs: bangun', $workflow);
        $this->assertStringContainsString('contents: read', $workflow);
        // Paket update ditandatangani otomatis dari secret, sekali
        // sebut, hanya di langkah tanda tangan job bangun: berkas
        // sementara di luar repo, izin 0600, dihapus via trap,
        // secret kosong menggagalkan rilis.
        $this->assertSame(
            1, substr_count($workflow, 'secrets.AWANDESA_UPDATE_PRIVATE_KEY')
        );
        $this->assertLessThan(
            $posisiTerbit,
            strpos($workflow, 'secrets.AWANDESA_UPDATE_PRIVATE_KEY')
        );
        $this->assertStringContainsString('mktemp "$RUNNER_TEMP/', $workflow);
        $this->assertStringContainsString('chmod 600 "$KUNCI"', $workflow);
        $this->assertStringContainsString("trap 'rm -f \"\$KUNCI\"' EXIT", $workflow);
        $this->assertStringContainsString(
            'if [ -z "$AWANDESA_UPDATE_PRIVATE_KEY" ]', $workflow
        );
        $this->assertStringContainsString(
            'php scripts/buat-paket-update.php "$VERSI" "$KUNCI" --dengan-vendor',
            $workflow
        );
        // Aset paket update ikut artefak dan GitHub Release.
        $this->assertSame(
            5, substr_count($workflow, 'AwanDesa-update-v')
        );
        $this->assertStringContainsString(
            'dist/AwanDesa-update-v${{ steps.versi.outputs.versi }}.zip',
            $workflow
        );
        $this->assertStringContainsString(
            '"dist/AwanDesa-update-v${VERSI}.zip"', $workflow
        );
    }

    public function test_panduan_placeholder_token_dan_periksa_setelah_pasang(): void
    {
        $panduan = $this->isiBerkasZip('docs/panduan-instalasi.md');
        $this->assertStringContainsString(
            '<token-acak-anda-minimal-32-karakter>', $panduan
        );
        $posisiPasang = strpos($panduan, '## Langkah 7');
        $this->assertNotFalse($posisiPasang);
        $sesudah = substr($panduan, $posisiPasang);
        foreach (['/.env', '/vendor/autoload.php', '/storage/logs/laravel.log', '/storage/app/private/'] as $url) {
            $this->assertStringContainsString($url, $sesudah);
        }
        $this->assertStringContainsString('403 atau 404', $sesudah);
    }

    public function test_versi_dan_kunci_publik_ditanam_di_paket(): void
    {
        $this->assertSame("9.9.9\n", $this->isiBerkasZip('VERSION'));

        $config = $this->isiBerkasZip('config/awandesa.php');
        $this->assertStringContainsString("'9.9.9'", $config);
        $this->assertStringContainsString(self::$kunciPublik, $config);
    }

    public function test_checksum_paket_cocok(): void
    {
        $berkasChecksum = self::$zip.'.sha256';
        $this->assertFileExists($berkasChecksum);
        $tercatat = trim((string) file_get_contents($berkasChecksum));
        $this->assertStringStartsWith(hash_file('sha256', self::$zip), $tercatat);

        $daftar = $this->isiBerkasZip('CHECKSUMS.sha256');
        $hashIndex = hash('sha256', $this->isiBerkasZip('public/index.php'));
        $this->assertStringContainsString("{$hashIndex}  public/index.php", $daftar);
    }

    public function test_build_reproduksibel(): void
    {
        $zipKedua = self::bangun(self::$dirKeluar.'/b');
        if (hash_file('sha256', self::$zip) !== hash_file('sha256', $zipKedua)) {
            // Sebut entri yang berbeda agar sumber nondeterminisme
            // langsung terlihat, bukan sekadar hash tidak sama.
            $crc = function (string $path): array {
                $zip = new ZipArchive;
                $zip->open($path);
                $hasil = [];
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $stat = $zip->statIndex($i);
                    $zip->getExternalAttributesIndex($i, $opsys, $atribut);
                    $hasil[$stat['name']] = $stat['crc'].'/'.$stat['mtime'].'/'.($atribut ?? 0);
                }
                $zip->close();

                return $hasil;
            };
            $a = $crc(self::$zip);
            $b = $crc($zipKedua);
            $beda = [];
            foreach (array_keys($a + $b) as $nama) {
                if (($a[$nama] ?? null) !== ($b[$nama] ?? null)) {
                    $beda[] = $nama;
                }
            }
            $this->fail('Zip antar-build berbeda pada: '.implode(', ', array_slice($beda, 0, 20)));
        }
        $this->addToAssertionCount(1);
    }

    public function test_rilis_resmi_wajib_kunci_publik(): void
    {
        $perintah = 'AWANDESA_RELEASE_OUTPUT_DIR='.escapeshellarg(self::$dirKeluar.'/c')
            .' AWANDESA_RELEASE_WAJIB_KUNCI=1 AWANDESA_UPDATE_PUBLIC_KEY='
            .' bash '.escapeshellarg(dirname(__DIR__, 2).'/scripts/build-release.sh').' 9.9.9 2>&1';
        exec($perintah, $keluaran, $kode);
        $this->assertNotSame(0, $kode, 'Rilis resmi tanpa kunci publik harus ditolak.');
        $this->assertStringContainsStringIgnoringCase(
            'kunci publik',
            implode("\n", $keluaran)
        );
    }

    public function test_pindai_staging_menggagalkan_rahasia_dan_tautan(): void
    {
        $repo = dirname(__DIR__, 2);
        $tanaman = [
            $repo.'/app/.env.local',
            $repo.'/config/uji-rahasia.PEM',
            $repo.'/routes/uji-tautan',
        ];
        try {
            file_put_contents($tanaman[0], "RAHASIA=uji\n");
            file_put_contents($tanaman[1], "bukan kunci sungguhan\n");
            symlink('../.env.example', $tanaman[2]);

            $perintah = 'AWANDESA_RELEASE_OUTPUT_DIR='.escapeshellarg(self::$dirKeluar.'/d')
                .' AWANDESA_UPDATE_PUBLIC_KEY='.escapeshellarg(self::$kunciPublik)
                .' bash '.escapeshellarg($repo.'/scripts/build-release.sh').' 9.9.9 2>&1';
            exec($perintah, $keluaran, $kode);
            $teks = implode("\n", $keluaran);
            $this->assertNotSame(0, $kode, 'Build dengan rahasia di staging harus gagal.');
            $this->assertStringContainsString('app/.env.local', $teks);
            $this->assertStringContainsString('config/uji-rahasia.PEM', $teks);
            $this->assertStringContainsString('routes/uji-tautan', $teks);
        } finally {
            foreach ($tanaman as $path) {
                if (is_link($path) || is_file($path)) {
                    unlink($path);
                }
            }
        }
    }

    public function test_skrip_kunci_privat_aman(): void
    {
        $repo = dirname(__DIR__, 2);
        $skrip = escapeshellarg($repo.'/scripts/buat-kunci-rilis.php');
        $php = escapeshellarg(PHP_BINARY);
        $dir = self::$dirKeluar.'/kunci';
        mkdir($dir, 0777, true);

        // Di luar repo: berhasil, izin 0600, publik cocok dengan privat.
        exec("{$php} {$skrip} ".escapeshellarg($dir.'/privat.txt').' 2>&1', $keluaran, $kode);
        $this->assertSame(0, $kode, implode("\n", $keluaran));
        $this->assertSame(0600, fileperms($dir.'/privat.txt') & 0777);
        $privat = base64_decode(trim((string) file_get_contents($dir.'/privat.txt')), true);
        $this->assertIsString($privat);
        $publik = base64_encode(sodium_crypto_sign_publickey_from_secretkey($privat));
        $this->assertStringContainsString($publik, implode("\n", $keluaran));

        // Tidak ditimpa.
        exec("{$php} {$skrip} ".escapeshellarg($dir.'/privat.txt').' 2>&1', $keluaran2, $kode2);
        $this->assertNotSame(0, $kode2);

        // Tautan simbolik sebagai berkas akhir ditolak, tujuan utuh.
        symlink($dir.'/privat.txt', $dir.'/tautan.txt');
        exec("{$php} {$skrip} ".escapeshellarg($dir.'/tautan.txt').' 2>&1', $keluaran3, $kode3);
        $this->assertNotSame(0, $kode3);
        $this->assertSame(
            base64_encode($privat)."\n",
            (string) file_get_contents($dir.'/privat.txt')
        );

        // Folder tujuan berupa tautan ke dalam repo ditolak.
        symlink($repo, $dir.'/ke-repo');
        exec("{$php} {$skrip} ".escapeshellarg($dir.'/ke-repo/kunci-uji.txt').' 2>&1', $keluaran4, $kode4);
        $this->assertNotSame(0, $kode4);
        $this->assertFileDoesNotExist($repo.'/kunci-uji.txt');
    }

    public function test_tanda_tangan_pasangan_kunci_tertanam_diterima_update(): void
    {
        PengaturanDesa::factory()->terpasang()->create();
        $config = $this->isiBerkasZip('config/awandesa.php');
        $this->assertSame(
            1,
            preg_match("/'update_public_key' => env\('AWANDESA_UPDATE_PUBLIC_KEY', '([^']+)'\)/", $config, $cocok)
        );
        $this->assertSame(self::$kunciPublik, $cocok[1]);
        config(['awandesa.update_public_key' => $cocok[1]]);

        $isi = "<?php // berkas update uji\n";
        $berkas = ['app/ContohUpdate.php' => hash('sha256', $isi)];
        $buatPaket = function (string $kunciRahasia) use ($isi, $berkas): string {
            $path = self::$dirKeluar.'/update-'.bin2hex(random_bytes(4)).'.zip';
            $zip = new ZipArchive;
            $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $zip->addFromString('app/ContohUpdate.php', $isi);
            $zip->addFromString('manifest.json', (string) json_encode([
                'jenis' => 'update',
                'versi' => '1.1.0',
                'berkas' => $berkas,
                'tanda_tangan' => base64_encode(sodium_crypto_sign_detached(
                    UpdateService::muatanTandaTangan('1.1.0', $berkas),
                    $kunciRahasia
                )),
            ]));
            $zip->close();

            return $path;
        };

        $hasil = app(UpdateService::class)->validasiPaket($buatPaket(self::$kunciRahasia));
        $this->assertSame('1.1.0', $hasil['versi']);

        // Kunci lain tidak diterima kunci publik tertanam.
        $asing = sodium_crypto_sign_keypair();
        try {
            app(UpdateService::class)->validasiPaket(
                $buatPaket(sodium_crypto_sign_secretkey($asing))
            );
            $this->fail('Tanda tangan kunci asing harus ditolak.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString(
                'Tanda tangan', implode(' ', $e->validator->errors()->all())
            );
        }
    }

    public function test_nomor_versi_tampil_di_panel(): void
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->admin()->create())->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('versi_app', (string) config('awandesa.versi')));
    }

    public function test_builder_paket_update_bertanda_tangan_diterima_update(): void
    {
        PengaturanDesa::factory()->terpasang()->create();
        $dir = sys_get_temp_dir().'/awandesa-builder-'.bin2hex(random_bytes(6));
        mkdir($dir, 0777, true);
        try {
            $pasangan = sodium_crypto_sign_keypair();
            $privat = sodium_crypto_sign_secretkey($pasangan);
            $publik = base64_encode(sodium_crypto_sign_publickey($pasangan));
            $pathKunci = $dir.'/kunci-privat.txt';
            file_put_contents($pathKunci, base64_encode($privat)."\n");
            chmod($pathKunci, 0600);
            $zip = $dir.'/update.zip';
            $perintah = 'php '.escapeshellarg(dirname(__DIR__, 2).'/scripts/buat-paket-update.php')
                .' 9.9.9 '.escapeshellarg($pathKunci)
                .' --keluar='.escapeshellarg($zip).' 2>&1';
            exec($perintah, $keluaran, $kode);
            $this->assertSame(0, $kode, implode("\n", $keluaran));
            $this->assertFileExists($zip);
            $this->assertFileExists($zip.'.sha256');

            $arsip = new ZipArchive;
            $this->assertTrue($arsip->open($zip) === true);
            $config = (string) $arsip->getFromName('config/awandesa.php');
            $manifest = json_decode((string) $arsip->getFromName('manifest.json'), true);
            $arsip->close();
            // Versi dan kunci publik tertanam di config paket.
            $this->assertStringContainsString("'9.9.9'", $config);
            $this->assertStringContainsString($publik, $config);
            $this->assertSame('update', $manifest['jenis']);
            $this->assertArrayNotHasKey('.env', $manifest['berkas']);
            $this->assertArrayHasKey('lang/id/validation.php', $manifest['berkas']);

            config(['awandesa.update_public_key' => $publik]);
            $hasil = app(UpdateService::class)->validasiPaket($zip);
            $this->assertSame('9.9.9', $hasil['versi']);

            // Kunci privat di dalam repo ditolak.
            $perintahJahat = 'php '.escapeshellarg(dirname(__DIR__, 2).'/scripts/buat-paket-update.php')
                .' 9.9.10 '.escapeshellarg(dirname(__DIR__, 2).'/composer.json')
                .' --keluar='.escapeshellarg($dir.'/jahat.zip').' 2>&1';
            exec($perintahJahat, $keluaranJahat, $kodeJahat);
            $this->assertNotSame(0, $kodeJahat);
            $this->assertFileDoesNotExist($dir.'/jahat.zip');
        } finally {
            self::hapusDir($dir);
        }
    }
}
