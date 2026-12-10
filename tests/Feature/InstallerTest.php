<?php

namespace Tests\Feature;

use App\Models\PengaturanDesa;
use App\Models\User;
use App\Support\Installer;
use App\Support\KatalogIzin;
use App\Support\ServerCheck;
use Dotenv\Dotenv;
use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InstallerTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    private string $envPath;

    private string $lockPath;

    private string $sqlitePath;

    private string $tokenPath;

    private const TOKEN = 'token-pemasangan-uji-9f27c1a84bd650e3';

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/awandesa-installer-'.bin2hex(random_bytes(6));
        mkdir($this->dir.'/storage/app', 0777, true);
        mkdir($this->dir.'/storage/framework/cache', 0777, true);
        mkdir($this->dir.'/storage/framework/sessions', 0777, true);
        mkdir($this->dir.'/storage/framework/views', 0777, true);
        mkdir($this->dir.'/cache', 0777, true);
        $this->envPath = $this->dir.'/.env';
        $this->lockPath = $this->dir.'/terpasang.lock';
        $this->sqlitePath = $this->dir.'/awandesa.sqlite';
        $this->tokenPath = $this->dir.'/token-pemasangan.txt';
        file_put_contents($this->tokenPath, self::TOKEN."\n");

        config([
            'awandesa.installer.env_path' => $this->envPath,
            'awandesa.installer.lock_path' => $this->lockPath,
            'awandesa.installer.config_cache_path' => $this->dir.'/config.php',
            'awandesa.installer.koneksi' => 'mysql',
            'awandesa.installer.token_path' => $this->tokenPath,
        ]);

        // Sesi yang sudah melewati gerbang token pemasangan.
        $this->withSession([
            'installer_token_hash' => hash('sha256', self::TOKEN),
        ]);

        $this->app->instance(ServerCheck::class, $this->serverCheckLulus());
    }

    protected function tearDown(): void
    {
        // Installer mengalihkan koneksi bawaan ke database tujuan;
        // kembalikan sebelum RefreshDatabase melakukan rollback, dan
        // hapus folder sementara setelah aplikasi tes dibongkar.
        config(['database.default' => 'sqlite']);
        DB::setDefaultConnection('sqlite');
        DB::purge('installer');

        parent::tearDown();

        $this->hapusDir($this->dir);
    }

    private function hapusDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir.'/'.$item;
            is_dir($path) ? $this->hapusDir($path) : @unlink($path);
        }
        @rmdir($dir);
    }

    private function serverCheckLulus(): ServerCheck
    {
        return new ServerCheck(
            versiPhp: '8.3.0',
            ekstensi: array_fill_keys(ServerCheck::EKSTENSI_WAJIB, true),
            ini: [
                'upload_max_filesize' => '32M',
                'post_max_size' => '32M',
                'memory_limit' => '512M',
            ],
            folder: [
                'storage' => $this->dir.'/storage',
                'storage_app' => $this->dir.'/storage/app',
                'framework_cache' => $this->dir.'/storage/framework/cache',
                'framework_sessions' => $this->dir.'/storage/framework/sessions',
                'framework_views' => $this->dir.'/storage/framework/views',
                'bootstrap_cache' => $this->dir.'/cache',
            ],
            envPath: $this->envPath,
        );
    }

    private function pakaiSqlite(): void
    {
        config(['awandesa.installer.koneksi' => 'sqlite']);
    }

    /**
     * @param  array<string, mixed>  $timpah
     * @return array<string, mixed>
     */
    private function payload(array $timpah = []): array
    {
        return array_merge([
            'db_host' => 'localhost',
            'db_port' => 3306,
            'db_nama' => $this->sqlitePath,
            'db_username' => 'desa_user',
            'db_password' => 'rahasia-db-123',
            'app_url' => 'https://desa.example.id',
            'nama_desa' => 'Sukamaju',
            'kecamatan' => 'Cibinong',
            'kabupaten' => 'Bogor',
            'provinsi' => 'Jawa Barat',
            'kode_wilayah' => '32.01.01.2001',
            'alamat' => 'Jl. Raya Desa No. 1',
            'telepon' => '0251-123456',
            'email_desa' => 'desa@example.id',
            'website' => 'https://sukamaju.example.id',
            'nama_kepala_desa' => 'Budi Santoso',
            'admin_nama' => 'Admin Desa',
            'admin_username' => 'admin.desa',
            'admin_password' => 'sandi-admin-kuat',
            'admin_password_confirmation' => 'sandi-admin-kuat',
        ], $timpah);
    }

    public function test_installer_terkunci_setelah_instalasi_selesai(): void
    {
        PengaturanDesa::factory()->terpasang()->create();

        $this->get('/install')->assertForbidden();
        $this->post('/install', $this->payload())->assertForbidden();
        $this->postJson('/install/tes-database', $this->payload())->assertForbidden();
    }

    public function test_berkas_kunci_mengunci_walau_database_kosong(): void
    {
        file_put_contents($this->lockPath, "terpasang\n");

        $this->get('/install')->assertForbidden();
        $this->post('/install', $this->payload())->assertForbidden();
    }

    public function test_installer_terkunci_bila_sudah_ada_akun_admin(): void
    {
        User::factory()->admin()->create();

        $this->get('/install')->assertForbidden();
    }

    public function test_installer_terkunci_bila_sudah_ada_akun_apa_pun(): void
    {
        // Keputusan aman: akun apa pun yang sudah ada berarti database
        // bukan database segar; installer tidak boleh membuat admin baru
        // di samping akun yang tidak dikenal.
        User::factory()->operator()->create();

        $this->get('/install')->assertForbidden();
        $this->post('/install', $this->payload())->assertForbidden();
    }

    public function test_halaman_installer_menampilkan_langkah_dan_pemeriksaan_server(): void
    {
        $respons = $this->get('/install');

        $respons->assertOk()
            ->assertSee('Periksa server')
            ->assertSee('Database')
            ->assertSee('Identitas desa')
            ->assertSee('Akun admin')
            ->assertSee('PHP')
            ->assertSee('pdo_mysql')
            ->assertSee('mbstring')
            ->assertSee('upload_max_filesize')
            ->assertSee('memory_limit')
            ->assertSee('name="_token"', false)
            ->assertDontSee('build/assets');
    }

    public function test_pemeriksaan_server_per_item_dengan_cara_memperbaiki(): void
    {
        $cek = new ServerCheck(
            versiPhp: '8.1.0',
            ekstensi: array_merge(
                array_fill_keys(ServerCheck::EKSTENSI_WAJIB, true),
                ['gd' => false]
            ),
            ini: [
                'upload_max_filesize' => '2M',
                'post_max_size' => '8M',
                'memory_limit' => '128M',
            ],
            folder: [
                'storage' => $this->dir.'/tidak-ada',
                'bootstrap_cache' => $this->dir.'/cache',
            ],
            envPath: $this->envPath,
        );

        $item = collect($cek->periksa())->keyBy('nama');

        $this->assertSame('gagal', $item['PHP']['status']);
        $this->assertTrue($item['PHP']['kritis']);
        $this->assertSame('gagal', $item['Ekstensi gd']['status']);
        $this->assertSame('gagal', $item['Folder storage']['status']);
        // Batas unggahan dan memori adalah peringatan, bukan penghalang:
        // hosting murah tetap bisa memasang, tetapi operator diberi tahu.
        $this->assertSame('peringatan', $item['upload_max_filesize']['status']);
        $this->assertFalse($item['upload_max_filesize']['kritis']);
        $this->assertSame('peringatan', $item['memory_limit']['status']);
        $this->assertFalse($cek->semuaKritisLulus());

        foreach ($cek->periksa() as $satu) {
            $this->assertNotSame('', $satu['cara'], "Item {$satu['nama']} tanpa cara memperbaiki");
            $this->assertNotSame('', $satu['syarat']);
        }
    }

    public function test_tes_koneksi_mysql_gagal_aman_tanpa_menampilkan_sandi(): void
    {
        $respons = $this->postJson('/install/tes-database', [
            'db_host' => '127.0.0.1',
            'db_port' => 1,
            'db_nama' => 'desa_db',
            'db_username' => 'desa_user',
            'db_password' => 'sandi-db-rahasia',
        ]);

        $respons->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertDontSee('sandi-db-rahasia');
        $this->assertStringNotContainsString(
            'sandi-db-rahasia',
            (string) json_encode(session()->all())
        );
    }

    public function test_host_database_dengan_injeksi_dsn_ditolak(): void
    {
        $this->postJson('/install/tes-database', [
            'db_host' => '127.0.0.1;dbname=jahat',
            'db_port' => 3306,
            'db_nama' => 'desa_db',
            'db_username' => 'desa_user',
            'db_password' => 'x',
        ])->assertStatus(422)->assertJsonValidationErrors('db_host');
    }

    public function test_instalasi_penuh_sqlite_menulis_env_kunci_admin_dan_identitas(): void
    {
        $this->pakaiSqlite();
        $envDevSebelum = hash_file('sha256', base_path('.env'));
        // .env lama: kunci lama harus diganti, kunci khusus lain dipertahankan.
        file_put_contents($this->envPath, "export APP_KEY = base64:kunci-lama\napp_key=base64:kunci-kecil\nKUNCI_KHUSUS=tetap\n DB_PASSWORD = lama\n");
        $sandiDb = 'rahasia # $ " \\ db';

        $respons = $this->post('/install', $this->payload(['db_password' => $sandiDb]));

        $respons->assertOk()
            ->assertSee('Selesai')
            ->assertSee('admin.desa')
            ->assertDontSee($sandiDb)
            ->assertDontSee('sandi-admin-kuat');

        $this->assertFileExists($this->lockPath);
        $this->assertFileDoesNotExist($this->tokenPath);
        $this->assertSame(0600, fileperms($this->envPath) & 0777);
        $this->assertSame(
            1,
            preg_match_all('/^APP_KEY=/m', (string) file_get_contents($this->envPath))
        );
        $this->assertSame($envDevSebelum, hash_file('sha256', base_path('.env')));

        $env = Dotenv::parse((string) file_get_contents($this->envPath));
        $this->assertSame('AwanDesa', $env['APP_NAME']);
        $this->assertSame('https://desa.example.id', $env['APP_URL']);
        $this->assertSame('production', $env['APP_ENV']);
        $this->assertSame('false', $env['APP_DEBUG']);
        $this->assertSame('id', $env['APP_LOCALE']);
        $this->assertSame('sqlite', $env['DB_CONNECTION']);
        $this->assertSame($this->sqlitePath, $env['DB_DATABASE']);
        $this->assertSame($sandiDb, $env['DB_PASSWORD']);
        $this->assertSame('database', $env['SESSION_DRIVER']);
        // APP_URL https: cookie sesi wajib Secure.
        $this->assertSame('true', $env['SESSION_SECURE_COOKIE']);
        $this->assertSame('database', $env['CACHE_STORE']);
        $this->assertSame('database', $env['QUEUE_CONNECTION']);
        $this->assertSame('tetap', $env['KUNCI_KHUSUS']);
        $this->assertNotSame('base64:kunci-lama', $env['APP_KEY']);
        $this->assertSame(32, strlen((string) base64_decode(
            str_replace('base64:', '', $env['APP_KEY']), true
        )));

        $pengaturan = PengaturanDesa::query()->firstOrFail();
        $this->assertSame('Sukamaju', $pengaturan->nama_desa);
        $this->assertSame('Cibinong', $pengaturan->kecamatan);
        $this->assertNotNull($pengaturan->terpasang_at);
        $this->assertSame(config('awandesa.versi'), $pengaturan->versi_terpasang);

        $admin = User::where('username', 'admin.desa')->firstOrFail();
        $this->assertTrue($admin->isAdmin());
        $this->assertTrue($admin->aktif);
        $this->assertTrue(Hash::check('sandi-admin-kuat', $admin->password));
        $this->assertSame(
            count(KatalogIzin::semua()),
            DB::table('permissions')->count()
        );
        $this->assertSame(count(KatalogIzin::PERAN), DB::table('roles')->count());

        // Terkunci permanen setelah selesai.
        $this->get('/install')->assertForbidden();
        $this->post('/install', $this->payload())->assertForbidden();
    }

    public function test_installer_turnstile_opsional_berpasangan_dan_secret_terenkripsi(): void
    {
        $this->pakaiSqlite();
        $secret = '0x4AAAAAAA-secret-installer-rahasia';

        $this->get('/install')->assertOk()
            ->assertSee('turnstile_site_key', false)
            ->assertSee('turnstile_secret_key', false);

        // Hanya satu kunci terisi ditolak dan secret tidak di-flash.
        $this->from('/install')->post('/install', $this->payload([
            'turnstile_secret_key' => $secret,
        ]))->assertRedirect('/install')
            ->assertSessionHasErrors('turnstile_site_key');
        $this->assertArrayNotHasKey(
            'turnstile_secret_key',
            session('_old_input', [])
        );

        // Cloudflare menerima secret, menolak token dummy pemeriksa.
        Http::fake([
            'challenges.cloudflare.com/*' => Http::response([
                'success' => false,
                'error-codes' => ['invalid-input-response'],
            ]),
        ]);
        $respons = $this->post('/install', $this->payload([
            'turnstile_site_key' => '0x4AAAAAAA-site-installer',
            'turnstile_secret_key' => $secret,
        ]));
        $respons->assertOk()->assertDontSee($secret);

        $pengaturan = PengaturanDesa::query()->firstOrFail();
        $this->assertSame('0x4AAAAAAA-site-installer', $pengaturan->turnstile_site_key);
        // Secret terbaca kembali dengan APP_KEY final di .env hasil
        // pemasangan, dan nilai mentah di database bukan teks polos.
        $env = Dotenv::parse((string) file_get_contents($this->envPath));
        $this->assertSame($env['APP_KEY'], config('app.key'));
        $this->assertSame($secret, $pengaturan->turnstile_secret_key);
        $mentah = DB::connection('installer')->table('pengaturan_desa')
            ->value('turnstile_secret_key');
        $this->assertStringNotContainsString($secret, (string) $mentah);
    }

    public function test_installer_secret_turnstile_tidak_valid_ditolak_tidak_terpasang(): void
    {
        $this->pakaiSqlite();
        $secret = 'secret-installer-salah-ketik';
        Http::fake([
            'challenges.cloudflare.com/*' => Http::response([
                'success' => false,
                'error-codes' => ['invalid-input-secret'],
            ]),
        ]);

        $respons = $this->from('/install')->post('/install', $this->payload([
            'turnstile_site_key' => '0x4AAAAAAA-site-installer',
            'turnstile_secret_key' => $secret,
        ]));

        $respons->assertRedirect('/install')
            ->assertSessionHasErrors('turnstile_secret_key');
        $pesan = (string) session('errors')->first('turnstile_secret_key');
        $this->assertStringContainsString('Secret key', $pesan);
        $this->assertStringContainsString('tidak valid', $pesan);
        $this->assertArrayNotHasKey(
            'turnstile_secret_key',
            session('_old_input', [])
        );
        // Belum terpasang: admin tidak terkunci captcha sejak awal.
        $this->assertFileDoesNotExist($this->envPath);
        $this->assertFileDoesNotExist($this->lockPath);
    }

    public function test_installer_jaringan_putus_terpasang_tanpa_captcha_dengan_peringatan(): void
    {
        $this->pakaiSqlite();
        Http::fake(fn () => throw new ConnectionException('jaringan putus'));

        $respons = $this->post('/install', $this->payload([
            'turnstile_site_key' => '0x4AAAAAAA-site-installer',
            'turnstile_secret_key' => '0x4AAAAAAA-secret-installer-rahasia',
        ]));

        // Pemasangan tidak terblokir jaringan, tetapi kunci yang
        // belum terperiksa tidak diaktifkan.
        $respons->assertOk()
            ->assertSee('captcha', false)
            ->assertSee('tidak diaktifkan', false)
            ->assertSee('Pengaturan Desa', false);
        $pengaturan = PengaturanDesa::query()->firstOrFail();
        $this->assertNull($pengaturan->turnstile_site_key);
        $this->assertNull($pengaturan->turnstile_secret_key);
        $this->assertFalse($pengaturan->turnstileAktif());
    }

    public function test_validasi_admin_dan_desa_dan_sandi_tidak_di_flash(): void
    {
        $this->pakaiSqlite();

        $respons = $this->from('/install')->post('/install', $this->payload([
            'nama_desa' => '',
            'admin_username' => 'Admin Desa!',
            'admin_password' => 'pendek',
            'admin_password_confirmation' => 'beda',
        ]));

        $respons->assertRedirect('/install')
            ->assertSessionHasErrors(['nama_desa', 'admin_username', 'admin_password']);

        $lama = session('_old_input', []);
        $this->assertArrayNotHasKey('db_password', $lama);
        $this->assertArrayNotHasKey('admin_password', $lama);
        $this->assertArrayNotHasKey('admin_password_confirmation', $lama);
        $this->assertFileDoesNotExist($this->envPath);
        $this->assertFileDoesNotExist($this->lockPath);
    }

    public function test_kegagalan_di_tengah_tidak_meninggalkan_admin_setengah_jadi(): void
    {
        $this->pakaiSqlite();

        // Database tujuan sudah termigrasi dan berisi satu akun (misalnya
        // sisa percobaan lain), tetapi database bawaan aplikasi masih
        // kosong sehingga installer terbuka. Pemasangan harus gagal utuh:
        // tidak ada admin baru, belum terpasang, tidak ada berkas kunci,
        // dan langkah dapat diulang setelah masalah diperbaiki.
        config(['database.connections.installer' => array_merge(
            config('database.connections.sqlite'),
            ['database' => $this->sqlitePath, 'url' => null]
        )]);
        touch($this->sqlitePath);
        Artisan::call('migrate', ['--database' => 'installer', '--force' => true]);
        DB::connection('installer')->table('users')->insert([
            'name' => 'Akun Lama',
            'username' => 'akun.lama',
            'password' => Hash::make('sandi-lama-kuat'),
            'aktif' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::purge('installer');

        $respons = $this->from('/install')->post('/install', $this->payload());

        $respons->assertRedirect('/install')->assertSessionHasErrors('installer');
        $this->assertFileDoesNotExist($this->lockPath);
        // Preflight menolak sebelum .env ditulis: tanpa efek samping.
        $this->assertFileDoesNotExist($this->envPath);
        $this->assertSame(1, DB::connection('installer')->table('users')->count());
        $this->assertSame(
            0,
            DB::connection('installer')->table('pengaturan_desa')
                ->whereNotNull('terpasang_at')->count()
        );
    }

    public function test_env_tidak_dapat_ditulis_gagal_sebelum_migrasi(): void
    {
        $this->pakaiSqlite();
        config(['awandesa.installer.env_path' => $this->dir.'/tidak-ada/.env']);
        $this->app->instance(ServerCheck::class, new ServerCheck(
            versiPhp: '8.3.0',
            ekstensi: array_fill_keys(ServerCheck::EKSTENSI_WAJIB, true),
            ini: ['upload_max_filesize' => '32M', 'post_max_size' => '32M', 'memory_limit' => '512M'],
            folder: ['storage' => $this->dir.'/storage', 'bootstrap_cache' => $this->dir.'/cache'],
            envPath: $this->dir.'/tidak-ada/.env',
        ));

        $respons = $this->from('/install')->post('/install', $this->payload());

        $respons->assertRedirect('/install')->assertSessionHasErrors('installer');
        $this->assertFileDoesNotExist($this->lockPath);
        // Migrasi belum berjalan: tabel users belum ada di database tujuan.
        $pdo = new \PDO('sqlite:'.$this->sqlitePath);
        $tabel = $pdo->query(
            "SELECT name FROM sqlite_master WHERE type='table' AND name='users'"
        )->fetchAll();
        $this->assertSame([], $tabel);
    }

    public function test_syarat_server_kritis_gagal_memblokir_instalasi(): void
    {
        $this->pakaiSqlite();
        $this->app->instance(ServerCheck::class, new ServerCheck(
            versiPhp: '8.3.0',
            ekstensi: array_merge(
                array_fill_keys(ServerCheck::EKSTENSI_WAJIB, true),
                ['zip' => false]
            ),
            ini: ['upload_max_filesize' => '32M', 'post_max_size' => '32M', 'memory_limit' => '512M'],
            folder: ['storage' => $this->dir.'/storage', 'bootstrap_cache' => $this->dir.'/cache'],
            envPath: $this->envPath,
        ));

        $this->from('/install')->post('/install', $this->payload())
            ->assertRedirect('/install')
            ->assertSessionHasErrors('installer');

        $this->assertFileDoesNotExist($this->envPath);
        $this->assertFileDoesNotExist($this->lockPath);
    }

    public function test_post_installer_dibatasi_rate_limit(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/install/tes-database', [
                'db_host' => '127.0.0.1',
                'db_port' => 1,
                'db_nama' => 'desa_db',
                'db_username' => 'desa_user',
                'db_password' => 'x',
            ])->assertStatus(422);
        }

        $this->postJson('/install/tes-database', [
            'db_host' => '127.0.0.1',
            'db_port' => 1,
            'db_nama' => 'desa_db',
            'db_username' => 'desa_user',
            'db_password' => 'x',
        ])->assertStatus(429);
    }

    public function test_installer_tetap_jalan_tanpa_app_key_dan_membuatnya(): void
    {
        // Hosting segar belum punya APP_KEY; sesi/CSRF tetap harus jalan
        // dan kunci dibuat serta disimpan ke .env tujuan.
        config(['app.key' => '']);
        $this->app->forgetInstance('encrypter');

        $this->get('/install')->assertOk()->assertSee('Periksa server');

        $env = Dotenv::parse((string) file_get_contents($this->envPath));
        $this->assertSame(32, strlen((string) base64_decode(
            str_replace('base64:', '', $env['APP_KEY'] ?? ''), true
        )));
    }

    public function test_post_installer_jalan_saat_cache_masih_database_belum_terpasang(): void
    {
        // Hosting segar: CACHE_STORE=database tetapi tabel cache belum ada
        // dan RateLimiter sudah terikat ke store database sejak boot.
        // Middleware installer harus mengalihkannya ke berkas.
        config([
            'cache.default' => 'database',
            'cache.stores.database.connection' => 'mysql',
            'database.connections.mysql.host' => '127.0.0.1',
            'database.connections.mysql.port' => 1,
        ]);
        $limiter = new RateLimiter(Cache::store('database'));
        $limiter->for('installer', fn () => Limit::perMinute(10));
        $this->app->instance(RateLimiter::class, $limiter);

        $this->postJson('/install/tes-database', [
            'db_host' => '127.0.0.1',
            'db_port' => 1,
            'db_nama' => 'desa_db',
            'db_username' => 'desa_user',
            'db_password' => 'x',
        ])->assertStatus(422)->assertJsonPath('ok', false);
    }

    public function test_tanpa_token_semua_endpoint_installer_ditolak(): void
    {
        $this->flushSession();

        $this->get('/install')->assertForbidden()
            ->assertSee('token-pemasangan.txt')
            ->assertSee('File Manager');
        $this->post('/install', $this->payload())->assertForbidden();
        $this->postJson('/install/tes-database', $this->payload())->assertForbidden();
    }

    public function test_tanpa_berkas_token_installer_ditolak(): void
    {
        unlink($this->tokenPath);
        $this->flushSession();

        $this->get('/install')->assertForbidden()->assertSee('token-pemasangan.txt');
        $this->from('/install')->post('/install/token', ['token' => self::TOKEN])
            ->assertRedirect('/install')->assertSessionHasErrors('token');
        $this->get('/install')->assertForbidden();
    }

    public function test_token_salah_ditolak_token_benar_membuka_installer(): void
    {
        $this->flushSession();

        // Redirect token wajib relatif persis '/install', bukan
        // absolut dari skema/host permintaan: di belakang tunnel
        // HTTPS browser tidak boleh diarahkan turun ke http.
        $this->from('/install')->post('/install/token', [
            'token' => 'token-salah-yang-panjang-sekali-123456',
        ])->assertRedirect('/install')
            ->assertHeader('Location', '/install')
            ->assertSessionHasErrors('token');
        $this->get('/install')->assertForbidden();

        $this->from('/install')->post('/install/token', ['token' => self::TOKEN])
            ->assertRedirect('/install')
            ->assertHeader('Location', '/install');
        $this->get('/install')->assertOk()->assertSee('Periksa server');
    }

    public function test_token_lemah_di_berkas_ditolak(): void
    {
        file_put_contents($this->tokenPath, str_repeat('a', 40)."\n");
        $this->flushSession();

        $this->from('/install')->post('/install/token', [
            'token' => str_repeat('a', 40),
        ])->assertRedirect('/install')->assertSessionHasErrors('token');
        $this->get('/install')->assertForbidden();
    }

    public function test_preflight_database_berisi_menolak_tanpa_mengubah_env(): void
    {
        $this->pakaiSqlite();
        file_put_contents($this->envPath, "PENANDA=utuh\n");
        config(['database.connections.installer' => array_merge(
            config('database.connections.sqlite'),
            ['database' => $this->sqlitePath, 'url' => null]
        )]);
        touch($this->sqlitePath);
        Artisan::call('migrate', ['--database' => 'installer', '--force' => true]);
        DB::connection('installer')->table('pengaturan_desa')->insert([
            'nama_desa' => 'Desa Lain',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::purge('installer');

        $this->from('/install')->post('/install', $this->payload())
            ->assertRedirect('/install')->assertSessionHasErrors('installer');

        $this->assertSame("PENANDA=utuh\n", file_get_contents($this->envPath));
        $this->assertFileDoesNotExist($this->lockPath);
        $this->assertFileExists($this->tokenPath);
    }

    public function test_gagal_kunci_proses_membatalkan_instalasi(): void
    {
        $this->pakaiSqlite();
        // installer-proses.lock sebagai folder: flock tidak dapat dibuka.
        mkdir($this->dir.'/installer-proses.lock');

        $this->from('/install')->post('/install', $this->payload())
            ->assertRedirect('/install')->assertSessionHasErrors('installer');

        $this->assertFileDoesNotExist($this->envPath);
        $this->assertFileDoesNotExist($this->lockPath);
    }

    public function test_berkas_kunci_gagal_ditulis_dilaporkan_dan_installer_tetap_terkunci(): void
    {
        $this->pakaiSqlite();
        // lock_path berupa folder: penulisan berkas kunci pasti gagal.
        mkdir($this->lockPath);

        $this->from('/install')->post('/install', $this->payload())
            ->assertRedirect('/install')->assertSessionHasErrors('installer');

        // Admin sudah terbuat sehingga installer tetap terkunci via DB.
        $this->get('/install')->assertForbidden();
    }

    public function test_database_error_dengan_konfigurasi_env_mengunci_installer(): void
    {
        // .env sudah punya konfigurasi DB tetapi server DB error:
        // fail-closed, bukan membuka installer.
        file_put_contents($this->envPath, "DB_CONNECTION=mysql\nDB_DATABASE=desa_db\n");
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.host' => '127.0.0.1',
            'database.connections.mysql.port' => 1,
        ]);
        DB::purge('mysql');

        $this->get('/install')->assertForbidden();
    }

    public function test_pemeriksaan_folder_storage_rinci_dan_env_folder_tidak_dapat_ditulis(): void
    {
        // Tulis .env dulu, baru kunci foldernya: urutan terbalik gagal
        // di pengguna non-root (CI) walau lolos sebagai root lokal.
        file_put_contents($this->envPath, "APP_KEY=x\n");
        chmod($this->envPath, 0644);
        chmod($this->dir, 0555);

        try {
            $cek = new ServerCheck(
                versiPhp: '8.3.0',
                ekstensi: array_fill_keys(ServerCheck::EKSTENSI_WAJIB, true),
                ini: ['upload_max_filesize' => '', 'post_max_size' => '32M', 'memory_limit' => '512M'],
                folder: [
                    'storage' => $this->dir.'/storage',
                    'storage_app' => $this->dir.'/storage/app',
                    'framework_cache' => $this->dir.'/storage/framework/tidak-ada',
                    'framework_sessions' => $this->dir.'/storage/framework/sessions',
                    'framework_views' => $this->dir.'/storage/framework/views',
                    'bootstrap_cache' => $this->dir.'/cache',
                ],
                envPath: $this->envPath,
            );
            $item = collect($cek->periksa())->keyBy('nama');

            $this->assertSame('gagal', $item['Folder storage/framework/cache']['status']);
            $this->assertSame('lulus', $item['Folder storage/app']['status']);
            // Berkas .env dapat ditulis tetapi foldernya tidak: gagal,
            // karena penulisan atomik butuh rename di folder itu.
            $this->assertSame('gagal', $item['Berkas .env']['status']);
            $this->assertStringContainsString('600', $item['Berkas .env']['cara']);
            // Nilai ini kosong tidak boleh dianggap tanpa batas.
            $this->assertSame('peringatan', $item['upload_max_filesize']['status']);
            foreach (['openssl', 'ctype', 'dom', 'json'] as $ekstensi) {
                $this->assertArrayHasKey("Ekstensi {$ekstensi}", $item);
            }
        } finally {
            chmod($this->dir, 0777);
        }
    }

    public function test_pesan_validasi_kata_sandi_installer_berbahasa_indonesia(): void
    {
        $this->pakaiSqlite();

        $this->from('/install')->post('/install', $this->payload([
            'admin_password' => 'pendek',
            'admin_password_confirmation' => 'pendek',
        ]))->assertRedirect('/install')->assertSessionHasErrors('admin_password');

        $pesan = (string) session('errors')->first('admin_password');
        $this->assertStringContainsString('minimal 10 karakter', $pesan);
        $this->assertStringNotContainsString('validation.', $pesan);
    }

    public function test_halaman_depan_sebelum_terpasang_mengarah_ke_installer(): void
    {
        // Hosting segar: belum ada .env/APP_KEY dan belum ada berkas
        // kunci terpasang. Halaman depan tidak boleh error 500
        // (MissingAppKeyException), melainkan mengarah ke installer.
        config(['app.key' => '']);
        $this->app->forgetInstance('encrypter');
        $this->assertFileDoesNotExist($this->envPath);
        $this->assertFileDoesNotExist($this->lockPath);

        $this->get('/')->assertRedirect('/install');
        $this->get('/login')->assertRedirect('/install');
    }

    public function test_setelah_terpasang_halaman_depan_tidak_mengarah_ke_installer(): void
    {
        file_put_contents($this->lockPath, "terpasang\n");

        // Akar adalah halaman publik; panel di /admin tetap terproteksi.
        $this->get('/')->assertOk();
        $this->get('/admin')->assertRedirect('/login');
    }

    public function test_app_url_tidak_valid_ditolak(): void
    {
        $this->pakaiSqlite();

        $this->from('/install')->post('/install', $this->payload([
            'app_url' => 'javascript:alert(1)',
        ]))->assertRedirect('/install')->assertSessionHasErrors('app_url');

        $this->assertFileDoesNotExist($this->envPath);
    }

    public function test_app_url_awal_https_di_belakang_proxy_privat_tunnel(): void
    {
        // QA aaPanel: cloudflared (172.17.0.2) meneruskan HTTPS ke
        // Nginx lokal; APP_URL awal installer wajib https dan alamat
        // tes koneksi relatif agar fetch tidak diblokir mixed content
        // (gagal palsu "karena jaringan").
        // URI penuh menentukan header Host asal seperti diteruskan
        // Nginx; X-Forwarded-Host jahat tidak boleh mengalahkannya.
        $respons = $this->call('GET', 'http://qa.awandesa.biz.id/install', [], [], [], [
            'REMOTE_ADDR' => '172.17.0.2',
            'HTTP_HOST' => 'qa.awandesa.biz.id',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_HOST' => 'jahat.example',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.9',
        ]);

        $respons->assertOk()
            ->assertSee('value="https://qa.awandesa.biz.id"', false)
            ->assertSee('\/install\/tes-database', false)
            ->assertDontSee('http://qa.awandesa.biz.id', false);
    }

    public function test_ekstensi_sodium_wajib_dicek_installer(): void
    {
        // UpdateService memakai sodium_crypto_sign_verify_detached
        // untuk tanda tangan paket update; tanpa ekstensi itu update
        // fatal, jadi installer wajib memeriksanya sejak awal.
        $this->assertContains('sodium', ServerCheck::EKSTENSI_WAJIB);

        $cek = new ServerCheck(
            versiPhp: '8.3.0',
            ekstensi: array_merge(
                array_fill_keys(ServerCheck::EKSTENSI_WAJIB, true),
                ['sodium' => false]
            ),
            ini: ['upload_max_filesize' => '32M', 'post_max_size' => '32M', 'memory_limit' => '512M'],
            folder: ['storage' => $this->dir.'/storage', 'bootstrap_cache' => $this->dir.'/cache'],
            envPath: $this->envPath,
        );
        $item = collect($cek->periksa())->keyBy('nama');
        $this->assertSame('gagal', $item['Ekstensi sodium']['status']);
        $this->assertTrue($item['Ekstensi sodium']['kritis']);
    }

    public function test_tes_koneksi_bedakan_kredensial_dan_jaringan(): void
    {
        // Host/port tidak terjangkau: pesan jaringan, bukan kredensial.
        $respons = $this->postJson('/install/tes-database', [
            'db_host' => '127.0.0.1',
            'db_port' => 1,
            'db_nama' => 'desa_db',
            'db_username' => 'desa_user',
            'db_password' => 'sandi-db-rahasia',
        ]);
        $respons->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertDontSee('sandi-db-rahasia');
        $pesanJaringan = (string) $respons->json('pesan');
        $this->assertStringContainsString('tidak dapat dihubungi', $pesanJaringan);
        $this->assertStringNotContainsString('kata sandi', $pesanJaringan);

        // Kredensial ditolak server (1045), database tidak ada
        // (1049), dan host pengguna database tidak diizinkan
        // menyambung (1130): pesan kredensial/database/hak akses,
        // bukan jaringan.
        foreach ([1045, 1049, 1044, 1130] as $kode) {
            $galat = new \PDOException('SQLSTATE[HY000] [1045] Access denied');
            $galat->errorInfo = ['HY000', $kode, 'Access denied for user'];
            $pesan = Installer::pesanGalatKoneksi($galat);
            $this->assertStringContainsString('ditolak', $pesan, "kode {$kode}");
            $this->assertStringNotContainsString('tidak dapat dihubungi', $pesan);
            $this->assertStringNotContainsString('Access denied', $pesan);
        }

        // Host tidak dikenal (2005) dan koneksi ditolak (2002/2003):
        // pesan jaringan/host.
        foreach ([2002, 2003, 2005] as $kode) {
            $galat = new \PDOException('SQLSTATE[HY000] [2002] Connection refused');
            $galat->errorInfo = ['HY000', $kode, 'Connection refused'];
            $pesan = Installer::pesanGalatKoneksi($galat);
            $this->assertStringContainsString('tidak dapat dihubungi', $pesan, "kode {$kode}");
        }
    }

    public function test_teks_installer_netral_panel(): void
    {
        $respons = $this->get('/install');

        $respons->assertOk()
            ->assertSee('cPanel/DirectAdmin/aaPanel')
            ->assertDontSee('di cPanel (menu MySQL Databases)');

        $this->flushSession();
        $this->get('/install')->assertForbidden()
            ->assertSee('cPanel/DirectAdmin/aaPanel');
    }
}
