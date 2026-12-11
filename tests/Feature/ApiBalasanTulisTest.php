<?php

namespace Tests\Feature;

use App\Models\AsetDesa;
use App\Models\JenisSurat;
use App\Models\Pengaduan;
use App\Models\PengaturanDesa;
use App\Models\Surat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Review rilis API: balasan aksi tulis tidak membocorkan detail
 * penuh ke akun ubah-saja tanpa izin lihat modulnya (HP pengadu,
 * nilai + riwayat inventaris, snapshot isi surat ber-NIK).
 * Akun yang juga punya lihat tetap menerima detail seperti
 * sebelumnya. Respons API juga no-store.
 */
class ApiBalasanTulisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        PengaturanDesa::factory()->terpasang()->create();
    }

    /** @param  list<string>  $izin */
    private function tokenIzin(string $username, array $izin): string
    {
        User::factory()->operatorDenganIzin($izin)
            ->create(['username' => $username]);
        $this->app['auth']->forgetGuards();

        return (string) $this->postJson('/api/v1/auth/login', [
            'username' => $username,
            'password' => 'password',
            'nama_perangkat' => 'HP Uji',
        ])->assertOk()->json('data.token');
    }

    /** @param  array<string, mixed>  $data */
    private function minta(string $method, string $uri, string $token, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->json($method, $uri, $data, [
            'Authorization' => "Bearer {$token}",
        ]);
    }

    public function test_ubah_pengaduan_tanpa_lihat_tidak_bocor_hp_dan_isi(): void
    {
        $pengaduan = Pengaduan::factory()->create([
            'hp' => '081234567890',
            'isi' => 'Isi rahasia pengadu',
        ]);
        $token = $this->tokenIzin('ubah-saja', ['pengaduan.ubah']);

        $respons = $this->minta(
            'PUT', "/api/v1/pengaduan/{$pengaduan->id}", $token,
            ['status' => 'diproses'],
        )->assertOk();

        $respons->assertJsonPath('data.status', 'diproses');
        $this->assertStringNotContainsString(
            '081234567890', $respons->getContent(),
        );
        $this->assertStringNotContainsString(
            'Isi rahasia pengadu', $respons->getContent(),
        );
        $this->assertStringContainsString(
            'no-store', (string) $respons->headers->get('Cache-Control'),
        );
    }

    public function test_ubah_inventaris_tanpa_lihat_tidak_bocor_nilai(): void
    {
        $aset = AsetDesa::factory()->create([
            'nilai_perolehan' => 987654321,
        ]);
        $token = $this->tokenIzin('inv-ubah', ['inventaris.ubah']);

        $respons = $this->minta(
            'POST', "/api/v1/inventaris/{$aset->id}/hapuskan", $token,
            ['alasan_penghapusan' => 'Rusak berat', 'tanggal_penghapusan' => '2026-12-11'],
        )->assertOk();

        $this->assertStringNotContainsString(
            '987654321', $respons->getContent(),
        );
        $respons->assertJsonMissingPath('data.peminjaman');
    }

    public function test_batal_surat_tanpa_lihat_tidak_bocor_isi(): void
    {
        $token = $this->tokenIzin('surat-ubah', ['surat.ubah']);
        $surat = Surat::query()->create([
            'jenis_surat_id' => JenisSurat::query()->firstOrFail()->id,
            'nomor_urut' => 1,
            'tahun' => 2026,
            'nomor_lengkap' => '470/001/2026',
            'kode_verifikasi' => 'uji-review-rilis',
            'status' => 'terbit',
            'penerbit_id' => User::query()
                ->where('username', 'surat-ubah')->firstOrFail()->id,
            'diterbitkan_pada' => now(),
            'snapshot' => [
                'isi_html' => '<p>NIK 3201234567890001</p>',
                'warga' => ['nama' => 'Warga Uji'],
                'jenis' => ['nama' => 'Domisili'],
            ],
        ]);
        $respons = $this->minta(
            'POST', "/api/v1/surat/{$surat->id}/batal", $token,
            ['alasan_batal' => 'Salah data'],
        )->assertOk();

        $this->assertStringNotContainsString(
            '3201234567890001', $respons->getContent(),
        );
        $respons->assertJsonMissingPath('data.isi_html');
    }
}
