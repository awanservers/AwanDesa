<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Pengaduan;
use App\Models\PengaturanDesa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Pengaduan API Android (kontrak §5.7): kelola saja tanpa POST
 * buat, daftar tanpa HP/isi/catatan, detail + foto privat
 * berizin, ubah status/catatan, hapus spam beserta foto dan
 * audit. Aturan sama panel lewat PengaduanService bersama.
 */
class ApiPengaduanTest extends TestCase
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

    /** @param  list<string>  $izin */
    private function tokenIzin(string $username, array $izin): string
    {
        User::factory()->operatorDenganIzin($izin)
            ->create(['username' => $username]);

        return $this->login($username);
    }

    public function test_izin_per_aksi_dan_tidak_ada_post_buat(): void
    {
        $pengaduan = Pengaduan::factory()->create();
        $this->minta('GET', '/api/v1/pengaduan')->assertUnauthorized();

        // Tanpa izin pengaduan sama sekali: semua aksi ditolak.
        $tokenLain = $this->tokenIzin('penduduk-saja', ['penduduk.lihat']);
        $this->minta('GET', '/api/v1/pengaduan', $tokenLain)
            ->assertForbidden()->assertJsonPath('kode', 'izin_ditolak');
        $this->minta('GET', '/api/v1/pengaduan/cetak', $tokenLain)
            ->assertForbidden();
        $this->minta('GET', "/api/v1/pengaduan/{$pengaduan->id}", $tokenLain)
            ->assertForbidden();
        $this->minta('GET', "/api/v1/pengaduan/{$pengaduan->id}/foto", $tokenLain)
            ->assertForbidden();
        $this->minta('PUT', "/api/v1/pengaduan/{$pengaduan->id}", $tokenLain, [
            'status' => 'selesai',
        ])->assertForbidden();
        $this->minta('DELETE', "/api/v1/pengaduan/{$pengaduan->id}", $tokenLain)
            ->assertForbidden();

        // Lihat saja tidak bisa ubah/hapus; ubah saja tidak bisa
        // hapus; hapus saja tidak bisa lihat.
        $tokenLihat = $this->tokenIzin('lihat-saja', ['pengaduan.lihat']);
        $this->minta('PUT', "/api/v1/pengaduan/{$pengaduan->id}", $tokenLihat, [
            'status' => 'selesai',
        ])->assertForbidden();
        $this->minta('DELETE', "/api/v1/pengaduan/{$pengaduan->id}", $tokenLihat)
            ->assertForbidden();

        $tokenUbah = $this->tokenIzin('ubah-saja', ['pengaduan.ubah']);
        $this->minta('GET', '/api/v1/pengaduan', $tokenUbah)
            ->assertForbidden();
        $this->minta('DELETE', "/api/v1/pengaduan/{$pengaduan->id}", $tokenUbah)
            ->assertForbidden();

        // App tidak membuat pengaduan: tidak ada POST buat,
        // bahkan untuk admin.
        User::factory()->admin()->create(['username' => 'admin-uji']);
        $tokenAdmin = $this->login('admin-uji');
        $this->minta('POST', '/api/v1/pengaduan', $tokenAdmin, [
            'nama' => 'Warga', 'judul' => 'Spam',
        ])->assertStatus(405);
        $this->assertSame(1, Pengaduan::count());
    }

    public function test_daftar_filter_baru_didahulukan_tanpa_hp_isi_catatan(): void
    {
        $selesai = Pengaduan::factory()->create([
            'judul' => 'Sampah sudah diangkut',
            // Kategori dipaku: factory acak bisa infrastruktur dan
            // mengacaukan hitungan filter di bawah (flaky).
            'kategori' => 'kebersihan',
            'status' => Pengaduan::STATUS_SELESAI,
            'created_at' => now(),
        ]);
        $baru = Pengaduan::factory()->create([
            'judul' => 'Jalan berlubang',
            'nama' => 'Siti Warga',
            'hp' => '+6281234567890',
            'isi' => 'Isi rahasia pengaduan jalan.',
            'kategori' => 'infrastruktur',
            'status' => Pengaduan::STATUS_BARU,
            'catatan_internal' => 'Catatan rahasia petugas.',
            'created_at' => now()->subDays(2),
        ]);
        Pengaduan::factory()->create([
            'judul' => 'Lampu jalan mati',
            'kategori' => 'infrastruktur',
            'status' => Pengaduan::STATUS_DIPROSES,
        ]);

        $token = $this->tokenIzin('lihat-daftar', ['pengaduan.lihat']);
        $respons = $this->minta('GET', '/api/v1/pengaduan', $token)
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            // Baru didahulukan walau lebih lama, selesai terakhir.
            ->assertJsonPath('data.0.id', $baru->id)
            ->assertJsonPath('data.0.nama', 'Siti Warga')
            ->assertJsonPath('data.0.kategori_label', 'Infrastruktur')
            ->assertJsonPath('data.0.status_label', 'Baru')
            ->assertJsonPath('data.0.ada_foto', false)
            ->assertJsonPath('data.2.id', $selesai->id);
        $isi = $respons->getContent();
        $this->assertStringNotContainsString('+6281234567890', $isi);
        $this->assertStringNotContainsString('Isi rahasia', $isi);
        $this->assertStringNotContainsString('Catatan rahasia', $isi);
        $this->assertStringNotContainsString('foto_path', $isi);

        // Filter status + kategori sama panel; nilai ngawur
        // dibuang menjadi kosong, bukan error.
        $this->minta('GET', '/api/v1/pengaduan?status=baru', $token)
            ->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $baru->id);
        $this->minta('GET', '/api/v1/pengaduan?kategori=infrastruktur', $token)
            ->assertOk()->assertJsonPath('meta.total', 2);
        $this->minta('GET', '/api/v1/pengaduan?status=ngawur', $token)
            ->assertOk()->assertJsonPath('meta.total', 3);
        $this->minta('GET', '/api/v1/pengaduan?q=berlubang', $token)
            ->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_detail_dan_foto_privat_berizin(): void
    {
        Storage::fake('privat');
        Storage::fake('public');
        Storage::disk('privat')->put('pengaduan/foto/abc123.jpg', 'isi-foto');
        $pengaduan = Pengaduan::factory()->create([
            'nama' => 'Siti Warga',
            'hp' => '+6281234567890',
            'isi' => 'Jalan di RT 3 berlubang besar.',
            'foto_path' => 'pengaduan/foto/abc123.jpg',
            'catatan_internal' => 'Sudah dicek petugas.',
        ]);

        $token = $this->tokenIzin('lihat-detail', ['pengaduan.lihat']);
        $respons = $this->minta('GET', "/api/v1/pengaduan/{$pengaduan->id}", $token)
            ->assertOk()
            ->assertJsonPath('data.nama', 'Siti Warga')
            ->assertJsonPath('data.hp', '+6281234567890')
            ->assertJsonPath('data.tautan_wa', 'https://wa.me/6281234567890')
            ->assertJsonPath('data.isi', 'Jalan di RT 3 berlubang besar.')
            ->assertJsonPath('data.catatan_internal', 'Sudah dicek petugas.')
            ->assertJsonPath('data.ada_foto', true)
            ->assertJsonPath(
                'data.foto_url', "/api/v1/pengaduan/{$pengaduan->id}/foto",
            )
            ->assertJsonPath('data.status_pilihan.0.nilai', 'baru');
        // Path berkas dan data lokasi tidak pernah dikirim.
        $this->assertStringNotContainsString(
            'pengaduan/foto/abc123.jpg', $respons->getContent(),
        );

        $foto = $this->minta('GET', "/api/v1/pengaduan/{$pengaduan->id}/foto", $token)
            ->assertOk();
        $this->assertSame('isi-foto', $foto->streamedContent());

        // Tanpa foto, berkas hilang, path traversal semua 404 sama.
        $tanpaFoto = Pengaduan::factory()->create(['foto_path' => null]);
        $this->minta('GET', "/api/v1/pengaduan/{$tanpaFoto->id}", $token)
            ->assertOk()->assertJsonPath('data.foto_url', null);
        $hilang = Pengaduan::factory()->create([
            'foto_path' => 'pengaduan/foto/tidak-ada.jpg',
        ]);
        $traversal = Pengaduan::factory()->create([
            'foto_path' => 'pengaduan/foto/../../penduduk/foto/warga.jpg',
        ]);
        foreach ([$tanpaFoto, $hilang, $traversal] as $item) {
            $this->minta('GET', "/api/v1/pengaduan/{$item->id}/foto", $token)
                ->assertNotFound();
        }
    }

    public function test_ubah_status_catatan_teraudit_tanpa_isi_catatan_di_log(): void
    {
        $pengaduan = Pengaduan::factory()->create([
            'status' => 'baru', 'catatan_internal' => null,
        ]);
        $token = $this->tokenIzin('pengubah', [
            'pengaduan.lihat', 'pengaduan.ubah',
        ]);

        $this->minta('PUT', "/api/v1/pengaduan/{$pengaduan->id}", $token, [
            'status' => 'diproses',
            'catatan_internal' => '  Petugas turun besok pagi.  ',
        ])->assertOk()
            ->assertJsonPath('data.status', 'diproses')
            ->assertJsonPath('data.catatan_internal', 'Petugas turun besok pagi.')
            ->assertJsonPath('pesan', 'Pengaduan berhasil diperbarui.');

        $log = AuditLog::sole();
        $this->assertSame('pengaduan_status_diubah', $log->aksi);
        $this->assertSame(['baru', 'diproses'], $log->perubahan['status']);
        $this->assertStringNotContainsString(
            'Petugas turun', json_encode($log->perubahan),
        );

        // Status ngawur ditolak 422, data tidak berubah.
        $this->minta('PUT', "/api/v1/pengaduan/{$pengaduan->id}", $token, [
            'status' => 'ngawur',
        ])->assertUnprocessable()
            ->assertJsonPath('kode', 'validasi_gagal');
        $this->assertSame('diproses', $pengaduan->fresh()->status);

        // Simpan tanpa perubahan tidak menulis audit baru.
        $this->minta('PUT', "/api/v1/pengaduan/{$pengaduan->id}", $token, [
            'status' => 'diproses',
            'catatan_internal' => 'Petugas turun besok pagi.',
        ])->assertOk()
            ->assertJsonPath('pesan', 'Tidak ada perubahan pada pengaduan ini.');
        $this->assertSame(1, AuditLog::count());
    }

    public function test_hapus_spam_beserta_foto_teraudit_tanpa_data_pengadu(): void
    {
        Storage::fake('privat');
        Storage::disk('privat')->put('pengaduan/foto/spam.jpg', 'isi-spam');
        $spam = Pengaduan::factory()->create([
            'nama' => 'Pengirim Spam',
            'hp' => '+6281299999999',
            'isi' => 'Isi spam rahasia.',
            'foto_path' => 'pengaduan/foto/spam.jpg',
        ]);

        $token = $this->tokenIzin('penghapus', ['pengaduan.hapus']);
        $this->minta('DELETE', "/api/v1/pengaduan/{$spam->id}", $token)
            ->assertOk()
            ->assertJsonPath('pesan', 'Pengaduan berhasil dihapus.');

        $this->assertDatabaseMissing('pengaduan', ['id' => $spam->id]);
        Storage::disk('privat')->assertMissing('pengaduan/foto/spam.jpg');

        $log = AuditLog::sole();
        $this->assertSame('pengaduan_dihapus', $log->aksi);
        $isiLog = json_encode($log->perubahan);
        $this->assertStringNotContainsString('Pengirim Spam', $isiLog);
        $this->assertStringNotContainsString('+6281299999999', $isiLog);
        $this->assertStringNotContainsString('Isi spam', $isiLog);
    }

    public function test_cetak_pdf_sesuai_filter_tanpa_hp_isi_catatan(): void
    {
        Pengaduan::factory()->create([
            'judul' => 'Jalan berlubang',
            'nama' => 'Siti Warga',
            'hp' => '+6281234567890',
            'isi' => 'Isi rahasia pengaduan.',
            'status' => 'baru',
            'catatan_internal' => 'Catatan rahasia.',
        ]);
        Pengaduan::factory()->create([
            'judul' => 'Sampah selesai',
            'status' => 'selesai',
        ]);

        $token = $this->tokenIzin('pencetak', ['pengaduan.lihat']);
        $respons = $this->minta(
            'GET', '/api/v1/pengaduan/cetak?status=baru', $token,
        )->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString(
            'daftar-pengaduan-',
            (string) $respons->headers->get('content-disposition'),
        );
        $pdf = $respons->getContent();
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringNotContainsString('+6281234567890', $pdf);
        $this->assertStringNotContainsString('Isi rahasia', $pdf);
        $this->assertStringNotContainsString('Catatan rahasia', $pdf);

        $log = AuditLog::sole();
        $this->assertSame('pengaduan_dicetak', $log->aksi);
        $this->assertSame(1, $log->perubahan['jumlah_baris'][1]);
    }
}
