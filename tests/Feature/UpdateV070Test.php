<?php

namespace Tests\Feature;

use App\Models\AsetDesa;
use App\Models\PeminjamanAset;
use App\Models\PengaturanDesa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Uji update dari v0.6.1 (inventaris kategori OpenSID, belum ada
 * peminjaman) ke v0.7.1: migrasi aditif tabel peminjaman_aset,
 * data aset lama utuh, lalu pinjam-kembali jalan.
 */
class UpdateV070Test extends TestCase
{
    use RefreshDatabase;

    private const MIGRASI_V070 = 'database/migrations/2026_12_10_220000_create_peminjaman_aset_table.php';

    public function test_update_dari_v061_aset_utuh_dan_peminjaman_jalan(): void
    {
        $this->withoutVite();
        $this->travelTo('2026-12-10 10:00:00');
        $admin = User::factory()->admin()->create();
        PengaturanDesa::factory()->terpasang()->create([
            'versi_terpasang' => '0.6.1',
        ]);
        $aset = AsetDesa::factory()->create([
            'kode' => 'AST-LAPTOP-1',
            'nama' => 'Laptop kantor desa',
            'kategori' => 'peralatan_mesin',
            'pencatatan' => 'satuan',
            'jumlah' => 1,
            'status' => 'aktif',
        ]);

        // Keadaan v0.6.1: tabel peminjaman belum ada.
        $kode = Artisan::call('migrate:rollback', [
            '--path' => self::MIGRASI_V070,
            '--force' => true,
        ]);
        $this->assertSame(0, $kode, Artisan::output());
        $this->assertFalse(Schema::hasTable('peminjaman_aset'));
        $this->assertSame(1, AsetDesa::count());

        // Jalur update: migrasi saja, tanpa db:seed.
        $kode = Artisan::call('migrate', ['--force' => true]);
        $this->assertSame(0, $kode, Artisan::output());
        $this->assertTrue(Schema::hasTable('peminjaman_aset'));
        $this->assertDatabaseHas('aset_desa', [
            'id' => $aset->id,
            'kode' => 'AST-LAPTOP-1',
            'nama' => 'Laptop kantor desa',
        ]);

        // Migrasi aman diulang (update terputus di tengah).
        $kode = Artisan::call('migrate', ['--force' => true]);
        $this->assertSame(0, $kode, Artisan::output());

        $this->actingAs($admin)
            ->post("/admin/inventaris/{$aset->id}/pinjamkan", [
                'nama_peminjam' => 'Slamet Warga',
                'jumlah' => 1,
                'tanggal_pinjam' => '2026-12-10',
                'tanggal_rencana_kembali' => '2026-12-17',
                'keperluan' => 'Acara warga.',
            ])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, PeminjamanAset::count());
    }

    public function test_versi_aplikasi_v070(): void
    {
        $this->assertSame('0.7.1', config('awandesa.versi'));
    }
}
