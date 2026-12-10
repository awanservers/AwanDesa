<?php

namespace Tests\Feature;

use App\Models\AsetDesa;
use App\Models\PeminjamanAset;
use App\Models\Pengaduan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Perbaikan QA akun v0.7.4: menu Kategori Master tidak lagi ikut
 * tampil untuk Operator Website, halaman 403/404 bermerek dengan
 * jalan keluar, dan beranda operator Pengaduan/Inventaris
 * menampilkan ringkasan modulnya.
 */
class QaAkunV075Test extends TestCase
{
    use RefreshDatabase;

    public function test_operator_website_tidak_melihat_izin_kategori(): void
    {
        $this->withoutVite();
        $website = User::factory()->denganPeran('operator-website')->create();

        $this->assertNotContains('kategori.lihat', $website->izinEfektif());
        $this->actingAs($website)->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.izin', fn ($izin) => ! collect($izin)->contains('kategori.lihat')
                    && collect($izin)->contains('pengaturan.lihat')));
    }

    public function test_403_bermerek_dengan_jalan_keluar(): void
    {
        $this->withoutVite();
        $operator = User::factory()->denganPeran('operator-pengaduan')->create();

        $this->actingAs($operator)->get('/admin/pengaturan/akun')
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Kesalahan/Dilarang')
                ->where('sudah_login', true));
    }

    public function test_404_bermerek_dengan_jalan_keluar(): void
    {
        $this->withoutVite();
        $operator = User::factory()->denganPeran('operator-pengaduan')->create();

        $this->actingAs($operator)->get('/admin/alamat-ngawur')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Kesalahan/TidakDitemukan')
                ->where('sudah_login', true));
    }

    public function test_beranda_operator_pengaduan_menampilkan_modulnya(): void
    {
        $this->withoutVite();
        Pengaduan::factory()->count(2)->create(['status' => Pengaduan::STATUS_BARU]);
        Pengaduan::factory()->create(['status' => Pengaduan::STATUS_DIPROSES]);
        $operator = User::factory()->denganPeran('operator-pengaduan')->create();

        $this->actingAs($operator)->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Beranda')
                ->where('modul.pengaduan.baru', 2)
                ->where('modul.pengaduan.diproses', 1)
                ->where('modul.pengaduan.selesai', 0)
                ->where('modul.inventaris', null));
    }

    public function test_beranda_operator_inventaris_menampilkan_modulnya(): void
    {
        $this->withoutVite();
        $aset = AsetDesa::factory()->create(['jumlah' => 10]);
        AsetDesa::factory()->create(['jumlah' => 5]);
        PeminjamanAset::factory()->create([
            'aset_desa_id' => $aset->id,
            'jumlah' => 3,
            'tanggal_rencana_kembali' => now('Asia/Jakarta')->subDay()->toDateString(),
            'tanggal_kembali' => null,
        ]);
        $operator = User::factory()->denganPeran('operator-inventaris')->create();

        $this->actingAs($operator)->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Beranda')
                ->where('modul.inventaris.total_aset', 2)
                ->where('modul.inventaris.total_unit', 15)
                ->where('modul.inventaris.dipinjam', 3)
                ->where('modul.inventaris.terlambat', 1)
                ->where('modul.pengaduan', null));
    }
}
