<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use InvalidArgumentException;
use Tests\TestCase;

class ThemePreferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_tema_adalah_dark_dan_pilihan_tersimpan(): void
    {
        $user = User::factory()->create();

        $this->assertSame('dark', $user->fresh()->tema);

        $this->actingAs($user)
            ->patch('/admin/pengaturan/tema', ['tema' => 'light'])
            ->assertRedirect();

        $this->assertSame('light', $user->fresh()->tema);
    }

    public function test_tema_tidak_valid_ditolak(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch('/admin/pengaturan/tema', ['tema' => 'ungu'])
            ->assertSessionHasErrors('tema');

        $this->assertSame('dark', $user->fresh()->tema);
    }

    public function test_tamu_tidak_bisa_mengubah_tema(): void
    {
        $this->patch('/admin/pengaturan/tema', ['tema' => 'light'])
            ->assertRedirect('/login');
    }

    public function test_tema_akun_dibagikan_ke_inertia(): void
    {
        $this->withoutVite();
        $user = User::factory()->create(['tema' => 'light']);

        $this->actingAs($user)->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Beranda')
                ->where('auth.user.tema', 'light'));
    }

    public function test_tamu_tidak_punya_tema_akun_di_props(): void
    {
        $this->withoutVite();

        // Beranda panel terproteksi; halaman login menerima auth.user null.
        $this->get('/admin')->assertRedirect('/login');
        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Login')
                ->where('auth.user', null));
    }

    public function test_model_menolak_tema_di_luar_light_dark(): void
    {
        $this->expectException(InvalidArgumentException::class);

        User::factory()->create(['tema' => 'ungu']);
    }
}
