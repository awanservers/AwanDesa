<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Pengaduan;
use App\Models\PengaturanDesa;
use App\Models\User;
use App\Support\PolaCari;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Pengerasan OWASP v0.4.1: batas agregat pengaduan, hapus spam
 * berizin + audit, header keamanan, honeypot array, verifikasi
 * action/hostname Turnstile, kata sandi minimal 10, escape
 * backslash LIKE, dan trusted proxy hanya rentang Cloudflare.
 */
class KeamananV041Test extends TestCase
{
    use RefreshDatabase;

    private function desa(array $atribut = []): PengaturanDesa
    {
        return PengaturanDesa::factory()->terpasang()->create(array_merge([
            'nama_desa' => 'Sukamaju',
        ], $atribut));
    }

    /** @return array<string, string> */
    private function isian(): array
    {
        return [
            'nama' => 'Budi Santoso',
            'hp' => '0812-3456-7890',
            'kategori' => 'infrastruktur',
            'judul' => 'Jalan berlubang',
            'isi' => 'Lubang besar di depan balai dusun.',
        ];
    }

    public function test_batas_agregat_global_pengaduan_per_jam(): void
    {
        $this->desa();
        for ($i = 0; $i < 60; $i++) {
            // Kunci ember agregat di-hash middleware throttle dari
            // nama limiter + kunci batasnya.
            RateLimiter::hit(md5('pengaduan'.'pengaduan|agregat'), 3600);
        }

        $this->from('/pengaduan')->post('/pengaduan', $this->isian())
            ->assertRedirect('/pengaduan')
            ->assertSessionHasErrors('pengaduan');
        $this->assertDatabaseCount('pengaduan', 0);
    }

    public function test_honeypot_array_dianggap_bot(): void
    {
        $this->desa();

        $this->post('/pengaduan', [
            ...$this->isian(),
            'alamat_web' => ['https://spam.example'],
        ])->assertRedirect(route('publik.pengaduan'))
            ->assertSessionHas('sukses');
        $this->assertDatabaseCount('pengaduan', 0);
    }

    public function test_hapus_pengaduan_spam_berizin_foto_ikut_dan_audit(): void
    {
        Storage::fake('privat');
        Storage::disk('privat')->put('pengaduan/foto/spam.jpg', 'isi-foto');
        $pengaduan = Pengaduan::factory()->create([
            'foto_path' => 'pengaduan/foto/spam.jpg',
        ]);
        $operator = User::factory()
            ->operatorDenganIzin(['pengaduan.lihat', 'pengaduan.hapus'])
            ->create();

        $this->actingAs($operator)
            ->delete("/admin/pengaduan/{$pengaduan->id}")
            ->assertRedirect('/admin/pengaduan')
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('pengaduan', ['id' => $pengaduan->id]);
        Storage::disk('privat')->assertMissing('pengaduan/foto/spam.jpg');
        $log = AuditLog::sole();
        $this->assertSame('pengaduan_dihapus', $log->aksi);
        $this->assertSame($pengaduan->id, $log->model_id);
        // Audit tidak menyalin data pengadu.
        $this->assertStringNotContainsString(
            $pengaduan->nama,
            json_encode($log->perubahan),
        );
        $this->assertStringNotContainsString(
            $pengaduan->hp,
            json_encode($log->perubahan),
        );
    }

    public function test_hapus_pengaduan_tanpa_izin_ditolak_admin_bisa(): void
    {
        $pengaduan = Pengaduan::factory()->create();
        $tanpaIzin = User::factory()
            ->operatorDenganIzin(['pengaduan.lihat', 'pengaduan.ubah'])
            ->create();

        $this->actingAs($tanpaIzin)
            ->delete("/admin/pengaduan/{$pengaduan->id}")
            ->assertForbidden();
        $this->assertDatabaseHas('pengaduan', ['id' => $pengaduan->id]);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)
            ->delete("/admin/pengaduan/{$pengaduan->id}")
            ->assertRedirect('/admin/pengaduan');
        $this->assertDatabaseMissing('pengaduan', ['id' => $pengaduan->id]);
    }

    public function test_header_keamanan_dasar_dan_hsts_hanya_https(): void
    {
        $this->desa();

        $respons = $this->get('/pengaduan')->assertOk();
        $respons->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Content-Security-Policy', "frame-ancestors 'self'")
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeaderMissing('Strict-Transport-Security');

        $this->get('https://localhost/pengaduan')->assertOk()
            ->assertHeader(
                'Strict-Transport-Security',
                'max-age=31536000; includeSubDomains',
            );
    }

    public function test_trusted_proxy_hanya_rentang_cloudflare(): void
    {
        $this->desa();

        // Dari rentang Cloudflare, X-Forwarded-Proto dipercaya:
        // permintaan terbaca HTTPS sehingga HSTS dikirim.
        $this->call('GET', '/pengaduan', [], [], [], [
            'REMOTE_ADDR' => '104.16.0.1',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.9',
        ])->assertOk()->assertHeader('Strict-Transport-Security');

    }

    public function test_header_forwarded_palsu_dari_bukan_cloudflare_diabaikan(): void
    {
        $this->desa();

        // Penyerang langsung memalsukan header yang sama: diabaikan.
        $this->call('GET', '/pengaduan', [], [], [], [
            'REMOTE_ADDR' => '203.0.113.9',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.7',
        ])->assertOk()->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_turnstile_action_dan_hostname_lain_ditolak(): void
    {
        $this->desa([
            'turnstile_site_key' => 'site-key-uji',
            'turnstile_secret_key' => 'secret-key-uji',
        ]);

        // Token untuk aksi login tidak lolos di form pengaduan.
        Http::fake([
            'challenges.cloudflare.com/*' => Http::response([
                'success' => true, 'action' => 'login',
                'hostname' => 'localhost',
            ]),
        ]);
        $this->post('/pengaduan', [
            ...$this->isian(),
            'cf-turnstile-response' => 'token-aksi-lain',
        ])->assertSessionHasErrors('cf-turnstile-response');

        // Token untuk hostname lain juga ditolak.
        Http::fake([
            'challenges.cloudflare.com/*' => Http::response([
                'success' => true, 'action' => 'pengaduan',
                'hostname' => 'situs-lain.example',
            ]),
        ]);
        $this->post('/pengaduan', [
            ...$this->isian(),
            'cf-turnstile-response' => 'token-host-lain',
        ])->assertSessionHasErrors('cf-turnstile-response');

        $this->assertDatabaseCount('pengaduan', 0);
    }

    public function test_kata_sandi_akun_baru_minimal_10_karakter(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/pengaturan/akun', [
            'name' => 'Operator Baru',
            'username' => 'operator.baru',
            'email' => '',
            'password' => 'sembilan9',
            'peran' => 'operator',
            'izin' => [],
            'aktif' => true,
        ])->assertSessionHasErrors('password');
        $this->assertDatabaseMissing('users', ['username' => 'operator.baru']);
    }

    public function test_escape_backslash_pola_cari_like(): void
    {
        $this->assertSame('%a\\\\b\\%c\\_d%', PolaCari::mengandung('a\\b%c_d'));

        Pengaduan::factory()->create(['judul' => 'Pipa \\ bocor']);
        Pengaduan::factory()->create(['judul' => 'Pipa X bocor']);
        $operator = User::factory()
            ->operatorDenganIzin(['pengaduan.lihat'])->create();

        // Backslash ketikan adalah huruf biasa, bukan escape
        // untuk karakter berikutnya.
        $this->actingAs($operator)
            ->get('/admin/pengaduan?q='.urlencode('Pipa \\'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('pengaduan.total', 1)
                ->where('pengaduan.data.0.judul', 'Pipa \\ bocor'));
    }
}
