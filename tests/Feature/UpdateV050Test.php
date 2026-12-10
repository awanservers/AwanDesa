<?php

namespace Tests\Feature;

use App\Models\AsetDesa;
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
 * Uji update dari keadaan v0.4.2 (pengaduan + log aktivitas, belum
 * ada inventaris) ke v0.5.0 lewat jalur yang sama dengan paket
 * update bertanda tangan: migrasi aditif tabel aset_desa lalu
 * sinkronisasi katalog UpdateService, tanpa db:seed. Izin dan
 * peran inventaris harus tersinkron, tetapi pemegang peran lama
 * tidak otomatis mendapat akses inventaris (nilai aset sensitif,
 * panel saja); data lama utuh.
 */
class UpdateV050Test extends TestCase
{
    use RefreshDatabase;

    /** Migrasi v0.5.0 untuk digulung balik saat membangun fixture. */
    private const MIGRASI_V050 = 'database/migrations/2026_12_10_070000_create_aset_desa_table.php';

    /**
     * Migrasi kategori OpenSID v0.6.0: ikut digulung balik lebih
     * dulu agar catatannya hilang dari tabel migrations dan
     * jalur update menjalankannya lagi sesudah tabel aset_desa
     * dibuat ulang (kalau tidak, kolom pencatatan tidak kembali).
     */
    private const MIGRASI_V060 = 'database/migrations/2026_12_10_210000_kategori_inventaris_opensid.php';

    /** Migrasi peminjaman v0.7.1: digulung balik paling dulu (FK aset). */
    private const MIGRASI_V070 = 'database/migrations/2026_12_10_220000_create_peminjaman_aset_table.php';

    private User $admin;

    private User $operatorSurat;

    private Penduduk $penduduk;

    private Pengaduan $pengaduan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /**
     * Bangun fixture desa v0.4.2: data lama terisi (termasuk
     * pengaduan), lalu migrasi v0.5.0 digulung balik dan
     * izin/peran inventaris dihapus (database v0.4.2 sungguhan
     * belum mengenalnya sama sekali).
     */
    private function buatFixtureV042(): void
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
            'versi_terpasang' => '0.4.2',
        ]);
        $this->penduduk = Penduduk::factory()->create([
            'nik' => '3201014912000001',
            'nama' => 'Siti Warga Lama',
            'status_aktif' => 'aktif',
        ]);
        $this->pengaduan = Pengaduan::factory()->create([
            'nama' => 'Budi Pengadu',
            'hp' => '+6281234567890',
            'kategori' => 'infrastruktur',
            'judul' => 'Jalan berlubang',
            'status' => Pengaduan::STATUS_DIPROSES,
        ]);
        KatalogJenisSurat::sinkronkan();
        $this->assertSame(8, JenisSurat::count());

        foreach ([self::MIGRASI_V070, self::MIGRASI_V060, self::MIGRASI_V050] as $path) {
            $kode = Artisan::call('migrate:rollback', [
                '--path' => $path,
                '--force' => true,
            ]);
            $this->assertSame(0, $kode, Artisan::output());
        }

        // Rollback migrasi inventaris tidak menghapus izin/perannya;
        // database v0.4.2 belum mengenal izin inventaris sama sekali.
        Permission::query()->where('name', 'like', 'inventaris.%')->delete();
        Role::where('name', 'operator-inventaris')->delete();

        // Keadaan benar-benar v0.4.2 sebelum update.
        $this->assertFalse(Schema::hasTable('aset_desa'));
        $this->assertDatabaseMissing('permissions', ['name' => 'inventaris.lihat']);
        $this->assertDatabaseMissing('roles', ['name' => 'operator-inventaris']);
        $this->operatorSurat->refresh()->load(['roles.permissions', 'permissions']);
        $this->assertFalse($this->operatorSurat->can('inventaris.lihat'));
    }

    /** Jalur update v0.5.0: migrasi, lalu sinkronisasi katalog. */
    private function jalankanUpdateV050(): void
    {
        $kode = Artisan::call('migrate', ['--force' => true]);
        $this->assertSame(0, $kode, Artisan::output());
        // UpdateService::jalankanMigrasi memanggil sinkronisasi ini
        // sesudah migrasi; jalur update tidak menjalankan db:seed.
        KatalogIzin::sinkronkan(paksa: true);
        KategoriReferensi::sinkronkan();
        KatalogJenisSurat::sinkronkan();
    }

    public function test_update_dari_v042_skema_izin_dan_data_lama_utuh(): void
    {
        $this->buatFixtureV042();
        $this->jalankanUpdateV050();

        $this->assertTrue(Schema::hasTable('aset_desa'));
        foreach ([
            'kode', 'nama', 'kategori', 'pencatatan', 'jumlah', 'satuan',
            'kondisi',
            'lokasi', 'penanggung_jawab', 'tahun_perolehan',
            'sumber_perolehan', 'nilai_perolehan', 'foto_path',
            'keterangan', 'status', 'alasan_penghapusan',
            'tanggal_penghapusan',
        ] as $kolom) {
            $this->assertTrue(Schema::hasColumn('aset_desa', $kolom), $kolom);
        }
        // Tabel inventaris mulai kosong; tidak ada aset karangan.
        $this->assertSame(0, AsetDesa::count());

        // Pengaturan dan data lama lain utuh.
        $pengaturan = PengaturanDesa::current();
        $this->assertSame('Persemakmuran', $pengaturan->nama_desa);
        $this->assertSame('Kepala Desa Lama', $pengaturan->nama_kepala_desa);
        $this->assertSame('persemakmuran@desa.id', $pengaturan->email);
        $this->assertDatabaseHas('penduduk', [
            'id' => $this->penduduk->id,
            'nik' => '3201014912000001',
            'nama' => 'Siti Warga Lama',
        ]);
        $this->assertDatabaseHas('pengaduan', [
            'id' => $this->pengaduan->id,
            'judul' => 'Jalan berlubang',
            'status' => Pengaduan::STATUS_DIPROSES,
        ]);
        $this->assertSame(8, JenisSurat::count());
        $this->assertDatabaseHas('users', ['username' => 'admin.desa']);
        $this->assertDatabaseHas('users', ['username' => 'operator.surat']);

        // Izin dan peran inventaris tersinkron tanpa seeder.
        foreach ([
            'inventaris.lihat', 'inventaris.tambah', 'inventaris.ubah',
            'inventaris.hapus', 'inventaris.ekspor',
        ] as $izin) {
            $this->assertDatabaseHas('permissions', ['name' => $izin]);
        }
        $this->assertDatabaseHas('roles', ['name' => 'operator-inventaris']);
        $this->assertSame(count(KatalogIzin::semua()), Permission::count());
        $this->assertSame(count(KatalogIzin::peran()), Role::count());

        // Nilai aset sensitif: pemegang peran lama TIDAK otomatis
        // mendapat akses inventaris sesudah update; admin dapat.
        $this->operatorSurat->refresh()->load(['roles.permissions', 'permissions']);
        foreach (['lihat', 'tambah', 'ubah', 'hapus', 'ekspor'] as $aksi) {
            $this->assertFalse(
                $this->operatorSurat->can("inventaris.{$aksi}"),
                "inventaris.{$aksi}"
            );
        }
        $this->admin->refresh()->load(['roles.permissions', 'permissions']);
        foreach (['lihat', 'tambah', 'ubah', 'hapus', 'ekspor'] as $aksi) {
            $this->assertTrue(
                $this->admin->can("inventaris.{$aksi}"),
                "inventaris.{$aksi}"
            );
        }

        // Update ulang tidak menggandakan apa pun.
        $this->jalankanUpdateV050();
        $this->assertSame(count(KatalogIzin::semua()), Permission::count());
        $this->assertSame(count(KatalogIzin::peran()), Role::count());
        $this->assertSame(8, JenisSurat::count());
        $this->assertSame(1, Penduduk::count());
        $this->assertSame(1, Pengaduan::count());
        $this->assertSame(0, AsetDesa::count());
    }

    public function test_setelah_update_panel_inventaris_jalan_dan_tidak_tampil_publik(): void
    {
        $this->buatFixtureV042();
        $this->jalankanUpdateV050();

        // Panel inventaris: admin dapat membuka dan menambah aset,
        // operator peran lama tanpa izin inventaris ditolak.
        $this->actingAs($this->admin)->get('/admin/inventaris')->assertOk();
        $this->operatorSurat->refresh()->load(['roles.permissions', 'permissions']);
        $this->actingAs($this->operatorSurat)
            ->get('/admin/inventaris')
            ->assertForbidden();

        $this->actingAs($this->admin)->post('/admin/inventaris', [
            'kode' => 'ast-001',
            'nama' => 'Laptop kantor desa',
            'kategori' => 'peralatan_mesin',
            'pencatatan' => 'massal',
            'jumlah' => 2,
            'satuan' => 'unit',
            'kondisi' => 'baik',
            'lokasi' => 'Kantor desa',
            'penanggung_jawab' => 'Sekretaris Desa',
            'tahun_perolehan' => 2024,
            'sumber_perolehan' => 'APBDes',
            'nilai_perolehan' => 15000000,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('aset_desa', [
            'kode' => 'AST-001',
            'nama' => 'Laptop kantor desa',
            'nilai_perolehan' => 15000000,
            'status' => AsetDesa::STATUS_AKTIF,
        ]);

        // Inventaris panel saja: tidak ada rute publiknya, dan aset
        // beserta nilainya tidak muncul di beranda maupun sitemap.
        $this->get('/inventaris')->assertNotFound();
        $this->get('/')
            ->assertOk()
            ->assertDontSee('Laptop kantor desa')
            ->assertDontSee('AST-001');
        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertDontSee('inventaris');
    }

    public function test_versi_aplikasi_v050(): void
    {
        $this->assertSame('0.7.1', config('awandesa.versi'));
    }
}
