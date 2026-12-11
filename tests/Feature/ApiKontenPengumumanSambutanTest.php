<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\PengaturanDesa;
use App\Models\Pengumuman;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Pengumuman + sambutan API Android (kontrak §5.6, penutup
 * tahap 4): izin konten per aksi (sambutan simpan adalah
 * konten.ubah, bukan tambah), pengumuman CRUD dengan masa
 * tampil/status kedaluwarsa, sambutan + foto sampul beranda
 * baca/simpan/hapus foto. Aturan sama panel lewat
 * KontenPengumumanService dan KontenSambutanService bersama.
 * Sekalian audit kelengkapan rute API terhadap kontrak §5:
 * endpoint web-saja tidak boleh ada.
 */
class ApiKontenPengumumanSambutanTest extends TestCase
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
     * Kirim multipart (foto sampul sambutan) seperti app.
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
    private function muatanPengumuman(array $timpah = []): array
    {
        return array_merge([
            'judul' => 'Pelayanan Libur Tahun Baru',
            'isi' => 'Kantor desa tutup pada 1 Januari.',
            'mulai_tampil_pada' => now('Asia/Jakarta')->subDay()
                ->setTime(8, 0)->format('Y-m-d\TH:i'),
            'berakhir_tampil_pada' => now('Asia/Jakarta')->addDays(5)
                ->setTime(8, 0)->format('Y-m-d\TH:i'),
        ], $timpah);
    }

    public function test_izin_per_aksi_pengumuman_dan_sambutan(): void
    {
        $pengumuman = Pengumuman::factory()->create();
        $this->minta('GET', '/api/v1/konten/pengumuman')->assertUnauthorized();
        $this->minta('GET', '/api/v1/konten/sambutan')->assertUnauthorized();
        $this->minta('POST', '/api/v1/konten/sambutan')->assertUnauthorized();

        // Tanpa izin konten: semua aksi ditolak.
        $tokenLain = $this->tokenIzin('penduduk-saja', ['penduduk.lihat']);
        foreach ([
            ['GET', '/api/v1/konten/pengumuman'],
            ['POST', '/api/v1/konten/pengumuman'],
            ['GET', "/api/v1/konten/pengumuman/{$pengumuman->id}"],
            ['PUT', "/api/v1/konten/pengumuman/{$pengumuman->id}"],
            ['DELETE', "/api/v1/konten/pengumuman/{$pengumuman->id}"],
            ['GET', '/api/v1/konten/sambutan'],
            ['POST', '/api/v1/konten/sambutan'],
        ] as [$method, $uri]) {
            $this->minta($method, $uri, $tokenLain, $this->muatanPengumuman())
                ->assertForbidden()->assertJsonPath('kode', 'izin_ditolak');
        }

        // Lihat saja: daftar/detail/sambutan terbuka, tulis tertutup.
        $tokenLihat = $this->tokenIzin('lihat-saja', ['konten.lihat']);
        $this->minta('GET', '/api/v1/konten/pengumuman', $tokenLihat)->assertOk();
        $this->minta('GET', "/api/v1/konten/pengumuman/{$pengumuman->id}", $tokenLihat)
            ->assertOk();
        $this->minta('GET', '/api/v1/konten/sambutan', $tokenLihat)
            ->assertOk()->assertJsonPath('data.izin.ubah', false);
        $this->minta('POST', '/api/v1/konten/pengumuman', $tokenLihat, $this->muatanPengumuman())
            ->assertForbidden();
        $this->minta('PUT', "/api/v1/konten/pengumuman/{$pengumuman->id}", $tokenLihat, $this->muatanPengumuman())
            ->assertForbidden();
        $this->minta('DELETE', "/api/v1/konten/pengumuman/{$pengumuman->id}", $tokenLihat)
            ->assertForbidden();
        $this->minta('POST', '/api/v1/konten/sambutan', $tokenLihat, [
            'sambutan_kepala_desa' => 'Selamat datang.',
        ])->assertForbidden();

        // Tambah saja tidak bisa menyimpan sambutan: simpan
        // sambutan adalah konten.ubah, bukan konten.tambah.
        $tokenTambah = $this->tokenIzin('tambah-saja', [
            'konten.lihat', 'konten.tambah',
        ]);
        $this->minta('POST', '/api/v1/konten/pengumuman', $tokenTambah, $this->muatanPengumuman())
            ->assertCreated();
        $this->minta('POST', '/api/v1/konten/sambutan', $tokenTambah, [
            'sambutan_kepala_desa' => 'Selamat datang.',
        ])->assertForbidden()->assertJsonPath('kode', 'izin_ditolak');

        // Operator Website (paket peran): lihat/tambah/ubah bisa,
        // hapus pengumuman tetap 403, sambutan bisa disimpan.
        User::factory()->denganPeran('operator-website')
            ->create(['username' => 'op-website']);
        $tokenWebsite = $this->login('op-website');
        $this->minta('POST', '/api/v1/konten/sambutan', $tokenWebsite, [
            'sambutan_kepala_desa' => 'Selamat datang di desa kami.',
        ])->assertOk();
        $this->minta('DELETE', "/api/v1/konten/pengumuman/{$pengumuman->id}", $tokenWebsite)
            ->assertForbidden()->assertJsonPath('kode', 'izin_ditolak');
        $this->assertDatabaseHas('pengumuman', ['id' => $pengumuman->id]);
    }

    public function test_pengumuman_crud_masa_tampil_dan_status(): void
    {
        $token = $this->tokenAdmin();

        // Berakhir sebelum mulai ditolak, tidak tersimpan.
        $mulai = now('Asia/Jakarta')->addDays(5)->setTime(8, 0);
        $this->minta('POST', '/api/v1/konten/pengumuman', $token, $this->muatanPengumuman([
            'mulai_tampil_pada' => $mulai->format('Y-m-d\TH:i'),
            'berakhir_tampil_pada' => $mulai->copy()->subDay()->format('Y-m-d\TH:i'),
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors('berakhir_tampil_pada');
        $this->assertDatabaseCount('pengumuman', 0);

        // Isi kosong sesudah dipangkas ditolak.
        $this->minta('POST', '/api/v1/konten/pengumuman', $token, $this->muatanPengumuman([
            'isi' => '   ',
        ]))->assertUnprocessable()->assertJsonValidationErrors('isi');

        // Buat aktif: jam Jakarta pulang apa adanya di detail.
        $dibuat = $this->minta('POST', '/api/v1/konten/pengumuman', $token, $this->muatanPengumuman())
            ->assertCreated()
            ->assertJsonPath('data.judul', 'Pelayanan Libur Tahun Baru')
            ->assertJsonPath('data.status_tampil', 'aktif')
            ->assertJsonPath(
                'pesan',
                'Pengumuman Pelayanan Libur Tahun Baru berhasil ditambahkan.',
            );
        $pengumuman = Pengumuman::findOrFail($dibuat->json('data.id'));
        $this->assertSame(
            $this->muatanPengumuman()['mulai_tampil_pada'],
            $dibuat->json('data.mulai_tampil_pada'),
        );
        $this->assertNotNull($dibuat->json('data.mulai_tampil_pada_tampil'));
        $this->assertTrue($pengumuman->aktifPublik());
        $this->assertTrue(AuditLog::query()
            ->where('aksi', 'pengumuman_dibuat')
            ->where('model_id', $pengumuman->id)
            ->exists());

        // Belum tampil dan kedaluwarsa tampil di daftar admin/app
        // dengan statusnya, tetapi tidak aktif publik.
        $belum = Pengumuman::factory()->create([
            'judul' => 'Belum tampil',
            'mulai_tampil_pada' => now('UTC')->addDay(),
            'berakhir_tampil_pada' => null,
        ]);
        $kedaluwarsa = Pengumuman::factory()->create([
            'judul' => 'Kedaluwarsa',
            'mulai_tampil_pada' => null,
            'berakhir_tampil_pada' => now('UTC')->subDay(),
        ]);
        $daftar = $this->minta('GET', '/api/v1/konten/pengumuman', $token)
            ->assertOk()->assertJsonPath('data.izin.hapus', true);
        $status = collect($daftar->json('data.pengumuman'))
            ->mapWithKeys(fn (array $p): array => [$p['id'] => $p['status_tampil']]);
        $this->assertSame('aktif', $status[$pengumuman->id]);
        $this->assertSame('belum_tampil', $status[$belum->id]);
        $this->assertSame('kedaluwarsa', $status[$kedaluwarsa->id]);
        $this->assertFalse($belum->aktifPublik());
        $this->assertFalse($kedaluwarsa->aktifPublik());
        $this->assertSame(
            [$pengumuman->id],
            Pengumuman::query()->aktif()->pluck('id')->all(),
        );

        // Detail formulir ubah.
        $this->minta('GET', "/api/v1/konten/pengumuman/{$pengumuman->id}", $token)
            ->assertOk()
            ->assertJsonPath('data.judul', 'Pelayanan Libur Tahun Baru')
            ->assertJsonPath('data.status_tampil', 'aktif')
            ->assertJsonPath('data.izin.hapus', true);

        // Tanpa batas masa tampil berarti selalu tampil; berakhir
        // tepat saat mulai juga sah.
        $this->minta('PUT', "/api/v1/konten/pengumuman/{$pengumuman->id}", $token, $this->muatanPengumuman([
            'mulai_tampil_pada' => null,
            'berakhir_tampil_pada' => null,
        ]))->assertOk()
            ->assertJsonPath('data.mulai_tampil_pada', null)
            ->assertJsonPath('data.status_tampil', 'aktif')
            ->assertJsonPath(
                'pesan',
                'Pengumuman Pelayanan Libur Tahun Baru berhasil diperbarui.',
            );
        $pengumuman->refresh();
        $this->assertNull($pengumuman->mulai_tampil_pada);
        $this->assertNull($pengumuman->berakhir_tampil_pada);
        $this->minta('PATCH', "/api/v1/konten/pengumuman/{$pengumuman->id}", $token, $this->muatanPengumuman([
            'berakhir_tampil_pada' => $this->muatanPengumuman()['mulai_tampil_pada'],
        ]))->assertOk();

        // Hapus + audit.
        $this->minta('DELETE', "/api/v1/konten/pengumuman/{$pengumuman->id}", $token)
            ->assertOk()
            ->assertJsonPath(
                'pesan',
                'Pengumuman Pelayanan Libur Tahun Baru berhasil dihapus.',
            );
        $this->assertDatabaseMissing('pengumuman', ['id' => $pengumuman->id]);
        $this->assertTrue(AuditLog::query()
            ->where('aksi', 'pengumuman_dihapus')
            ->where('model_id', $pengumuman->id)
            ->exists());
    }

    public function test_sambutan_baca_simpan_foto_sampul_dan_hapus_foto(): void
    {
        Storage::fake('public');
        $token = $this->tokenAdmin();
        $pengaturan = PengaturanDesa::current();

        // Baca: nama kepala desa, sambutan, foto sampul, izin.
        $this->minta('GET', '/api/v1/konten/sambutan', $token)
            ->assertOk()
            ->assertJsonPath('data.nama_kepala_desa', $pengaturan->nama_kepala_desa)
            ->assertJsonPath('data.sambutan_kepala_desa', null)
            ->assertJsonPath('data.foto_sampul_url', null)
            ->assertJsonPath('data.izin.ubah', true);

        // Simpan teks + foto sampul multipart.
        $disimpan = $this->mintaBerkas('/api/v1/konten/sambutan', $token, [
            'sambutan_kepala_desa' => "Selamat datang di desa kami.\n\nSemoga bermanfaat.",
            'foto_sampul' => UploadedFile::fake()->image('sampul.jpg', 120, 60),
        ])->assertOk()
            ->assertJsonPath(
                'data.sambutan_kepala_desa',
                "Selamat datang di desa kami.\n\nSemoga bermanfaat.",
            )
            ->assertJsonPath(
                'pesan',
                'Sambutan dan foto sampul beranda berhasil disimpan.',
            );
        $pengaturan->refresh();
        $this->assertNotNull($pengaturan->foto_sampul_beranda_path);
        Storage::disk('public')->assertExists($pengaturan->foto_sampul_beranda_path);
        $this->assertStringContainsString(
            $pengaturan->foto_sampul_beranda_path,
            (string) $disimpan->json('data.foto_sampul_url'),
        );
        $this->assertTrue(AuditLog::query()
            ->where('aksi', 'sambutan_diubah')
            ->exists());

        // Ganti foto: berkas lama dibersihkan.
        $fotoAwal = $pengaturan->foto_sampul_beranda_path;
        $this->mintaBerkas('/api/v1/konten/sambutan', $token, [
            'sambutan_kepala_desa' => $pengaturan->sambutan_kepala_desa,
            'foto_sampul' => UploadedFile::fake()->image('baru.png', 120, 60),
        ])->assertOk();
        $pengaturan->refresh();
        $this->assertNotSame($fotoAwal, $pengaturan->foto_sampul_beranda_path);
        Storage::disk('public')->assertMissing($fotoAwal);
        Storage::disk('public')->assertExists($pengaturan->foto_sampul_beranda_path);

        // Bukan gambar ditolak, foto lama tidak berubah.
        $fotoKini = $pengaturan->foto_sampul_beranda_path;
        $this->mintaBerkas('/api/v1/konten/sambutan', $token, [
            'sambutan_kepala_desa' => 'Tetap',
            'foto_sampul' => UploadedFile::fake()->create('jahat.svg', 10, 'image/svg+xml'),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('foto_sampul');
        $this->assertSame(
            $fotoKini,
            $pengaturan->fresh()->foto_sampul_beranda_path,
        );

        // Hapus foto + kosongkan sambutan.
        $this->minta('POST', '/api/v1/konten/sambutan', $token, [
            'sambutan_kepala_desa' => '',
            'hapus_foto_sampul' => true,
        ])->assertOk()
            ->assertJsonPath('data.sambutan_kepala_desa', null)
            ->assertJsonPath('data.foto_sampul_url', null);
        $pengaturan->refresh();
        $this->assertNull($pengaturan->sambutan_kepala_desa);
        $this->assertNull($pengaturan->foto_sampul_beranda_path);
        Storage::disk('public')->assertMissing($fotoKini);

        // Simpan tanpa perubahan tidak menulis audit baru.
        $jumlahAudit = AuditLog::where('aksi', 'sambutan_diubah')->count();
        $this->minta('POST', '/api/v1/konten/sambutan', $token, [
            'sambutan_kepala_desa' => '',
        ])->assertOk();
        $this->assertSame(
            $jumlahAudit,
            AuditLog::where('aksi', 'sambutan_diubah')->count(),
        );
    }

    /**
     * Audit kelengkapan kontrak §5: modul API hanya yang ada di
     * kontrak, dan endpoint web-saja (backup/restore, log
     * aktivitas, update, akun kelola, kategori master tulis,
     * wilayah tulis, perangkat tulis, jenis surat tulis, import
     * Excel) tidak ada. Pengaduan juga tanpa POST buat.
     */
    public function test_audit_rute_api_tidak_ada_endpoint_web_saja(): void
    {
        $rute = collect(Route::getRoutes())
            ->filter(fn ($r): bool => str_starts_with($r->uri(), 'api/v1/'))
            ->map(fn ($r): array => [
                'method' => collect($r->methods())
                    ->reject(fn (string $m): bool => $m === 'HEAD')
                    ->values()->all(),
                'uri' => substr($r->uri(), strlen('api/v1/')),
            ]);

        $this->assertNotEmpty($rute);

        // Modul persis kontrak §2 + §5 + §6, tidak lebih.
        $modul = $rute
            ->map(fn (array $r): string => explode('/', $r['uri'])[0])
            ->unique()->sort()->values()->all();
        $this->assertSame([
            'auth', 'beranda', 'identitas', 'inventaris', 'keluarga',
            'konten', 'notifikasi', 'penduduk', 'pengaduan',
            'perangkat', 'pilihan', 'profil', 'statistik', 'surat',
            'wilayah',
        ], $modul);

        foreach ($rute as $r) {
            // Per segmen URI agar auth/login tidak kena kata log.
            foreach (explode('/', $r['uri']) as $segmen) {
                $this->assertNotContains($segmen, [
                    'backup', 'restore', 'log', 'log-aktivitas',
                    'update', 'akun', 'import', 'jenis-surat',
                    'kategori-master', 'pengaturan',
                ], "Endpoint web-saja bocor ke API: {$r['uri']}");
            }
        }

        // Baca saja: perangkat, wilayah, pilihan kategori.
        foreach (['perangkat', 'wilayah', 'pilihan'] as $bacaSaja) {
            foreach ($rute->filter(
                fn (array $r): bool => str_starts_with($r['uri'], $bacaSaja),
            ) as $r) {
                $this->assertSame(['GET'], $r['method'], $r['uri']);
            }
        }

        // Pengaduan masuk dari form publik web: tanpa POST buat.
        $this->assertFalse($rute->contains(
            fn (array $r): bool => $r['uri'] === 'pengaduan'
                && in_array('POST', $r['method'], true),
        ));

        // Penutup tahap 4 ada di kontrak dan di rute.
        foreach ([
            'konten/pengumuman', 'konten/pengumuman/{pengumuman}',
            'konten/sambutan',
        ] as $uri) {
            $this->assertTrue(
                $rute->contains(fn (array $r): bool => $r['uri'] === $uri),
                "Endpoint kontrak hilang: {$uri}",
            );
        }
    }
}
