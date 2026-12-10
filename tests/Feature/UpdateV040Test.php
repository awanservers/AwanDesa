<?php

namespace Tests\Feature;

use App\Models\JenisSurat;
use App\Models\Penduduk;
use App\Models\Pengaduan;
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
 * Uji update dari keadaan v0.3.8 (website publik + panel, belum ada
 * Turnstile dan pengaduan warga) ke v0.4.0 lewat jalur yang sama
 * dengan paket update bertanda tangan: migrasi aditif (kolom
 * Turnstile, tabel pengaduan) lalu sinkronisasi katalog
 * UpdateService, tanpa db:seed. Izin dan peran pengaduan harus
 * tersinkron, tetapi pemegang peran lama tidak otomatis mendapat
 * akses data pengadu; data lama utuh.
 */
class UpdateV040Test extends TestCase
{
    use RefreshDatabase;

    /** Migrasi v0.4.0, urut dari yang paling baru untuk rollback. */
    private const MIGRASI_V040 = [
        'database/migrations/2026_12_10_050000_create_pengaduan_table.php',
        'database/migrations/2026_12_10_040000_tambah_turnstile_pengaturan_desa.php',
    ];

    private User $admin;

    private User $operatorSurat;

    private Penduduk $penduduk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /**
     * Bangun fixture desa v0.3.8: data lama terisi, lalu migrasi
     * v0.4.0 digulung balik dan izin/peran pengaduan dihapus
     * (database v0.3.8 sungguhan belum mengenalnya sama sekali).
     */
    private function buatFixtureV038(): void
    {
        $this->admin = User::factory()->admin()->create([
            'username' => 'admin.desa',
            'name' => 'Admin Desa',
        ]);
        $this->operatorSurat = User::factory()
            ->denganPeran('operator-surat')
            ->create(['username' => 'operator.surat']);
        PengaturanDesa::factory()->terpasang()->create([
            'nama_desa' => 'Persemakmuran',
            'kecamatan' => 'Cibinong',
            'kabupaten' => 'Bogor',
            'provinsi' => 'Jawa Barat',
            'alamat' => 'Jl. Raya Desa No. 1',
            'email' => 'persemakmuran@desa.id',
            'nama_kepala_desa' => 'Kepala Desa Lama',
            'versi_terpasang' => '0.3.8',
        ]);
        $this->penduduk = Penduduk::factory()->create([
            'nik' => '3201014912000001',
            'nama' => 'Siti Warga Lama',
            'status_aktif' => 'aktif',
        ]);
        KatalogJenisSurat::sinkronkan();
        $this->assertSame(8, JenisSurat::count());

        foreach (self::MIGRASI_V040 as $path) {
            $kode = Artisan::call('migrate:rollback', [
                '--path' => $path,
                '--force' => true,
            ]);
            $this->assertSame(0, $kode, Artisan::output());
        }

        // Rollback migrasi pengaduan tidak menghapus izin/perannya;
        // database v0.3.8 belum mengenal izin pengaduan sama sekali.
        Permission::query()->where('name', 'like', 'pengaduan.%')->delete();
        Role::where('name', 'operator-pengaduan')->delete();

        // Keadaan benar-benar v0.3.8 sebelum update.
        $this->assertFalse(Schema::hasTable('pengaduan'));
        foreach (['turnstile_site_key', 'turnstile_secret_key'] as $kolom) {
            $this->assertFalse(
                Schema::hasColumn('pengaturan_desa', $kolom),
                $kolom
            );
        }
        $this->assertDatabaseMissing('permissions', ['name' => 'pengaduan.lihat']);
        $this->assertDatabaseMissing('roles', ['name' => 'operator-pengaduan']);
        $this->operatorSurat->refresh()->load(['roles.permissions', 'permissions']);
        $this->assertFalse($this->operatorSurat->can('pengaduan.lihat'));
    }

    /** Jalur update v0.4.0: migrasi, lalu sinkronisasi katalog. */
    private function jalankanUpdateV040(): void
    {
        $kode = Artisan::call('migrate', ['--force' => true]);
        $this->assertSame(0, $kode, Artisan::output());
        // UpdateService::jalankanMigrasi memanggil sinkronisasi ini
        // sesudah migrasi; jalur update tidak menjalankan db:seed.
        KatalogIzin::sinkronkan(paksa: true);
        KategoriReferensi::sinkronkan();
        KatalogJenisSurat::sinkronkan();
    }

    public function test_update_dari_v038_skema_izin_dan_data_lama_utuh(): void
    {
        $this->buatFixtureV038();
        $this->jalankanUpdateV040();

        $this->assertTrue(Schema::hasTable('pengaduan'));
        foreach (['turnstile_site_key', 'turnstile_secret_key'] as $kolom) {
            $this->assertTrue(
                Schema::hasColumn('pengaturan_desa', $kolom),
                $kolom
            );
        }

        // Pengaturan lama utuh; kunci Turnstile mulai kosong
        // (captcha mati) dan tabel pengaduan mulai kosong.
        $pengaturan = PengaturanDesa::current();
        $this->assertSame('Persemakmuran', $pengaturan->nama_desa);
        $this->assertSame('Kepala Desa Lama', $pengaturan->nama_kepala_desa);
        $this->assertSame('persemakmuran@desa.id', $pengaturan->email);
        $this->assertNull($pengaturan->turnstile_site_key);
        $this->assertFalse($pengaturan->turnstileAktif());
        $this->assertSame(0, Pengaduan::count());

        // Data lama lain tidak hilang atau berubah.
        $this->assertDatabaseHas('penduduk', [
            'id' => $this->penduduk->id,
            'nik' => '3201014912000001',
            'nama' => 'Siti Warga Lama',
        ]);
        $this->assertSame(8, JenisSurat::count());
        $this->assertDatabaseHas('users', ['username' => 'admin.desa']);
        $this->assertDatabaseHas('users', ['username' => 'operator.surat']);

        // Izin dan peran pengaduan tersinkron tanpa seeder.
        foreach (['pengaduan.lihat', 'pengaduan.ubah'] as $izin) {
            $this->assertDatabaseHas('permissions', ['name' => $izin]);
        }
        $this->assertDatabaseHas('roles', ['name' => 'operator-pengaduan']);
        $this->assertSame(count(KatalogIzin::semua()), Permission::count());
        $this->assertSame(count(KatalogIzin::peran()), Role::count());

        // Data pengadu sensitif: pemegang peran lama TIDAK otomatis
        // mendapat akses pengaduan sesudah update.
        $this->operatorSurat->refresh()->load(['roles.permissions', 'permissions']);
        $this->assertFalse($this->operatorSurat->can('pengaduan.lihat'));
        $this->assertFalse($this->operatorSurat->can('pengaduan.ubah'));
        $this->admin->refresh()->load(['roles.permissions', 'permissions']);
        $this->assertTrue($this->admin->can('pengaduan.lihat'));
        $this->assertTrue($this->admin->can('pengaduan.ubah'));

        // Update ulang tidak menggandakan apa pun.
        $this->jalankanUpdateV040();
        $this->assertSame(count(KatalogIzin::semua()), Permission::count());
        $this->assertSame(count(KatalogIzin::peran()), Role::count());
        $this->assertSame(8, JenisSurat::count());
        $this->assertSame(1, Penduduk::count());
    }

    public function test_setelah_update_form_publik_dan_panel_pengaduan_jalan(): void
    {
        $this->buatFixtureV038();
        $this->jalankanUpdateV040();

        // Login jalan normal tanpa captcha sesudah update
        // (kunci Turnstile kosong).
        $this->get('/login')->assertOk();

        // Form pengaduan publik tampil tanpa login, tanpa data warga.
        $this->get('/pengaduan')
            ->assertOk()
            ->assertSee('Pengaduan')
            ->assertDontSee('Siti Warga Lama')
            ->assertDontSee('3201014912000001');

        // Warga dapat mengirim pengaduan (captcha mati: kunci kosong).
        $this->post('/pengaduan', [
            'nama' => 'Budi Pengadu',
            'hp' => '0812-3456-7890',
            'kategori' => 'infrastruktur',
            'judul' => 'Jalan berlubang',
            'isi' => 'Jalan di depan balai desa berlubang besar.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pengaduan', [
            'nama' => 'Budi Pengadu',
            'hp' => '+6281234567890',
            'status' => 'baru',
        ]);

        // Panel pengaduan: admin dapat membuka, operator peran lama
        // tanpa izin pengaduan ditolak.
        $this->actingAs($this->admin)->get('/admin/pengaduan')->assertOk();
        $this->operatorSurat->refresh()->load(['roles.permissions', 'permissions']);
        $this->actingAs($this->operatorSurat)
            ->get('/admin/pengaduan')
            ->assertForbidden();
    }

    public function test_versi_aplikasi_v040(): void
    {
        $this->assertSame('0.7.1', config('awandesa.versi'));
    }
}
