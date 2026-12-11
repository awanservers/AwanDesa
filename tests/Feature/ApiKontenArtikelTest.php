<?php

namespace Tests\Feature;

use App\Models\Artikel;
use App\Models\AuditLog;
use App\Models\KategoriArtikel;
use App\Models\PengaturanDesa;
use App\Models\User;
use App\Support\IsiArtikel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Artikel + kategori artikel API Android (kontrak §5.6): izin
 * konten per aksi (Operator Website tanpa hapus), daftar/filter/
 * detail, draf/terbit bersampul multipart, ubah, hapus beserta
 * berkas, kategori terpakai, dan isi berbahaya yang tidak pernah
 * menjadi markup publik. Aturan sama panel lewat
 * KontenArtikelService bersama.
 */
class ApiKontenArtikelTest extends TestCase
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

    /**
     * Kirim multipart (sampul) seperti app: POST biasa untuk buat,
     * POST _method=PUT untuk ubah.
     *
     * @param  array<string, mixed>  $data
     */
    private function mintaBerkas(string $uri, string $token, array $data): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->call('POST', $uri, $data, [], [], [
            'HTTP_AUTHORIZATION' => "Bearer {$token}",
            'HTTP_ACCEPT' => 'application/json',
        ]);
    }

    /** @param  list<string>  $izin */
    private function tokenIzin(string $username, array $izin): string
    {
        User::factory()->operatorDenganIzin($izin)
            ->create(['username' => $username]);

        return $this->login($username);
    }

    private function tokenAdmin(string $username = 'admin-uji'): string
    {
        User::factory()->admin()->create(['username' => $username]);

        return $this->login($username);
    }

    /** @param  array<string, mixed>  $timpah
     * @return array<string, mixed> */
    private function muatan(array $timpah = []): array
    {
        return array_merge([
            'judul' => 'Gotong Royong Membersihkan Sungai',
            'kategori_artikel_id' => null,
            'ringkasan' => 'Warga bergotong royong membersihkan sungai desa.',
            'isi' => "Warga berkumpul sejak pagi.\n\nSungai kembali bersih.",
            'status' => 'draf',
            'diterbitkan_pada' => null,
        ], $timpah);
    }

    public function test_izin_per_aksi_operator_website_tanpa_hapus(): void
    {
        $artikel = Artikel::factory()->create();
        $kategori = KategoriArtikel::factory()->create();
        $this->minta('GET', '/api/v1/konten/artikel')->assertUnauthorized();
        $this->minta('GET', '/api/v1/konten/kategori')->assertUnauthorized();

        // Tanpa izin konten: semua aksi ditolak.
        $tokenLain = $this->tokenIzin('penduduk-saja', ['penduduk.lihat']);
        foreach ([
            ['GET', '/api/v1/konten/artikel'],
            ['POST', '/api/v1/konten/artikel'],
            ['GET', "/api/v1/konten/artikel/{$artikel->id}"],
            ['PUT', "/api/v1/konten/artikel/{$artikel->id}"],
            ['DELETE', "/api/v1/konten/artikel/{$artikel->id}"],
            ['GET', '/api/v1/konten/kategori'],
            ['POST', '/api/v1/konten/kategori'],
            ['GET', "/api/v1/konten/kategori/{$kategori->id}"],
            ['PUT', "/api/v1/konten/kategori/{$kategori->id}"],
            ['DELETE', "/api/v1/konten/kategori/{$kategori->id}"],
        ] as [$method, $uri]) {
            $this->minta($method, $uri, $tokenLain, $this->muatan())
                ->assertForbidden()->assertJsonPath('kode', 'izin_ditolak');
        }

        // Lihat saja: daftar/detail terbuka, tulis tertutup.
        $tokenLihat = $this->tokenIzin('lihat-saja', ['konten.lihat']);
        $this->minta('GET', '/api/v1/konten/artikel', $tokenLihat)->assertOk();
        $this->minta('GET', "/api/v1/konten/artikel/{$artikel->id}", $tokenLihat)
            ->assertOk();
        $this->minta('POST', '/api/v1/konten/artikel', $tokenLihat, $this->muatan())
            ->assertForbidden();
        $this->minta('PUT', "/api/v1/konten/artikel/{$artikel->id}", $tokenLihat, $this->muatan())
            ->assertForbidden();
        $this->minta('DELETE', "/api/v1/konten/artikel/{$artikel->id}", $tokenLihat)
            ->assertForbidden();
        $this->minta('POST', '/api/v1/konten/kategori', $tokenLihat, ['nama' => 'Berita'])
            ->assertForbidden();
        $this->minta('DELETE', "/api/v1/konten/kategori/{$kategori->id}", $tokenLihat)
            ->assertForbidden();

        // Operator Website (paket peran): lihat/tambah/ubah bisa,
        // hapus artikel maupun kategori tetap 403.
        User::factory()->denganPeran('operator-website')
            ->create(['username' => 'op-website']);
        $tokenWebsite = $this->login('op-website');
        $this->minta('POST', '/api/v1/konten/artikel', $tokenWebsite, $this->muatan())
            ->assertCreated();
        $this->minta('DELETE', "/api/v1/konten/artikel/{$artikel->id}", $tokenWebsite)
            ->assertForbidden()->assertJsonPath('kode', 'izin_ditolak');
        $this->minta('DELETE', "/api/v1/konten/kategori/{$kategori->id}", $tokenWebsite)
            ->assertForbidden();
        $this->assertDatabaseHas('artikel', ['id' => $artikel->id]);
        $this->assertDatabaseHas('kategori_artikel', ['id' => $kategori->id]);
    }

    public function test_daftar_filter_dan_detail_artikel(): void
    {
        $kategori = KategoriArtikel::factory()->create(['nama' => 'Berita Desa']);
        $draf = Artikel::factory()->create([
            'judul' => 'Rencana Pembangunan Jalan',
            'kategori_artikel_id' => $kategori->id,
        ]);
        $terbit = Artikel::factory()->terbit()->create([
            'judul' => 'Panen Raya Tahun Ini',
        ]);
        $token = $this->tokenAdmin();

        $daftar = $this->minta('GET', '/api/v1/konten/artikel', $token)
            ->assertOk()->assertJsonPath('meta.total', 2);
        $judul = array_column($daftar->json('data'), 'judul');
        $this->assertContains('Rencana Pembangunan Jalan', $judul);
        $this->assertContains('Panen Raya Tahun Ini', $judul);

        // Filter status, kategori, dan kata judul.
        $this->minta('GET', '/api/v1/konten/artikel?status=draf', $token)
            ->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $draf->id)
            ->assertJsonPath('data.0.kategori.nama', 'Berita Desa')
            ->assertJsonPath('data.0.terbit_publik', false);
        $this->minta(
            'GET',
            "/api/v1/konten/artikel?kategori_artikel_id={$kategori->id}",
            $token,
        )->assertOk()->assertJsonPath('meta.total', 1);
        $this->minta('GET', '/api/v1/konten/artikel?q=Panen', $token)
            ->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $terbit->id)
            ->assertJsonPath('data.0.terbit_publik', true);
        // Status tidak dikenal dibuang, bukan error.
        $this->minta('GET', '/api/v1/konten/artikel?status=ngawur', $token)
            ->assertOk()->assertJsonPath('meta.total', 2);

        // Detail formulir ubah: isi utuh + pilihan kategori/status.
        $this->minta('GET', "/api/v1/konten/artikel/{$draf->id}", $token)
            ->assertOk()
            ->assertJsonPath('data.judul', 'Rencana Pembangunan Jalan')
            ->assertJsonPath('data.kategori_artikel_id', $kategori->id)
            ->assertJsonPath('data.status', 'draf')
            ->assertJsonPath('data.kategori_pilihan.0.nama', 'Berita Desa')
            ->assertJsonPath('data.izin.hapus', true);
        $this->assertNotSame('', (string) $this->minta(
            'GET', "/api/v1/konten/artikel/{$draf->id}", $token,
        )->json('data.isi'));
    }

    public function test_buat_draf_dan_terbit_bersampul_lalu_ubah_hapus(): void
    {
        Storage::fake('public');
        $kategori = KategoriArtikel::factory()->create();
        $token = $this->tokenAdmin();

        // Draf bersampul multipart.
        $draf = $this->mintaBerkas('/api/v1/konten/artikel', $token, $this->muatan([
            'kategori_artikel_id' => $kategori->id,
            'foto_sampul' => UploadedFile::fake()->image('sampul.jpg', 80, 60),
        ]))->assertCreated()
            ->assertJsonPath('data.status', 'draf')
            ->assertJsonPath('data.terbit_publik', false)
            ->assertJsonPath('pesan', 'Artikel Gotong Royong Membersihkan Sungai disimpan sebagai draf.');
        $artikel = Artikel::findOrFail($draf->json('data.id'));
        $this->assertSame('gotong-royong-membersihkan-sungai', $artikel->slug);
        $this->assertNotNull($artikel->foto_sampul_path);
        Storage::disk('public')->assertExists($artikel->foto_sampul_path);
        $this->assertStringContainsString(
            $artikel->foto_sampul_path,
            (string) $draf->json('data.foto_sampul_url'),
        );

        // Judul sama: slug unik berakhiran, bukan galat.
        $kedua = $this->minta('POST', '/api/v1/konten/artikel', $token, $this->muatan([
            'status' => 'terbit',
        ]))->assertCreated()
            ->assertJsonPath('data.status', 'terbit')
            ->assertJsonPath('data.terbit_publik', true);
        $this->assertNotSame($artikel->slug, $kedua->json('data.slug'));
        $this->assertNotNull($kedua->json('data.diterbitkan_pada'));

        // Terbit terjadwal: pesan jujur belum tampil publik.
        $jadwal = now('Asia/Jakarta')->addDays(3)->format('Y-m-d\TH:i');
        $this->minta('POST', '/api/v1/konten/artikel', $token, $this->muatan([
            'judul' => 'Pengumuman Mendatang',
            'status' => 'terbit',
            'diterbitkan_pada' => $jadwal,
        ]))->assertCreated()
            ->assertJsonPath('data.terbit_publik', false)
            ->assertJsonPath(
                'pesan',
                fn (string $pesan): bool => str_contains($pesan, 'dijadwalkan terbit'),
            );

        // Ubah judul + ganti sampul via POST _method=PUT: slug
        // tetap, berkas sampul lama dibersihkan.
        $sampulLama = $artikel->foto_sampul_path;
        $this->mintaBerkas("/api/v1/konten/artikel/{$artikel->id}", $token, [
            '_method' => 'PUT',
            ...$this->muatan([
                'judul' => 'Gotong Royong Sungai Bersih',
                'kategori_artikel_id' => $kategori->id,
                'status' => 'terbit',
            ]),
            'foto_sampul' => UploadedFile::fake()->image('baru.png', 80, 60),
        ])->assertOk()
            ->assertJsonPath('data.judul', 'Gotong Royong Sungai Bersih')
            ->assertJsonPath('data.slug', 'gotong-royong-membersihkan-sungai');
        $artikel->refresh();
        $this->assertNotSame($sampulLama, $artikel->foto_sampul_path);
        Storage::disk('public')->assertMissing($sampulLama);
        Storage::disk('public')->assertExists($artikel->foto_sampul_path);

        // Hapus: artikel dan berkas sampul hilang, audit tercatat.
        $sampulAkhir = $artikel->foto_sampul_path;
        $this->minta('DELETE', "/api/v1/konten/artikel/{$artikel->id}", $token)
            ->assertOk()
            ->assertJsonPath('pesan', 'Artikel Gotong Royong Sungai Bersih berhasil dihapus.');
        $this->assertDatabaseMissing('artikel', ['id' => $artikel->id]);
        Storage::disk('public')->assertMissing($sampulAkhir);
        $this->assertTrue(AuditLog::query()
            ->where('aksi', 'artikel_dihapus')
            ->exists());
    }

    public function test_kategori_crud_dan_kategori_terpakai(): void
    {
        $token = $this->tokenAdmin();

        $dibuat = $this->minta('POST', '/api/v1/konten/kategori', $token, [
            'nama' => 'Berita Desa',
        ])->assertCreated()
            ->assertJsonPath('data.nama', 'Berita Desa')
            ->assertJsonPath('data.slug', 'berita-desa')
            ->assertJsonPath('data.jumlah_artikel', 0);
        $kategoriId = $dibuat->json('data.id');

        // Nama sama: slug unik, urutan sesudahnya.
        $kedua = $this->minta('POST', '/api/v1/konten/kategori', $token, [
            'nama' => 'Berita Desa',
        ])->assertCreated();
        $this->assertNotSame('berita-desa', $kedua->json('data.slug'));
        $this->assertGreaterThan(
            $dibuat->json('data.urutan'),
            $kedua->json('data.urutan'),
        );

        $artikel = Artikel::factory()->create([
            'kategori_artikel_id' => $kategoriId,
        ]);

        $this->minta('GET', '/api/v1/konten/kategori', $token)
            ->assertOk()
            ->assertJsonPath('data.kategori.0.jumlah_artikel', 1);
        $this->minta('GET', "/api/v1/konten/kategori/{$kategoriId}", $token)
            ->assertOk()->assertJsonPath('data.jumlah_artikel', 1);

        // Ubah nama: slug tetap agar tautan saringan tidak putus.
        $this->minta('PUT', "/api/v1/konten/kategori/{$kategoriId}", $token, [
            'nama' => 'Kabar Desa', 'urutan' => 5,
        ])->assertOk()
            ->assertJsonPath('data.nama', 'Kabar Desa')
            ->assertJsonPath('data.slug', 'berita-desa')
            ->assertJsonPath('data.urutan', 5);

        // Kategori terpakai dihapus: artikel menjadi tanpa
        // kategori, tidak ikut terhapus.
        $this->minta('DELETE', "/api/v1/konten/kategori/{$kategoriId}", $token)
            ->assertOk()
            ->assertJsonPath('pesan', 'Kategori Kabar Desa berhasil dihapus.');
        $this->assertDatabaseMissing('kategori_artikel', ['id' => $kategoriId]);
        $this->assertNull($artikel->fresh()->kategori_artikel_id);

        // Validasi sama panel.
        $this->minta('POST', '/api/v1/konten/kategori', $token, ['nama' => '!!!'])
            ->assertUnprocessable()->assertJsonValidationErrors('nama');
        $this->minta('PUT', "/api/v1/konten/kategori/{$kedua->json('data.id')}", $token, [
            'nama' => 'Tanpa Urutan',
        ])->assertUnprocessable()->assertJsonValidationErrors('urutan');
    }

    public function test_isi_berbahaya_tidak_menjadi_markup_publik(): void
    {
        $token = $this->tokenAdmin();
        $isi = "<script>alert('xss')</script>\n\n"
            .'<img src=x onerror=alert(1)> **tebal**';

        $dibuat = $this->minta('POST', '/api/v1/konten/artikel', $token, $this->muatan([
            'judul' => 'Uji Keamanan Isi',
            'isi' => $isi,
            'status' => 'terbit',
        ]))->assertCreated();

        // Isi tersimpan teks biasa apa adanya (sama panel), dan
        // render publik meng-escape-nya: tidak ada tag skrip/img
        // mentah, penanda tebal saja yang menjadi markup.
        $artikel = Artikel::findOrFail($dibuat->json('data.id'));
        $html = IsiArtikel::render($artikel->isi);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('<strong>tebal</strong>', $html);

        // Sampul bukan gambar ditolak validasi sama panel.
        $this->mintaBerkas('/api/v1/konten/artikel', $token, $this->muatan([
            'foto_sampul' => UploadedFile::fake()->create('dokumen.pdf', 10, 'application/pdf'),
        ]))->assertUnprocessable()->assertJsonValidationErrors('foto_sampul');

        // Kategori tidak ditemukan dan status ngawur ditolak.
        $this->minta('POST', '/api/v1/konten/artikel', $token, $this->muatan([
            'kategori_artikel_id' => 999999,
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors('kategori_artikel_id');
        $this->minta('POST', '/api/v1/konten/artikel', $token, $this->muatan([
            'status' => 'ngawur',
        ]))->assertUnprocessable()->assertJsonValidationErrors('status');
    }
}
