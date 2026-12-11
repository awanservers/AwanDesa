<?php

namespace Tests\Feature;

use App\Models\AsetDesa;
use App\Models\AuditLog;
use App\Models\PengaturanDesa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Inventaris inti API Android (kontrak §5.8, invarian 6–7):
 * daftar/filter, tambah/ubah satuan-massal, hapuskan/pulihkan,
 * hapus permanen 🔒 konfirmasi sandi + audit, foto privat,
 * ekspor CSV, cetak PDF. Label/scan/pinjam Task 14.
 */
class ApiInventarisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        PengaturanDesa::factory()->terpasang()->create();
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

    /** @param  array<string, mixed>  $data */
    private function minta(string $method, string $uri, ?string $token = null, array $data = []): TestResponse
    {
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

    /** @return array<string, mixed> */
    private function isian(array $timpa = []): array
    {
        return array_merge([
            'kode' => 'AST-100',
            'nama' => 'Laptop kantor',
            'kategori' => 'peralatan_mesin',
            'pencatatan' => 'satuan',
            'jumlah' => 1,
            'satuan' => 'unit',
            'kondisi' => 'baik',
            'lokasi' => 'Kantor desa',
            'nilai_perolehan' => 7500000,
        ], $timpa);
    }

    public function test_izin_per_aksi_ditegakkan(): void
    {
        $aset = AsetDesa::factory()->create();
        $this->minta('GET', '/api/v1/inventaris')->assertUnauthorized();

        $tokenLain = $this->tokenIzin('penduduk-saja', ['penduduk.lihat']);
        foreach ([
            ['GET', '/api/v1/inventaris'],
            ['GET', '/api/v1/inventaris/ekspor'],
            ['GET', '/api/v1/inventaris/cetak'],
            ['POST', '/api/v1/inventaris'],
            ['GET', "/api/v1/inventaris/{$aset->id}"],
            ['PUT', "/api/v1/inventaris/{$aset->id}"],
            ['POST', "/api/v1/inventaris/{$aset->id}/hapuskan"],
            ['POST', "/api/v1/inventaris/{$aset->id}/pulihkan"],
            ['GET', "/api/v1/inventaris/{$aset->id}/foto"],
            ['DELETE', "/api/v1/inventaris/{$aset->id}"],
        ] as [$method, $uri]) {
            $this->minta($method, $uri, $tokenLain, $this->isian())
                ->assertForbidden()
                ->assertJsonPath('kode', 'izin_ditolak');
        }

        // Lihat saja tidak bisa tambah/ubah/hapus/ekspor.
        $tokenLihat = $this->tokenIzin('lihat-saja', ['inventaris.lihat']);
        $this->minta('POST', '/api/v1/inventaris', $tokenLihat, $this->isian())
            ->assertForbidden();
        $this->minta('GET', '/api/v1/inventaris/ekspor', $tokenLihat)
            ->assertForbidden();
        $this->minta('DELETE', "/api/v1/inventaris/{$aset->id}", $tokenLihat)
            ->assertForbidden();
    }

    public function test_daftar_filter_satuan_massal_status_dan_detail_riwayat(): void
    {
        $laptop = AsetDesa::factory()->create([
            'kode' => 'AST-001', 'nama' => 'Laptop kantor',
            'kategori' => 'peralatan_mesin', 'pencatatan' => 'satuan',
            'jumlah' => 1, 'status' => AsetDesa::STATUS_AKTIF,
        ]);
        $kursi = AsetDesa::factory()->create([
            'kode' => 'AST-002', 'nama' => 'Kursi plastik',
            'kategori' => 'aset_tetap_lainnya', 'pencatatan' => 'massal',
            'jumlah' => 50, 'satuan' => 'buah',
            'status' => AsetDesa::STATUS_AKTIF,
        ]);
        AsetDesa::factory()->dihapuskan()->create([
            'kode' => 'AST-003', 'nama' => 'Printer lama',
        ]);
        $laptop->peminjaman()->create([
            'nama_peminjam' => 'Budi Warga',
            'jumlah' => 1,
            'tanggal_pinjam' => now()->subDays(3)->format('Y-m-d'),
            'tanggal_rencana_kembali' => now()->addDays(2)->format('Y-m-d'),
            'keperluan' => 'Rapat dusun',
        ]);

        $token = $this->tokenIzin('lihat-daftar', ['inventaris.lihat']);
        // Bawaan hanya aktif; nilai tidak ikut di daftar.
        $respons = $this->minta('GET', '/api/v1/inventaris', $token)
            ->assertOk()->assertJsonPath('meta.total', 2);
        $this->assertStringNotContainsString(
            'nilai_perolehan', $respons->getContent(),
        );
        $this->minta('GET', '/api/v1/inventaris?status=dihapuskan', $token)
            ->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.kode', 'AST-003');
        $this->minta('GET', '/api/v1/inventaris?status=dipinjam', $token)
            ->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $laptop->id)
            ->assertJsonPath('data.0.dipinjam', true);
        $this->minta('GET', '/api/v1/inventaris?q=kursi', $token)
            ->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $kursi->id)
            ->assertJsonPath('data.0.pencatatan', 'massal')
            ->assertJsonPath('data.0.jumlah', 50);
        $this->minta(
            'GET', '/api/v1/inventaris?kategori=peralatan_mesin', $token,
        )->assertOk()->assertJsonPath('meta.total', 1);

        // Detail: nilai + riwayat peminjaman + pilihan formulir.
        $this->minta('GET', "/api/v1/inventaris/{$laptop->id}", $token)
            ->assertOk()
            ->assertJsonPath('data.kode', 'AST-001')
            ->assertJsonPath('data.peminjaman.0.nama_peminjam', 'Budi Warga')
            ->assertJsonPath('data.peminjaman.0.masih_dipinjam', true)
            ->assertJsonStructure([
                'data' => ['nilai_perolehan', 'kategori_pilihan',
                    'pencatatan_pilihan', 'kondisi_pilihan'],
            ]);
    }

    public function test_tambah_ubah_validasi_dan_massal_lebih_dari_satu_ke_satuan_409(): void
    {
        $token = $this->tokenIzin('pengelola', [
            'inventaris.lihat', 'inventaris.tambah', 'inventaris.ubah',
        ]);

        $respons = $this->minta('POST', '/api/v1/inventaris', $token,
            $this->isian(['kode' => 'ast-100']))
            ->assertCreated()
            ->assertJsonPath('data.kode', 'AST-100');
        $id = (int) $respons->json('data.id');

        // Satuan jumlah bukan 1 ditolak validasi panel.
        $this->minta('POST', '/api/v1/inventaris', $token,
            $this->isian(['kode' => 'AST-101', 'jumlah' => 3]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('jumlah');
        // Kode dobel tidak peka huruf ditolak.
        $this->minta('POST', '/api/v1/inventaris', $token,
            $this->isian(['kode' => 'AST-100']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('kode');

        // Massal 50 kursi tidak bisa jadi satuan: 409 invarian 6.
        $kursi = AsetDesa::factory()->create([
            'kode' => 'AST-200', 'nama' => 'Kursi plastik',
            'kategori' => 'aset_tetap_lainnya', 'pencatatan' => 'massal',
            'jumlah' => 50, 'satuan' => 'buah',
        ]);
        $this->minta('PUT', "/api/v1/inventaris/{$kursi->id}", $token, [
            'pencatatan' => 'satuan', 'jumlah' => 1,
        ])->assertStatus(409)
            ->assertJsonPath('kode', 'massal_tidak_bisa_satuan');
        $this->assertSame('massal', $kursi->refresh()->pencatatan);
        $this->assertSame(50, $kursi->jumlah);

        // Ubah sebagian sah; satuan menjadi massal sah panel.
        $this->minta('PUT', "/api/v1/inventaris/{$id}", $token, [
            'lokasi' => 'Balai desa',
        ])->assertOk()->assertJsonPath('data.lokasi', 'Balai desa');
        $this->minta('PUT', "/api/v1/inventaris/{$id}", $token, [
            'pencatatan' => 'massal', 'jumlah' => 5,
        ])->assertOk()->assertJsonPath('data.jumlah', 5);
    }

    public function test_hapuskan_pulihkan_dan_hapus_permanen_konfirmasi_sandi_audit(): void
    {
        $aset = AsetDesa::factory()->create(['kode' => 'AST-300']);
        $token = $this->tokenIzin('penghapus', [
            'inventaris.lihat', 'inventaris.ubah', 'inventaris.hapus',
        ]);

        // Aset aktif tidak bisa hapus permanen langsung.
        $this->minta('POST', '/api/v1/auth/konfirmasi-sandi', $token, [
            'password' => 'password',
        ])->assertOk();
        $this->minta('DELETE', "/api/v1/inventaris/{$aset->id}", $token)
            ->assertUnprocessable();

        $this->minta('POST', "/api/v1/inventaris/{$aset->id}/hapuskan",
            $token, [
                'alasan_penghapusan' => 'Rusak berat',
                'tanggal_penghapusan' => now()->format('Y-m-d'),
            ])->assertOk()
            ->assertJsonPath('data.status', 'dihapuskan');
        $this->minta('POST', "/api/v1/inventaris/{$aset->id}/pulihkan",
            $token)->assertOk()
            ->assertJsonPath('data.status', 'aktif')
            ->assertJsonPath('data.alasan_penghapusan', null);

        $this->minta('POST', "/api/v1/inventaris/{$aset->id}/hapuskan",
            $token, [
                'alasan_penghapusan' => 'Rusak berat',
                'tanggal_penghapusan' => now()->format('Y-m-d'),
            ])->assertOk();

        // Token HP lain tanpa konfirmasi: 428 walau berizin hapus.
        $tokenLain = $this->login('penghapus', 'HP Lain');
        $this->minta('DELETE', "/api/v1/inventaris/{$aset->id}", $tokenLain)
            ->assertStatus(428)
            ->assertJsonPath('kode', 'konfirmasi_sandi_dibutuhkan');
        $this->assertNotNull(AsetDesa::find($aset->id));

        $this->minta('DELETE', "/api/v1/inventaris/{$aset->id}", $token)
            ->assertOk();
        $this->assertNull(AsetDesa::find($aset->id));
        $this->assertTrue(AuditLog::query()
            ->where('aksi', 'inventaris_dihapus_permanen')
            ->exists());
    }

    public function test_foto_privat_berizin_dan_ekspor_cetak_filter(): void
    {
        Storage::fake('privat');
        Storage::fake('public');
        $token = $this->tokenIzin('pengelola-foto', [
            'inventaris.lihat', 'inventaris.tambah', 'inventaris.ekspor',
        ]);

        $respons = $this->minta('POST', '/api/v1/inventaris', $token, [
            ...$this->isian(),
            'foto' => UploadedFile::fake()->image('aset.jpg', 40, 40),
        ])->assertCreated()
            ->assertJsonPath('data.ada_foto', true);
        $id = (int) $respons->json('data.id');
        $this->assertStringNotContainsString(
            'foto_path', $respons->getContent(),
        );

        $this->minta('GET', "/api/v1/inventaris/{$id}/foto", $token)
            ->assertOk();
        $tokenLain = $this->tokenIzin('tanpa-lihat', ['penduduk.lihat']);
        $this->minta('GET', "/api/v1/inventaris/{$id}/foto", $tokenLain)
            ->assertForbidden();

        AsetDesa::factory()->create([
            'kode' => 'AST-999', 'nama' => 'Tenda kerucut',
            'kategori' => 'aset_tetap_lainnya', 'pencatatan' => 'massal',
            'jumlah' => 3, 'satuan' => 'set',
        ]);

        $ekspor = $this->minta(
            'GET', '/api/v1/inventaris/ekspor?kategori=peralatan_mesin',
            $token,
        )->assertOk();
        $isi = $ekspor->streamedContent();
        $this->assertStringContainsString('AST-100', $isi);
        $this->assertStringNotContainsString('AST-999', $isi);
        $this->assertTrue(AuditLog::query()
            ->where('aksi', 'inventaris_diekspor')->exists());

        $cetak = $this->minta(
            'GET', '/api/v1/inventaris/cetak?kategori=peralatan_mesin',
            $token,
        )->assertOk();
        $this->assertStringStartsWith('%PDF', $cetak->getContent());
        $this->assertTrue(AuditLog::query()
            ->where('aksi', 'inventaris_dicetak')->exists());
    }
}
