<?php

namespace Tests\Feature;

use App\Models\JenisSurat;
use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\Surat;
use App\Models\User;
use App\Services\SuratService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Arsip surat API Android (kontrak §5.5, §7, invarian §8
 * nomor 4): daftar/filter/detail snapshot, batal beralasan
 * nomor tidak dipakai ulang, ekspor CSV, cetak PDF A4/F4 satu
 * halaman dengan QR verifikasi tanpa NIK. Aturan sama panel
 * lewat SuratService bersama.
 */
class ApiSuratArsipTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-11 10:00:00');
        PengaturanDesa::factory()->terpasang()->create([
            'nama_desa' => 'Suka Maju',
            'kecamatan' => 'Cibinong',
            'kabupaten' => 'Bogor',
            'kode_desa_singkat' => 'Ds-SukaMaju',
            'pola_nomor_surat' => '{kode}/{nomor_urut}/{kode_desa}/{bulan_romawi}/{tahun}',
            'nama_kepala_desa' => 'Kepala Pengaturan',
        ]);
        User::factory()->operatorDenganIzin([
            'surat.lihat', 'surat.tambah', 'surat.ubah',
            'surat.ekspor', 'penduduk.lihat',
        ])->create(['username' => 'operator-surat']);
        $this->token = $this->login('operator-surat');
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
    private function minta(
        string $method,
        string $uri,
        ?string $token = null,
        array $data = [],
    ): TestResponse {
        $this->app['auth']->forgetGuards();

        return $this->json($method, $uri, $data, $token === null
            ? []
            : ['Authorization' => "Bearer {$token}"]);
    }

    private function terbitkan(string $nama, string $nik): Surat
    {
        $penduduk = Penduduk::factory()->create([
            'nik' => $nik, 'nama' => $nama,
        ]);
        $respons = $this->minta('POST', '/api/v1/surat', $this->token, [
            'jenis_surat_id' => JenisSurat::query()
                ->where('kunci_baku', 'domisili')->firstOrFail()->id,
            'sumber' => 'tercatat',
            'penduduk_id' => $penduduk->id,
            'isian_manual' => null,
            'keperluan' => 'mengurus administrasi',
            'isian_tambahan' => [],
            'penandatangan' => 'kepala',
            'penandatangan_id' => null,
        ])->assertCreated();

        return Surat::query()->findOrFail($respons->json('data.id'));
    }

    public function test_izin_per_endpoint(): void
    {
        $surat = $this->terbitkan('Siti Warga', '3201014912000001');
        User::factory()->operatorDenganIzin(['penduduk.lihat'])
            ->create(['username' => 'tanpa-surat']);
        $tokenLain = $this->login('tanpa-surat');

        foreach ([
            ['GET', '/api/v1/surat'],
            ['GET', "/api/v1/surat/{$surat->id}"],
            ['GET', '/api/v1/surat/ekspor'],
            ['GET', "/api/v1/surat/{$surat->id}/cetak"],
        ] as [$method, $uri]) {
            $this->minta($method, $uri)->assertUnauthorized();
            $this->minta($method, $uri, $tokenLain)->assertForbidden();
        }
        $this->minta('POST', "/api/v1/surat/{$surat->id}/batal", null, [
            'alasan_batal' => 'salah',
        ])->assertUnauthorized();
        $this->minta('POST', "/api/v1/surat/{$surat->id}/batal", $tokenLain, [
            'alasan_batal' => 'salah',
        ])->assertForbidden();
    }

    public function test_arsip_filter_dan_detail_snapshot(): void
    {
        $satu = $this->terbitkan('Siti Warga', '3201014912000001');
        $this->terbitkan('Budi Warga', '3201010101800002');

        $daftar = $this->minta('GET', '/api/v1/surat', $this->token)
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.nama_warga', 'Budi Warga');
        $this->assertStringNotContainsString(
            '3201014912000001', $daftar->getContent(),
        );
        $this->assertNotEmpty($daftar->json('jenis'));

        $this->minta('GET', '/api/v1/surat?q=Siti', $this->token)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $satu->id);
        $this->minta(
            'GET', '/api/v1/surat?status=dibatalkan', $this->token,
        )->assertOk()->assertJsonPath('meta.total', 0);

        $detail = $this->minta(
            'GET', "/api/v1/surat/{$satu->id}", $this->token,
        )->assertOk()
            ->assertJsonPath('data.nomor_lengkap', $satu->nomorLengkapBeku())
            ->assertJsonPath('data.nama_warga', 'Siti Warga')
            ->assertJsonPath('data.status', Surat::STATUS_TERBIT);
        $this->assertStringContainsString(
            'Siti Warga', (string) $detail->json('data.isi_html'),
        );
    }

    public function test_batal_beralasan_nomor_tidak_dipakai_ulang(): void
    {
        $satu = $this->terbitkan('Siti Warga', '3201014912000001');

        $this->minta('POST', "/api/v1/surat/{$satu->id}/batal", $this->token, [
            'alasan_batal' => '',
        ])->assertUnprocessable();

        $this->minta('POST', "/api/v1/surat/{$satu->id}/batal", $this->token, [
            'alasan_batal' => 'Salah nama warga',
        ])->assertOk()
            ->assertJsonPath('data.status', Surat::STATUS_DIBATALKAN)
            ->assertJsonPath('data.alasan_batal', 'Salah nama warga');

        // Batal dua kali ditolak.
        $this->minta('POST', "/api/v1/surat/{$satu->id}/batal", $this->token, [
            'alasan_batal' => 'lagi',
        ])->assertUnprocessable();

        $berikutnya = $this->terbitkan('Budi Warga', '3201010101800002');
        $this->assertNotSame(
            $satu->nomorLengkapBeku(), $berikutnya->nomorLengkapBeku(),
        );
        $this->assertStringContainsString(
            '/002/', $berikutnya->nomorLengkapBeku(),
        );
    }

    public function test_ekspor_csv_sesuai_filter(): void
    {
        $this->terbitkan('Siti Warga', '3201014912000001');
        $this->terbitkan('Budi Warga', '3201010101800002');

        $respons = $this->minta(
            'GET', '/api/v1/surat/ekspor?q=Siti', $this->token,
        )->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $isi = $respons->streamedContent();
        $this->assertStringContainsString('Siti Warga', $isi);
        $this->assertStringNotContainsString('Budi Warga', $isi);
        $this->assertStringNotContainsString('3201014912000001', $isi);
        $this->assertStringContainsString(
            'arsip-surat-', (string) $respons->headers
                ->get('Content-Disposition'),
        );
    }

    public function test_cetak_pdf_a4_f4_satu_halaman(): void
    {
        $surat = $this->terbitkan('Siti Warga', '3201014912000001');

        // Isi lembar dari service yang sama dengan panel: nomor
        // dan redaksi ada, URL QR verifikasi tanpa NIK utuh.
        $data = app(SuratService::class)->dataCetak($surat);
        $this->assertSame($surat->nomorLengkapBeku(), $data['nomor_lengkap']);
        $this->assertStringContainsString('Siti Warga', $data['isi_html']);
        $this->assertStringNotContainsString(
            '3201014912000001', $data['url_verifikasi'],
        );

        foreach (['A4', 'F4'] as $kertas) {
            $respons = $this->minta(
                'GET', "/api/v1/surat/{$surat->id}/cetak?kertas={$kertas}",
                $this->token,
            )->assertOk()
                ->assertHeader('Content-Type', 'application/pdf');
            $isi = $respons->getContent();
            $this->assertStringStartsWith('%PDF', $isi);
            // Satu halaman: tepat satu objek /Type /Page
            // (bukan /Pages) di berkas PDF.
            $this->assertSame(
                1,
                preg_match_all('#/Type\s*/Page(?![a-z])#', $isi),
                "PDF {$kertas} harus satu halaman",
            );
        }

        $this->minta(
            'GET', "/api/v1/surat/{$surat->id}/cetak?kertas=Letter",
            $this->token,
        )->assertUnprocessable();

        // Surat batal tetap satu halaman dengan tanda
        // DIBATALKAN di lembarnya (data status/alasan sama panel).
        $this->minta('POST', "/api/v1/surat/{$surat->id}/batal", $this->token, [
            'alasan_batal' => 'Salah nama warga',
        ])->assertOk();
        $dataBatal = app(SuratService::class)->dataCetak($surat->refresh());
        $this->assertSame(Surat::STATUS_DIBATALKAN, $dataBatal['status']);
        $this->assertSame('Salah nama warga', $dataBatal['alasan_batal']);
        $isiBatal = $this->minta(
            'GET', "/api/v1/surat/{$surat->id}/cetak", $this->token,
        )->assertOk()->getContent();
        $this->assertSame(
            1, preg_match_all('#/Type\s*/Page(?![a-z])#', $isiBatal),
        );
    }
}
