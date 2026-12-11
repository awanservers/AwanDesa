<?php

namespace Tests\Feature;

use App\Models\PeminjamanAset;
use App\Models\Pengaduan;
use App\Models\PengaturanDesa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Beranda dan notifikasi API Android (kontrak §5.1): ringkasan
 * modul hanya untuk modul berizin lihat (modul lain null,
 * tidak dibocorkan), ringkasan statistik hanya bila
 * statistik.lihat, notifikasi pengaduan baru + aset terlambat
 * sesuai izin tanpa "update tersedia".
 */
class ApiBerandaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        PengaturanDesa::factory()->terpasang()->create();

        Pengaduan::factory()->count(2)->create(['status' => 'baru']);
        Pengaduan::factory()->create(['status' => 'selesai']);
        PeminjamanAset::factory()->create([
            'tanggal_rencana_kembali' => now('Asia/Jakarta')->subDays(3)->toDateString(),
            'tanggal_kembali' => null,
        ]);
    }

    private function login(string $username): string
    {
        $this->app['auth']->forgetGuards();
        $respons = $this->postJson('/api/v1/auth/login', [
            'username' => $username,
            'password' => 'password',
            'nama_perangkat' => 'HP Uji',
        ])->assertOk();

        return (string) $respons->json('data.token');
    }

    private function getApi(string $uri, ?string $token = null): TestResponse
    {
        // Guard Sanctum meng-cache pengguna antar-permintaan di
        // proses tes yang sama; lupakan agar token benar-benar
        // yang menentukan pengguna (pola ApiAuthTest).
        $this->app['auth']->forgetGuards();

        return $this->getJson($uri, $token === null
            ? []
            : ['Authorization' => "Bearer {$token}"]);
    }

    public function test_admin_melihat_ringkasan_semua_modul_dan_statistik(): void
    {
        User::factory()->admin()->create(['username' => 'kades']);
        $token = $this->login('kades');

        $this->getApi('/api/v1/beranda', $token)
            ->assertOk()
            ->assertJsonPath('data.modul.pengaduan.baru', 2)
            ->assertJsonPath('data.modul.pengaduan.selesai', 1)
            ->assertJsonPath('data.modul.inventaris.terlambat', 1)
            ->assertJsonPath('data.modul.penduduk.aktif', 0)
            ->assertJsonPath('data.statistik.total_aktif', 0)
            ->assertJsonStructure(['data' => ['modul', 'statistik', 'waktu_server']]);
    }

    public function test_operator_modul_terbatas_hanya_modulnya_yang_tampil(): void
    {
        User::factory()->operatorDenganIzin(['pengaduan.lihat'])
            ->create(['username' => 'op-pengaduan']);
        $token = $this->login('op-pengaduan');

        $respons = $this->getApi('/api/v1/beranda', $token)
            ->assertOk()
            ->assertJsonPath('data.modul.pengaduan.baru', 2)
            // Modul tanpa izin null, angkanya tidak dibocorkan.
            ->assertJsonPath('data.modul.inventaris', null)
            ->assertJsonPath('data.modul.penduduk', null)
            ->assertJsonPath('data.modul.keluarga', null)
            ->assertJsonPath('data.modul.surat', null)
            ->assertJsonPath('data.modul.konten', null)
            ->assertJsonPath('data.modul.perangkat', null)
            ->assertJsonPath('data.modul.wilayah', null)
            // Tanpa statistik.lihat tidak ada ringkasan statistik.
            ->assertJsonPath('data.statistik', null);

        $this->assertNotEmpty($respons->json('data.waktu_server'));
    }

    public function test_notifikasi_admin_tanpa_update_tersedia(): void
    {
        // Walau rilis resmi lebih baru terdeteksi, app tidak
        // menampilkan "update tersedia" (menu web-saja).
        config(['awandesa.update_cek_paksa' => true]);
        Http::fake(['*' => Http::response(['tag_name' => 'v9.9.9'])]);

        User::factory()->admin()->create(['username' => 'kades']);
        $token = $this->login('kades');

        $respons = $this->getApi('/api/v1/notifikasi', $token)
            ->assertOk()
            ->assertJsonPath('data.total', 3)
            ->assertJsonPath('data.items.0.jenis', 'pengaduan')
            ->assertJsonPath('data.items.1.jenis', 'aset-terlambat');

        $this->assertNotContains(
            'update',
            array_column($respons->json('data.items'), 'jenis'),
        );
    }

    public function test_notifikasi_sesuai_izin_tidak_membocorkan(): void
    {
        User::factory()->operatorDenganIzin(['pengaduan.lihat'])
            ->create(['username' => 'op-pengaduan']);
        $token = $this->login('op-pengaduan');

        // Hanya pengaduan; aset terlambat tidak dibocorkan.
        $this->getApi('/api/v1/notifikasi', $token)
            ->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.jenis', 'pengaduan');

        User::factory()->operator()->create(['username' => 'op-polos']);
        $tokenPolos = $this->login('op-polos');

        $this->getApi('/api/v1/notifikasi', $tokenPolos)
            ->assertOk()
            ->assertJsonPath('data.total', 0)
            ->assertJsonPath('data.items', []);
    }

    public function test_tanpa_token_ditolak_401(): void
    {
        $this->getApi('/api/v1/beranda')->assertUnauthorized();
        $this->getApi('/api/v1/notifikasi')->assertUnauthorized();
    }
}
