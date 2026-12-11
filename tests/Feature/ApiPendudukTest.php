<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Keluarga;
use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Penduduk inti API Android (kontrak §5.2, invarian §8 nomor 1):
 * daftar/cari tersamar, NIK lengkap hanya detail, izin per aksi,
 * foto privat, dan peristiwa. Aturan sama panel lewat
 * PendudukService/PeristiwaService bersama.
 */
class ApiPendudukTest extends TestCase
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

    /** @param  array<string, mixed>  $timpah */
    private function muatan(Penduduk $contoh, array $timpah = []): array
    {
        return array_merge([
            'nama' => 'Budi Santoso',
            'nik' => '3201010101800001',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Bogor',
            'tanggal_lahir' => '1980-01-01',
            'agama_id' => $contoh->agama_id,
            'pendidikan_id' => $contoh->pendidikan_id,
            'pekerjaan_id' => $contoh->pekerjaan_id,
            'status_perkawinan_id' => $contoh->status_perkawinan_id,
            'hubungan_keluarga_id' => $contoh->hubungan_keluarga_id,
            'status_domisili_id' => $contoh->status_domisili_id,
            'dusun_id' => $contoh->dusun_id,
            'rw_id' => $contoh->rw_id,
            'rt_id' => $contoh->rt_id,
        ], $timpah);
    }

    public function test_izin_per_aksi_dan_daftar_tersamar(): void
    {
        $penduduk = Penduduk::factory()->create(['nama' => 'Sari Wulandari']);
        $this->minta('GET', '/api/v1/penduduk')->assertUnauthorized();

        User::factory()->operatorDenganIzin(['penduduk.tambah'])
            ->create(['username' => 'tambah-saja']);
        $tokenTambah = $this->login('tambah-saja');
        $this->minta('GET', '/api/v1/penduduk', $tokenTambah)
            ->assertForbidden()
            ->assertJsonPath('kode', 'izin_ditolak');
        $this->minta('GET', "/api/v1/penduduk/{$penduduk->id}", $tokenTambah)
            ->assertForbidden();
        $this->minta('GET', "/api/v1/penduduk/{$penduduk->id}/foto", $tokenTambah)
            ->assertForbidden();

        User::factory()->operatorDenganIzin(['penduduk.lihat'])
            ->create(['username' => 'lihat-saja']);
        $tokenLihat = $this->login('lihat-saja');
        $respons = $this->minta('GET', '/api/v1/penduduk', $tokenLihat)
            ->assertOk()
            ->assertJsonPath('data.0.nama', 'Sari Wulandari')
            ->assertJsonPath('data.0.nik_masked', Penduduk::samarkan($penduduk->nik))
            ->assertJsonPath('meta.total', 1)
            ->assertJsonMissingPath('data.0.nik');
        $this->assertStringNotContainsString($penduduk->nik, $respons->getContent());

        // Lihat saja tidak bisa menulis.
        $this->minta('POST', '/api/v1/penduduk', $tokenLihat, [])
            ->assertForbidden();
        $this->minta('PUT', "/api/v1/penduduk/{$penduduk->id}", $tokenLihat, [])
            ->assertForbidden();
        $this->minta('DELETE', "/api/v1/penduduk/{$penduduk->id}", $tokenLihat, [])
            ->assertForbidden();
        $this->minta('POST', "/api/v1/penduduk/{$penduduk->id}/peristiwa", $tokenLihat, [])
            ->assertForbidden();
    }

    public function test_cari_nik_lengkap_ketemu_tersamar_tanpa_bocor_log(): void
    {
        $penduduk = Penduduk::factory()->create(['nama' => 'Nama Biasa Saja']);
        User::factory()->admin()->create(['username' => 'admin']);
        $token = $this->login('admin');

        $respons = $this->minta('POST', '/api/v1/penduduk/cari', $token, [
            'q' => $penduduk->nik,
        ])->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $penduduk->id)
            ->assertJsonPath('data.0.nik_masked', Penduduk::samarkan($penduduk->nik));
        $this->assertStringNotContainsString($penduduk->nik, $respons->getContent());
        // Nomor penuh tidak masuk audit/log aktivitas.
        $this->assertStringNotContainsString(
            $penduduk->nik,
            (string) AuditLog::query()->pluck('perubahan')->implode(' '),
        );

        // NIK sebagian tidak menemukan apa pun (anti-oracle).
        $this->minta('POST', '/api/v1/penduduk/cari', $token, [
            'q' => substr($penduduk->nik, 0, 12),
        ])->assertOk()->assertJsonPath('meta.total', 0);
        // Nama sebagian tetap bisa dicari.
        $this->minta('POST', '/api/v1/penduduk/cari', $token, [
            'q' => 'Biasa Saja',
        ])->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_daftar_filter_dan_paginasi(): void
    {
        $satu = Penduduk::factory()->create(['nama' => 'Ani Lestari Unik']);
        Penduduk::factory()->count(3)->create();
        User::factory()->admin()->create(['username' => 'admin']);
        $token = $this->login('admin');

        $this->minta('GET', "/api/v1/penduduk?dusun_id={$satu->dusun_id}&status_aktif=aktif&per_halaman=2", $token)
            ->assertOk()
            ->assertJsonPath('meta.per_halaman', 2)
            ->assertJsonPath('meta.halaman', 1);
        $this->minta('GET', '/api/v1/penduduk?q=Lestari+Unik', $token)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $satu->id);
    }

    public function test_detail_nik_utuh_dan_tercatat_audit(): void
    {
        $penduduk = Penduduk::factory()->create();
        $keluarga = Keluarga::factory()->create([
            'dusun_id' => $penduduk->dusun_id,
            'rw_id' => $penduduk->rw_id,
            'rt_id' => $penduduk->rt_id,
        ]);
        $penduduk->update(['keluarga_id' => $keluarga->id]);
        User::factory()->admin()->create(['username' => 'admin']);
        $token = $this->login('admin');

        $this->minta('GET', "/api/v1/penduduk/{$penduduk->id}", $token)
            ->assertOk()
            ->assertJsonPath('data.nik', $penduduk->nik)
            ->assertJsonPath('data.nomor_kk', $keluarga->nomor_kk)
            ->assertJsonPath('data.nomor_kk_masked', Penduduk::samarkan($keluarga->nomor_kk))
            ->assertJsonPath('data.keluarga_terpilih.id', $keluarga->id)
            ->assertJsonPath('data.agama_id', $penduduk->agama_id)
            ->assertJsonPath('data.versi', $penduduk->versi);
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'penduduk_dilihat',
            'model_id' => $penduduk->id,
        ]);
    }

    public function test_tambah_ubah_hapus_dan_validasi_panel(): void
    {
        $contoh = Penduduk::factory()->create();
        User::factory()->admin()->create(['username' => 'admin']);
        $token = $this->login('admin');

        // Validasi panel: NIK bukan 16 digit ditolak 422 bahasa manusia.
        $this->minta('POST', '/api/v1/penduduk', $token, $this->muatan($contoh, [
            'nik' => '123',
        ]))->assertUnprocessable()->assertJsonPath('kode', 'validasi_gagal');

        $baru = $this->minta('POST', '/api/v1/penduduk', $token, $this->muatan($contoh))
            ->assertCreated()
            ->assertJsonPath('data.nama', 'Budi Santoso')
            ->assertJsonPath('data.nik', '3201010101800001');
        $id = $baru->json('data.id');

        // NIK dobel ditolak.
        $this->minta('POST', '/api/v1/penduduk', $token, $this->muatan($contoh))
            ->assertUnprocessable();

        // Ubah dengan versi lama ditolak; versi benar naik.
        $this->minta('PUT', "/api/v1/penduduk/{$id}", $token, [
            'versi' => 99, 'telepon' => '081200000001',
        ])->assertUnprocessable();
        $this->minta('PUT', "/api/v1/penduduk/{$id}", $token, [
            'versi' => 1, 'telepon' => '081200000001',
        ])->assertOk()
            ->assertJsonPath('data.telepon', '081200000001')
            ->assertJsonPath('data.versi', 2);

        // Data penting tidak bisa diubah lewat ubah biasa.
        $this->minta('PUT', "/api/v1/penduduk/{$id}", $token, [
            'versi' => 2, 'nama' => 'Nama Lain',
        ])->assertUnprocessable();

        // Hapus wajib alasan, lalu data hilang dari daftar/detail.
        $this->minta('DELETE', "/api/v1/penduduk/{$id}", $token, [])
            ->assertUnprocessable();
        $this->minta('DELETE', "/api/v1/penduduk/{$id}", $token, [
            'alasan_hapus' => 'Data ganda uji',
            'versi' => 2,
        ])->assertOk();
        $this->minta('GET', "/api/v1/penduduk/{$id}", $token)->assertNotFound();
        $this->assertSoftDeleted('penduduk', ['id' => $id]);
    }

    public function test_foto_multipart_privat_tanpa_exif_dan_berizin(): void
    {
        Storage::fake('privat');
        Storage::fake('public');
        $contoh = Penduduk::factory()->create();
        User::factory()->admin()->create(['username' => 'admin']);
        $token = $this->login('admin');

        $gambar = imagecreatetruecolor(20, 20);
        ob_start();
        imagejpeg($gambar);
        $jpeg = ob_get_clean();
        imagedestroy($gambar);
        $payload = "Exif\0\0PENANDA-EXIF-API";
        $jpegExif = substr($jpeg, 0, 2)."\xFF\xE1"
            .pack('n', strlen($payload) + 2).$payload.substr($jpeg, 2);
        $pathSementara = tempnam(sys_get_temp_dir(), 'foto');
        file_put_contents($pathSementara, $jpegExif);
        $berkas = new UploadedFile($pathSementara, 'foto.jpg', 'image/jpeg', null, true);

        $this->app['auth']->forgetGuards();
        $respons = $this->call('POST', '/api/v1/penduduk', $this->muatan($contoh), [], [
            'foto' => $berkas,
        ], ['HTTP_AUTHORIZATION' => "Bearer {$token}", 'HTTP_ACCEPT' => 'application/json']);
        $respons->assertCreated();
        $id = $respons->json('data.id');
        $baru = Penduduk::findOrFail($id);
        $this->assertNotNull($baru->foto);
        Storage::disk('privat')->assertExists($baru->foto);
        Storage::disk('public')->assertMissing($baru->foto);
        $this->assertStringNotContainsString(
            'PENANDA-EXIF-API',
            Storage::disk('privat')->get($baru->foto),
        );
        $this->assertNotNull($respons->json('data.foto_url'));

        // Foto hanya untuk izin lihat.
        $this->minta('GET', "/api/v1/penduduk/{$id}/foto", $token)->assertOk();
        User::factory()->operatorDenganIzin(['penduduk.tambah'])
            ->create(['username' => 'tanpa-lihat']);
        $tokenTanpa = $this->login('tanpa-lihat');
        $this->minta('GET', "/api/v1/penduduk/{$id}/foto", $tokenTanpa)
            ->assertForbidden();
        $this->minta('GET', "/api/v1/penduduk/{$id}/foto")->assertUnauthorized();
    }

    public function test_autocomplete_keluarga_tersamar_dan_berizin(): void
    {
        $kepala = Penduduk::factory()->create(['nama' => 'Kepala Unik']);
        $keluarga = Keluarga::factory()->create([
            'kepala_keluarga_id' => $kepala->id,
            'dusun_id' => $kepala->dusun_id,
            'rw_id' => $kepala->rw_id,
            'rt_id' => $kepala->rt_id,
        ]);
        User::factory()->operatorDenganIzin(['penduduk.lihat'])
            ->create(['username' => 'lihat-saja']);
        $tokenLihat = $this->login('lihat-saja');
        $this->minta('POST', '/api/v1/penduduk/cari-keluarga', $tokenLihat, [
            'q' => 'Kepala Unik',
        ])->assertForbidden();

        User::factory()->operatorDenganIzin(['penduduk.tambah'])
            ->create(['username' => 'tambah-saja']);
        $token = $this->login('tambah-saja');
        $respons = $this->minta('POST', '/api/v1/penduduk/cari-keluarga', $token, [
            'q' => $keluarga->nomor_kk,
        ])->assertOk()
            ->assertJsonPath('data.0.id', $keluarga->id)
            ->assertJsonPath(
                'data.0.nomor_kk_masked',
                Penduduk::samarkan($keluarga->nomor_kk),
            );
        $this->assertStringNotContainsString($keluarga->nomor_kk, $respons->getContent());
        // KK sebagian tidak menemukan apa pun.
        $this->minta('POST', '/api/v1/penduduk/cari-keluarga', $token, [
            'q' => substr($keluarga->nomor_kk, 0, 12),
        ])->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_peristiwa_catat_dan_koreksi(): void
    {
        $penduduk = Penduduk::factory()->create([
            'tanggal_lahir' => now()->subYears(30)->format('Y-m-d'),
        ]);
        User::factory()->admin()->create(['username' => 'admin']);
        $token = $this->login('admin');

        $this->minta('GET', "/api/v1/penduduk/{$penduduk->id}/peristiwa", $token)
            ->assertOk()
            ->assertJsonPath('data.sudah_lahir', false)
            ->assertJsonCount(0, 'data.riwayat');

        $lahir = $this->minta('POST', "/api/v1/penduduk/{$penduduk->id}/peristiwa", $token, [
            'jenis' => 'lahir',
            'tanggal' => $penduduk->tanggal_lahir->format('Y-m-d'),
            'versi' => $penduduk->versi,
        ])->assertCreated()
            ->assertJsonPath('data.peristiwa.jenis', 'lahir')
            ->assertJsonPath('data.penduduk.versi', $penduduk->versi + 1);
        $peristiwaId = $lahir->json('data.peristiwa.id');
        $versiPeristiwa = $lahir->json('data.peristiwa.versi');

        $this->minta('GET', "/api/v1/penduduk/{$penduduk->id}/peristiwa", $token)
            ->assertOk()
            ->assertJsonPath('data.sudah_lahir', true)
            ->assertJsonCount(1, 'data.riwayat');

        // Koreksi wajib alasan; dengan alasan tercatat.
        $this->minta('POST', "/api/v1/penduduk/{$penduduk->id}/peristiwa/{$peristiwaId}/koreksi", $token, [
            'versi' => $versiPeristiwa,
            'keterangan' => 'Keterangan baru',
        ])->assertUnprocessable();
        $this->minta('POST', "/api/v1/penduduk/{$penduduk->id}/peristiwa/{$peristiwaId}/koreksi", $token, [
            'versi' => $versiPeristiwa,
            'alasan_koreksi' => 'Salah catat keterangan',
            'keterangan' => 'Keterangan baru',
        ])->assertOk()
            ->assertJsonPath('data.peristiwa.keterangan', 'Keterangan baru')
            ->assertJsonPath('data.peristiwa.alasan_koreksi', 'Salah catat keterangan');

        // Peristiwa penduduk lain tidak bisa dikoreksi lewat penduduk ini.
        $lain = Penduduk::factory()->create();
        $this->minta('POST', "/api/v1/penduduk/{$lain->id}/peristiwa/{$peristiwaId}/koreksi", $token, [
            'versi' => 1,
            'alasan_koreksi' => 'Coba lintas penduduk',
        ])->assertNotFound();
    }
}
