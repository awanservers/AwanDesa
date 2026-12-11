<?php

namespace Tests\Feature;

use App\Models\Dusun;
use App\Models\KategoriReferensi;
use App\Models\PengaturanDesa;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Pilihan formulir bersama API Android (kontrak §6, §5.10):
 * kategori master aktif terkelompok dan pohon wilayah baca
 * saja, nomor RT/RW ternormalisasi (invarian §8 nomor 8).
 * Mengelola kategori dan wilayah tetap hanya di panel web.
 */
class ApiPilihanTest extends TestCase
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

    private function minta(string $method, string $uri, ?string $token = null): TestResponse
    {
        // Guard Sanctum meng-cache pengguna antar-permintaan di
        // proses tes yang sama (pola ApiAuthTest).
        $this->app['auth']->forgetGuards();

        return $this->json($method, $uri, [], $token === null
            ? []
            : ['Authorization' => "Bearer {$token}"]);
    }

    public function test_tanpa_token_ditolak(): void
    {
        $this->minta('GET', '/api/v1/pilihan/kategori')->assertUnauthorized();
        $this->minta('GET', '/api/v1/wilayah')->assertUnauthorized();
    }

    public function test_kategori_aktif_terkelompok_nonaktif_tidak_muncul(): void
    {
        User::factory()->operator()->create(['username' => 'operator']);
        $token = $this->login('operator');

        $aktif = KategoriReferensi::factory()->create([
            'jenis' => 'agama', 'nama' => 'Agama Uji', 'aktif' => true,
        ]);
        KategoriReferensi::factory()->create([
            'jenis' => 'agama', 'nama' => 'Agama Nonaktif', 'aktif' => false,
        ]);

        $respons = $this->minta('GET', '/api/v1/pilihan/kategori', $token)
            ->assertOk()
            ->assertJsonStructure(['data' => ['agama', 'pendidikan', 'pekerjaan']]);

        $namaAgama = collect($respons->json('data.agama'))->pluck('nama');
        $this->assertContains('Agama Uji', $namaAgama);
        $this->assertNotContains('Agama Nonaktif', $namaAgama);
        $this->assertContains(
            ['id' => $aktif->id, 'nama' => 'Agama Uji'],
            $respons->json('data.agama'),
        );
    }

    public function test_wilayah_pohon_dusun_rw_rt(): void
    {
        User::factory()->operator()->create(['username' => 'operator']);
        $token = $this->login('operator');

        $dusun = Dusun::factory()->create(['nama' => 'Krajan']);
        $rw = Rw::factory()->create(['dusun_id' => $dusun->id, 'nama' => '1']);
        Rt::factory()->create(['rw_id' => $rw->id, 'nama' => '2']);
        Rt::factory()->create(['rw_id' => $rw->id, 'nama' => '001']);

        $this->minta('GET', '/api/v1/wilayah', $token)
            ->assertOk()
            ->assertJsonPath('data.0.id', $dusun->id)
            ->assertJsonPath('data.0.nama', 'Krajan')
            ->assertJsonPath('data.0.rw.0.id', $rw->id)
            ->assertJsonPath('data.0.rw.0.dusun_id', $dusun->id)
            ->assertJsonPath('data.0.rw.0.nama', '001')
            ->assertJsonPath('data.0.rw.0.rt.0.nama', '001')
            ->assertJsonPath('data.0.rw.0.rt.1.nama', '002');
    }

    public function test_wilayah_lama_1_dan_001_tidak_tampil_dobel(): void
    {
        User::factory()->operator()->create(['username' => 'operator']);
        $token = $this->login('operator');

        $dusun = Dusun::factory()->create(['nama' => 'Krajan']);
        $rw = Rw::factory()->create(['dusun_id' => $dusun->id, 'nama' => '001']);
        Rt::factory()->create(['rw_id' => $rw->id, 'nama' => '001']);

        // Baris lama sebelum normalisasi tiga digit: RW "1" dengan
        // RT "2" di induk yang sama, disisipkan langsung ke tabel.
        $rwLamaId = DB::table('rw')->insertGetId([
            'dusun_id' => $dusun->id,
            'nama' => '1',
            'nama_normalisasi' => '1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('rt')->insert([
            'rw_id' => $rwLamaId,
            'nama' => '2',
            'nama_normalisasi' => '2',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $respons = $this->minta('GET', '/api/v1/wilayah', $token)->assertOk();

        $daftarRw = $respons->json('data.0.rw');
        $this->assertCount(1, $daftarRw, 'RW 1 dan 001 tidak boleh tampil dobel');
        $this->assertSame('001', $daftarRw[0]['nama']);
        $this->assertSame(
            ['001', '002'],
            collect($daftarRw[0]['rt'])->pluck('nama')->all(),
            'RT dari kedua baris RW lama harus tergabung ternormalisasi',
        );
    }

    public function test_tidak_ada_endpoint_tulis_wilayah_dan_kategori(): void
    {
        User::factory()->admin()->create(['username' => 'kades']);
        $token = $this->login('kades');

        foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
            $this->minta($method, '/api/v1/wilayah', $token)
                ->assertStatus(405);
            $this->minta($method, '/api/v1/pilihan/kategori', $token)
                ->assertStatus(405);
        }

        foreach (['/api/v1/wilayah/dusun', '/api/v1/pilihan/kategori/agama'] as $uri) {
            $status = $this->minta('POST', $uri, $token)->getStatusCode();
            $this->assertContains($status, [404, 405], "POST {$uri} harus ditolak");
        }
    }
}
