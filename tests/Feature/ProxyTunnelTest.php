<?php

namespace Tests\Feature;

use App\Models\PengaturanDesa;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Regresi QA aaPanel di belakang Cloudflare Tunnel: cloudflared di
 * bridge Docker (172.17.0.2) meneruskan permintaan HTTPS ke Nginx
 * lokal. Kepercayaan proxy sengaja sempit: hanya loopback, bridge
 * Docker 172.16.0.0/12, dan rentang Cloudflare, dan hanya header
 * X-Forwarded-For/Proto. Rentang privat lain tidak dipercaya
 * kecuali opt-in .env; X-Forwarded-Host/Port tidak pernah
 * dipercaya; header yang sama dari IP publik bukan Cloudflare
 * diabaikan (anti-spoofing IP rate limit/log, host, dan skema).
 */
class ProxyTunnelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Rute probe hanya untuk tes: melaporkan hasil akhir
        // ip()/host/skema/port sesudah middleware proxy berjalan,
        // bukan sekadar efek samping seperti header HSTS.
        Route::get('/__probe-proxy', fn (Request $request) => response()->json([
            'ip' => $request->ip(),
            'ips' => $request->ips(),
            'host' => $request->getHost(),
            'secure' => $request->secure(),
            'scheme' => $request->getScheme(),
            'port' => $request->getPort(),
        ]));
    }

    protected function tearDown(): void
    {
        // forceScheme adalah state pada UrlGenerator; reset agar
        // tidak bocor ke tes lain dalam proses yang sama.
        URL::forceScheme(null);

        parent::tearDown();
    }

    /** @return array<string, string> */
    private function serverTunnel(): array
    {
        return [
            'REMOTE_ADDR' => '172.17.0.2',
            'HTTP_HOST' => 'qa.awandesa.biz.id',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            // Host/port forwarded sengaja jahat: tidak boleh
            // mengalahkan header Host/port asal.
            'HTTP_X_FORWARDED_HOST' => 'jahat.example',
            'HTTP_X_FORWARDED_PORT' => '8443',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.9',
        ];
    }

    /**
     * @param  array<string, string>  $server
     * @return array<string, mixed>
     */
    private function probe(array $server): array
    {
        // URI penuh menentukan header Host asal (qa...), seperti
        // Nginx meneruskannya; skema asal http dari tunnel.
        return $this->call(
            'GET',
            'http://qa.awandesa.biz.id/__probe-proxy',
            [], [], [], $server
        )
            ->assertOk()
            ->json();
    }

    public function test_proxy_bridge_docker_tunnel_dikenali_https_ip_klien_host_asli(): void
    {
        $hasil = $this->probe($this->serverTunnel());

        $this->assertSame('203.0.113.9', $hasil['ip']);
        $this->assertSame('qa.awandesa.biz.id', $hasil['host']);
        $this->assertTrue($hasil['secure']);
        $this->assertSame('https', $hasil['scheme']);
        // X-Forwarded-Port 8443 diabaikan; port hasil port baku
        // skema https, bukan sisipan forwarded.
        $this->assertSame(443, $hasil['port']);

        PengaturanDesa::factory()->terpasang()->create();

        // HSTS hanya dikirim bila permintaan terbaca HTTPS.
        $this->call('GET', 'http://qa.awandesa.biz.id/pengaduan', [], [], [], $this->serverTunnel())
            ->assertOk()
            ->assertHeader('Strict-Transport-Security');
    }

    public function test_rantai_xff_lewat_tunnel_ip_klien_paling_kanan_bukan_sisipan_kiri(): void
    {
        // Klien menyisipkan IP palsu di kiri; proxy tepercaya
        // menambahkan IP asli klien sesudahnya. ip() harus IP asli
        // (paling kanan yang tidak tepercaya), bukan sisipan.
        $hasil = $this->probe([
            ...$this->serverTunnel(),
            'HTTP_X_FORWARDED_FOR' => '198.51.100.7, 203.0.113.9',
        ]);

        $this->assertSame('203.0.113.9', $hasil['ip']);
        $this->assertSame(['203.0.113.9', '198.51.100.7'], $hasil['ips']);
        $this->assertSame('qa.awandesa.biz.id', $hasil['host']);
        $this->assertTrue($hasil['secure']);
    }

    public function test_loopback_dan_cloudflare_dipercaya_host_forwarded_tetap_diabaikan(): void
    {
        foreach (['127.0.0.1', '::1', '104.16.0.1'] as $remote) {
            $hasil = $this->probe([
                'REMOTE_ADDR' => $remote,
                'HTTP_HOST' => 'qa.awandesa.biz.id',
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTP_X_FORWARDED_HOST' => 'jahat.example',
                'HTTP_X_FORWARDED_PORT' => '8443',
                'HTTP_X_FORWARDED_FOR' => '203.0.113.9',
            ]);

            $this->assertSame('203.0.113.9', $hasil['ip'], $remote);
            $this->assertSame('qa.awandesa.biz.id', $hasil['host'], $remote);
            $this->assertTrue($hasil['secure'], $remote);
            $this->assertSame(443, $hasil['port'], $remote);
        }
    }

    public function test_rentang_privat_lain_tidak_dipercaya_tanpa_opt_in(): void
    {
        // 10/8, 192.168/16, dan fc00::/7 bukan lagi bawaan
        // tepercaya: header forwarded dari sana diabaikan total.
        foreach (['10.0.0.5', '192.168.1.10', 'fd00::1'] as $remote) {
            $hasil = $this->probe([
                'REMOTE_ADDR' => $remote,
                'HTTP_HOST' => 'qa.awandesa.biz.id',
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTP_X_FORWARDED_HOST' => 'jahat.example',
                'HTTP_X_FORWARDED_FOR' => '198.51.100.7',
            ]);

            $this->assertSame($remote, $hasil['ip'], $remote);
            $this->assertSame('qa.awandesa.biz.id', $hasil['host'], $remote);
            $this->assertFalse($hasil['secure'], $remote);
            $this->assertSame('http', $hasil['scheme'], $remote);
        }
    }

    public function test_opt_in_env_rentang_privat_lain_dan_nilai_publik_ditolak(): void
    {
        // Opt-in sadar lewat config/.env mengaktifkan rentang
        // privat lain yang memang dipakai proxy operator.
        config(['awandesa.proxy_privat_tambahan' => '192.168.0.0/16, 10.0.0.0/8']);

        $hasil = $this->probe([
            'REMOTE_ADDR' => '192.168.1.10',
            'HTTP_HOST' => 'qa.awandesa.biz.id',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_HOST' => 'jahat.example',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.9',
        ]);
        $this->assertSame('203.0.113.9', $hasil['ip']);
        $this->assertSame('qa.awandesa.biz.id', $hasil['host']);
        $this->assertTrue($hasil['secure']);

        // Opt-in tidak dapat membuka spoofing publik: '*', rentang
        // publik, dan CIDR yang meluber keluar rentang privat
        // (10.0.0.0/7 mencakup 11.0.0.0/8 publik) diabaikan.
        config(['awandesa.proxy_privat_tambahan' => '*, 203.0.113.0/24, 10.0.0.0/7']);

        foreach (['203.0.113.9', '11.0.0.5'] as $remote) {
            $hasil = $this->probe([
                'REMOTE_ADDR' => $remote,
                'HTTP_HOST' => 'qa.awandesa.biz.id',
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTP_X_FORWARDED_FOR' => '198.51.100.7',
            ]);
            $this->assertSame($remote, $hasil['ip'], $remote);
            $this->assertFalse($hasil['secure'], $remote);
        }
    }

    public function test_redirect_sesudah_login_https_di_belakang_tunnel(): void
    {
        User::factory()->admin()->create([
            'username' => 'admin.desa',
            'password' => Hash::make('sandi-rahasia'),
        ]);

        // Redirect absolut http dari halaman https diblokir browser
        // (mixed content) sehingga login benar terdampar diam di
        // halaman login; tujuan wajib https pada host asli.
        $this->call('POST', 'http://qa.awandesa.biz.id/login', [
            'username' => 'admin.desa',
            'password' => 'sandi-rahasia',
        ], [], [], $this->serverTunnel())
            ->assertRedirect('https://qa.awandesa.biz.id/admin');
    }

    public function test_login_tujuan_tersimpan_http_dinaikkan_https_mengikuti_app_url(): void
    {
        config(['app.url' => 'https://qa.awandesa.biz.id']);
        User::factory()->admin()->create([
            'username' => 'admin.desa',
            'password' => Hash::make('sandi-rahasia'),
        ]);

        // Sesi lama dapat menyimpan url.intended http dari masa
        // aplikasi membaca tunnel sebagai http.
        $this->withSession([
            'url.intended' => 'http://qa.awandesa.biz.id/admin/penduduk?cari=budi',
        ])->call('POST', 'http://qa.awandesa.biz.id/login', [
            'username' => 'admin.desa',
            'password' => 'sandi-rahasia',
        ], [], [], $this->serverTunnel())
            ->assertRedirect('https://qa.awandesa.biz.id/admin/penduduk?cari=budi');
    }

    public function test_login_gagal_pesan_jelas_tidak_diam(): void
    {
        User::factory()->admin()->create([
            'username' => 'admin.desa',
            'password' => Hash::make('sandi-rahasia'),
        ]);

        $this->from('https://qa.awandesa.biz.id/login')
            ->call('POST', 'http://qa.awandesa.biz.id/login', [
                'username' => 'admin.desa',
                'password' => 'sandi-salah',
            ], [], [], $this->serverTunnel())
            ->assertRedirect('https://qa.awandesa.biz.id/login')
            ->assertSessionHasErrors([
                'username' => 'Username atau kata sandi salah, atau akun tidak aktif.',
            ]);
        $this->assertGuest();
    }

    public function test_skema_url_dipaksa_https_mengikuti_app_url(): void
    {
        // Lapis kedua: APP_URL resmi https memaksa skema URL yang
        // dibuat aplikasi walau header forwarded proxy hilang.
        config(['app.url' => 'https://qa.awandesa.biz.id']);
        (new AppServiceProvider($this->app))->boot();

        try {
            $this->assertSame(
                'https://localhost/login',
                url('/login')
            );
        } finally {
            URL::forceScheme(null);
        }
    }

    public function test_spoofing_forwarded_dari_ip_publik_bukan_cloudflare_diabaikan(): void
    {
        $hasil = $this->probe([
            'REMOTE_ADDR' => '203.0.113.9',
            'HTTP_HOST' => 'qa.awandesa.biz.id',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_HOST' => 'jahat.example',
            'HTTP_X_FORWARDED_PORT' => '8443',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.7',
        ]);

        // IP, host, skema, dan port hasil semuanya nilai asal,
        // bukan sisipan penyerang.
        $this->assertSame('203.0.113.9', $hasil['ip']);
        $this->assertSame(['203.0.113.9'], $hasil['ips']);
        $this->assertSame('qa.awandesa.biz.id', $hasil['host']);
        $this->assertFalse($hasil['secure']);
        $this->assertSame('http', $hasil['scheme']);
        $this->assertSame(80, $hasil['port']);

        PengaturanDesa::factory()->terpasang()->create();

        $this->call('GET', 'http://qa.awandesa.biz.id/pengaduan', [], [], [], [
            'REMOTE_ADDR' => '203.0.113.9',
            'HTTP_HOST' => 'qa.awandesa.biz.id',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_HOST' => 'jahat.example',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.7',
        ])->assertOk()->assertHeaderMissing('Strict-Transport-Security');
    }

    /**
     * Instalasi lama di belakang tunnel bisa terlanjur tersimpan
     * APP_URL http dan SESSION_SECURE_COOKIE false di .env, dan
     * update aplikasi tidak mengubah .env lama. Panduan masalah
     * umum harus memuat koreksi manualnya menjadi https/true
     * beserta langkah aman mengedit .env.
     */
    public function test_panduan_masalah_umum_koreksi_env_instalasi_lama_belakang_tunnel(): void
    {
        $panduan = (string) file_get_contents(
            base_path('docs/panduan-instalasi.md'),
        );
        $posisi = strpos($panduan, '## Masalah umum');
        $this->assertNotFalse($posisi);
        $masalahUmum = substr($panduan, $posisi);

        foreach ([
            'APP_URL=http://',
            'SESSION_SECURE_COOKIE=false',
            'APP_URL=https://',
            'SESSION_SECURE_COOKIE=true',
            'APP_KEY',
            'bootstrap/cache/config.php',
        ] as $wajib) {
            $this->assertStringContainsString($wajib, $masalahUmum);
        }
    }
}
