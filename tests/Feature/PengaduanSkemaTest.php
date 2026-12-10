<?php

namespace Tests\Feature;

use App\Models\Pengaduan;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\KatalogIzin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Task 2 v0.4.0: skema pengaduan warga dan izin modul pengaduan,
 * termasuk sinkronisasi izin pada instalasi lama yang update/restore
 * tanpa menjalankan seeder.
 */
class PengaduanSkemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_tabel_dan_kolom_pengaduan_tersedia(): void
    {
        $this->assertTrue(Schema::hasTable('pengaduan'));
        $this->assertTrue(Schema::hasColumns('pengaduan', [
            'nama', 'hp', 'kategori', 'judul', 'isi', 'foto_path',
            'status', 'catatan_internal', 'created_at', 'updated_at',
        ]));
    }

    public function test_pengaduan_baru_status_baru_dan_foto_boleh_kosong(): void
    {
        $pengaduan = Pengaduan::create([
            'nama' => 'Warga Satu',
            'hp' => '+6281234567890',
            'kategori' => 'infrastruktur',
            'judul' => 'Jalan rusak',
            'isi' => 'Jalan di RT 01 berlubang.',
        ]);

        $this->assertSame(Pengaduan::STATUS_BARU, $pengaduan->status);
        $this->assertNull($pengaduan->foto_path);
        $this->assertNull($pengaduan->catatan_internal);
        $this->assertSame('Infrastruktur', $pengaduan->labelKategori());
        $this->assertSame('Baru', $pengaduan->labelStatus());
    }

    public function test_kategori_dan_status_baku_sesuai_spesifikasi(): void
    {
        $this->assertSame(
            ['infrastruktur', 'kebersihan', 'keamanan', 'pelayanan', 'lainnya'],
            array_keys(Pengaduan::KATEGORI),
        );
        $this->assertSame(
            ['baru', 'diproses', 'selesai'],
            array_keys(Pengaduan::STATUS),
        );
    }

    public function test_scope_baru_hanya_pengaduan_baru(): void
    {
        Pengaduan::factory()->create(['status' => Pengaduan::STATUS_BARU]);
        Pengaduan::factory()->create(['status' => Pengaduan::STATUS_DIPROSES]);
        Pengaduan::factory()->create(['status' => Pengaduan::STATUS_SELESAI]);

        $this->assertSame(1, Pengaduan::baru()->count());
    }

    public function test_migrasi_pengaduan_aman_dijalankan_ulang(): void
    {
        // Regresi update terputus di MySQL: DDL implicit commit,
        // jadi tabel yang sudah terbuat tidak ikut rollback dan
        // migrasi yang diulang tidak boleh gagal "table already
        // exists". Data yang sudah ada tidak hilang.
        $pengaduan = Pengaduan::factory()->create();

        $migrasi = require database_path(
            'migrations/2026_12_10_050000_create_pengaduan_table.php',
        );
        $migrasi->up();
        $migrasi->up();

        $this->assertTrue(Schema::hasTable('pengaduan'));
        $this->assertDatabaseHas('pengaduan', ['id' => $pengaduan->id]);
        $this->assertDatabaseHas('permissions', ['name' => 'pengaduan.lihat']);
        $this->assertSame(count(KatalogIzin::semua()), Permission::count());
    }

    public function test_down_migrasi_pengaduan_aman_di_ulang_dan_up_lagi(): void
    {
        $migrasi = require database_path(
            'migrations/2026_12_10_050000_create_pengaduan_table.php',
        );
        $migrasi->down();
        // Down kedua (tabel sudah hilang) juga aman.
        $migrasi->down();
        $this->assertFalse(Schema::hasTable('pengaduan'));

        $migrasi->up();
        $this->assertTrue(Schema::hasTable('pengaduan'));
    }

    public function test_modul_pengaduan_di_katalog_dan_paket_operator_pengaduan(): void
    {
        foreach (['pengaduan.lihat', 'pengaduan.ubah'] as $izin) {
            $this->assertContains($izin, KatalogIzin::semua());
        }
        // Pengaduan dibuat warga lewat form publik, jadi tidak ada
        // izin tambah; hapus ada untuk membersihkan spam (v0.4.1).
        $this->assertNotContains('pengaduan.tambah', KatalogIzin::semua());
        $this->assertContains('pengaduan.hapus', KatalogIzin::semua());
        $this->assertFalse(KatalogIzin::khususAdmin('pengaduan.lihat'));
        $this->assertContains('operator-pengaduan', KatalogIzin::peran());

        $operator = User::factory()->denganPeran('operator-pengaduan')->create();
        $this->assertTrue($operator->can('pengaduan.lihat'));
        $this->assertTrue($operator->can('pengaduan.ubah'));
        // Data pengadu sensitif: paket tidak membuka modul lain.
        $this->assertFalse($operator->can('penduduk.lihat'));
        $this->assertFalse($operator->can('konten.lihat'));

        $admin = User::factory()->admin()->create();
        $this->assertTrue($admin->can('pengaduan.lihat'));
        $this->assertTrue($admin->can('pengaduan.ubah'));

        // Operator polos dan paket peran lama tidak otomatis
        // mendapat akses data pengadu saat update.
        $polos = User::factory()->operator()->create();
        $this->assertFalse($polos->can('pengaduan.lihat'));
        foreach (['operator-kependudukan', 'operator-surat', 'operator-website'] as $peran) {
            $lama = User::factory()->denganPeran($peran)->create();
            $this->assertFalse($lama->can('pengaduan.lihat'), "{$peran} tidak boleh otomatis bisa pengaduan.lihat");
        }
    }

    public function test_sinkronisasi_update_dari_versi_lama_tanpa_seeder(): void
    {
        // Simulasikan database v0.3.8: izin dan peran pengaduan belum
        // ada. Jalur update (UpdateService) dan restore
        // (BackupService) memanggil sinkronisasi paksa ini sesudah
        // migrasi, tanpa db:seed.
        Permission::query()->where('name', 'like', 'pengaduan.%')->delete();
        Role::query()->where('name', 'operator-pengaduan')->delete();
        $this->assertDatabaseMissing('permissions', ['name' => 'pengaduan.lihat']);
        $this->assertDatabaseMissing('roles', ['name' => 'operator-pengaduan']);

        KatalogIzin::sinkronkan(paksa: true);

        foreach (['pengaduan.lihat', 'pengaduan.ubah'] as $izin) {
            $this->assertDatabaseHas('permissions', ['name' => $izin]);
        }
        $peran = Role::where('name', 'operator-pengaduan')->firstOrFail();
        $this->assertSame(
            ['pengaduan.hapus', 'pengaduan.lihat', 'pengaduan.ubah'],
            $peran->permissions->pluck('name')->sort()->values()->all(),
        );

        // Idempoten: sinkronisasi berikutnya tidak menggandakan.
        KatalogIzin::sinkronkan(paksa: true);
        $this->assertSame(count(KatalogIzin::semua()), Permission::count());
        $this->assertSame(count(KatalogIzin::peran()), Role::count());
    }
}
