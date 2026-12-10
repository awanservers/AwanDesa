<?php

namespace Tests\Feature;

use App\Models\PengaturanDesa;
use App\Models\User;
use App\Support\KategoriReferensi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Tab menu panjang (Pengaturan Desa, Wilayah, Kategori Master,
 * Akun): tab aktif datang dari query ?tab= agar bisa ditautkan,
 * nilai tidak dikenal jatuh ke tab bawaan.
 */
class TabMenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_tab_pengaturan_desa_dari_query(): void
    {
        $this->withoutVite();
        PengaturanDesa::factory()->terpasang()->create();
        $admin = User::factory()->admin()->create();

        foreach (['identitas', 'kop', 'keamanan', 'publik'] as $tab) {
            $this->actingAs($admin)->get("/admin/pengaturan/desa?tab={$tab}")
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('Pengaturan/Desa')->where('tab', $tab));
        }
        $this->actingAs($admin)->get('/admin/pengaturan/desa?tab=ngawur')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('tab', 'identitas'));
        $this->actingAs($admin)->get('/admin/pengaturan/desa')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('tab', 'identitas'));
    }

    public function test_tab_wilayah_dari_query(): void
    {
        $this->withoutVite();
        PengaturanDesa::factory()->terpasang()->create();
        $admin = User::factory()->admin()->create();

        foreach (['dusun', 'rw', 'rt'] as $tab) {
            $this->actingAs($admin)->get("/admin/wilayah?tab={$tab}")
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('Wilayah/Index')->where('tab', $tab));
        }
        $this->actingAs($admin)->get('/admin/wilayah?tab=ngawur')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('tab', 'dusun'));
    }

    public function test_tab_kategori_master_dari_query(): void
    {
        $this->withoutVite();
        PengaturanDesa::factory()->terpasang()->create();
        $admin = User::factory()->admin()->create();
        $bawaan = array_key_first(KategoriReferensi::LABEL);
        $lain = array_key_last(KategoriReferensi::LABEL);

        $this->actingAs($admin)->get("/admin/pengaturan/kategori?tab={$lain}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengaturan/Kategori')->where('tab', $lain));
        $this->actingAs($admin)->get('/admin/pengaturan/kategori?tab=ngawur')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('tab', $bawaan));
    }

    public function test_tab_akun_dari_query(): void
    {
        $this->withoutVite();
        PengaturanDesa::factory()->terpasang()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/admin/pengaturan/akun?tab=peran')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengaturan/Akun')->where('tab', 'peran'));
        $this->actingAs($admin)->get('/admin/pengaturan/akun?tab=ngawur')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('tab', 'daftar'));
    }
}
