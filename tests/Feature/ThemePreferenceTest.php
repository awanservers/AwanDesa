<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use InvalidArgumentException;
use Tests\TestCase;

class ThemePreferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_tema_adalah_light_dan_pilihan_tersimpan(): void
    {
        $user = User::factory()->create();

        $this->assertSame('light', $user->fresh()->tema);

        // Toggle tetap jalan dua arah dan tersimpan per akun.
        $this->actingAs($user)
            ->patch('/admin/pengaturan/tema', ['tema' => 'dark'])
            ->assertRedirect();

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

        $this->assertSame('light', $user->fresh()->tema);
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

    public function test_migrasi_default_light_tidak_mengubah_akun_lama(): void
    {
        $gelap = User::factory()->create(['tema' => 'dark']);
        $terang = User::factory()->create(['tema' => 'light']);

        $migrasi = require database_path(
            'migrations/2026_12_11_100000_tema_default_light.php'
        );

        // Simulasi skema v0.8.0 (default dark), lalu update dua kali:
        // baris lama tidak berubah dan migrasi idempoten.
        $migrasi->down();
        $migrasi->up();
        $migrasi->up();

        $this->assertSame('dark', $gelap->fresh()->tema);
        $this->assertSame('light', $terang->fresh()->tema);

        // Baris baru tanpa menyebut tema memakai DEFAULT kolom: light.
        DB::table('users')->insert([
            'name' => 'Akun Baru Tanpa Tema',
            'email' => 'tanpa-tema@contoh.test',
            'password' => 'bukan-kata-sandi-asli',
        ]);

        $this->assertSame(
            'light',
            DB::table('users')
                ->where('email', 'tanpa-tema@contoh.test')
                ->value('tema')
        );
    }

    public function test_fallback_tanpa_preferensi_adalah_light(): void
    {
        $this->withoutVite();

        // Tamu tanpa preferensi akun: skrip awal app.blade.php jatuh
        // ke light dan html tidak dimulai dengan kelas dark.
        $respons = $this->get('/login')->assertOk();

        $respons->assertSee("tema = 'light';", false);
        $respons->assertDontSee('class="dark"', false);
    }
}
