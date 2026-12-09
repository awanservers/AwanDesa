<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HalamanTidakDitemukanTest extends TestCase
{
    use RefreshDatabase;

    public function test_alamat_tidak_dikenal_tamu_mendapat_404_bermerek_ke_login(): void
    {
        $this->withoutVite();

        $this->get('/alamat-yang-tidak-ada')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Kesalahan/TidakDitemukan')
                ->where('sudah_login', false));
    }

    public function test_alamat_tidak_dikenal_pengguna_login_mendapat_404_bermerek_ke_beranda(): void
    {
        $this->withoutVite();

        $this->actingAs(User::factory()->admin()->create())
            ->get('/alamat-yang-tidak-ada')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Kesalahan/TidakDitemukan')
                ->where('sudah_login', true));
    }

    public function test_abort_404_dari_controller_memakai_halaman_yang_sama(): void
    {
        $this->withoutVite();

        // Tanpa berkas token, pemulihan admin menjawab abort(404);
        // halamannya harus sama dengan 404 alamat tidak dikenal.
        $this->get('/pemulihan-admin')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Kesalahan/TidakDitemukan')
                ->where('sudah_login', false));
    }

    public function test_permintaan_json_tetap_404_json_bukan_halaman(): void
    {
        $this->withoutVite();

        $this->getJson('/alamat-yang-tidak-ada')
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json');
    }
}
