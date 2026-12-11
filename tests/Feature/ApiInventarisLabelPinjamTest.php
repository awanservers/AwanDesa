<?php

namespace Tests\Feature;

use App\Models\AsetDesa;
use App\Models\AuditLog;
use App\Models\PeminjamanAset;
use App\Models\PengaturanDesa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Label QR, scan kode, dan pinjam/kembali inventaris API
 * Android (kontrak §5.8, invarian 7): QR label sama panel
 * (URL detail wajib login, nilai tidak bocor), label lama
 * tetap dikenali scan, pinjam dobel ditolak, kembali
 * tercatat riwayatnya.
 */
class ApiInventarisLabelPinjamTest extends TestCase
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

    /** @param  list<string>  $izin */
    private function tokenIzin(string $username, array $izin): string
    {
        User::factory()->operatorDenganIzin($izin)
            ->create(['username' => $username]);

        return $this->login($username);
    }

    private function aset(array $timpa = []): AsetDesa
    {
        return AsetDesa::factory()->create(array_merge([
            'kode' => 'AST-001',
            'nama' => 'Laptop kantor',
            'kategori' => 'peralatan_mesin',
            'pencatatan' => 'satuan',
            'jumlah' => 1,
            'satuan' => 'unit',
            'kondisi' => 'baik',
            'status' => 'aktif',
            'nilai_perolehan' => 7500000,
        ], $timpa));
    }

    /** @return array<string, mixed> */
    private function muatanPinjam(array $timpa = []): array
    {
        return array_merge([
            'nama_peminjam' => 'Slamet Warga',
            'nomor_hp' => '081234567890',
            'jumlah' => 1,
            'tanggal_pinjam' => '2026-12-10',
            'tanggal_rencana_kembali' => '2026-12-17',
            'keperluan' => 'Acara hajatan warga.',
        ], $timpa);
    }

    public function test_label_pdf_terfilter_dan_satu_tanpa_nilai(): void
    {
        $laptop = $this->aset();
        $this->aset([
            'kode' => 'AST-002', 'nama' => 'Kursi plastik',
            'pencatatan' => 'massal', 'jumlah' => 50, 'satuan' => 'buah',
        ]);
        $this->aset([
            'kode' => 'AST-003', 'nama' => 'Printer lama',
            'status' => 'dihapuskan',
        ]);

        $this->minta('GET', '/api/v1/inventaris/label')
            ->assertUnauthorized();
        $tokenLain = $this->tokenIzin('penduduk-saja', ['penduduk.lihat']);
        $this->minta('GET', '/api/v1/inventaris/label', $tokenLain)
            ->assertForbidden()
            ->assertJsonPath('kode', 'izin_ditolak');
        $this->minta(
            'GET', "/api/v1/inventaris/{$laptop->id}/label", $tokenLain,
        )->assertForbidden();

        $token = $this->tokenIzin('lihat-inventaris', ['inventaris.lihat']);
        $respons = $this->minta(
            'GET', '/api/v1/inventaris/label?q=laptop', $token,
        )->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $respons->getContent());
        // Nilai aset tidak ikut label.
        $this->assertStringNotContainsString(
            '7.500.000', $respons->getContent(),
        );

        $satu = $this->minta(
            'GET', "/api/v1/inventaris/{$laptop->id}/label", $token,
        )->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload('label-AST-001.pdf');
        $this->assertStringStartsWith('%PDF', $satu->getContent());
    }

    public function test_scan_kode_dikenal_dan_tidak_dikenal(): void
    {
        $aset = $this->aset();
        $tokenLain = $this->tokenIzin('penduduk-saja', ['penduduk.lihat']);
        $this->minta('GET', '/api/v1/inventaris/kode/AST-001', $tokenLain)
            ->assertForbidden();

        $token = $this->tokenIzin('lihat-inventaris', ['inventaris.lihat']);
        // Kode tercetak, tidak peka huruf.
        $this->minta('GET', '/api/v1/inventaris/kode/ast-001', $token)
            ->assertOk()
            ->assertJsonPath('data.id', $aset->id)
            ->assertJsonPath('data.kode', 'AST-001');
        // Id angka.
        $this->minta('GET', "/api/v1/inventaris/kode/{$aset->id}", $token)
            ->assertOk()
            ->assertJsonPath('data.id', $aset->id);
        // URL label lama panel tetap dikenali.
        $urlLama = urlencode(route('inventaris.show', $aset->id));
        $this->minta('GET', "/api/v1/inventaris/kode/{$urlLama}", $token)
            ->assertOk()
            ->assertJsonPath('data.id', $aset->id);

        $this->minta('GET', '/api/v1/inventaris/kode/TIDAK-ADA', $token)
            ->assertNotFound()
            ->assertJsonPath('kode', 'kode_label_tidak_dikenal');
    }

    public function test_pinjam_dobel_ditolak_kembali_tercatat(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $aset = $this->aset();
        $tokenLihat = $this->tokenIzin('lihat-saja', ['inventaris.lihat']);
        $this->minta(
            'POST', "/api/v1/inventaris/{$aset->id}/pinjamkan",
            $tokenLihat, $this->muatanPinjam(),
        )->assertForbidden();

        $token = $this->tokenIzin('pengelola', [
            'inventaris.lihat', 'inventaris.ubah',
        ]);
        $respons = $this->minta(
            'POST', "/api/v1/inventaris/{$aset->id}/pinjamkan",
            $token, $this->muatanPinjam(),
        )->assertOk()
            ->assertJsonPath('data.peminjaman.0.nama_peminjam', 'Slamet Warga')
            ->assertJsonPath('data.peminjaman.0.masih_dipinjam', true);
        $peminjamanId = $respons->json('data.peminjaman.0.id');
        $this->assertSame(
            '[terisi]',
            AuditLog::where('aksi', 'inventaris_dipinjamkan')
                ->sole()->perubahan['nomor_hp'][1],
        );

        // Pinjam dobel satuan ditolak.
        $this->minta(
            'POST', "/api/v1/inventaris/{$aset->id}/pinjamkan",
            $token, $this->muatanPinjam(['nama_peminjam' => 'Warga Lain']),
        )->assertUnprocessable()
            ->assertJsonPath('kode', 'validasi_gagal');
        $this->assertSame(1, PeminjamanAset::count());

        // Kembali tercatat riwayatnya.
        $this->travelTo('2026-12-12 10:00:00');
        $this->minta(
            'POST',
            "/api/v1/inventaris/{$aset->id}/peminjaman/{$peminjamanId}/kembalikan",
            $token,
            [
                'tanggal_kembali' => '2026-12-12',
                'kondisi_kembali' => 'baik',
                'catatan_kembali' => 'Kembali lengkap.',
            ],
        )->assertOk()
            ->assertJsonPath('data.peminjaman.0.tanggal_kembali', '2026-12-12')
            ->assertJsonPath('data.peminjaman.0.masih_dipinjam', false);
        $this->assertTrue(
            AuditLog::where('aksi', 'inventaris_dikembalikan')->exists(),
        );

        // Kembali dua kali ditolak.
        $this->minta(
            'POST',
            "/api/v1/inventaris/{$aset->id}/peminjaman/{$peminjamanId}/kembalikan",
            $token,
            [
                'tanggal_kembali' => '2026-12-12',
                'kondisi_kembali' => 'baik',
            ],
        )->assertUnprocessable();
    }

    public function test_aset_dihapuskan_tidak_bisa_dipinjam(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $aset = $this->aset(['status' => 'dihapuskan']);
        $token = $this->tokenIzin('pengelola', [
            'inventaris.lihat', 'inventaris.ubah',
        ]);

        $this->minta(
            'POST', "/api/v1/inventaris/{$aset->id}/pinjamkan",
            $token, $this->muatanPinjam(),
        )->assertUnprocessable();
        $this->assertSame(0, PeminjamanAset::count());
    }
}
