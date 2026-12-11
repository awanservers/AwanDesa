<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\PerangkatDesa;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PerangkatDesaTest extends TestCase
{
    use RefreshDatabase;

    public function test_satu_jabatan_kepala_desa_aktif_pada_satu_waktu(): void
    {
        PerangkatDesa::factory()->kepalaDesaAktif()->create();
        $this->actingAs(User::factory()->admin()->create())
            ->post('/admin/perangkat', ['jabatan' => 'Kepala Desa', 'nama' => 'Lain', 'mulai' => now()])
            ->assertSessionHasErrors('jabatan');
    }

    public function test_izin_perangkat_dicek_per_aksi(): void
    {
        $this->withoutVite();
        $perangkat = PerangkatDesa::factory()->create(['foto' => 'perangkat/foto/x.jpg']);

        $this->get('/admin/perangkat')->assertRedirect('/login');

        $tanpaLihat = User::factory()->operatorDenganIzin(['perangkat.tambah'])->create();
        $this->actingAs($tanpaLihat)->get('/admin/perangkat')->assertForbidden();
        $this->actingAs($tanpaLihat)->get("/admin/perangkat/{$perangkat->id}/foto")->assertForbidden();

        $lihatSaja = User::factory()->operatorDenganIzin(['perangkat.lihat'])->create();
        $this->actingAs($lihatSaja)->get('/admin/perangkat')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Perangkat/Index')
                ->has('perangkat', 1)
                ->where('izin.tambah', false)
                ->where('izin.ubah', false)
                ->where('izin.hapus', false));
        $this->actingAs($lihatSaja)->post('/admin/perangkat', [
            'jabatan' => 'Staf', 'nama' => 'Baru', 'mulai' => '2026-01-01',
        ])->assertForbidden();
        $this->actingAs($lihatSaja)->put("/admin/perangkat/{$perangkat->id}", [
            'jabatan' => 'Staf', 'nama' => 'Baru', 'mulai' => '2026-01-01', 'versi' => 1,
        ])->assertForbidden();
        $this->actingAs($lihatSaja)->delete("/admin/perangkat/{$perangkat->id}", [
            'alasan_hapus' => 'data ganda',
        ])->assertForbidden();
        $this->actingAs($lihatSaja)->postJson('/admin/perangkat/cari-penduduk', ['q' => 'a'])->assertForbidden();
    }

    public function test_crud_perangkat_audit_dan_kunci_versi(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/perangkat', [
            'jabatan' => '  Kaur   Keuangan ',
            'jabatan_tunggal' => true,
            'nama' => '  Sari  ',
            'mulai' => '2025-01-01',
            'selesai' => '2031-01-01',
            'status' => 'aktif',
            'urutan' => 5,
        ])->assertRedirect('/admin/perangkat')->assertSessionHasNoErrors();

        $perangkat = PerangkatDesa::firstOrFail();
        $this->assertSame('Kaur Keuangan', $perangkat->jabatan);
        $this->assertSame('Sari', $perangkat->nama);
        $this->assertSame(1, $perangkat->versi);
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'perangkat_dibuat', 'user_id' => $admin->id,
            'model_id' => $perangkat->id,
        ]);

        // Versi basi ditolak, data tidak berubah.
        $this->actingAs($admin)->put("/admin/perangkat/{$perangkat->id}", [
            'jabatan' => 'Kaur Keuangan', 'jabatan_tunggal' => true,
            'nama' => 'Sari Baru', 'mulai' => '2025-01-01',
            'status' => 'aktif', 'versi' => 99,
        ])->assertSessionHasErrors('versi');
        $this->assertSame('Sari', $perangkat->fresh()->nama);

        $this->actingAs($admin)->put("/admin/perangkat/{$perangkat->id}", [
            'jabatan' => 'Kaur Keuangan', 'jabatan_tunggal' => true,
            'nama' => 'Sari Baru', 'mulai' => '2025-01-01',
            'selesai' => '2030-12-31', 'status' => 'nonaktif', 'versi' => 1,
        ])->assertRedirect('/admin/perangkat')->assertSessionHasNoErrors();
        $perangkat->refresh();
        $this->assertSame('nonaktif', $perangkat->status);
        $this->assertSame(2, $perangkat->versi);
        $this->assertDatabaseHas('audit_log', ['aksi' => 'perangkat_diubah']);

        // Nonaktif tetap tampil sebagai riwayat.
        $this->withoutVite();
        $this->actingAs($admin)->get('/admin/perangkat?status=nonaktif')
            ->assertInertia(fn (Assert $page) => $page->has('perangkat', 1));
        $this->actingAs($admin)->get('/admin/perangkat?status=aktif')
            ->assertInertia(fn (Assert $page) => $page->has('perangkat', 0));

        $this->actingAs($admin)->delete("/admin/perangkat/{$perangkat->id}", [
            'alasan_hapus' => 'data ganda', 'versi' => 2,
        ])->assertRedirect('/admin/perangkat');
        $this->assertSoftDeleted('perangkat_desa', ['id' => $perangkat->id]);
        $this->assertDatabaseHas('audit_log', ['aksi' => 'perangkat_dihapus']);
    }

    public function test_jabatan_tunggal_dan_boleh_banyak(): void
    {
        $admin = User::factory()->admin()->create();
        PerangkatDesa::factory()->create([
            'jabatan' => 'Kepala Dusun', 'jabatan_tunggal' => false, 'nama' => 'Satu',
        ]);

        // Jabatan boleh banyak: dua aktif dengan jabatan sama diterima.
        $this->actingAs($admin)->post('/admin/perangkat', [
            'jabatan' => 'kepala dusun', 'jabatan_tunggal' => false,
            'nama' => 'Dua', 'mulai' => '2025-01-01', 'status' => 'aktif',
        ])->assertSessionHasNoErrors();

        // Mengubah salah satunya menjadi tunggal saat jabatan sama
        // masih aktif dipegang orang lain ditolak.
        $kedua = PerangkatDesa::where('nama', 'Dua')->firstOrFail();
        $this->actingAs($admin)->put("/admin/perangkat/{$kedua->id}", [
            'jabatan' => 'Kepala Dusun', 'jabatan_tunggal' => true,
            'nama' => 'Dua', 'mulai' => '2025-01-01', 'status' => 'aktif',
            'versi' => $kedua->versi,
        ])->assertSessionHasErrors('jabatan');

        // Sekretaris Desa selalu tunggal walau formulir bilang boleh banyak.
        PerangkatDesa::factory()->sekretarisDesaAktif()->create();
        $this->actingAs($admin)->post('/admin/perangkat', [
            'jabatan' => ' sekretaris  desa ', 'jabatan_tunggal' => false,
            'nama' => 'Lain', 'mulai' => '2025-01-01', 'status' => 'aktif',
        ])->assertSessionHasErrors('jabatan');

        // Riwayat nonaktif jabatan tunggal boleh dicatat, tetapi
        // mengaktifkannya kembali saat jabatan terisi ditolak.
        $this->actingAs($admin)->post('/admin/perangkat', [
            'jabatan' => 'Sekretaris Desa', 'jabatan_tunggal' => true,
            'nama' => 'Mantan', 'mulai' => '2019-01-01',
            'selesai' => '2024-12-31', 'status' => 'nonaktif',
        ])->assertSessionHasNoErrors();
        $mantan = PerangkatDesa::where('nama', 'Mantan')->firstOrFail();
        $this->actingAs($admin)->put("/admin/perangkat/{$mantan->id}", [
            'jabatan' => 'Sekretaris Desa', 'jabatan_tunggal' => true,
            'nama' => 'Mantan', 'mulai' => '2019-01-01', 'status' => 'aktif',
            'versi' => $mantan->versi,
        ])->assertSessionHasErrors('jabatan');
    }

    public function test_jabatan_tunggal_aktif_unik_di_database(): void
    {
        PerangkatDesa::factory()->kepalaDesaAktif()->create();

        $this->expectException(QueryException::class);
        DB::table('perangkat_desa')->insert([
            'jabatan' => 'Kepala Desa',
            'jabatan_normalisasi' => 'kepala desa',
            'jabatan_tunggal' => true,
            'nama' => 'Penyusup',
            'mulai' => '2025-01-01',
            'status' => 'aktif',
            'versi' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_validasi_masa_jabatan_dan_status(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/perangkat', [
            'jabatan' => 'Staf', 'nama' => 'A', 'mulai' => '2025-06-01',
            'selesai' => '2025-01-01', 'status' => 'aktif',
        ])->assertSessionHasErrors('selesai');

        $this->actingAs($admin)->post('/admin/perangkat', [
            'jabatan' => 'Staf', 'nama' => 'A', 'mulai' => '2025-06-01',
            'status' => 'cuti',
        ])->assertSessionHasErrors('status');

        $this->actingAs($admin)->post('/admin/perangkat', [
            'jabatan' => '', 'nama' => '', 'mulai' => 'bukan-tanggal',
        ])->assertSessionHasErrors(['jabatan', 'nama', 'mulai']);
    }

    public function test_tautan_penduduk_dan_akun_opsional(): void
    {
        $admin = User::factory()->admin()->create();
        $penduduk = Penduduk::factory()->create(['nama' => 'Budi Warga']);
        $akun = User::factory()->operator()->create();

        // Tanpa tautan sama sekali diterima.
        $this->actingAs($admin)->post('/admin/perangkat', [
            'jabatan' => 'Staf Umum', 'jabatan_tunggal' => false,
            'nama' => 'Tanpa Tautan', 'mulai' => '2025-01-01',
        ])->assertSessionHasNoErrors();

        // Dengan tautan penduduk dan akun diterima.
        $this->actingAs($admin)->post('/admin/perangkat', [
            'jabatan' => 'Kasi Pelayanan', 'jabatan_tunggal' => true,
            'nama' => 'Budi Warga', 'mulai' => '2025-01-01',
            'penduduk_id' => $penduduk->id, 'user_id' => $akun->id,
        ])->assertSessionHasNoErrors();
        $terhubung = PerangkatDesa::where('nama', 'Budi Warga')->firstOrFail();
        $this->assertSame($penduduk->id, $terhubung->penduduk_id);
        $this->assertSame($akun->id, $terhubung->user_id);

        // Satu akun hanya untuk satu perangkat aktif.
        $this->actingAs($admin)->post('/admin/perangkat', [
            'jabatan' => 'Staf Lain', 'jabatan_tunggal' => false,
            'nama' => 'Peniru', 'mulai' => '2025-01-01', 'user_id' => $akun->id,
        ])->assertSessionHasErrors('user_id');

        // Akun yang sama pada riwayat nonaktif diterima.
        $this->actingAs($admin)->post('/admin/perangkat', [
            'jabatan' => 'Kasi Pelayanan', 'jabatan_tunggal' => true,
            'nama' => 'Budi Warga', 'mulai' => '2019-01-01',
            'selesai' => '2024-12-31', 'status' => 'nonaktif',
            'user_id' => $akun->id,
        ])->assertSessionHasNoErrors();

        // Tautan ke data yang tidak ada ditolak.
        $this->actingAs($admin)->post('/admin/perangkat', [
            'jabatan' => 'Staf', 'nama' => 'X', 'mulai' => '2025-01-01',
            'penduduk_id' => 99999,
        ])->assertSessionHasErrors('penduduk_id');
        $this->actingAs($admin)->post('/admin/perangkat', [
            'jabatan' => 'Staf', 'nama' => 'X', 'mulai' => '2025-01-01',
            'user_id' => 99999,
        ])->assertSessionHasErrors('user_id');

        // Akun nonaktif tidak dapat ditautkan ke perangkat aktif.
        $akunMati = User::factory()->operator()->create(['aktif' => false]);
        $this->actingAs($admin)->post('/admin/perangkat', [
            'jabatan' => 'Staf', 'nama' => 'X', 'mulai' => '2025-01-01',
            'user_id' => $akunMati->id,
        ])->assertSessionHasErrors('user_id');
    }

    public function test_cari_penduduk_untuk_tautan(): void
    {
        $admin = User::factory()->admin()->create();
        Penduduk::factory()->create(['nama' => 'Budi Warga']);
        Penduduk::factory()->create(['nama' => 'Ani Warga', 'status_aktif' => 'pindah']);

        $respons = $this->actingAs($admin)->postJson('/admin/perangkat/cari-penduduk', ['q' => 'Budi']);
        $respons->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.nama', 'Budi Warga');
        $this->assertArrayNotHasKey('nik', $respons->json('0'));
    }

    public function test_foto_perangkat_privat_berizin(): void
    {
        Storage::fake('privat');
        Storage::fake('public');
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/perangkat', [
            'jabatan' => 'Kaur Umum', 'jabatan_tunggal' => true,
            'nama' => 'Berfoto', 'mulai' => '2025-01-01',
            'foto' => UploadedFile::fake()->image('foto.jpg', 100, 100),
        ])->assertSessionHasNoErrors();

        $perangkat = PerangkatDesa::firstOrFail();
        $this->assertNotNull($perangkat->foto);
        Storage::disk('privat')->assertExists($perangkat->foto);
        Storage::disk('public')->assertMissing($perangkat->foto);

        $lihat = User::factory()->operatorDenganIzin(['perangkat.lihat'])->create();
        $this->actingAs($lihat)->get("/admin/perangkat/{$perangkat->id}/foto")->assertOk();

        // Ganti lalu hapus foto lewat formulir ubah.
        $fotoLama = $perangkat->foto;
        $this->actingAs($admin)->post("/admin/perangkat/{$perangkat->id}", [
            'jabatan' => 'Kaur Umum', 'jabatan_tunggal' => true,
            'nama' => 'Berfoto', 'mulai' => '2025-01-01', 'status' => 'aktif',
            'versi' => $perangkat->versi,
            'foto' => UploadedFile::fake()->image('baru.png', 80, 80),
        ])->assertSessionHasNoErrors();
        $perangkat->refresh();
        $this->assertNotSame($fotoLama, $perangkat->foto);
        Storage::disk('privat')->assertMissing($fotoLama);
        Storage::disk('privat')->assertExists($perangkat->foto);

        $this->actingAs($admin)->post("/admin/perangkat/{$perangkat->id}", [
            'jabatan' => 'Kaur Umum', 'jabatan_tunggal' => true,
            'nama' => 'Berfoto', 'mulai' => '2025-01-01', 'status' => 'aktif',
            'versi' => $perangkat->versi, 'hapus_foto' => true,
        ])->assertSessionHasNoErrors();
        $this->assertNull($perangkat->fresh()->foto);
        $this->actingAs($lihat)->get("/admin/perangkat/{$perangkat->id}/foto")->assertNotFound();
    }

    public function test_kepala_desa_aktif_mengisi_nama_penandatangan_pengaturan(): void
    {
        $admin = User::factory()->admin()->create();
        PengaturanDesa::factory()->create(['nama_kepala_desa' => 'Nama Lama']);

        // Mencatat riwayat mantan kepala desa tidak menghapus nama
        // penandatangan yang sudah terisi.
        $this->actingAs($admin)->post('/admin/perangkat', [
            'jabatan' => 'Kepala Desa', 'nama' => 'Mantan Kepala',
            'mulai' => '2019-01-01', 'selesai' => '2024-12-31',
            'status' => 'nonaktif',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Nama Lama', PengaturanDesa::current()->nama_kepala_desa);

        $this->actingAs($admin)->post('/admin/perangkat', [
            'jabatan' => 'Kepala Desa', 'nama' => 'Joko Kepala',
            'mulai' => '2025-01-01', 'status' => 'aktif',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Joko Kepala', PengaturanDesa::current()->nama_kepala_desa);

        $kepala = PerangkatDesa::where('nama', 'Joko Kepala')->firstOrFail();
        $this->actingAs($admin)->put("/admin/perangkat/{$kepala->id}", [
            'jabatan' => 'Kepala Desa', 'nama' => 'Joko Kepala, S.IP',
            'mulai' => '2025-01-01', 'status' => 'aktif', 'versi' => $kepala->versi,
        ])->assertSessionHasNoErrors();
        $this->assertSame('Joko Kepala, S.IP', PengaturanDesa::current()->nama_kepala_desa);

        $kepala->refresh();
        $this->actingAs($admin)->put("/admin/perangkat/{$kepala->id}", [
            'jabatan' => 'Kepala Desa', 'nama' => 'Joko Kepala, S.IP',
            'mulai' => '2025-01-01', 'selesai' => '2030-12-31',
            'status' => 'nonaktif', 'versi' => $kepala->versi,
        ])->assertSessionHasNoErrors();
        $this->assertNull(PengaturanDesa::current()->nama_kepala_desa);
        $this->assertTrue(AuditLog::where('aksi', 'pengaturan_desa_diubah')->exists());
    }

    public function test_registri_kunci_jabatan_menyerialkan_mutasi_sejabatan(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/perangkat', [
            'jabatan' => 'Kepala Dusun', 'jabatan_tunggal' => false,
            'nama' => 'Satu', 'mulai' => '2025-01-01',
        ])->assertSessionHasNoErrors();
        // Baris kunci per jabatan ternormalisasi ada untuk dikunci
        // FOR UPDATE selama pemeriksaan bentrok, sehingga pembuatan
        // boleh-banyak dan tunggal yang bersamaan terserialisasi.
        $this->assertDatabaseHas('jabatan_perangkat_kunci', [
            'jabatan_normalisasi' => 'kepala dusun',
        ]);

        $satu = PerangkatDesa::firstOrFail();
        $this->actingAs($admin)->put("/admin/perangkat/{$satu->id}", [
            'jabatan' => 'Kaur Umum', 'jabatan_tunggal' => true,
            'nama' => 'Satu', 'mulai' => '2025-01-01', 'status' => 'aktif',
            'versi' => $satu->versi,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('jabatan_perangkat_kunci', [
            'jabatan_normalisasi' => 'kaur umum',
        ]);
    }

    public function test_penduduk_meninggal_pindah_dan_dihapus_melepas_tautan_perangkat_aktif(): void
    {
        $admin = User::factory()->admin()->create();

        foreach (['meninggal', 'pindah_keluar'] as $jenis) {
            $penduduk = Penduduk::factory()->create();
            $perangkat = PerangkatDesa::factory()->create([
                'penduduk_id' => $penduduk->id,
            ]);
            $riwayat = PerangkatDesa::factory()->nonaktif()->create([
                'penduduk_id' => $penduduk->id,
            ]);

            $this->actingAs($admin)->post("/admin/penduduk/{$penduduk->id}/peristiwa", [
                'jenis' => $jenis,
                'tanggal' => now()->format('Y-m-d'),
                'versi' => $penduduk->versi,
                'tujuan' => 'Kota',
            ])->assertSessionHasNoErrors();

            $this->assertNull($perangkat->fresh()->penduduk_id);
            $this->assertSame(2, $perangkat->fresh()->versi);
            // Riwayat nonaktif mempertahankan tautan masa lalunya.
            $this->assertSame($penduduk->id, $riwayat->fresh()->penduduk_id);
            $audit = AuditLog::where('aksi', 'perangkat_diubah')
                ->where('model_id', $perangkat->id)->latest('id')->firstOrFail();
            $this->assertArrayHasKey('alasan_tautan_dilepas', $audit->perubahan);
        }

        $penduduk = Penduduk::factory()->create();
        $perangkat = PerangkatDesa::factory()->create([
            'penduduk_id' => $penduduk->id,
        ]);
        $this->actingAs($admin)->delete("/admin/penduduk/{$penduduk->id}", [
            'alasan_hapus' => 'data ganda', 'versi' => $penduduk->versi,
        ])->assertSessionHasNoErrors();
        $this->assertNull($perangkat->fresh()->penduduk_id);
    }

    public function test_akun_nonaktif_melepas_tautan_perangkat_aktif(): void
    {
        $admin = User::factory()->admin()->create();
        $akun = User::factory()->operator()->create();
        $perangkat = PerangkatDesa::factory()->create(['user_id' => $akun->id]);
        $riwayat = PerangkatDesa::factory()->nonaktif()->create(['user_id' => $akun->id]);

        $this->actingAs($admin)->put("/admin/pengaturan/akun/{$akun->id}", [
            'name' => $akun->name,
            'username' => $akun->username,
            'email' => $akun->email,
            'password' => null,
            'peran' => 'operator',
            'izin' => [],
            'aktif' => false,
        ])->assertSessionHasNoErrors();

        $this->assertNull($perangkat->fresh()->user_id);
        $this->assertSame($akun->id, $riwayat->fresh()->user_id);
        $audit = AuditLog::where('aksi', 'perangkat_diubah')
            ->where('model_id', $perangkat->id)->latest('id')->firstOrFail();
        $this->assertArrayHasKey('alasan_tautan_dilepas', $audit->perubahan);
    }

    public function test_cari_penduduk_nik_hanya_untuk_pemegang_izin_penduduk_lihat(): void
    {
        $penduduk = Penduduk::factory()->create([
            'nama' => 'Budi Warga', 'nik' => '3201010101800001',
        ]);

        $tanpaLihat = User::factory()
            ->operatorDenganIzin(['perangkat.tambah'])->create();
        $respons = $this->actingAs($tanpaLihat)
            ->postJson('/admin/perangkat/cari-penduduk', ['q' => 'Budi']);
        $respons->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.nik_masked', null);
        // Pencarian dengan NIK persis tidak menemukan apa pun tanpa
        // izin penduduk.lihat.
        $this->actingAs($tanpaLihat)
            ->postJson('/admin/perangkat/cari-penduduk', ['q' => '3201010101800001'])
            ->assertOk()->assertJsonCount(0);

        $denganLihat = User::factory()
            ->operatorDenganIzin(['perangkat.tambah', 'penduduk.lihat'])->create();
        $this->actingAs($denganLihat)
            ->postJson('/admin/perangkat/cari-penduduk', ['q' => '3201010101800001'])
            ->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.id', $penduduk->id);
        $respons = $this->actingAs($denganLihat)
            ->postJson('/admin/perangkat/cari-penduduk', ['q' => 'Budi']);
        $this->assertNotNull($respons->json('0.nik_masked'));
    }

    public function test_audit_foto_penanda_hash_tanpa_path(): void
    {
        Storage::fake('privat');
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/perangkat', [
            'jabatan' => 'Kaur Umum', 'jabatan_tunggal' => true,
            'nama' => 'Berfoto', 'mulai' => '2025-01-01',
            'foto' => UploadedFile::fake()->image('foto.jpg', 100, 100),
        ])->assertSessionHasNoErrors();
        $perangkat = PerangkatDesa::firstOrFail();

        $this->actingAs($admin)->post("/admin/perangkat/{$perangkat->id}", [
            'jabatan' => 'Kaur Umum', 'jabatan_tunggal' => true,
            'nama' => 'Berfoto', 'mulai' => '2025-01-01', 'status' => 'aktif',
            'versi' => $perangkat->versi,
            'foto' => UploadedFile::fake()->image('baru.jpg', 90, 90),
        ])->assertSessionHasNoErrors();

        $audit = AuditLog::where('aksi', 'perangkat_diubah')
            ->where('model_id', $perangkat->id)->latest('id')->firstOrFail();
        [$lama, $baru] = $audit->perubahan['foto'];
        $this->assertNotSame($lama, $baru);
        $this->assertStringNotContainsString('/', (string) $lama);
        $this->assertStringNotContainsString('/', (string) $baru);
        $this->assertStringNotContainsString('.jpg', (string) $baru);
    }

    public function test_minor_sinkron_membuat_pengaturan_foto_hapus_bersih_versi_hapus_wajib(): void
    {
        Storage::fake('privat');
        $admin = User::factory()->admin()->create();
        $this->assertSame(0, PengaturanDesa::count());

        $this->actingAs($admin)->post('/admin/perangkat', [
            'jabatan' => 'Kepala Desa', 'nama' => 'Joko Kepala',
            'mulai' => '2025-01-01',
            'foto' => UploadedFile::fake()->image('foto.jpg', 100, 100),
        ])->assertSessionHasNoErrors();
        $this->assertSame('Joko Kepala', PengaturanDesa::current()->nama_kepala_desa);

        $kepala = PerangkatDesa::firstOrFail();
        $foto = $kepala->foto;
        Storage::disk('privat')->assertExists($foto);

        // Versi wajib untuk hapus.
        $this->actingAs($admin)->delete("/admin/perangkat/{$kepala->id}", [
            'alasan_hapus' => 'data ganda',
        ])->assertSessionHasErrors('versi');

        $this->actingAs($admin)->delete("/admin/perangkat/{$kepala->id}", [
            'alasan_hapus' => 'data ganda', 'versi' => $kepala->versi,
        ])->assertSessionHasNoErrors();
        $this->assertSoftDeleted('perangkat_desa', ['id' => $kepala->id]);
        Storage::disk('privat')->assertMissing($foto);
        $this->assertNull(PerangkatDesa::withTrashed()->find($kepala->id)->foto);
    }

    public function test_normalisasi_jabatan_tanda_baca_dan_simpan_tanpa_ubah(): void
    {
        $admin = User::factory()->admin()->create();
        PerangkatDesa::factory()->kepalaDesaAktif()->create();

        $this->actingAs($admin)->post('/admin/perangkat', [
            'jabatan' => 'Kepala-Desa.', 'nama' => 'Lain', 'mulai' => '2025-01-01',
        ])->assertSessionHasErrors('jabatan');

        $perangkat = PerangkatDesa::factory()->create([
            'jabatan' => 'Kaur Keuangan', 'jabatan_tunggal' => true,
            'nama' => 'Sari', 'mulai' => '2025-01-01', 'urutan' => 5,
        ]);
        $jumlahAudit = AuditLog::where('model_id', $perangkat->id)->count();
        $this->actingAs($admin)->put("/admin/perangkat/{$perangkat->id}", [
            'jabatan' => 'Kaur Keuangan', 'jabatan_tunggal' => true,
            'nama' => 'Sari', 'mulai' => '2025-01-01', 'status' => 'aktif',
            'urutan' => 5, 'versi' => $perangkat->versi,
        ])->assertSessionHasNoErrors();
        $this->assertSame($perangkat->versi, $perangkat->fresh()->versi);
        $this->assertSame(
            $jumlahAudit,
            AuditLog::where('model_id', $perangkat->id)->count(),
        );
    }
}
