<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\PengaturanDesa;
use App\Models\User;
use App\Services\TurnstileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TurnstileTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = '0x4AAAAAAA-site-key-uji';

    private const SECRET = '0x4AAAAAAA-secret-key-uji-rahasia';

    private function aktifkan(): PengaturanDesa
    {
        return PengaturanDesa::factory()->terpasang()->create([
            'turnstile_site_key' => self::SITE,
            'turnstile_secret_key' => self::SECRET,
        ]);
    }

    private function buatAdmin(): User
    {
        return User::factory()->admin()->create([
            'username' => 'admin.desa',
            'password' => Hash::make('sandi-rahasia'),
        ]);
    }

    /**
     * Cloudflare menerima secret tetapi menolak token dummy
     * pemeriksaan kunci: pasangan kunci dianggap sah disimpan.
     */
    private function fakeSecretDiterima(): void
    {
        Http::fake([
            'challenges.cloudflare.com/*' => Http::response([
                'success' => false,
                'error-codes' => ['invalid-input-response'],
            ]),
        ]);
    }

    public function test_kolom_turnstile_ada_dan_secret_tersimpan_terenkripsi(): void
    {
        $this->assertTrue(Schema::hasColumn('pengaturan_desa', 'turnstile_site_key'));
        $this->assertTrue(Schema::hasColumn('pengaturan_desa', 'turnstile_secret_key'));

        $pengaturan = $this->aktifkan();

        $mentah = DB::table('pengaturan_desa')->where('id', $pengaturan->id)
            ->value('turnstile_secret_key');
        $this->assertNotSame(self::SECRET, $mentah);
        $this->assertStringNotContainsString(self::SECRET, (string) $mentah);
        $this->assertSame(self::SECRET, $pengaturan->fresh()->turnstile_secret_key);
        // Serialisasi model tidak pernah memuat secret.
        $this->assertStringNotContainsString(
            self::SECRET,
            (string) json_encode($pengaturan->fresh())
        );
    }

    public function test_nonaktif_login_jalan_tanpa_captcha_dan_tanpa_http(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        $admin = $this->buatAdmin();
        PengaturanDesa::factory()->terpasang()->create();

        $this->get('/login')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Login')
                ->where('turnstile_site_key', null));

        $this->post('/login', [
            'username' => 'admin.desa',
            'password' => 'sandi-rahasia',
        ])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin);
        Http::assertNothingSent();
    }

    public function test_hanya_satu_kunci_terisi_dianggap_nonaktif(): void
    {
        Http::preventStrayRequests();
        $this->buatAdmin();
        PengaturanDesa::factory()->terpasang()->create([
            'turnstile_site_key' => self::SITE,
            'turnstile_secret_key' => null,
        ]);

        $this->assertFalse(app(TurnstileService::class)->aktif());
        $this->post('/login', [
            'username' => 'admin.desa',
            'password' => 'sandi-rahasia',
        ])->assertRedirect('/admin');
        Http::assertNothingSent();
    }

    public function test_aktif_token_benar_login_berhasil_dan_secret_tidak_bocor(): void
    {
        $this->withoutVite();
        $admin = $this->buatAdmin();
        $this->aktifkan();
        Http::fake([
            'challenges.cloudflare.com/*' => Http::response([
                'success' => true,
                'action' => 'login',
                'hostname' => 'localhost',
            ]),
        ]);

        $respons = $this->get('/login');
        $respons->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Login')
                ->where('turnstile_site_key', self::SITE));
        $respons->assertDontSee(self::SECRET);

        $this->post('/login', [
            'username' => 'admin.desa',
            'password' => 'sandi-rahasia',
            'cf-turnstile-response' => 'token-benar',
        ])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin);

        Http::assertSent(fn (HttpRequest $request): bool => $request->url()
                === 'https://challenges.cloudflare.com/turnstile/v0/siteverify'
            && $request['secret'] === self::SECRET
            && $request['response'] === 'token-benar'
            && filled($request['remoteip'] ?? null));
    }

    public function test_aktif_token_hilang_ditolak_tanpa_http(): void
    {
        $this->buatAdmin();
        $this->aktifkan();
        Http::preventStrayRequests();

        $this->post('/login', [
            'username' => 'admin.desa',
            'password' => 'sandi-rahasia',
        ])->assertSessionHasErrors('cf-turnstile-response');

        $this->assertGuest();
        Http::assertNothingSent();
    }

    public function test_aktif_token_gagal_ditolak(): void
    {
        $this->buatAdmin();
        $this->aktifkan();
        Http::fake([
            'challenges.cloudflare.com/*' => Http::response([
                'success' => false,
                'error-codes' => ['invalid-input-response'],
            ]),
        ]);

        $this->post('/login', [
            'username' => 'admin.desa',
            'password' => 'sandi-rahasia',
            'cf-turnstile-response' => 'token-salah',
        ])->assertSessionHasErrors('cf-turnstile-response');

        $this->assertGuest();
    }

    public function test_aktif_jaringan_cloudflare_gagal_tertutup_dengan_pesan_coba_lagi(): void
    {
        $this->buatAdmin();
        $this->aktifkan();
        Http::fake(fn () => throw new ConnectionException('jaringan putus'));

        $respons = $this->post('/login', [
            'username' => 'admin.desa',
            'password' => 'sandi-rahasia',
            'cf-turnstile-response' => 'token-apa-pun',
        ]);

        $respons->assertSessionHasErrors('cf-turnstile-response');
        $this->assertStringContainsString(
            'coba lagi',
            (string) session('errors')->first('cf-turnstile-response')
        );
        $this->assertGuest();
    }

    public function test_aktif_respons_cloudflare_error_server_gagal_tertutup(): void
    {
        $this->buatAdmin();
        $this->aktifkan();
        Http::fake([
            'challenges.cloudflare.com/*' => Http::response('galat', 500),
        ]);

        $this->post('/login', [
            'username' => 'admin.desa',
            'password' => 'sandi-rahasia',
            'cf-turnstile-response' => 'token-apa-pun',
        ])->assertSessionHasErrors('cf-turnstile-response');

        $this->assertGuest();
    }

    /** @return array<string, mixed> */
    private function identitas(array $timpah = []): array
    {
        return array_merge([
            'nama_desa' => 'Sukamaju',
            'kecamatan' => 'Cibinong',
            'kabupaten' => 'Bogor',
            'provinsi' => 'Jawa Barat',
            'versi_dasar' => 1,
        ], $timpah);
    }

    public function test_pengaturan_menyimpan_turnstile_tanpa_menampilkan_secret_dan_audit_tersamar(): void
    {
        $this->withoutVite();
        $admin = $this->buatAdmin();
        PengaturanDesa::factory()->terpasang()->create();
        $this->fakeSecretDiterima();

        $this->actingAs($admin)->post('/admin/pengaturan/desa', $this->identitas([
            'turnstile_site_key' => self::SITE,
            'turnstile_secret_key' => self::SECRET,
        ]))->assertRedirect('/admin/pengaturan/desa')
            ->assertSessionHasNoErrors();

        // Kunci diperiksa ke siteverify dengan token dummy sebelum
        // disimpan, agar secret salah tidak mengunci admin di luar.
        Http::assertSent(fn (HttpRequest $request): bool => $request->url()
                === 'https://challenges.cloudflare.com/turnstile/v0/siteverify'
            && $request['secret'] === self::SECRET
            && filled($request['response'] ?? null));

        $pengaturan = PengaturanDesa::current();
        $this->assertSame(self::SITE, $pengaturan->turnstile_site_key);
        $this->assertSame(self::SECRET, $pengaturan->turnstile_secret_key);

        $respons = $this->actingAs($admin)->get('/admin/pengaturan/desa');
        $respons->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('pengaturan.turnstile_site_key', self::SITE)
                ->where('pengaturan.turnstile_secret_terisi', true)
                ->missing('pengaturan.turnstile_secret_key'));
        $respons->assertDontSee(self::SECRET);

        $audit = AuditLog::where('aksi', 'pengaturan_desa_diubah')
            ->latest('id')->firstOrFail();
        $this->assertStringNotContainsString(
            self::SECRET,
            (string) json_encode($audit->perubahan)
        );
    }

    public function test_pengaturan_secret_kosong_mempertahankan_secret_lama_dan_hapus_memmatikan(): void
    {
        $admin = $this->buatAdmin();
        $pengaturan = $this->aktifkan();
        // Pasangan tidak berubah dan mematikan captcha tidak perlu
        // jaringan: simpan rutin tetap jalan saat Cloudflare putus.
        Http::preventStrayRequests();

        // Form menampilkan secret kosong (tidak pernah dikirim utuh);
        // menyimpan tanpa mengisi ulang tidak boleh menghapusnya.
        $this->actingAs($admin)->post('/admin/pengaturan/desa', $this->identitas([
            'turnstile_site_key' => self::SITE,
            'turnstile_secret_key' => '',
        ]))->assertSessionHasNoErrors();
        $this->assertSame(self::SECRET, $pengaturan->fresh()->turnstile_secret_key);

        // Mengosongkan site key mematikan captcha dan membuang secret.
        $versi = (int) $pengaturan->fresh()->versi;
        $this->actingAs($admin)->post('/admin/pengaturan/desa', $this->identitas([
            'versi_dasar' => $versi,
            'turnstile_site_key' => '',
            'turnstile_secret_key' => '',
        ]))->assertSessionHasNoErrors();
        $pengaturan->refresh();
        $this->assertNull($pengaturan->turnstile_site_key);
        $this->assertNull($pengaturan->turnstile_secret_key);
        Http::assertNothingSent();
    }

    public function test_pengaturan_site_tanpa_secret_dan_sebaliknya_ditolak(): void
    {
        $admin = $this->buatAdmin();
        PengaturanDesa::factory()->terpasang()->create();

        $this->actingAs($admin)->post('/admin/pengaturan/desa', $this->identitas([
            'turnstile_site_key' => self::SITE,
            'turnstile_secret_key' => '',
        ]))->assertSessionHasErrors('turnstile_secret_key');

        $this->actingAs($admin)->post('/admin/pengaturan/desa', $this->identitas([
            'turnstile_site_key' => '',
            'turnstile_secret_key' => self::SECRET,
        ]))->assertSessionHasErrors('turnstile_site_key');

        $pengaturan = PengaturanDesa::current();
        $this->assertNull($pengaturan->turnstile_site_key);
        $this->assertNull($pengaturan->turnstile_secret_key);
    }

    public function test_migrasi_turnstile_aman_diulang(): void
    {
        $migrasi = require database_path(
            'migrations/2026_12_10_040000_tambah_turnstile_pengaturan_desa.php'
        );
        $migrasi->up();
        $migrasi->up();

        $this->assertTrue(Schema::hasColumn('pengaturan_desa', 'turnstile_site_key'));
        $this->assertTrue(Schema::hasColumn('pengaturan_desa', 'turnstile_secret_key'));
    }

    public function test_secret_tidak_terdekripsi_gagal_tertutup_dan_bisa_diganti(): void
    {
        $this->withoutVite();
        $admin = $this->buatAdmin();
        $pengaturan = $this->aktifkan();
        // Mis. restore backup ke server dengan APP_KEY berbeda.
        DB::table('pengaturan_desa')->where('id', $pengaturan->id)
            ->update(['turnstile_secret_key' => 'bukan-ciphertext-valid']);
        $this->fakeSecretDiterima();

        $this->post('/login', [
            'username' => 'admin.desa',
            'password' => 'sandi-rahasia',
            'cf-turnstile-response' => 'token-apa-pun',
        ])->assertSessionHasErrors('cf-turnstile-response');
        $this->assertGuest();

        // Halaman pengaturan tetap terbuka dan secret bisa diganti.
        $this->actingAs($admin)->get('/admin/pengaturan/desa')->assertOk();
        $this->actingAs($admin)->post('/admin/pengaturan/desa', $this->identitas([
            'turnstile_site_key' => self::SITE,
            'turnstile_secret_key' => 'secret-baru-setelah-restore',
        ]))->assertRedirect('/admin/pengaturan/desa')
            ->assertSessionHasNoErrors();
        $this->assertSame(
            'secret-baru-setelah-restore',
            PengaturanDesa::current()->turnstile_secret_key
        );
    }

    public function test_secret_tidak_bocor_ke_halaman_publik(): void
    {
        $this->withoutVite();
        $this->aktifkan();

        $this->get('/')->assertOk()->assertDontSee(self::SECRET);
    }

    public function test_pengaturan_tanpa_kolom_turnstile_tidak_menyentuh_kunci_tersimpan(): void
    {
        $admin = $this->buatAdmin();
        $pengaturan = $this->aktifkan();

        $this->actingAs($admin)->post('/admin/pengaturan/desa', $this->identitas())
            ->assertSessionHasNoErrors();

        $pengaturan->refresh();
        $this->assertSame(self::SITE, $pengaturan->turnstile_site_key);
        $this->assertSame(self::SECRET, $pengaturan->turnstile_secret_key);
    }

    public function test_pengaturan_secret_tidak_valid_ditolak_dan_tidak_tersimpan(): void
    {
        $admin = $this->buatAdmin();
        PengaturanDesa::factory()->terpasang()->create();
        Http::fake([
            'challenges.cloudflare.com/*' => Http::response([
                'success' => false,
                'error-codes' => ['invalid-input-secret'],
            ]),
        ]);

        $respons = $this->actingAs($admin)->post(
            '/admin/pengaturan/desa',
            $this->identitas([
                'nama_desa' => 'Nama Baru',
                'turnstile_site_key' => self::SITE,
                'turnstile_secret_key' => 'secret-salah-ketik',
            ])
        );

        $respons->assertSessionHasErrors('turnstile_secret_key');
        $pesan = (string) session('errors')->first('turnstile_secret_key');
        $this->assertStringContainsString('Secret key', $pesan);
        $this->assertStringContainsString('tidak valid', $pesan);
        // Kunci salah tidak boleh tersimpan: captcha tidak aktif dan
        // admin tidak terkunci di luar.
        $pengaturan = PengaturanDesa::current();
        $this->assertNull($pengaturan->turnstile_site_key);
        $this->assertNull($pengaturan->turnstile_secret_key);
        $this->assertFalse($pengaturan->turnstileAktif());
    }

    public function test_pengaturan_secret_baru_tidak_valid_mempertahankan_kunci_lama(): void
    {
        $admin = $this->buatAdmin();
        $pengaturan = $this->aktifkan();
        Http::fake([
            'challenges.cloudflare.com/*' => Http::response([
                'success' => false,
                'error-codes' => ['invalid-input-secret'],
            ]),
        ]);

        $this->actingAs($admin)->post('/admin/pengaturan/desa', $this->identitas([
            'turnstile_site_key' => '0x4AAAAAAA-site-key-baru',
            'turnstile_secret_key' => 'secret-baru-salah',
        ]))->assertSessionHasErrors('turnstile_secret_key');

        $pengaturan->refresh();
        $this->assertSame(self::SITE, $pengaturan->turnstile_site_key);
        $this->assertSame(self::SECRET, $pengaturan->turnstile_secret_key);
    }

    public function test_pengaturan_jaringan_putus_pengaturan_lain_tersimpan_captcha_tidak_diubah(): void
    {
        $admin = $this->buatAdmin();
        $pengaturan = $this->aktifkan();
        Http::fake(fn () => throw new ConnectionException('jaringan putus'));

        $respons = $this->actingAs($admin)->post(
            '/admin/pengaturan/desa',
            $this->identitas([
                'nama_desa' => 'Nama Baru',
                'turnstile_site_key' => '0x4AAAAAAA-site-key-baru',
                'turnstile_secret_key' => 'secret-baru-belum-terperiksa',
            ])
        );

        // Pengaturan lain tidak ikut terblokir, tetapi kunci yang
        // belum terperiksa tidak disimpan.
        $respons->assertRedirect('/admin/pengaturan/desa')
            ->assertSessionHasNoErrors();
        $status = (string) session('status');
        $this->assertStringContainsString('captcha', $status);
        $this->assertStringContainsString('tidak diubah', $status);
        $this->assertStringContainsString('Cloudflare', $status);
        $pengaturan->refresh();
        $this->assertSame('Nama Baru', $pengaturan->nama_desa);
        $this->assertSame(self::SITE, $pengaturan->turnstile_site_key);
        $this->assertSame(self::SECRET, $pengaturan->turnstile_secret_key);
    }

    public function test_pengaturan_cloudflare_error_server_captcha_tidak_diaktifkan(): void
    {
        $admin = $this->buatAdmin();
        PengaturanDesa::factory()->terpasang()->create();
        Http::fake([
            'challenges.cloudflare.com/*' => Http::response('galat', 500),
        ]);

        $respons = $this->actingAs($admin)->post(
            '/admin/pengaturan/desa',
            $this->identitas([
                'nama_desa' => 'Nama Baru',
                'turnstile_site_key' => self::SITE,
                'turnstile_secret_key' => self::SECRET,
            ])
        );

        $respons->assertRedirect('/admin/pengaturan/desa')
            ->assertSessionHasNoErrors();
        $this->assertStringContainsString(
            'tidak diubah',
            (string) session('status')
        );
        $pengaturan = PengaturanDesa::current();
        $this->assertSame('Nama Baru', $pengaturan->nama_desa);
        $this->assertNull($pengaturan->turnstile_site_key);
        $this->assertNull($pengaturan->turnstile_secret_key);
        $this->assertFalse($pengaturan->turnstileAktif());
    }

    public function test_pengaturan_site_berubah_secret_lama_diperiksa_ulang(): void
    {
        $admin = $this->buatAdmin();
        $pengaturan = $this->aktifkan();
        // Secret lama sudah dicabut di dashboard Cloudflare.
        Http::fake([
            'challenges.cloudflare.com/*' => Http::response([
                'success' => false,
                'error-codes' => ['invalid-input-secret'],
            ]),
        ]);

        $this->actingAs($admin)->post('/admin/pengaturan/desa', $this->identitas([
            'turnstile_site_key' => '0x4AAAAAAA-site-key-baru',
            'turnstile_secret_key' => '',
        ]))->assertSessionHasErrors('turnstile_secret_key');

        $this->assertSame(self::SITE, $pengaturan->fresh()->turnstile_site_key);
    }
}
