<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Cetak PDF dan ekspor CSV penduduk API Android (kontrak §5.2,
 * §7): filter dan generator sama panel, NIK tersamar di cetak,
 * ekspor aksi sensitif 🔒 wajib konfirmasi sandi token ini.
 */
class ApiPendudukCetakEksporTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        PengaturanDesa::factory()->terpasang()->create([
            'nama_desa' => 'Sukamaju',
        ]);
    }

    private function login(string $username, string $perangkat = 'HP Uji'): string
    {
        $this->app['auth']->forgetGuards();
        $respons = $this->postJson('/api/v1/auth/login', [
            'username' => $username,
            'password' => 'password',
            'nama_perangkat' => $perangkat,
        ])->assertOk();

        return (string) $respons->json('data.token');
    }

    private function minta(string $method, string $uri, ?string $token = null, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->json($method, $uri, $data, $token === null
            ? []
            : ['Authorization' => "Bearer {$token}"]);
    }

    public function test_cetak_pdf_filter_tersamar_dan_izin(): void
    {
        Penduduk::factory()->create([
            'nama' => 'Budi Santoso', 'nik' => '3510010101900001',
            'status_aktif' => 'aktif',
        ]);
        Penduduk::factory()->create([
            'nama' => 'Siti Aminah', 'nik' => '3510014101900002',
            'status_aktif' => 'pindah',
        ]);

        $this->minta('GET', '/api/v1/penduduk/cetak')->assertUnauthorized();

        User::factory()->operatorDenganIzin(['keluarga.lihat'])
            ->create(['username' => 'tanpa-lihat']);
        $this->minta('GET', '/api/v1/penduduk/cetak', $this->login('tanpa-lihat'))
            ->assertForbidden()
            ->assertJsonPath('kode', 'izin_ditolak');

        User::factory()->operatorDenganIzin(['penduduk.lihat'])
            ->create(['username' => 'lihat-saja']);
        $token = $this->login('lihat-saja');

        $respons = $this->minta(
            'GET', '/api/v1/penduduk/cetak?status_aktif=aktif', $token,
        )->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString(
            'daftar-penduduk-', (string) $respons->headers->get('Content-Disposition'),
        );
        $this->assertStringContainsString(
            '.pdf', (string) $respons->headers->get('Content-Disposition'),
        );
        $isi = $respons->getContent();
        $this->assertStringStartsWith('%PDF', $isi);
        // NIK utuh tidak ada di berkas; yang dicetak tersamar.
        $this->assertStringNotContainsString('3510010101900001', $isi);
        $this->assertStringNotContainsString('3510014101900002', $isi);

        // Filter yang sama dengan panel: hanya yang aktif teraudit.
        $audit = AuditLog::where('aksi', 'penduduk_dicetak')->firstOrFail();
        $this->assertSame(1, $audit->perubahan['jumlah_baris'][1]);
        $this->assertStringNotContainsString(
            '3510010101900001', json_encode($audit->perubahan),
        );
    }

    public function test_ekspor_wajib_konfirmasi_sandi_token_ini(): void
    {
        Penduduk::factory()->create([
            'nama' => 'Budi Santoso', 'nik' => '3510010101900001',
            'status_aktif' => 'aktif',
        ]);
        Penduduk::factory()->create([
            'nama' => 'Siti Aminah', 'nik' => '3510014101900002',
            'status_aktif' => 'pindah',
        ]);

        // Tanpa izin ekspor: 403, konfirmasi tidak menolong.
        User::factory()->operatorDenganIzin(['penduduk.lihat'])
            ->create(['username' => 'lihat-saja']);
        $tokenLihat = $this->login('lihat-saja');
        $this->minta('POST', '/api/v1/auth/konfirmasi-sandi', $tokenLihat, [
            'password' => 'password',
        ])->assertOk();
        $this->minta('GET', '/api/v1/penduduk/ekspor', $tokenLihat)
            ->assertForbidden()
            ->assertJsonPath('kode', 'izin_ditolak');

        User::factory()->operatorDenganIzin(['penduduk.ekspor'])
            ->create(['username' => 'pengekspor']);
        $tokenSatu = $this->login('pengekspor', 'HP Satu');
        $tokenDua = $this->login('pengekspor', 'HP Dua');

        // Belum konfirmasi: 428 berkode stabil.
        $this->minta('GET', '/api/v1/penduduk/ekspor', $tokenSatu)
            ->assertStatus(428)
            ->assertJsonPath('kode', 'konfirmasi_sandi_dibutuhkan');

        // Konfirmasi di HP Satu tidak membuka HP Dua.
        $this->minta('POST', '/api/v1/auth/konfirmasi-sandi', $tokenSatu, [
            'password' => 'password',
        ])->assertOk();
        $this->minta('GET', '/api/v1/penduduk/ekspor', $tokenDua)
            ->assertStatus(428);

        // Sesudah konfirmasi: CSV sesuai filter, nama berkas panel.
        $respons = $this->minta(
            'GET', '/api/v1/penduduk/ekspor?status_aktif=aktif', $tokenSatu,
        )->assertOk();
        $this->assertStringContainsString(
            'penduduk-', (string) $respons->headers->get('Content-Disposition'),
        );
        $this->assertStringContainsString(
            '.csv', (string) $respons->headers->get('Content-Disposition'),
        );
        $csv = $respons->streamedContent();
        $this->assertStringContainsString('Budi Santoso', $csv);
        $this->assertStringContainsString("'3510010101900001", $csv);
        $this->assertStringNotContainsString('Siti Aminah', $csv);

        // Audit ekspor sama panel, tanpa NIK utuh di log.
        $audit = AuditLog::where('aksi', 'penduduk_diekspor')->firstOrFail();
        $this->assertSame(1, $audit->perubahan['jumlah_baris'][1]);
        $this->assertStringNotContainsString(
            '3510010101900001', json_encode($audit->perubahan),
        );
    }
}
