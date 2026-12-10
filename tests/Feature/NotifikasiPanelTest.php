<?php

namespace Tests\Feature;

use App\Models\PeminjamanAset;
use App\Models\Pengaduan;
use App\Models\PengaturanDesa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Lonceng notifikasi v0.7.1: pengaduan baru dan aset terlambat
 * hanya untuk pemegang izinnya, update tersedia hanya admin
 * bila rilis resmi lebih baru terdeteksi.
 */
class NotifikasiPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        PengaturanDesa::factory()->terpasang()->create();
    }

    public function test_admin_melihat_pengaduan_baru_dan_aset_terlambat(): void
    {
        Pengaduan::factory()->count(2)->create(['status' => 'baru']);
        Pengaduan::factory()->create(['status' => 'selesai']);
        PeminjamanAset::factory()->create([
            'tanggal_rencana_kembali' => now('Asia/Jakarta')->subDays(3)->toDateString(),
            'tanggal_kembali' => null,
        ]);
        PeminjamanAset::factory()->create([
            'tanggal_rencana_kembali' => now('Asia/Jakarta')->addDays(3)->toDateString(),
            'tanggal_kembali' => null,
        ]);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/admin')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('notifikasi.total', 3)
                ->where('notifikasi.items.0.jenis', 'pengaduan')
                ->where('notifikasi.items.1.jenis', 'aset-terlambat'));
    }

    public function test_tanpa_izin_tidak_dibocorkan_dan_kosong_jujur(): void
    {
        Pengaduan::factory()->create(['status' => 'baru']);
        $operator = User::factory()->operator()->create();
        $this->actingAs($operator)->get('/admin')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('notifikasi.total', 0)
                ->where('notifikasi.items', []));
    }

    public function test_update_tersedia_bila_rilis_resmi_lebih_baru(): void
    {
        config(['awandesa.update_cek_paksa' => true]);
        Http::fake(['*' => Http::response(['tag_name' => 'v9.9.9'])]);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/admin')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('notifikasi.total', 1)
                ->where('notifikasi.items.0.jenis', 'update')
                ->where('notifikasi.items.0.href', '/admin/pengaturan/update'));
    }
}
