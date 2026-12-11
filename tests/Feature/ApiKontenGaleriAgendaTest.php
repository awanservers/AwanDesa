<?php

namespace Tests\Feature;

use App\Models\Agenda;
use App\Models\AuditLog;
use App\Models\Galeri;
use App\Models\PengaturanDesa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Galeri + agenda API Android (kontrak §5.6): izin konten per
 * aksi (Operator Website tanpa hapus), galeri foto wajib saat
 * tambah dan hapus beserta berkas, agenda CRUD dengan validasi
 * selesai tidak sebelum mulai dan status mendatang/lampau.
 * Aturan sama panel lewat KontenGaleriService dan
 * KontenAgendaService bersama.
 */
class ApiKontenGaleriAgendaTest extends TestCase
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
     * Kirim multipart (foto galeri) seperti app: POST biasa untuk
     * buat, POST _method=PUT untuk ubah.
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
    private function muatanAgenda(array $timpah = []): array
    {
        return array_merge([
            'judul' => 'Musyawarah Desa',
            'mulai_pada' => now('Asia/Jakarta')->addDays(2)
                ->setTime(19, 30)->format('Y-m-d\TH:i'),
            'selesai_pada' => now('Asia/Jakarta')->addDays(2)
                ->setTime(21, 0)->format('Y-m-d\TH:i'),
            'lokasi' => 'Balai Desa',
            'keterangan' => 'Membahas rencana pembangunan.',
        ], $timpah);
    }

    public function test_izin_per_aksi_operator_website_tanpa_hapus(): void
    {
        $galeri = Galeri::factory()->create();
        $agenda = Agenda::factory()->create();
        $this->minta('GET', '/api/v1/konten/galeri')->assertUnauthorized();
        $this->minta('GET', '/api/v1/konten/agenda')->assertUnauthorized();

        // Tanpa izin konten: semua aksi ditolak.
        $tokenLain = $this->tokenIzin('penduduk-saja', ['penduduk.lihat']);
        foreach ([
            ['GET', '/api/v1/konten/galeri'],
            ['POST', '/api/v1/konten/galeri'],
            ['GET', "/api/v1/konten/galeri/{$galeri->id}"],
            ['PUT', "/api/v1/konten/galeri/{$galeri->id}"],
            ['DELETE', "/api/v1/konten/galeri/{$galeri->id}"],
            ['GET', '/api/v1/konten/agenda'],
            ['POST', '/api/v1/konten/agenda'],
            ['GET', "/api/v1/konten/agenda/{$agenda->id}"],
            ['PUT', "/api/v1/konten/agenda/{$agenda->id}"],
            ['DELETE', "/api/v1/konten/agenda/{$agenda->id}"],
        ] as [$method, $uri]) {
            $this->minta($method, $uri, $tokenLain, $this->muatanAgenda())
                ->assertForbidden()->assertJsonPath('kode', 'izin_ditolak');
        }

        // Lihat saja: daftar/detail terbuka, tulis tertutup.
        $tokenLihat = $this->tokenIzin('lihat-saja', ['konten.lihat']);
        $this->minta('GET', '/api/v1/konten/galeri', $tokenLihat)->assertOk();
        $this->minta('GET', "/api/v1/konten/galeri/{$galeri->id}", $tokenLihat)
            ->assertOk();
        $this->minta('GET', '/api/v1/konten/agenda', $tokenLihat)->assertOk();
        $this->minta('GET', "/api/v1/konten/agenda/{$agenda->id}", $tokenLihat)
            ->assertOk();
        $this->minta('POST', '/api/v1/konten/galeri', $tokenLihat)
            ->assertForbidden();
        $this->minta('PUT', "/api/v1/konten/galeri/{$galeri->id}", $tokenLihat, [
            'urutan' => 1,
        ])->assertForbidden();
        $this->minta('DELETE', "/api/v1/konten/galeri/{$galeri->id}", $tokenLihat)
            ->assertForbidden();
        $this->minta('POST', '/api/v1/konten/agenda', $tokenLihat, $this->muatanAgenda())
            ->assertForbidden();
        $this->minta('PUT', "/api/v1/konten/agenda/{$agenda->id}", $tokenLihat, $this->muatanAgenda())
            ->assertForbidden();
        $this->minta('DELETE', "/api/v1/konten/agenda/{$agenda->id}", $tokenLihat)
            ->assertForbidden();

        // Operator Website (paket peran): lihat/tambah/ubah bisa,
        // hapus galeri maupun agenda tetap 403.
        User::factory()->denganPeran('operator-website')
            ->create(['username' => 'op-website']);
        $tokenWebsite = $this->login('op-website');
        $this->minta('POST', '/api/v1/konten/agenda', $tokenWebsite, $this->muatanAgenda())
            ->assertCreated();
        $this->minta('DELETE', "/api/v1/konten/galeri/{$galeri->id}", $tokenWebsite)
            ->assertForbidden()->assertJsonPath('kode', 'izin_ditolak');
        $this->minta('DELETE', "/api/v1/konten/agenda/{$agenda->id}", $tokenWebsite)
            ->assertForbidden();
        $this->assertDatabaseHas('galeri', ['id' => $galeri->id]);
        $this->assertDatabaseHas('agenda', ['id' => $agenda->id]);
    }

    public function test_galeri_tambah_wajib_foto_ubah_dan_hapus_berkas(): void
    {
        Storage::fake('public');
        $token = $this->tokenAdmin();

        // Tanpa foto ditolak, tidak ada baris tersimpan.
        $this->minta('POST', '/api/v1/konten/galeri', $token, [
            'keterangan' => 'Tanpa foto',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('foto');
        $this->assertDatabaseCount('galeri', 0);

        // Tambah berfoto multipart; urutan kosong = terakhir.
        Galeri::factory()->create(['urutan' => 5]);
        $dibuat = $this->mintaBerkas('/api/v1/konten/galeri', $token, [
            'foto' => UploadedFile::fake()->image('kegiatan.jpg', 80, 60),
            'keterangan' => '  Gotong royong  ',
        ])->assertCreated()
            ->assertJsonPath('data.keterangan', 'Gotong royong')
            ->assertJsonPath('data.urutan', 6)
            ->assertJsonPath('pesan', 'Foto galeri berhasil ditambahkan.');
        $galeri = Galeri::findOrFail($dibuat->json('data.id'));
        Storage::disk('public')->assertExists($galeri->foto_path);
        $this->assertStringContainsString(
            $galeri->foto_path,
            (string) $dibuat->json('data.foto_url'),
        );

        // Daftar urut tampil + detail.
        $daftar = $this->minta('GET', '/api/v1/konten/galeri', $token)
            ->assertOk()->assertJsonPath('data.izin.hapus', true);
        $this->assertSame(
            [5, 6],
            array_column($daftar->json('data.galeri'), 'urutan'),
        );
        $this->minta('GET', "/api/v1/konten/galeri/{$galeri->id}", $token)
            ->assertOk()
            ->assertJsonPath('data.keterangan', 'Gotong royong')
            ->assertJsonPath('data.urutan', 6);

        // Ubah keterangan/urutan tanpa foto baru: foto tetap.
        $fotoAwal = $galeri->foto_path;
        $this->minta('PUT', "/api/v1/konten/galeri/{$galeri->id}", $token, [
            'keterangan' => 'Kerja bakti',
            'urutan' => 1,
        ])->assertOk()
            ->assertJsonPath('data.keterangan', 'Kerja bakti')
            ->assertJsonPath('data.urutan', 1)
            ->assertJsonPath('pesan', 'Foto galeri berhasil diperbarui.');
        $this->assertSame($fotoAwal, $galeri->fresh()->foto_path);

        // Urutan wajib saat ubah, sama panel.
        $this->minta('PUT', "/api/v1/konten/galeri/{$galeri->id}", $token, [
            'keterangan' => 'Tanpa urutan',
        ])->assertUnprocessable()->assertJsonValidationErrors('urutan');

        // Ganti foto via POST _method=PUT: berkas lama dibersihkan.
        $this->mintaBerkas("/api/v1/konten/galeri/{$galeri->id}", $token, [
            '_method' => 'PUT',
            'keterangan' => 'Kerja bakti',
            'urutan' => 1,
            'foto' => UploadedFile::fake()->image('baru.png', 80, 60),
        ])->assertOk();
        $galeri->refresh();
        $this->assertNotSame($fotoAwal, $galeri->foto_path);
        Storage::disk('public')->assertMissing($fotoAwal);
        Storage::disk('public')->assertExists($galeri->foto_path);

        // Hapus: baris dan berkas hilang, audit tercatat.
        $fotoAkhir = $galeri->foto_path;
        $this->minta('DELETE', "/api/v1/konten/galeri/{$galeri->id}", $token)
            ->assertOk()
            ->assertJsonPath('pesan', 'Foto galeri berhasil dihapus.');
        $this->assertDatabaseMissing('galeri', ['id' => $galeri->id]);
        Storage::disk('public')->assertMissing($fotoAkhir);
        $this->assertTrue(AuditLog::query()
            ->where('aksi', 'galeri_dihapus')
            ->exists());
    }

    public function test_agenda_crud_validasi_tanggal_dan_status(): void
    {
        $token = $this->tokenAdmin();

        // Selesai sebelum mulai ditolak.
        $mulai = now('Asia/Jakarta')->addDays(2)->setTime(19, 30);
        $this->minta('POST', '/api/v1/konten/agenda', $token, $this->muatanAgenda([
            'mulai_pada' => $mulai->format('Y-m-d\TH:i'),
            'selesai_pada' => $mulai->copy()->subHour()->format('Y-m-d\TH:i'),
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors('selesai_pada');
        $this->assertDatabaseCount('agenda', 0);

        // Tanpa waktu mulai ditolak.
        $this->minta('POST', '/api/v1/konten/agenda', $token, $this->muatanAgenda([
            'mulai_pada' => null,
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors('mulai_pada');

        // Buat mendatang: jam Jakarta pulang apa adanya di detail.
        $dibuat = $this->minta('POST', '/api/v1/konten/agenda', $token, $this->muatanAgenda())
            ->assertCreated()
            ->assertJsonPath('data.judul', 'Musyawarah Desa')
            ->assertJsonPath('data.mendatang', true)
            ->assertJsonPath(
                'pesan',
                'Agenda Musyawarah Desa berhasil ditambahkan.',
            );
        $agenda = Agenda::findOrFail($dibuat->json('data.id'));
        $this->assertSame(
            $this->muatanAgenda()['mulai_pada'],
            $dibuat->json('data.mulai_pada'),
        );
        $this->assertNotNull($dibuat->json('data.mulai_pada_tampil'));

        // Agenda lampau sesaat dan yang sedang berlangsung.
        $lampau = Agenda::factory()->create([
            'judul' => 'Rapat Kemarin',
            'mulai_pada' => now('UTC')->subDay(),
            'selesai_pada' => null,
        ]);
        $berlangsung = Agenda::factory()->create([
            'judul' => 'Festival Desa',
            'mulai_pada' => now('UTC')->subDay(),
            'selesai_pada' => now('UTC')->addDay(),
        ]);

        $daftar = $this->minta('GET', '/api/v1/konten/agenda', $token)
            ->assertOk()->assertJsonPath('data.izin.hapus', true);
        $status = collect($daftar->json('data.agenda'))
            ->mapWithKeys(fn (array $a): array => [$a['id'] => $a['mendatang']]);
        $this->assertTrue($status[$agenda->id]);
        $this->assertFalse($status[$lampau->id]);
        $this->assertTrue($status[$berlangsung->id]);

        // Detail formulir ubah.
        $this->minta('GET', "/api/v1/konten/agenda/{$agenda->id}", $token)
            ->assertOk()
            ->assertJsonPath('data.judul', 'Musyawarah Desa')
            ->assertJsonPath('data.lokasi', 'Balai Desa')
            ->assertJsonPath('data.mendatang', true)
            ->assertJsonPath('data.izin.hapus', true);

        // Selesai tepat saat mulai sah; ubah tanpa selesai juga sah.
        $this->minta('PUT', "/api/v1/konten/agenda/{$agenda->id}", $token, $this->muatanAgenda([
            'judul' => 'Musyawarah Khusus',
            'selesai_pada' => $this->muatanAgenda()['mulai_pada'],
        ]))->assertOk()
            ->assertJsonPath('data.judul', 'Musyawarah Khusus')
            ->assertJsonPath(
                'pesan',
                'Agenda Musyawarah Khusus berhasil diperbarui.',
            );
        $this->minta('PATCH', "/api/v1/konten/agenda/{$agenda->id}", $token, $this->muatanAgenda([
            'judul' => 'Musyawarah Khusus',
            'selesai_pada' => null,
        ]))->assertOk()->assertJsonPath('data.selesai_pada', null);
        $this->assertNull($agenda->fresh()->selesai_pada);

        // Hapus + audit.
        $this->minta('DELETE', "/api/v1/konten/agenda/{$agenda->id}", $token)
            ->assertOk()
            ->assertJsonPath(
                'pesan',
                'Agenda Musyawarah Khusus berhasil dihapus.',
            );
        $this->assertDatabaseMissing('agenda', ['id' => $agenda->id]);
        $this->assertTrue(AuditLog::query()
            ->where('aksi', 'agenda_dihapus')
            ->exists());
    }
}
