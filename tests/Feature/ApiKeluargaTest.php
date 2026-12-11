<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Keluarga;
use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Keluarga API Android (kontrak §5.3, invarian §8 nomor 1–2):
 * daftar/cari/cetak KK tersamar, KK lengkap hanya detail,
 * kepala + wilayah + anggota wajib, KK unik, izin per aksi.
 * Aturan sama panel lewat KeluargaService bersama.
 */
class ApiKeluargaTest extends TestCase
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

    /** @param  array<string, mixed>  $tambahan */
    private function muatan(Penduduk $kepala, array $tambahan = []): array
    {
        return [
            'nomor_kk' => '3201010101800010',
            'alamat' => 'Jalan Kenanga No. 1',
            'dusun_id' => $kepala->dusun_id,
            'rw_id' => $kepala->rw_id,
            'rt_id' => $kepala->rt_id,
            'kepala_keluarga_id' => $kepala->id,
            'anggota_ids' => [$kepala->id],
            ...$tambahan,
        ];
    }

    public function test_izin_per_aksi_dan_daftar_tersamar(): void
    {
        $keluarga = Keluarga::factory()->create();
        $this->minta('GET', '/api/v1/keluarga')->assertUnauthorized();

        User::factory()->operatorDenganIzin(['keluarga.tambah'])
            ->create(['username' => 'tambah-saja']);
        $tokenTambah = $this->login('tambah-saja');
        $this->minta('GET', '/api/v1/keluarga', $tokenTambah)
            ->assertForbidden()->assertJsonPath('kode', 'izin_ditolak');
        $this->minta('GET', "/api/v1/keluarga/{$keluarga->id}", $tokenTambah)
            ->assertForbidden();
        $this->minta('POST', '/api/v1/keluarga/cari', $tokenTambah, ['q' => ''])
            ->assertForbidden();
        $this->minta('GET', '/api/v1/keluarga/cetak', $tokenTambah)
            ->assertForbidden();

        User::factory()->operatorDenganIzin(['keluarga.lihat'])
            ->create(['username' => 'lihat-saja']);
        $tokenLihat = $this->login('lihat-saja');
        $respons = $this->minta('GET', '/api/v1/keluarga', $tokenLihat)
            ->assertOk()
            ->assertJsonPath(
                'data.0.nomor_kk_masked',
                Penduduk::samarkan($keluarga->nomor_kk),
            )
            ->assertJsonMissingPath('data.0.nomor_kk');
        $this->assertStringNotContainsString(
            $keluarga->nomor_kk, $respons->getContent(),
        );

        $this->minta('POST', '/api/v1/keluarga', $tokenLihat, [])
            ->assertForbidden();
        $this->minta('PUT', "/api/v1/keluarga/{$keluarga->id}", $tokenLihat, [])
            ->assertForbidden();
        $this->minta('DELETE', "/api/v1/keluarga/{$keluarga->id}", $tokenLihat, [])
            ->assertForbidden();
    }

    public function test_cari_kk_lengkap_ketemu_tersamar_tanpa_bocor(): void
    {
        $keluarga = Keluarga::factory()->create([
            'nomor_kk' => '3201010101800020',
        ]);
        Keluarga::factory()->create(['nomor_kk' => '3201010101800021']);
        User::factory()->admin()->create(['username' => 'admin']);
        $token = $this->login('admin');

        $respons = $this->minta('POST', '/api/v1/keluarga/cari', $token, [
            'q' => '3201010101800020',
        ])->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $keluarga->id)
            ->assertJsonPath(
                'data.0.nomor_kk_masked',
                Penduduk::samarkan('3201010101800020'),
            );
        $this->assertStringNotContainsString(
            '3201010101800020', $respons->getContent(),
        );
        // Nomor lengkap tidak tinggal di audit/log.
        $this->assertSame(0, AuditLog::query()
            ->where('perubahan', 'like', '%3201010101800020%')->count());

        // Sebagian nomor tidak menemukan apa pun (anti-oracle),
        // dan nomor lengkap di query daftar tidak dipakai mencari.
        $this->minta('POST', '/api/v1/keluarga/cari', $token, [
            'q' => '320101010180002',
        ])->assertOk()->assertJsonCount(0, 'data');
        $this->minta(
            'GET', '/api/v1/keluarga?q=3201010101800020', $token,
        )->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_tambah_wajib_kepala_wilayah_anggota_dan_kk_unik(): void
    {
        User::factory()->admin()->create(['username' => 'admin']);
        $token = $this->login('admin');
        $kepala = Penduduk::factory()->create();

        // Tanpa anggota.
        $this->minta('POST', '/api/v1/keluarga', $token, $this->muatan(
            $kepala, ['anggota_ids' => []],
        ))->assertUnprocessable()
            ->assertJsonValidationErrors('anggota_ids');
        // Tanpa kepala.
        $tanpaKepala = $this->muatan($kepala);
        unset($tanpaKepala['kepala_keluarga_id']);
        $this->minta('POST', '/api/v1/keluarga', $token, $tanpaKepala)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('kepala_keluarga_id');
        // Kepala bukan anggota.
        $orangLuar = Penduduk::factory()->create();
        $this->minta('POST', '/api/v1/keluarga', $token, $this->muatan(
            $kepala, ['kepala_keluarga_id' => $orangLuar->id],
        ))->assertUnprocessable()
            ->assertJsonValidationErrors('kepala_keluarga_id');
        // Tanpa wilayah.
        $tanpaWilayah = $this->muatan($kepala);
        unset($tanpaWilayah['dusun_id'], $tanpaWilayah['rw_id'], $tanpaWilayah['rt_id']);
        $this->minta('POST', '/api/v1/keluarga', $token, $tanpaWilayah)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['dusun_id', 'rw_id', 'rt_id']);

        // Tidak ada keluarga setengah jadi tersimpan.
        $this->assertSame(0, Keluarga::count());
        $this->assertNull($kepala->fresh()->keluarga_id);

        // Sah: tersimpan, kepala jadi anggota, detail KK utuh.
        $respons = $this->minta(
            'POST', '/api/v1/keluarga', $token, $this->muatan($kepala),
        )->assertCreated()
            ->assertJsonPath('data.nomor_kk', '3201010101800010')
            ->assertJsonPath('data.kepala_keluarga_id', $kepala->id)
            ->assertJsonPath('data.anggota.0.id', $kepala->id)
            ->assertJsonPath('data.anggota.0.kepala', true);
        $keluargaId = $respons->json('data.id');
        $this->assertSame($keluargaId, $kepala->fresh()->keluarga_id);
        $this->assertDatabaseHas('audit_log', ['aksi' => 'keluarga_dibuat']);

        // KK dobel ditolak, tidak tersimpan.
        $calon = Penduduk::factory()->create();
        $this->minta('POST', '/api/v1/keluarga', $token, $this->muatan($calon))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('nomor_kk');
        $this->assertSame(1, Keluarga::count());
        $this->assertNull($calon->fresh()->keluarga_id);
    }

    public function test_detail_kk_utuh_ubah_dan_hapus_aturan_panel(): void
    {
        User::factory()->admin()->create(['username' => 'admin']);
        $token = $this->login('admin');
        $kepala = Penduduk::factory()->create();
        $anggota = Penduduk::factory()->create([
            'dusun_id' => $kepala->dusun_id,
            'rw_id' => $kepala->rw_id,
            'rt_id' => $kepala->rt_id,
        ]);
        $id = $this->minta('POST', '/api/v1/keluarga', $token, $this->muatan(
            $kepala, ['anggota_ids' => [$kepala->id, $anggota->id]],
        ))->assertCreated()->json('data.id');

        // Detail: KK utuh, anggota kepala baris pertama, teraudit.
        $this->minta('GET', "/api/v1/keluarga/{$id}", $token)
            ->assertOk()
            ->assertJsonPath('data.nomor_kk', '3201010101800010')
            ->assertJsonCount(2, 'data.anggota')
            ->assertJsonPath('data.anggota.0.id', $kepala->id)
            ->assertJsonPath(
                'data.anggota.0.nik_masked', $kepala->nikMasked(),
            );
        $this->assertDatabaseHas('audit_log', ['aksi' => 'keluarga_dilihat']);

        // Hapus masih beranggota ditolak aturan panel.
        $versi = Keluarga::findOrFail($id)->versi;
        $this->minta('DELETE', "/api/v1/keluarga/{$id}", $token, [
            'alasan_hapus' => 'Keluarga pindah', 'versi' => $versi,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('keluarga');

        // Ubah alamat + ganti kepala ke anggota lain.
        $this->minta('PUT', "/api/v1/keluarga/{$id}", $token, [
            ...$this->muatan($kepala, [
                'alamat' => 'Jalan Melati No. 2',
                'kepala_keluarga_id' => $anggota->id,
                'anggota_ids' => [$kepala->id, $anggota->id],
            ]),
            'versi' => $versi,
        ])->assertOk()
            ->assertJsonPath('data.alamat', 'Jalan Melati No. 2')
            ->assertJsonPath('data.kepala_keluarga_id', $anggota->id)
            ->assertJsonPath('data.anggota.0.id', $anggota->id);

        // Ubah tanpa anggota ditolak dan data tidak berubah.
        $segar = Keluarga::findOrFail($id);
        $this->minta('PUT', "/api/v1/keluarga/{$id}", $token, [
            ...$this->muatan($kepala, [
                'kepala_keluarga_id' => $anggota->id,
                'anggota_ids' => [],
            ]),
            'versi' => $segar->versi,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('anggota_ids');
        $this->assertSame(2, Keluarga::findOrFail($id)->anggota()->count());

        // Keluarga kosong (data lama) bisa dihapus beralasan.
        $kosong = Keluarga::factory()->create();
        $this->minta('DELETE', "/api/v1/keluarga/{$kosong->id}", $token, [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('alasan_hapus');
        $this->minta('DELETE', "/api/v1/keluarga/{$kosong->id}", $token, [
            'alasan_hapus' => 'Keluarga pindah', 'versi' => $kosong->versi,
        ])->assertOk();
        $this->assertSoftDeleted('keluarga', ['id' => $kosong->id]);
        $this->assertDatabaseHas('audit_log', ['aksi' => 'keluarga_dihapus']);
    }

    public function test_cetak_pdf_tersamar_dan_autocomplete_anggota(): void
    {
        $kepala = Penduduk::factory()->create(['nama' => 'Slamet Riyadi']);
        $keluarga = Keluarga::factory()->create([
            'nomor_kk' => '3201010101800030',
            'kepala_keluarga_id' => $kepala->id,
            'dusun_id' => $kepala->dusun_id,
            'rw_id' => $kepala->rw_id,
            'rt_id' => $kepala->rt_id,
        ]);
        $kepala->update(['keluarga_id' => $keluarga->id]);
        $calon = Penduduk::factory()->create(['nama' => 'Calon Anggota']);
        User::factory()->admin()->create(['username' => 'admin']);
        $token = $this->login('admin');

        $respons = $this->minta(
            'GET', "/api/v1/keluarga/cetak?dusun_id={$kepala->dusun_id}", $token,
        )->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $isi = $respons->getContent();
        $this->assertStringStartsWith('%PDF', $isi);
        $this->assertStringNotContainsString('3201010101800030', $isi);
        $audit = AuditLog::where('aksi', 'keluarga_dicetak')->firstOrFail();
        $this->assertStringNotContainsString(
            '3201010101800030', (string) json_encode($audit->perubahan),
        );

        // Autocomplete: calon bebas muncul tersamar, kepala yang
        // sudah berkeluarga lain tidak; NIK persis ketemu untuk
        // pemegang penduduk.lihat (admin).
        $this->minta('POST', '/api/v1/keluarga/cari-anggota', $token, [
            'q' => 'Calon',
        ])->assertOk()
            ->assertJsonPath('data.0.id', $calon->id)
            ->assertJsonPath('data.0.nik_masked', $calon->nikMasked());
        $this->minta('POST', '/api/v1/keluarga/cari-anggota', $token, [
            'q' => $calon->nik,
        ])->assertOk()->assertJsonPath('data.0.id', $calon->id);
        $this->minta('POST', '/api/v1/keluarga/cari-anggota', $token, [
            'q' => 'Slamet',
        ])->assertOk()->assertJsonCount(0, 'data');
        // Anggota keluarga yang sedang diubah tetap ditawarkan.
        $this->minta('POST', '/api/v1/keluarga/cari-anggota', $token, [
            'q' => 'Slamet', 'keluarga_id' => $keluarga->id,
        ])->assertOk()->assertJsonPath('data.0.id', $kepala->id);

        // Tanpa izin tambah/ubah keluarga: 403 dari service.
        User::factory()->operatorDenganIzin(['keluarga.lihat', 'penduduk.lihat'])
            ->create(['username' => 'lihat-saja']);
        $this->minta(
            'POST', '/api/v1/keluarga/cari-anggota',
            $this->login('lihat-saja'), ['q' => 'Calon'],
        )->assertForbidden();
    }
}
