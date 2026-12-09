<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_tamu_diarahkan_ke_login_dan_halaman_login_tampil(): void
    {
        $this->withoutVite();

        $this->get('/admin')->assertRedirect('/login');
        $this->get('/login')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));
    }

    public function test_login_dengan_username_berhasil(): void
    {
        $user = User::factory()->admin()->create([
            'username' => 'admin.desa',
            'password' => Hash::make('sandi-rahasia'),
        ]);

        $this->post('/login', [
            'username' => 'admin.desa',
            'password' => 'sandi-rahasia',
        ])->assertRedirect('/admin');

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_dengan_email_ditolak(): void
    {
        User::factory()->create([
            'username' => 'operator1',
            'email' => 'operator@desa.id',
            'password' => Hash::make('sandi-rahasia'),
        ]);

        $this->post('/login', [
            'username' => 'operator@desa.id',
            'password' => 'sandi-rahasia',
        ])->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_pengguna_nonaktif_tidak_bisa_login(): void
    {
        User::factory()->create([
            'username' => 'nonaktif',
            'aktif' => false,
            'password' => Hash::make('sandi-rahasia'),
        ]);

        $this->post('/login', [
            'username' => 'nonaktif',
            'password' => 'sandi-rahasia',
        ])->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_percobaan_login_dibatasi(): void
    {
        User::factory()->create([
            'username' => 'admin.desa',
            'password' => Hash::make('sandi-rahasia'),
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'username' => 'admin.desa',
                'password' => 'salah',
            ])->assertSessionHasErrors('username');
        }

        $this->post('/login', [
            'username' => 'admin.desa',
            'password' => 'salah',
        ])->assertStatus(429);
    }

    public function test_logout(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)->post('/admin/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_props_bersama_memuat_username_peran_dan_izin_tanpa_kolom_sensitif(): void
    {
        $this->withoutVite();
        $user = User::factory()->operatorDenganIzin(['penduduk.lihat'])->create([
            'username' => 'op.satu',
        ]);

        $this->actingAs($user)->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.username', 'op.satu')
                ->where('auth.user.peran', 'operator')
                ->where('auth.user.izin', ['penduduk.lihat'])
                ->missing('auth.user.password')
                ->missing('auth.user.remember_token'));
    }

    public function test_pemulihan_admin_tidak_aktif_tanpa_berkas_token(): void
    {
        config(['awandesa.pemulihan_path' => storage_path('app/tidak-ada-'.uniqid().'.txt')]);

        $this->get('/pemulihan-admin')->assertNotFound();
        $this->post('/pemulihan-admin', [
            'username' => 'admin',
            'token' => str_repeat('a', 40),
            'password' => 'sandi-baru-123',
            'password_confirmation' => 'sandi-baru-123',
        ])->assertNotFound();
    }

    public function test_pemulihan_admin_sekali_pakai_dengan_berkas_token(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create([
            'username' => 'admin.desa',
            'password' => Hash::make('sandi-lama'),
        ]);
        $token = bin2hex(random_bytes(24));
        $path = tempnam(sys_get_temp_dir(), 'pemulihan-');
        file_put_contents($path, $token."\n");
        config(['awandesa.pemulihan_path' => $path]);

        try {
            $this->get('/pemulihan-admin')->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('Auth/PemulihanAdmin'));

            // Token salah: berkas tetap ada, sandi tidak berubah.
            $this->post('/pemulihan-admin', [
                'username' => 'admin.desa',
                'token' => str_repeat('x', 48),
                'password' => 'sandi-baru-123',
                'password_confirmation' => 'sandi-baru-123',
            ])->assertSessionHasErrors('token');
            $this->assertFileExists($path);
            $this->assertTrue(Hash::check('sandi-lama', $admin->fresh()->password));

            // Token benar: sandi berganti, berkas dihapus, tercatat di audit.
            $this->post('/pemulihan-admin', [
                'username' => 'admin.desa',
                'token' => $token,
                'password' => 'sandi-baru-123',
                'password_confirmation' => 'sandi-baru-123',
            ])->assertRedirect('/login');

            $this->assertFileDoesNotExist($path);
            $this->assertTrue(Hash::check('sandi-baru-123', $admin->fresh()->password));
            $this->assertDatabaseHas('audit_log', [
                'user_id' => $admin->id,
                'username' => 'admin.desa',
                'aksi' => 'pemulihan_admin',
            ]);

            // Sekali pakai: rute kembali tidak aktif.
            $this->get('/pemulihan-admin')->assertNotFound();
        } finally {
            if (file_exists($path)) {
                unlink($path);
            }
        }
    }

    public function test_pemulihan_menolak_akun_bukan_admin(): void
    {
        User::factory()->operator()->create(['username' => 'operator1']);
        $token = bin2hex(random_bytes(24));
        $path = tempnam(sys_get_temp_dir(), 'pemulihan-');
        file_put_contents($path, $token);
        config(['awandesa.pemulihan_path' => $path]);

        try {
            $this->post('/pemulihan-admin', [
                'username' => 'operator1',
                'token' => $token,
                'password' => 'sandi-baru-123',
                'password_confirmation' => 'sandi-baru-123',
            ])->assertSessionHasErrors('username');

            $this->assertFileExists($path);
            $this->assertSame(0, AuditLog::count());
        } finally {
            if (file_exists($path)) {
                unlink($path);
            }
        }
    }

    public function test_akun_dinonaktifkan_saat_login_ditolak_permintaan_berikutnya(): void
    {
        $this->withoutVite();
        $user = User::factory()->operator()->create([
            'username' => 'operator1',
            'password' => Hash::make('sandi-rahasia'),
        ]);

        $this->post('/login', [
            'username' => 'operator1',
            'password' => 'sandi-rahasia',
        ])->assertRedirect('/admin');
        $this->get('/admin')->assertOk();

        $user->update(['aktif' => false]);

        $this->get('/admin')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_cookie_remember_lama_tidak_mengautentikasi_akun_nonaktif(): void
    {
        $user = User::factory()->create([
            'username' => 'nonaktif',
            'aktif' => false,
            'remember_token' => 'token-remember-lama',
        ]);
        $cookie = $user->id.'|token-remember-lama|'.$user->password;

        $this->withCookie(Auth::guard()->getRecallerName(), $cookie)
            ->get('/admin')
            ->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_pemulihan_mencabut_sesi_dan_remember_lama(): void
    {
        $admin = User::factory()->admin()->create([
            'username' => 'admin.desa',
            'remember_token' => 'token-remember-lama',
        ]);
        DB::table('sessions')->insert([
            'id' => 'sesi-lama-admin',
            'user_id' => $admin->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'uji',
            'payload' => 'x',
            'last_activity' => time(),
        ]);
        $token = bin2hex(random_bytes(24));
        $path = tempnam(sys_get_temp_dir(), 'pemulihan-');
        file_put_contents($path, $token);
        config(['awandesa.pemulihan_path' => $path]);

        try {
            $this->post('/pemulihan-admin', [
                'username' => 'admin.desa',
                'token' => $token,
                'password' => 'sandi-baru-123',
                'password_confirmation' => 'sandi-baru-123',
            ])->assertRedirect('/login');

            $this->assertDatabaseMissing('sessions', ['id' => 'sesi-lama-admin']);
            $this->assertNotSame('token-remember-lama', $admin->fresh()->remember_token);
        } finally {
            if (file_exists($path)) {
                unlink($path);
            }
        }
    }

    public function test_token_pemulihan_entropi_rendah_ditolak(): void
    {
        foreach ([str_repeat('a', 40), str_repeat('abcd1234', 6)] as $tokenLemah) {
            $path = tempnam(sys_get_temp_dir(), 'pemulihan-');
            file_put_contents($path, $tokenLemah);
            config(['awandesa.pemulihan_path' => $path]);

            try {
                $this->get('/pemulihan-admin')->assertNotFound();
            } finally {
                unlink($path);
            }
        }
    }

    public function test_batas_login_agregat_per_username_dari_banyak_ip(): void
    {
        User::factory()->create([
            'username' => 'admin.desa',
            'password' => Hash::make('sandi-rahasia'),
        ]);

        // 20 percobaan dari 20 IP berbeda: batas per-IP tidak kena,
        // tetapi batas agregat per username tercapai.
        for ($i = 1; $i <= 20; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
                ->post('/login', [
                    'username' => 'admin.desa',
                    'password' => 'salah',
                ])->assertSessionHasErrors('username');
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
            ->post('/login', [
                'username' => 'admin.desa',
                'password' => 'salah',
            ])->assertStatus(429);

        // Username lain dari IP yang sama tidak ikut terkunci.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
            ->post('/login', [
                'username' => 'operator.lain',
                'password' => 'salah',
            ])->assertSessionHasErrors('username');
    }
}
