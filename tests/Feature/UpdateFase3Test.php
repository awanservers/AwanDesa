<?php

namespace Tests\Feature;

use App\Models\JenisSurat;
use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\KatalogIzin;
use App\Support\KatalogJenisSurat;
use App\Support\KategoriReferensi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Uji update dari keadaan v0.2.4 (fase 2, panel di akar, tanpa
 * website publik) ke fase 3 lewat jalur yang sama dengan paket
 * update bertanda tangan: migrasi aditif (konten, jam_layanan,
 * robots.txt, storage/.htaccess foto konten) lalu sinkronisasi
 * katalog UpdateService, tanpa
 * db:seed. Izin konten harus tersinkron, panel menjawab di
 * /admin, website publik di akar, dan data lama utuh.
 */
class UpdateFase3Test extends TestCase
{
    use RefreshDatabase;

    /** Migrasi fase 3, urut dari yang paling baru untuk rollback. */
    private const MIGRASI_FASE_3 = [
        'database/migrations/2026_12_10_030000_perluas_htaccess_storage_foto_konten.php',
        'database/migrations/2026_12_10_020000_tulis_robots_txt_publik.php',
        'database/migrations/2026_12_10_010000_tambah_jam_layanan_pengaturan_desa.php',
        'database/migrations/2026_12_10_000000_create_konten_tables.php',
    ];

    private const ROBOTS_KANONIS = "User-agent: *\n"
        ."Allow: /\n"
        ."Disallow: /admin\n"
        ."Disallow: /login\n"
        ."Disallow: /pemulihan-admin\n"
        ."Disallow: /install\n"
        ."Disallow: /verifikasi/\n";

    private User $admin;

    private User $operatorWebsite;

    private PengaturanDesa $pengaturan;

    private Penduduk $penduduk;

    private ?string $robotsAwal = null;

    private ?string $htaccessStorageAwal = null;

    /** storage/.htaccess kanonis lama: pengecualian logo saja. */
    private const HTACCESS_STORAGE_LAMA = <<<'HTACCESS'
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

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $path = base_path('public/robots.txt');
        $this->robotsAwal = is_file($path) ? (string) file_get_contents($path) : null;
        $path = base_path('storage/.htaccess');
        $this->htaccessStorageAwal = is_file($path)
            ? (string) file_get_contents($path)
            : null;
    }

    protected function tearDown(): void
    {
        // Tes menyentuh berkas repo sungguhan: pulihkan apa adanya.
        $path = base_path('public/robots.txt');
        if ($this->robotsAwal !== null) {
            file_put_contents($path, $this->robotsAwal);
        } elseif (is_file($path)) {
            unlink($path);
        }
        $path = base_path('storage/.htaccess');
        if ($this->htaccessStorageAwal !== null) {
            file_put_contents($path, $this->htaccessStorageAwal);
        } elseif (is_file($path)) {
            unlink($path);
        }

        parent::tearDown();
    }

    /**
     * Bangun fixture desa v0.2.4: data lama terisi, lalu migrasi
     * fase 3 digulung balik, izin konten dihapus, paket peran
     * operator-website dikembalikan ke isi lama, dan robots.txt
     * dikembalikan ke isi lama yang mengizinkan semua.
     */
    private function buatFixtureV024(): void
    {
        $this->admin = User::factory()->admin()->create([
            'username' => 'admin.desa',
            'name' => 'Admin Desa',
        ]);
        // Peran ini sudah ada sejak fase 1 sebagai penyiapan.
        $this->operatorWebsite = User::factory()
            ->denganPeran('operator-website')
            ->create(['username' => 'operator.web']);
        $this->pengaturan = PengaturanDesa::factory()->terpasang()->create([
            'nama_desa' => 'Persemakmuran',
            'kecamatan' => 'Cibinong',
            'kabupaten' => 'Bogor',
            'provinsi' => 'Jawa Barat',
            'alamat' => 'Jl. Raya Desa No. 1',
            'telepon' => '0251-000000',
            'email' => 'persemakmuran@desa.id',
            'nama_kepala_desa' => 'Kepala Desa Lama',
            'versi_terpasang' => '0.2.4',
        ]);
        $this->penduduk = Penduduk::factory()->create([
            'nik' => '3201014912000001',
            'nama' => 'Siti Warga Lama',
            'status_aktif' => 'aktif',
        ]);
        KatalogJenisSurat::sinkronkan();
        $this->assertSame(8, JenisSurat::count());

        foreach (self::MIGRASI_FASE_3 as $path) {
            $kode = Artisan::call('migrate:rollback', [
                '--path' => $path,
                '--force' => true,
            ]);
            $this->assertSame(0, $kode, Artisan::output());
        }

        // Rollback migrasi konten tidak menghapus izinnya; database
        // v0.2.4 sungguhan belum mengenal izin konten sama sekali.
        Permission::query()->where('name', 'like', 'konten.%')->delete();
        Role::where('name', 'operator-website')->firstOrFail()
            ->permissions()->sync(
                Permission::whereIn('name', ['statistik.lihat', 'pengaturan.lihat'])
                    ->pluck('id')
            );
        // Robots instalasi lama mengizinkan semua, termasuk /admin.
        file_put_contents(
            base_path('public/robots.txt'),
            "User-agent: *\nDisallow:\n"
        );
        // storage/.htaccess instalasi lama hanya meloloskan logo;
        // foto konten fase 3 akan 403 di mode document-root-akar
        // bila migrasi tidak memperluasnya.
        file_put_contents(
            base_path('storage/.htaccess'),
            self::HTACCESS_STORAGE_LAMA,
        );

        // Keadaan benar-benar v0.2.4 sebelum update.
        foreach (['kategori_artikel', 'artikel', 'galeri', 'agenda', 'pengumuman'] as $tabel) {
            $this->assertFalse(Schema::hasTable($tabel), $tabel);
        }
        foreach (['sambutan_kepala_desa', 'foto_sampul_beranda_path', 'jam_layanan'] as $kolom) {
            $this->assertFalse(Schema::hasColumn('pengaturan_desa', $kolom), $kolom);
        }
        $this->assertDatabaseMissing('permissions', ['name' => 'konten.lihat']);
        $this->operatorWebsite->refresh()->load(['roles.permissions', 'permissions']);
        $this->assertFalse($this->operatorWebsite->can('konten.lihat'));
    }

    /** Jalur update fase 3: migrasi, lalu sinkronisasi katalog. */
    private function jalankanUpdateFase3(): void
    {
        $kode = Artisan::call('migrate', ['--force' => true]);
        $this->assertSame(0, $kode, Artisan::output());
        // UpdateService::jalankanMigrasi memanggil sinkronisasi ini
        // sesudah migrasi; jalur update tidak menjalankan db:seed.
        KatalogIzin::sinkronkan(paksa: true);
        KategoriReferensi::sinkronkan();
        KatalogJenisSurat::sinkronkan();
    }

    public function test_update_dari_v024_skema_izin_robots_dan_data_lama_utuh(): void
    {
        $this->buatFixtureV024();
        $this->jalankanUpdateFase3();

        foreach (['kategori_artikel', 'artikel', 'galeri', 'agenda', 'pengumuman'] as $tabel) {
            $this->assertTrue(Schema::hasTable($tabel), $tabel);
        }
        foreach (['sambutan_kepala_desa', 'foto_sampul_beranda_path', 'jam_layanan'] as $kolom) {
            $this->assertTrue(Schema::hasColumn('pengaturan_desa', $kolom), $kolom);
        }

        // Pengaturan lama utuh; kolom fase 3 mulai kosong.
        $pengaturan = PengaturanDesa::current();
        $this->assertSame('Persemakmuran', $pengaturan->nama_desa);
        $this->assertSame('Kepala Desa Lama', $pengaturan->nama_kepala_desa);
        $this->assertSame('persemakmuran@desa.id', $pengaturan->email);
        $this->assertNull($pengaturan->sambutan_kepala_desa);
        $this->assertNull($pengaturan->foto_sampul_beranda_path);
        $this->assertNull($pengaturan->jam_layanan);

        // Data lama lain tidak hilang atau berubah.
        $this->assertDatabaseHas('penduduk', [
            'id' => $this->penduduk->id,
            'nik' => '3201014912000001',
            'nama' => 'Siti Warga Lama',
        ]);
        $this->assertSame(8, JenisSurat::count());
        $this->assertDatabaseHas('users', ['username' => 'admin.desa']);
        $this->assertDatabaseHas('users', ['username' => 'operator.web']);

        // Izin konten tersinkron tanpa seeder; paket operator
        // website langsung memegangnya kecuali hapus (wilayah admin).
        foreach (['konten.lihat', 'konten.tambah', 'konten.ubah', 'konten.hapus'] as $izin) {
            $this->assertDatabaseHas('permissions', ['name' => $izin]);
        }
        $this->assertSame(count(KatalogIzin::semua()), Permission::count());
        $this->assertSame(count(KatalogIzin::peran()), Role::count());
        $this->operatorWebsite->refresh()->load(['roles.permissions', 'permissions']);
        $this->assertTrue($this->operatorWebsite->can('konten.lihat'));
        $this->assertTrue($this->operatorWebsite->can('konten.tambah'));
        $this->assertTrue($this->operatorWebsite->can('konten.ubah'));
        $this->assertFalse($this->operatorWebsite->can('konten.hapus'));
        $this->admin->refresh()->load(['roles.permissions', 'permissions']);
        $this->assertTrue($this->admin->can('konten.hapus'));

        // Robots lama yang mengizinkan semua diganti isi kanonis.
        $this->assertSame(
            self::ROBOTS_KANONIS,
            file_get_contents(base_path('public/robots.txt'))
        );

        // storage/.htaccess diperluas ke foto konten, penolakan
        // sisanya tetap.
        $htaccessStorage = (string) file_get_contents(
            base_path('storage/.htaccess'),
        );
        $this->assertStringContainsString(
            'konten/(artikel|galeri|beranda)/',
            $htaccessStorage,
        );
        $this->assertStringContainsString(
            'Require all denied',
            $htaccessStorage,
        );

        // Update ulang tidak menggandakan apa pun.
        $this->jalankanUpdateFase3();
        $this->assertSame(count(KatalogIzin::semua()), Permission::count());
        $this->assertSame(8, JenisSurat::count());
        $this->assertSame(1, Penduduk::count());
    }

    public function test_setelah_update_publik_di_akar_dan_panel_di_admin(): void
    {
        $this->buatFixtureV024();
        $this->jalankanUpdateFase3();

        // Website publik di akar tanpa login; data pribadi warga
        // tidak ikut tampil.
        $this->get('/')
            ->assertOk()
            ->assertSee('Persemakmuran')
            ->assertDontSee('Siti Warga Lama')
            ->assertDontSee('3201014912000001');
        $this->get('/kontak')->assertOk()->assertSee('Jl. Raya Desa No. 1');
        $this->get('/statistik')->assertOk();
        $this->get('/sitemap.xml')->assertOk();

        // Panel di /admin; tamu tetap diarahkan login.
        $this->get('/admin')->assertRedirect('/login');
        $this->actingAs($this->admin)->get('/admin')->assertOk();

        // Menu Konten dapat dibuka operator website hasil update.
        // Muat ulang relasi: permintaan sungguhan membaca izin dari
        // database, bukan cache fixture sebelum update.
        $this->operatorWebsite->refresh()->load(['roles.permissions', 'permissions']);
        $this->actingAs($this->operatorWebsite)
            ->get('/admin/konten/artikel')
            ->assertOk();

        // Bookmark alamat panel lama mengalihkan ke /admin.
        $this->actingAs($this->admin)
            ->get('/penduduk')
            ->assertStatus(301)
            ->assertRedirect('/admin/penduduk');
    }

    public function test_versi_aplikasi_fase_3(): void
    {
        $this->assertSame('0.7.6', config('awandesa.versi'));
    }
}
