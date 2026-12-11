<?php

namespace Tests\Feature;

use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\PerangkatDesa;
use App\Models\User;
use App\Services\StatistikService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Perangkat Desa info saja dan Statistik API Android
 * (kontrak §5.4, §5.9, invarian §8 nomor 5): daftar/detail/
 * foto perangkat tanpa endpoint tulis, masa jabatan lewat
 * ditandai jelas, statistik agregat panel lewat
 * StatistikService yang sama, izin per modul dicek.
 */
class ApiPerangkatStatistikTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        PengaturanDesa::factory()->terpasang()->create();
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

    /** @param  array<string, mixed>  $data */
    private function minta(string $method, string $uri, ?string $token = null, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->json($method, $uri, $data, $token === null
            ? []
            : ['Authorization' => "Bearer {$token}"]);
    }

    public function test_daftar_dan_detail_info_perangkat_menandai_masa_lewat(): void
    {
        $kades = PerangkatDesa::factory()->kepalaDesaAktif()->create([
            'nama' => 'Budi Kades', 'selesai' => '2031-01-01',
        ]);
        $lewat = PerangkatDesa::factory()->create([
            'nama' => 'Sari Lewat', 'jabatan' => 'Kaur Keuangan',
            'jabatan_tunggal' => true, 'urutan' => 3,
            'mulai' => '2019-01-01', 'selesai' => '2025-12-31',
        ]);
        PerangkatDesa::factory()->nonaktif()->create(['nama' => 'Joko Lama']);

        User::factory()->operatorDenganIzin(['perangkat.lihat'])
            ->create(['username' => 'op-perangkat']);
        $token = $this->login('op-perangkat');

        $daftar = $this->minta('GET', '/api/v1/perangkat', $token)
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.id', $kades->id)
            ->assertJsonPath('data.0.masa_lewat', false)
            ->assertJsonPath('data.0.masih_menjabat', true)
            ->assertJsonPath('data.1.id', $lewat->id)
            // Invarian 5: kedaluwarsa ditandai jelas di daftar.
            ->assertJsonPath('data.1.masa_lewat', true)
            ->assertJsonPath('data.1.masih_menjabat', false)
            ->assertJsonPath('data.1.selesai', '2025-12-31');

        // Info saja: tautan akun/penduduk dan path foto tidak bocor.
        $this->assertSame(
            ['id', 'nama', 'jabatan', 'mulai', 'selesai', 'status',
                'masa_lewat', 'masih_menjabat', 'urutan', 'foto_url'],
            array_keys($daftar->json('data.0')),
        );

        // Filter panel tetap jalan.
        $this->minta('GET', '/api/v1/perangkat?status=nonaktif', $token)
            ->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.nama', 'Joko Lama');
        $this->minta('GET', '/api/v1/perangkat?q=sari', $token)
            ->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $lewat->id);

        $this->minta('GET', "/api/v1/perangkat/{$lewat->id}", $token)
            ->assertOk()
            ->assertJsonPath('data.nama', 'Sari Lewat')
            ->assertJsonPath('data.jabatan', 'Kaur Keuangan')
            ->assertJsonPath('data.masa_lewat', true)
            ->assertJsonPath('data.foto_url', null);
        $this->minta('GET', '/api/v1/perangkat/99999', $token)
            ->assertNotFound();
    }

    public function test_foto_perangkat_berizin_dari_disk_privat(): void
    {
        Storage::fake('privat');
        Storage::fake('public');
        Storage::disk('privat')->put('perangkat/foto/uji.jpg', 'isi-foto');
        $perangkat = PerangkatDesa::factory()->create([
            'foto' => 'perangkat/foto/uji.jpg',
        ]);
        $tanpaFoto = PerangkatDesa::factory()->create();

        User::factory()->operatorDenganIzin(['perangkat.lihat'])
            ->create(['username' => 'op-perangkat']);
        $token = $this->login('op-perangkat');

        $this->minta('GET', "/api/v1/perangkat/{$perangkat->id}", $token)
            ->assertOk()
            ->assertJsonPath(
                'data.foto_url',
                route('api.v1.perangkat.foto', $perangkat->id),
            );

        $this->app['auth']->forgetGuards();
        $foto = $this->get("/api/v1/perangkat/{$perangkat->id}/foto", [
            'Authorization' => "Bearer {$token}",
        ])->assertOk();
        $this->assertSame('isi-foto', $foto->streamedContent());

        // Tanpa foto: 404, bukan berkas kosong.
        $this->minta('GET', "/api/v1/perangkat/{$tanpaFoto->id}/foto", $token)
            ->assertNotFound();
    }

    public function test_endpoint_tulis_perangkat_ditolak_dan_izin_dicek(): void
    {
        $perangkat = PerangkatDesa::factory()->create();

        // Tanpa token: 401 untuk semua bacaan.
        $this->minta('GET', '/api/v1/perangkat')->assertUnauthorized();
        $this->minta('GET', "/api/v1/perangkat/{$perangkat->id}")
            ->assertUnauthorized();
        $this->minta('GET', "/api/v1/perangkat/{$perangkat->id}/foto")
            ->assertUnauthorized();
        $this->minta('GET', '/api/v1/statistik')->assertUnauthorized();

        // Admin pun tidak bisa menulis lewat API: CRUD perangkat
        // hanya panel web, endpoint tulisnya memang tidak ada.
        User::factory()->admin()->create(['username' => 'kades']);
        $tokenAdmin = $this->login('kades');
        $muatan = ['jabatan' => 'Staf', 'nama' => 'Baru', 'mulai' => '2026-01-01'];
        $this->minta('POST', '/api/v1/perangkat', $tokenAdmin, $muatan)
            ->assertMethodNotAllowed();
        $this->minta('PUT', "/api/v1/perangkat/{$perangkat->id}", $tokenAdmin, $muatan)
            ->assertMethodNotAllowed();
        $this->minta('PATCH', "/api/v1/perangkat/{$perangkat->id}", $tokenAdmin, $muatan)
            ->assertMethodNotAllowed();
        $this->minta('DELETE', "/api/v1/perangkat/{$perangkat->id}", $tokenAdmin)
            ->assertMethodNotAllowed();
        $this->minta('POST', "/api/v1/perangkat/{$perangkat->id}/foto", $tokenAdmin)
            ->assertMethodNotAllowed();
        $this->assertSame(1, PerangkatDesa::count());

        // Izin modul lain tidak membuka perangkat/statistik.
        User::factory()->operatorDenganIzin(['pengaduan.lihat'])
            ->create(['username' => 'op-pengaduan']);
        $tokenLain = $this->login('op-pengaduan');
        $this->minta('GET', '/api/v1/perangkat', $tokenLain)->assertForbidden();
        $this->minta('GET', "/api/v1/perangkat/{$perangkat->id}", $tokenLain)
            ->assertForbidden();
        $this->minta('GET', "/api/v1/perangkat/{$perangkat->id}/foto", $tokenLain)
            ->assertForbidden();
        $this->minta('GET', '/api/v1/statistik', $tokenLain)->assertForbidden();
    }

    public function test_statistik_sesuai_izin_dan_angka_cocok_service(): void
    {
        Penduduk::factory()->aktif()->count(3)->create();
        Penduduk::factory()->meninggal()->create();

        User::factory()->operatorDenganIzin(['statistik.lihat'])
            ->create(['username' => 'op-statistik']);
        $token = $this->login('op-statistik');

        $ringkasan = app(StatistikService::class)->ringkasan();

        $respons = $this->minta('GET', '/api/v1/statistik', $token)
            ->assertOk()
            ->assertJsonPath('data.total_aktif', 3)
            ->assertJsonPath('data.total_aktif', $ringkasan['total_aktif'])
            ->assertJsonPath('data.total_keluarga', $ringkasan['total_keluarga'])
            ->assertJsonPath('data.tanggal_acuan', $ringkasan['tanggal_acuan'])
            ->assertJsonStructure(['data' => [
                'tanggal_acuan', 'total_aktif', 'laki_laki', 'perempuan',
                'total_keluarga', 'jumlah_dusun', 'jumlah_rw', 'jumlah_rt',
                'kategori' => [
                    'wilayah', 'jenis_kelamin', 'umur', 'agama',
                    'pendidikan', 'pekerjaan', 'status_perkawinan',
                ],
                'peristiwa_bulan_ini', 'data_belum_lengkap',
            ]]);

        // Seluruh agregat sama persis dengan service panel.
        $this->assertSame(
            $ringkasan['kategori']['jenis_kelamin'],
            $respons->json('data.kategori.jenis_kelamin'),
        );

        // Tanggal acuan panel tetap diterima, yang rusak 422.
        $this->minta('GET', '/api/v1/statistik?tanggal=2026-12-09', $token)
            ->assertOk()
            ->assertJsonPath('data.tanggal_acuan', '2026-12-09');
        $this->minta('GET', '/api/v1/statistik?tanggal=bukan-tanggal', $token)
            ->assertUnprocessable()
            ->assertJsonPath('kode', 'validasi_gagal');

        // Pemegang perangkat.lihat saja tidak membuka statistik.
        User::factory()->operatorDenganIzin(['perangkat.lihat'])
            ->create(['username' => 'op-perangkat']);
        $this->minta('GET', '/api/v1/statistik', $this->login('op-perangkat'))
            ->assertForbidden();
    }
}
