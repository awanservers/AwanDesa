<?php

namespace Tests\Feature;

use App\Models\PengaturanDesa;
use App\Models\User;
use App\Support\ResponsApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Autentikasi, token, profil, dan konfirmasi sandi API Android
 * (kontrak §2.2–2.3, invarian 9 §8): izin dicek per
 * permintaan dari akun, token dicabut pada keluar/ganti
 * sandi/nonaktif/login ulang perangkat sama, dan aksi 🔒
 * tanpa konfirmasi berlaku ditolak 428.
 */
class ApiAuthTest extends TestCase
{
    use RefreshDatabase;

    private function login(string $username, string $perangkat = 'HP Budi'): string
    {
        $respons = $this->postApi('/api/v1/auth/login', [
            'username' => $username,
            'password' => 'password',
            'nama_perangkat' => $perangkat,
        ])->assertOk();

        return (string) $respons->json('data.token');
    }

    /*
     * Pembungkus permintaan API: guard Sanctum di proses tes
     * yang sama meng-cache pengguna antar-permintaan, padahal
     * di HTTP sungguhan tiap permintaan proses baru. Lupakan
     * guard sebelum tiap permintaan agar pergantian/pencabutan
     * token benar-benar teruji.
     */
    private function getApi(string $uri, array $header = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->getJson($uri, $header);
    }

    private function postApi(string $uri, array $data = [], array $header = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson($uri, $data, $header);
    }

    private function patchApi(string $uri, array $data = [], array $header = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->patchJson($uri, $data, $header);
    }

    private function deleteApi(string $uri, array $data = [], array $header = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->deleteJson($uri, $data, $header);
    }

    /** @return array<string, string> */
    private function header(string $token): array
    {
        return ['Authorization' => "Bearer {$token}"];
    }

    public function test_login_berhasil_token_sekali_tampil_profil_izin_scope_app_dan_identitas(): void
    {
        PengaturanDesa::factory()->terpasang()->create([
            'nama_desa' => 'Persemakmuran',
        ]);
        // Admin memegang seluruh katalog di panel, tetapi app
        // hanya ditawari izin scope app.
        User::factory()->admin()->create([
            'username' => 'kades',
            'name' => 'Kepala Desa',
        ]);

        $respons = $this->postApi('/api/v1/auth/login', [
            'username' => 'kades',
            'password' => 'password',
            'nama_perangkat' => 'HP Kades',
        ])->assertOk()
            ->assertJsonPath('data.profil.username', 'kades')
            ->assertJsonPath('data.profil.peran', 'admin')
            ->assertJsonPath('data.profil.tema', 'light')
            ->assertJsonPath('data.identitas.nama_desa', 'Persemakmuran');

        $izin = $respons->json('data.izin');
        $this->assertContains('penduduk.lihat', $izin);
        $this->assertContains('inventaris.hapus', $izin);
        $this->assertContains('perangkat.lihat', $izin);
        // Web saja dan baca-saja tidak ditawarkan ke app.
        $this->assertNotContains('backup.unduh', $izin);
        $this->assertNotContains('akun.lihat', $izin);
        $this->assertNotContains('kategori.lihat', $izin);
        $this->assertNotContains('pengaturan.ubah', $izin);
        $this->assertNotContains('penduduk.import', $izin);
        $this->assertNotContains('perangkat.tambah', $izin);
        $this->assertNotContains('wilayah.hapus', $izin);

        $token = (string) $respons->json('data.token');
        $this->assertNotSame('', $token);

        // Token asli tidak pernah tampil lagi di daftar token.
        $this->getApi('/api/v1/auth/token', $this->header($token))
            ->assertOk()
            ->assertJsonPath('data.0.nama_perangkat', 'HP Kades')
            ->assertJsonPath('data.0.perangkat_ini', true)
            ->assertDontSee(explode('|', $token)[1] ?? $token);
    }

    public function test_login_salah_dan_akun_nonaktif_ditolak_pesan_sama(): void
    {
        User::factory()->operator()->create(['username' => 'operator1']);
        User::factory()->operator()->create([
            'username' => 'nonaktif',
            'aktif' => false,
        ]);

        foreach ([
            ['operator1', 'sandi-salah'],
            ['tidak-ada', 'password'],
            ['nonaktif', 'password'],
        ] as [$username, $password]) {
            $this->postApi('/api/v1/auth/login', [
                'username' => $username,
                'password' => $password,
                'nama_perangkat' => 'HP Uji',
            ])->assertStatus(422)
                ->assertJsonPath('kode', 'validasi_gagal')
                ->assertJsonPath(
                    'errors.username.0',
                    'Username atau kata sandi salah, atau akun tidak aktif.',
                );
        }

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_dibatasi_throttle_sama_panel(): void
    {
        User::factory()->operator()->create(['username' => 'operator1']);

        for ($i = 0; $i < 5; $i++) {
            $this->postApi('/api/v1/auth/login', [
                'username' => 'operator1',
                'password' => 'sandi-salah',
                'nama_perangkat' => 'HP Uji',
            ])->assertStatus(422);
        }

        $this->postApi('/api/v1/auth/login', [
            'username' => 'operator1',
            'password' => 'password',
            'nama_perangkat' => 'HP Uji',
        ])->assertStatus(429)
            ->assertJsonPath('kode', 'terlalu_banyak_permintaan')
            ->assertHeader('Retry-After');
    }

    public function test_saya_dan_tema_tersimpan_sama_panel(): void
    {
        $user = User::factory()->denganPeran('operator-pengaduan')
            ->create(['username' => 'pengaduan1']);
        $token = $this->login('pengaduan1');

        $this->getApi('/api/v1/auth/saya', $this->header($token))
            ->assertOk()
            ->assertJsonPath('data.profil.username', 'pengaduan1')
            ->assertJsonPath('data.konfirmasi_sandi_sampai', null)
            ->assertJsonPath('data.izin', [
                'pengaduan.hapus', 'pengaduan.lihat', 'pengaduan.ubah',
            ]);

        $this->patchApi('/api/v1/profil/tema', ['tema' => 'dark'], $this->header($token))
            ->assertOk()
            ->assertJsonPath('data.tema', 'dark');
        $this->assertSame('dark', $user->fresh()->tema);

        $this->patchApi('/api/v1/profil/tema', ['tema' => 'ungu'], $this->header($token))
            ->assertStatus(422)
            ->assertJsonPath('errors.tema.0', 'Tema harus light atau dark.');

        // Tanpa token dan token ngawur sama-sama 401 berkode stabil.
        $this->getApi('/api/v1/auth/saya')
            ->assertUnauthorized()
            ->assertJsonPath('kode', 'token_tidak_berlaku');
        $this->getApi('/api/v1/auth/saya', $this->header('999|ngawur'))
            ->assertUnauthorized()
            ->assertJsonPath('kode', 'token_tidak_berlaku');
    }

    public function test_keluar_mencabut_token_ini_saja(): void
    {
        User::factory()->operator()->create(['username' => 'operator1']);
        $tokenA = $this->login('operator1', 'HP A');
        $tokenB = $this->login('operator1', 'HP B');

        $this->postApi('/api/v1/auth/keluar', [], $this->header($tokenA))
            ->assertOk();

        $this->getApi('/api/v1/auth/saya', $this->header($tokenA))
            ->assertUnauthorized();
        $this->getApi('/api/v1/auth/saya', $this->header($tokenB))
            ->assertOk();
    }

    public function test_login_ulang_perangkat_sama_mencabut_token_lama(): void
    {
        User::factory()->operator()->create(['username' => 'operator1']);
        $lama = $this->login('operator1', 'HP Budi');
        $lain = $this->login('operator1', 'HP Sari');
        $baru = $this->login('operator1', 'hp budi');

        $this->getApi('/api/v1/auth/saya', $this->header($lama))
            ->assertUnauthorized();
        $this->getApi('/api/v1/auth/saya', $this->header($baru))
            ->assertOk();
        $this->getApi('/api/v1/auth/saya', $this->header($lain))
            ->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 2);
    }

    public function test_token_akun_lain_tidak_bisa_dicabut_dan_tidak_bocor(): void
    {
        $pemilik = User::factory()->operator()->create(['username' => 'pemilik']);
        User::factory()->operator()->create(['username' => 'penyerang']);
        $tokenPemilik = $this->login('pemilik');
        $tokenPenyerang = $this->login('penyerang');
        $idTokenPemilik = $pemilik->tokens()->firstOrFail()->id;

        $this->deleteApi(
            "/api/v1/auth/token/{$idTokenPemilik}",
            [],
            $this->header($tokenPenyerang),
        )->assertNotFound()
            ->assertJsonPath('kode', 'tidak_ditemukan');

        $this->getApi('/api/v1/auth/saya', $this->header($tokenPemilik))
            ->assertOk();

        // Token sendiri bisa dicabut dari daftar.
        $this->deleteApi(
            "/api/v1/auth/token/{$idTokenPemilik}",
            [],
            $this->header($tokenPemilik),
        )->assertOk();
        $this->getApi('/api/v1/auth/saya', $this->header($tokenPemilik))
            ->assertUnauthorized();
    }

    public function test_ganti_sandi_wajib_sandi_saat_ini_dan_mencabut_semua_token(): void
    {
        User::factory()->operator()->create(['username' => 'operator1']);
        $tokenA = $this->login('operator1', 'HP A');
        $tokenB = $this->login('operator1', 'HP B');

        $this->postApi('/api/v1/auth/ganti-sandi', [
            'password_saat_ini' => 'salah',
            'password_baru' => 'sandi-baru-kuat',
            'password_baru_confirmation' => 'sandi-baru-kuat',
        ], $this->header($tokenA))
            ->assertStatus(422)
            ->assertJsonPath('errors.password_saat_ini.0', 'Kata sandi saat ini salah.');

        $this->postApi('/api/v1/auth/ganti-sandi', [
            'password_saat_ini' => 'password',
            'password_baru' => 'sandi-baru-kuat',
            'password_baru_confirmation' => 'sandi-baru-kuat',
        ], $this->header($tokenA))->assertOk();

        $this->getApi('/api/v1/auth/saya', $this->header($tokenA))
            ->assertUnauthorized();
        $this->getApi('/api/v1/auth/saya', $this->header($tokenB))
            ->assertUnauthorized();

        // Sandi lama tidak berlaku, sandi baru bisa login.
        $this->postApi('/api/v1/auth/login', [
            'username' => 'operator1',
            'password' => 'password',
            'nama_perangkat' => 'HP A',
        ])->assertStatus(422);

        // Lewati jendela throttle login sebelum masuk lagi.
        $this->travel(61)->seconds();
        $this->postApi('/api/v1/auth/login', [
            'username' => 'operator1',
            'password' => 'sandi-baru-kuat',
            'nama_perangkat' => 'HP A',
        ])->assertOk();
    }

    public function test_akun_dinonaktifkan_di_panel_mencabut_token(): void
    {
        $admin = User::factory()->admin()->create();
        $operator = User::factory()->operator()->create([
            'username' => 'operator1',
        ]);
        $token = $this->login('operator1');
        $this->getApi('/api/v1/auth/saya', $this->header($token))->assertOk();

        $this->actingAs($admin)->put("/admin/pengaturan/akun/{$operator->id}", [
            'name' => $operator->name,
            'username' => 'operator1',
            'email' => null,
            'password' => null,
            'peran' => 'operator',
            'izin' => [],
            'aktif' => false,
        ])->assertRedirect('/admin/pengaturan/akun');

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->getApi('/api/v1/auth/saya', $this->header($token))
            ->assertUnauthorized()
            ->assertJsonPath('kode', 'token_tidak_berlaku');
    }

    public function test_sandi_diganti_admin_di_panel_mencabut_token(): void
    {
        $admin = User::factory()->admin()->create();
        $operator = User::factory()->operator()->create([
            'username' => 'operator1',
        ]);
        $token = $this->login('operator1');

        $this->actingAs($admin)->put("/admin/pengaturan/akun/{$operator->id}", [
            'name' => $operator->name,
            'username' => 'operator1',
            'email' => null,
            'password' => 'sandi-reset-admin',
            'peran' => 'operator',
            'izin' => [],
            'aktif' => true,
        ])->assertRedirect('/admin/pengaturan/akun');

        $this->getApi('/api/v1/auth/saya', $this->header($token))
            ->assertUnauthorized();
    }

    public function test_akun_nonaktif_langsung_di_database_ditolak_dan_token_dicabut(): void
    {
        $user = User::factory()->operator()->create(['username' => 'operator1']);
        $token = $this->login('operator1');

        // Di luar jalur panel (mis. diubah langsung di database):
        // middleware API tetap menolak dan mencabut tokennya.
        $user->forceFill(['aktif' => false])->save();

        $this->getApi('/api/v1/auth/saya', $this->header($token))
            ->assertUnauthorized()
            ->assertJsonPath('kode', 'token_tidak_berlaku');
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_izin_berubah_berlaku_permintaan_berikutnya_tanpa_login_ulang(): void
    {
        Route::middleware(['auth:sanctum', 'api.aktif', 'izin.api:penduduk.lihat'])
            ->get('/api/v1/uji-izin', fn () => ResponsApi::sukses([]));

        $user = User::factory()->operator()->create(['username' => 'operator1']);
        $token = $this->login('operator1');

        $this->getApi('/api/v1/uji-izin', $this->header($token))
            ->assertForbidden()
            ->assertJsonPath('kode', 'izin_ditolak');

        $user->sinkronIzin(['penduduk.lihat']);
        $this->getApi('/api/v1/uji-izin', $this->header($token))
            ->assertOk();
        $this->getApi('/api/v1/auth/saya', $this->header($token))
            ->assertJsonPath('data.izin', ['penduduk.lihat']);

        $user->sinkronIzin([]);
        $this->getApi('/api/v1/uji-izin', $this->header($token))
            ->assertForbidden();

        // Izin modul web-saja tidak pernah lolos helper API.
        Route::middleware(['auth:sanctum', 'api.aktif', 'izin.api:backup.unduh'])
            ->get('/api/v1/uji-izin-web', fn () => ResponsApi::sukses([]));
        $admin = User::factory()->admin()->create(['username' => 'kades']);
        $tokenAdmin = $admin->createToken('HP Kades', ['api'])->plainTextToken;
        $this->getApi('/api/v1/uji-izin-web', $this->header($tokenAdmin))
            ->assertForbidden();
    }

    public function test_konfirmasi_sandi_membuka_aksi_sensitif_15_menit_per_token(): void
    {
        Route::middleware(['auth:sanctum', 'api.aktif', 'konfirmasi.sandi.api'])
            ->post('/api/v1/uji-sensitif', fn () => ResponsApi::sukses([]));

        User::factory()->operator()->create(['username' => 'operator1']);
        $tokenA = $this->login('operator1', 'HP A');
        $tokenB = $this->login('operator1', 'HP B');

        // Tanpa konfirmasi: 428 berkode stabil.
        $this->postApi('/api/v1/uji-sensitif', [], $this->header($tokenA))
            ->assertStatus(428)
            ->assertJsonPath('kode', 'konfirmasi_sandi_dibutuhkan');

        // Sandi salah: 422 pesan panel.
        $this->postApi('/api/v1/uji-sensitif', [], $this->header($tokenA))
            ->assertStatus(428);
        $this->postApi('/api/v1/auth/konfirmasi-sandi', [
            'password' => 'salah',
        ], $this->header($tokenA))
            ->assertStatus(422)
            ->assertJsonPath('pesan', 'Kata sandi salah.')
            ->assertJsonPath('errors.password.0', 'Kata sandi salah.');

        $this->travelTo(now()->startOfMinute());
        $respons = $this->postApi('/api/v1/auth/konfirmasi-sandi', [
            'password' => 'password',
        ], $this->header($tokenA))->assertOk();
        $this->assertNotNull($respons->json('data.konfirmasi_sandi_sampai'));

        // Token ini lolos, token HP lain tetap harus konfirmasi.
        $this->postApi('/api/v1/uji-sensitif', [], $this->header($tokenA))
            ->assertOk();
        $this->postApi('/api/v1/uji-sensitif', [], $this->header($tokenB))
            ->assertStatus(428);
        $this->getApi('/api/v1/auth/saya', $this->header($tokenA))
            ->assertJsonPath(
                'data.konfirmasi_sandi_sampai',
                $respons->json('data.konfirmasi_sandi_sampai'),
            );

        // Sesudah 15 menit jendela tertutup lagi.
        $this->travel(16)->minutes();
        $this->postApi('/api/v1/uji-sensitif', [], $this->header($tokenA))
            ->assertStatus(428)
            ->assertJsonPath('kode', 'konfirmasi_sandi_dibutuhkan');
        $this->getApi('/api/v1/auth/saya', $this->header($tokenA))
            ->assertJsonPath('data.konfirmasi_sandi_sampai', null);
    }

    public function test_sesi_cookie_panel_tidak_mengautentikasi_api(): void
    {
        $user = User::factory()->operator()->create(['username' => 'operator1']);

        // Login panel (sesi web) tidak boleh membuka API tanpa
        // token Bearer: pencabutan per HP harus benar-benar
        // berlaku (kontrak §2.2).
        $this->actingAs($user)
            ->getJson('/api/v1/auth/saya')
            ->assertUnauthorized()
            ->assertJsonPath('kode', 'token_tidak_berlaku');
    }
}
