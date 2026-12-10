<?php

namespace Tests\Feature;

use App\Models\AsetDesa;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\KatalogIzin;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Task 1 v0.5.0: skema inventaris aset desa dan izin modul
 * inventaris, termasuk sinkronisasi izin pada instalasi lama yang
 * update/restore tanpa menjalankan seeder. Inventaris panel saja,
 * tidak tampil publik; nilai aset tidak diiklankan ke warga.
 */
class InventarisSkemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_tabel_dan_kolom_aset_desa_tersedia(): void
    {
        $this->assertTrue(Schema::hasTable('aset_desa'));
        $this->assertTrue(Schema::hasColumns('aset_desa', [
            'kode', 'nama', 'kategori', 'pencatatan', 'jumlah', 'satuan', 'kondisi',
            'lokasi', 'penanggung_jawab', 'tahun_perolehan',
            'sumber_perolehan', 'nilai_perolehan', 'foto_path',
            'keterangan', 'status', 'alasan_penghapusan',
            'tanggal_penghapusan', 'created_at', 'updated_at',
        ]));
    }

    public function test_aset_baru_aktif_baik_dan_foto_boleh_kosong(): void
    {
        $aset = AsetDesa::create([
            'kode' => 'AST-001',
            'nama' => 'Laptop kantor desa',
            'kategori' => 'peralatan_mesin',
        ]);

        $this->assertSame(AsetDesa::STATUS_AKTIF, $aset->status);
        $this->assertSame(AsetDesa::PENCATATAN_SATUAN, $aset->pencatatan);
        $this->assertSame('Satuan', $aset->labelPencatatan());
        $this->assertSame(AsetDesa::KONDISI_BAIK, $aset->kondisi);
        $this->assertSame(1, $aset->jumlah);
        $this->assertSame('unit', $aset->satuan);
        $this->assertSame(0, $aset->nilai_perolehan);
        $this->assertNull($aset->foto_path);
        $this->assertNull($aset->alasan_penghapusan);
        $this->assertNull($aset->tanggal_penghapusan);
        $this->assertSame('Peralatan dan Mesin', $aset->labelKategori());
        $this->assertSame('Baik', $aset->labelKondisi());
        $this->assertSame('Aktif', $aset->labelStatus());
    }

    public function test_kategori_kondisi_dan_status_baku_sesuai_spesifikasi(): void
    {
        $this->assertSame(
            [
                'tanah', 'peralatan_mesin', 'gedung_bangunan',
                'jalan_irigasi_jaringan', 'aset_tetap_lainnya',
                'konstruksi_dalam_pengerjaan',
            ],
            array_keys(AsetDesa::KATEGORI),
        );
        $this->assertSame(
            ['baik', 'rusak_ringan', 'rusak_berat'],
            array_keys(AsetDesa::KONDISI),
        );
        $this->assertSame(
            ['aktif', 'dihapuskan'],
            array_keys(AsetDesa::STATUS),
        );
        $this->assertSame(
            ['satuan', 'massal'],
            array_keys(AsetDesa::PENCATATAN),
        );
        // Kategori terkunci selalu satuan; peralatan_mesin dan
        // aset_tetap_lainnya mengikuti pencatatan yang dipilih.
        foreach (AsetDesa::KATEGORI_TERKUNCI_SATUAN as $kategori) {
            $this->assertTrue(AsetDesa::satuan($kategori, 'massal'), $kategori);
        }
        $this->assertTrue(AsetDesa::satuan('peralatan_mesin', 'satuan'));
        $this->assertFalse(AsetDesa::satuan('peralatan_mesin', 'massal'));
        $this->assertFalse(AsetDesa::satuan('aset_tetap_lainnya', 'massal'));
    }

    public function test_kode_dinormalisasi_dan_unik_tidak_peka_huruf(): void
    {
        $aset = AsetDesa::create([
            'kode' => '  ast-001 ',
            'nama' => 'Meja kantor',
            'kategori' => 'peralatan_mesin',
        ]);

        // Kode tersimpan ternormalisasi huruf besar, jadi keunikan
        // tidak peka huruf besar/kecil di semua database (SQLite
        // uniknya peka huruf, MySQL collation-nya tidak).
        $this->assertSame('AST-001', $aset->kode);
        $this->assertSame('AST-001', AsetDesa::normalisasiKode(' ast-001 '));

        $this->expectException(QueryException::class);
        AsetDesa::create([
            'kode' => 'Ast-001',
            'nama' => 'Meja lain',
            'kategori' => 'peralatan_mesin',
        ]);
    }

    public function test_scope_aktif_hanya_aset_aktif(): void
    {
        AsetDesa::factory()->create(['status' => AsetDesa::STATUS_AKTIF]);
        AsetDesa::factory()->dihapuskan()->create();

        $this->assertSame(1, AsetDesa::aktif()->count());
        $this->assertSame(1, AsetDesa::dihapuskan()->count());
    }

    public function test_factory_dihapuskan_mengisi_alasan_dan_tanggal(): void
    {
        $aset = AsetDesa::factory()->dihapuskan()->create();

        $this->assertSame(AsetDesa::STATUS_DIHAPUSKAN, $aset->status);
        $this->assertSame('Dihapuskan', $aset->labelStatus());
        $this->assertNotNull($aset->alasan_penghapusan);
        $this->assertNotNull($aset->tanggal_penghapusan);
    }

    public function test_migrasi_aset_desa_aman_dijalankan_ulang(): void
    {
        // Regresi update terputus di MySQL: DDL implicit commit,
        // jadi tabel yang sudah terbuat tidak ikut rollback dan
        // migrasi yang diulang tidak boleh gagal "table already
        // exists". Data yang sudah ada tidak hilang.
        $aset = AsetDesa::factory()->create();

        $migrasi = require database_path(
            'migrations/2026_12_10_070000_create_aset_desa_table.php',
        );
        $migrasi->up();
        $migrasi->up();

        $this->assertTrue(Schema::hasTable('aset_desa'));
        $this->assertDatabaseHas('aset_desa', ['id' => $aset->id]);
        $this->assertDatabaseHas('permissions', ['name' => 'inventaris.lihat']);
        $this->assertSame(count(KatalogIzin::semua()), Permission::count());
    }

    public function test_down_migrasi_aset_desa_aman_di_ulang_dan_up_lagi(): void
    {
        // Tabel peminjaman v0.7.0 ber-FK ke aset_desa, turun dulu.
        $pinjam = require database_path(
            'migrations/2026_12_10_220000_create_peminjaman_aset_table.php',
        );
        $pinjam->down();
        $migrasi = require database_path(
            'migrations/2026_12_10_070000_create_aset_desa_table.php',
        );
        $migrasi->down();
        // Down kedua (tabel sudah hilang) juga aman.
        $migrasi->down();
        $this->assertFalse(Schema::hasTable('aset_desa'));

        $migrasi->up();
        $pinjam->up();
        $this->assertTrue(Schema::hasTable('aset_desa'));
        $this->assertTrue(Schema::hasTable('peminjaman_aset'));
    }

    public function test_modul_inventaris_di_katalog_dan_paket_operator_inventaris(): void
    {
        foreach ([
            'inventaris.lihat', 'inventaris.tambah', 'inventaris.ubah',
            'inventaris.hapus', 'inventaris.ekspor',
        ] as $izin) {
            $this->assertContains($izin, KatalogIzin::semua());
        }
        $this->assertFalse(KatalogIzin::khususAdmin('inventaris.lihat'));
        $this->assertContains('operator-inventaris', KatalogIzin::peran());

        $operator = User::factory()->denganPeran('operator-inventaris')->create();
        $this->assertTrue($operator->can('inventaris.lihat'));
        $this->assertTrue($operator->can('inventaris.tambah'));
        $this->assertTrue($operator->can('inventaris.ubah'));
        $this->assertTrue($operator->can('inventaris.ekspor'));
        // Hapus permanen tidak masuk paket: tetap admin atau izin
        // manual, mengikuti pola paket peran lain.
        $this->assertFalse($operator->can('inventaris.hapus'));
        // Nilai aset sensitif: paket tidak membuka modul lain.
        $this->assertFalse($operator->can('penduduk.lihat'));
        $this->assertFalse($operator->can('pengaduan.lihat'));

        $admin = User::factory()->admin()->create();
        $this->assertTrue($admin->can('inventaris.lihat'));
        $this->assertTrue($admin->can('inventaris.hapus'));
        $this->assertTrue($admin->can('inventaris.ekspor'));

        // Operator polos dan paket peran lama tidak otomatis
        // mendapat akses inventaris saat update.
        $polos = User::factory()->operator()->create();
        $this->assertFalse($polos->can('inventaris.lihat'));
        foreach ([
            'operator-kependudukan', 'operator-surat',
            'operator-website', 'operator-pengaduan',
        ] as $peran) {
            $lama = User::factory()->denganPeran($peran)->create();
            $this->assertFalse($lama->can('inventaris.lihat'), "{$peran} tidak boleh otomatis bisa inventaris.lihat");
        }
    }

    public function test_sinkronisasi_update_dari_versi_lama_tanpa_seeder(): void
    {
        // Simulasikan database v0.4.2: izin dan peran inventaris
        // belum ada. Jalur update (UpdateService) dan restore
        // (BackupService) memanggil sinkronisasi paksa ini sesudah
        // migrasi, tanpa db:seed.
        Permission::query()->where('name', 'like', 'inventaris.%')->delete();
        Role::query()->where('name', 'operator-inventaris')->delete();
        $this->assertDatabaseMissing('permissions', ['name' => 'inventaris.lihat']);
        $this->assertDatabaseMissing('roles', ['name' => 'operator-inventaris']);

        KatalogIzin::sinkronkan(paksa: true);

        foreach ([
            'inventaris.lihat', 'inventaris.tambah', 'inventaris.ubah',
            'inventaris.hapus', 'inventaris.ekspor',
        ] as $izin) {
            $this->assertDatabaseHas('permissions', ['name' => $izin]);
        }
        $peran = Role::where('name', 'operator-inventaris')->firstOrFail();
        $this->assertSame(
            [
                'inventaris.ekspor', 'inventaris.lihat',
                'inventaris.tambah', 'inventaris.ubah',
            ],
            $peran->permissions->pluck('name')->sort()->values()->all(),
        );

        // Idempoten: sinkronisasi berikutnya tidak menggandakan.
        KatalogIzin::sinkronkan(paksa: true);
        $this->assertSame(count(KatalogIzin::semua()), Permission::count());
        $this->assertSame(count(KatalogIzin::peran()), Role::count());
    }
}
