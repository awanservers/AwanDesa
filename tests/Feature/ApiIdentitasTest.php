<?php

namespace Tests\Feature;

use App\Models\PengaturanDesa;
use App\Models\User;
use App\Services\BackupService;
use App\Support\ResponsApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use Tests\TestCase;

/**
 * Fondasi API Android (kontrak §2.1, §3): identitas desa publik
 * dan amplop respons/error. Endpoint login/token menyusul task
 * berikutnya; di sini baru dibuktikan Sanctum terpasang.
 */
class ApiIdentitasTest extends TestCase
{
    use RefreshDatabase;

    public function test_identitas_mengembalikan_nama_logo_dan_versi_tanpa_secret(): void
    {
        PengaturanDesa::factory()->terpasang()->create([
            'nama_desa' => 'Persemakmuran',
            'kecamatan' => 'Sukamaju',
            'kabupaten' => 'Sukamakmur',
            'provinsi' => 'Jawa Barat',
            'logo_path' => 'logo/desa.png',
            'turnstile_secret_key' => 'rahasia-tidak-boleh-keluar',
        ]);

        $this->getJson('/api/v1/identitas')
            ->assertOk()
            ->assertJsonPath('data.nama_desa', 'Persemakmuran')
            ->assertJsonPath('data.kecamatan', 'Sukamaju')
            ->assertJsonPath('data.kabupaten', 'Sukamakmur')
            ->assertJsonPath('data.provinsi', 'Jawa Barat')
            ->assertJsonPath('data.versi_api', 'v1')
            ->assertJsonStructure(['data' => [
                'nama_desa', 'kecamatan', 'kabupaten', 'provinsi',
                'logo_url', 'versi_webapp', 'versi_api', 'versi_app_minimum',
            ]])
            ->assertDontSee('rahasia-tidak-boleh-keluar')
            ->assertDontSee('turnstile');

        $logoUrl = $this->getJson('/api/v1/identitas')->json('data.logo_url');
        $this->assertIsString($logoUrl);
        $this->assertStringEndsWith('/storage/logo/desa.png', $logoUrl);
    }

    public function test_identitas_sebelum_desa_terpasang_tidak_membuat_baris(): void
    {
        $this->getJson('/api/v1/identitas')
            ->assertOk()
            ->assertJsonPath('data.nama_desa', null)
            ->assertJsonPath('data.logo_url', null);

        $this->assertSame(0, PengaturanDesa::query()->count());
    }

    public function test_rute_api_tidak_dikenal_memakai_amplop_error(): void
    {
        $this->getJson('/api/v1/tidak-ada')
            ->assertNotFound()
            ->assertExactJson([
                'pesan' => 'Alamat API tidak ditemukan.',
                'kode' => 'tidak_ditemukan',
            ]);
    }

    public function test_metode_salah_memakai_amplop_error(): void
    {
        $this->postJson('/api/v1/identitas')
            ->assertStatus(405)
            ->assertJsonPath('kode', 'metode_tidak_diizinkan');
    }

    public function test_validasi_dan_token_tidak_berlaku_memakai_amplop_error(): void
    {
        Route::post('/api/v1/uji-validasi', function (Request $request) {
            $request->validate(
                ['nama' => ['required']],
                ['nama.required' => 'Nama wajib diisi.'],
            );

            return ResponsApi::sukses([]);
        });
        Route::middleware('auth:sanctum')
            ->get('/api/v1/uji-terlindungi', fn () => ResponsApi::sukses([]));

        $this->postJson('/api/v1/uji-validasi', [])
            ->assertStatus(422)
            ->assertJsonPath('pesan', 'Nama wajib diisi.')
            ->assertJsonPath('kode', 'validasi_gagal')
            ->assertJsonPath('errors.nama.0', 'Nama wajib diisi.');

        $this->getJson('/api/v1/uji-terlindungi')
            ->assertUnauthorized()
            ->assertJsonPath('kode', 'token_tidak_berlaku');
    }

    public function test_sanctum_terpasang_dan_tabel_token_tidak_ikut_backup(): void
    {
        $this->assertTrue(Schema::hasTable('personal_access_tokens'));

        $pengguna = User::factory()->create();
        $token = $pengguna->createToken('HP uji');
        $this->assertNotSame('', $token->plainTextToken);
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $pengguna->id,
            'name' => 'HP uji',
        ]);

        $dilewati = (new ReflectionClass(BackupService::class))
            ->getConstant('TABEL_DILEWATI');
        $this->assertContains('personal_access_tokens', $dilewati);
    }

    public function test_parameter_paginasi_dibatasi_kontrak(): void
    {
        $request = Request::create('/api/v1/penduduk', 'GET', [
            'halaman' => '0',
            'per_halaman' => '500',
        ]);

        $this->assertSame(
            ['halaman' => 1, 'per_halaman' => 100],
            ResponsApi::parameterPaginasi($request),
        );
    }
}
