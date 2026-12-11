<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Dusun;
use App\Models\Keluarga;
use App\Models\Penduduk;
use App\Models\PeristiwaPenduduk;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;
use App\Services\PeristiwaService;
use App\Services\StatistikService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PeristiwaTest extends TestCase
{
    use RefreshDatabase;

    private function layanan(): PeristiwaService
    {
        return app(PeristiwaService::class);
    }

    /** Keluarga dengan kepala dan satu anggota aktif lain. */
    private function keluargaBerkepala(): array
    {
        $keluarga = Keluarga::factory()->create();
        $kepala = Penduduk::factory()->create(['keluarga_id' => $keluarga->id]);
        $anggota = Penduduk::factory()->create(['keluarga_id' => $keluarga->id]);
        $keluarga->update(['kepala_keluarga_id' => $kepala->id]);

        return [$keluarga->fresh(), $kepala, $anggota];
    }

    public function test_meninggal_berhenti_dihitung_penduduk_aktif(): void
    {
        $p = Penduduk::factory()->aktif()->create();
        $this->layanan()->catat($p, 'meninggal', now(), []);
        $this->assertFalse($p->fresh()->aktif);
        $this->assertSame(0, Penduduk::aktif()->count());
        $this->assertSame('meninggal', $p->fresh()->status_aktif);
        $this->assertDatabaseHas('peristiwa_penduduk', [
            'penduduk_id' => $p->id, 'jenis' => 'meninggal',
        ]);
    }

    public function test_tanggal_masa_depan_dan_sebelum_lahir_ditolak(): void
    {
        $p = Penduduk::factory()->create(['tanggal_lahir' => '1990-05-01']);
        foreach ([now()->addDay(), now()->parse('1990-04-30')] as $tanggal) {
            try {
                $this->layanan()->catat($p, 'pindah_keluar', $tanggal, ['tujuan' => 'Kota']);
                $this->fail('Tanggal tidak valid diterima.');
            } catch (ValidationException) {
                $this->assertSame('aktif', $p->fresh()->status_aktif);
            }
        }
        $this->assertSame(0, PeristiwaPenduduk::count());
    }

    public function test_kronologi_mundur_dan_peristiwa_setelah_meninggal_ditolak(): void
    {
        $p = Penduduk::factory()->create();
        $this->layanan()->catat($p, 'pindah_keluar', now()->subDays(5), ['tujuan' => 'Kota']);
        // Mundur dari peristiwa terakhir.
        $this->expectException(ValidationException::class);
        try {
            $this->layanan()->catat($p, 'pindah_datang', now()->subDays(10), []);
        } finally {
            $this->assertSame('pindah', $p->fresh()->status_aktif);
        }
    }

    public function test_pindah_keluar_lalu_datang_mengaktifkan_kembali(): void
    {
        $p = Penduduk::factory()->create();
        $this->layanan()->catat($p, 'pindah_keluar', now()->subDays(30), ['tujuan' => 'Kota Sebelah']);
        $this->assertSame('pindah', $p->fresh()->status_aktif);

        // Pengaktifan kembali hanya lewat pindah datang; lahir ditolak.
        try {
            $this->layanan()->catat($p, 'lahir', now(), []);
            $this->fail('Lahir untuk penduduk pindah diterima.');
        } catch (ValidationException) {
        }

        $keluarga = Keluarga::factory()->create();
        $peristiwa = $this->layanan()->catat($p, 'pindah_datang', now(), [
            'keluarga_id' => $keluarga->id, 'asal' => 'Kota Sebelah',
        ]);
        $segar = $p->fresh();
        $this->assertSame('aktif', $segar->status_aktif);
        $this->assertSame($keluarga->id, $segar->keluarga_id);
        $this->assertSame($keluarga->id, $peristiwa->keluarga_id);
        $this->assertSame(2, PeristiwaPenduduk::where('penduduk_id', $p->id)->count());
    }

    public function test_pindah_datang_rincian_tampil_memuat_selisih_domisili_terbaca(): void
    {
        $dusunLama = Dusun::factory()->create(['nama' => 'Krajan Lama']);
        $rwLama = Rw::factory()->create(['dusun_id' => $dusunLama->id, 'nama' => '001']);
        $rtLama = Rt::factory()->create(['rw_id' => $rwLama->id, 'nama' => '002']);
        $dusunBaru = Dusun::factory()->create(['nama' => 'Krajan Baru']);
        $rwBaru = Rw::factory()->create(['dusun_id' => $dusunBaru->id, 'nama' => '003']);
        $rtBaru = Rt::factory()->create(['rw_id' => $rwBaru->id, 'nama' => '004']);

        $keluargaLama = Keluarga::factory()->create(['nomor_kk' => '3201010101800001']);
        $kepalaLama = Penduduk::factory()->create([
            'keluarga_id' => $keluargaLama->id, 'nama' => 'Kepala Lama',
        ]);
        $keluargaLama->update(['kepala_keluarga_id' => $kepalaLama->id]);
        $keluargaBaru = Keluarga::factory()->create(['nomor_kk' => '3201020202800002']);
        $kepalaBaru = Penduduk::factory()->create([
            'keluarga_id' => $keluargaBaru->id, 'nama' => 'Kepala Baru',
        ]);
        $keluargaBaru->update(['kepala_keluarga_id' => $kepalaBaru->id]);

        $p = Penduduk::factory()->create([
            'keluarga_id' => $keluargaLama->id,
            'dusun_id' => $dusunLama->id, 'rw_id' => $rwLama->id,
            'rt_id' => $rtLama->id, 'alamat' => 'Jalan Lama 1',
            'domisili_luar' => true,
        ]);
        $this->layanan()->catat($p, 'pindah_keluar', now()->subDays(30), ['tujuan' => 'Kota']);
        $peristiwa = $this->layanan()->catat($p, 'pindah_datang', now(), [
            'asal' => 'Kota',
            'keluarga_id' => $keluargaBaru->id,
            'dusun_id' => $dusunBaru->id, 'rw_id' => $rwBaru->id,
            'rt_id' => $rtBaru->id, 'alamat' => 'Jalan Baru 2',
            'domisili_luar' => false,
        ]);

        // Selisih terbaca ada di data tampil, bukan hanya data privat.
        $this->assertSame([
            'keluarga_id' => [
                'Keluarga Kepala Lama (KK 320101******0001)',
                'Keluarga Kepala Baru (KK 320102******0002)',
            ],
            'dusun_id' => ['Krajan Lama', 'Krajan Baru'],
            'rw_id' => ['001', '003'],
            'rt_id' => ['002', '004'],
            'alamat' => ['Jalan Lama 1', 'Jalan Baru 2'],
            'domisili_luar' => [true, false],
        ], $peristiwa->data['domisili'] ?? null);
        $tampil = json_encode($peristiwa->ringkas());
        $this->assertStringNotContainsString('3201010101800001', $tampil);
        $this->assertStringNotContainsString('3201020202800002', $tampil);
        // Nilai asli tetap privat untuk pemulihan pembatalan.
        $this->assertSame($keluargaLama->id, $peristiwa->data_privat['domisili']['lama']['keluarga_id']);
        $this->assertSame($keluargaBaru->id, $peristiwa->data_privat['domisili']['baru']['keluarga_id']);

        // Hanya kolom yang berubah yang tampil; lepas KK terbaca Tanpa KK.
        $q = Penduduk::factory()->create([
            'keluarga_id' => $keluargaBaru->id,
            'dusun_id' => $dusunBaru->id, 'rw_id' => $rwBaru->id,
            'rt_id' => $rtBaru->id, 'alamat' => 'Jalan Baru 2',
            'domisili_luar' => false,
        ]);
        $this->layanan()->catat($q, 'pindah_keluar', now()->subDays(10), ['tujuan' => 'Kota']);
        $lepasKk = $this->layanan()->catat($q, 'pindah_datang', now(), [
            'keluarga_id' => null,
            'dusun_id' => $dusunBaru->id, 'rw_id' => $rwBaru->id,
            'rt_id' => $rtBaru->id, 'alamat' => 'Jalan Baru 2',
            'domisili_luar' => false,
        ]);
        $this->assertSame([
            'keluarga_id' => [
                'Keluarga Kepala Baru (KK 320102******0002)', 'Tanpa KK',
            ],
        ], $lepasKk->data['domisili'] ?? null);
    }

    public function test_pindah_datang_saat_masih_aktif_ditolak(): void
    {
        $p = Penduduk::factory()->create();
        $this->expectException(ValidationException::class);
        $this->layanan()->catat($p, 'pindah_datang', now(), []);
    }

    public function test_kepala_meninggal_dengan_pengganti(): void
    {
        [$keluarga, $kepala, $anggota] = $this->keluargaBerkepala();
        $admin = User::factory()->admin()->create();

        $this->layanan()->catat($kepala, 'meninggal', now(), [
            'user' => $admin, 'kepala_pengganti_id' => $anggota->id,
        ]);

        $segar = $keluarga->fresh();
        $this->assertSame($anggota->id, $segar->kepala_keluarga_id);
        $this->assertNull($segar->tanpa_kepala_sejak);
        // Riwayat keluarga tetap: yang meninggal tetap anggota tercatat.
        $this->assertSame($keluarga->id, $kepala->fresh()->keluarga_id);
        $this->assertTrue(AuditLog::where('aksi', 'peristiwa_dicatat')
            ->where('model_id', $kepala->id)->exists());
    }

    public function test_kepala_pindah_tanpa_pengganti_ditandai_tanpa_kepala(): void
    {
        [$keluarga, $kepala] = $this->keluargaBerkepala();
        $tanggal = now()->subDays(2)->startOfDay();

        $this->layanan()->catat($kepala, 'pindah_keluar', $tanggal, ['tujuan' => 'Luar Kota']);

        $segar = $keluarga->fresh();
        $this->assertNull($segar->kepala_keluarga_id);
        $this->assertSame($tanggal->format('Y-m-d'), $segar->tanpa_kepala_sejak?->format('Y-m-d'));
    }

    public function test_pengganti_harus_anggota_aktif_keluarga_yang_sama(): void
    {
        [$keluarga, $kepala] = $this->keluargaBerkepala();
        $orangLuar = Penduduk::factory()->create();
        try {
            $this->layanan()->catat($kepala, 'meninggal', now(), [
                'kepala_pengganti_id' => $orangLuar->id,
            ]);
            $this->fail('Pengganti dari luar keluarga diterima.');
        } catch (ValidationException) {
            $this->assertSame('aktif', $kepala->fresh()->status_aktif);
            $this->assertSame($kepala->id, $keluarga->fresh()->kepala_keluarga_id);
        }
    }

    public function test_perubahan_data_penting_tercatat_dan_tersamar_di_riwayat(): void
    {
        $p = Penduduk::factory()->create(['nama' => 'Nama Lama']);
        $peristiwa = $this->layanan()->catat($p, 'perubahan_data', now(), [
            'keterangan' => 'Sesuai akta baru',
            'perubahan' => ['nama' => 'Nama Baru', 'nik' => '3201010101800099'],
        ]);
        $segar = $p->fresh();
        $this->assertSame('Nama Baru', $segar->nama);
        $this->assertSame('3201010101800099', $segar->nik);
        $this->assertSame('aktif', $segar->status_aktif);
        $this->assertStringNotContainsString(
            '3201010101800099', json_encode($peristiwa->data),
        );
    }

    public function test_perubahan_data_tanpa_isi_atau_alasan_ditolak(): void
    {
        $p = Penduduk::factory()->create();
        foreach ([[], ['perubahan' => ['nama' => 'Baru']]] as $data) {
            try {
                $this->layanan()->catat($p, 'perubahan_data', now(), $data);
                $this->fail('Perubahan data tidak lengkap diterima.');
            } catch (ValidationException) {
            }
        }
        $this->assertSame(0, PeristiwaPenduduk::count());
    }

    public function test_versi_lama_ditolak_dan_versi_naik(): void
    {
        $p = Penduduk::factory()->create();
        try {
            $this->layanan()->catat($p, 'meninggal', now(), ['versi' => 99]);
            $this->fail('Versi lama diterima.');
        } catch (ValidationException) {
        }
        $this->layanan()->catat($p, 'meninggal', now(), ['versi' => $p->versi]);
        $this->assertSame($p->versi + 1, $p->fresh()->versi);
    }

    public function test_http_peristiwa_berurutan_versi_baru_dan_sudah_lahir(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $p = Penduduk::factory()->create([
            'tanggal_lahir' => now()->subYears(30)->format('Y-m-d'),
        ]);

        $this->actingAs($admin)->get("/admin/penduduk/{$p->id}/peristiwa")
            ->assertInertia(fn ($page) => $page->where('sudah_lahir', false));

        // Catatan pertama menaikkan versi; halaman sesudahnya
        // mengirim versi baru itu untuk catatan kedua di halaman sama.
        $this->actingAs($admin)->post("/admin/penduduk/{$p->id}/peristiwa", [
            'jenis' => 'lahir',
            'tanggal' => $p->tanggal_lahir->format('Y-m-d'),
            'versi' => $p->versi,
        ])->assertSessionHasNoErrors();
        $versiBaru = $p->fresh()->versi;
        $this->assertSame($p->versi + 1, $versiBaru);

        $this->actingAs($admin)->get("/admin/penduduk/{$p->id}/peristiwa")
            ->assertInertia(fn ($page) => $page
                ->where('sudah_lahir', true)
                ->where('penduduk.versi', $versiBaru));

        $this->actingAs($admin)->post("/admin/penduduk/{$p->id}/peristiwa", [
            'jenis' => 'pindah_keluar',
            'tanggal' => now()->format('Y-m-d'),
            'tujuan' => 'Kota Sebelah',
            'versi' => $versiBaru,
        ])->assertSessionHasNoErrors();
        $this->assertSame('pindah', $p->fresh()->status_aktif);
    }

    public function test_statistik_bulan_ini_tidak_menghitung_penduduk_terhapus_lunak(): void
    {
        $this->travelTo(Carbon::parse('2026-12-15'));
        $meninggal = Penduduk::factory()->meninggal()->create();
        $terhapus = Penduduk::factory()->create();
        foreach ([
            [$meninggal->id, 'meninggal', '2026-12-02', null],
            [$meninggal->id, 'pindah_keluar', '2026-12-03', now()],
            [$terhapus->id, 'meninggal', '2026-12-04', null],
            [$terhapus->id, 'lahir', '2026-12-05', null],
        ] as [$pendudukId, $jenis, $tanggal, $dibatalkan]) {
            PeristiwaPenduduk::create([
                'penduduk_id' => $pendudukId, 'jenis' => $jenis,
                'tanggal' => $tanggal, 'dibatalkan_pada' => $dibatalkan,
                'versi' => 1,
            ]);
        }
        $terhapus->delete();
        $this->assertSoftDeleted($terhapus);

        $peristiwa = collect(
            app(StatistikService::class)->ringkasan()['peristiwa_bulan_ini'],
        )->keyBy('jenis');

        $this->assertSame(1, $peristiwa['meninggal']['jumlah']);
        $this->assertSame(0, $peristiwa['lahir']['jumlah']);
        $this->assertSame(0, $peristiwa['pindah_keluar']['jumlah']);
    }

    public function test_riwayat_tidak_bisa_dihapus_dan_koreksi_wajib_alasan(): void
    {
        $p = Penduduk::factory()->create();
        $peristiwa = $this->layanan()->catat($p, 'pindah_keluar', now()->subDays(3), ['tujuan' => 'Kota']);

        try {
            $peristiwa->delete();
            $this->fail('Riwayat peristiwa bisa dihapus.');
        } catch (\LogicException) {
            $this->assertDatabaseHas('peristiwa_penduduk', ['id' => $peristiwa->id]);
        }

        $admin = User::factory()->admin()->create();
        try {
            $this->layanan()->koreksi($peristiwa, ['tanggal' => now()->subDays(2), 'versi' => $peristiwa->versi], '  ', $admin);
            $this->fail('Koreksi tanpa alasan diterima.');
        } catch (ValidationException) {
        }

        $hasil = $this->layanan()->koreksi(
            $peristiwa, ['tanggal' => now()->subDays(2), 'versi' => $peristiwa->versi], 'Tanggal di surat pindah salah ketik', $admin,
        );
        $this->assertSame(now()->subDays(2)->format('Y-m-d'), $hasil->tanggal->format('Y-m-d'));
        $this->assertSame('Tanggal di surat pindah salah ketik', $hasil->alasan_koreksi);
        $this->assertTrue(AuditLog::where('aksi', 'peristiwa_dikoreksi')->exists());
    }

    public function test_koreksi_batalkan_meninggal_mengembalikan_status_dan_kepala(): void
    {
        [$keluarga, $kepala] = $this->keluargaBerkepala();
        $admin = User::factory()->admin()->create();
        $peristiwa = $this->layanan()->catat($kepala, 'meninggal', now(), ['user' => $admin]);
        $this->assertNull($keluarga->fresh()->kepala_keluarga_id);

        $this->layanan()->koreksi($peristiwa, ['dibatalkan' => true, 'versi' => $peristiwa->versi], 'Salah orang, yang meninggal tetangga', $admin);

        $this->assertSame('aktif', $kepala->fresh()->status_aktif);
        $segar = $keluarga->fresh();
        $this->assertSame($kepala->id, $segar->kepala_keluarga_id);
        $this->assertNull($segar->tanpa_kepala_sejak);
        // Baris riwayat tetap ada, hanya ditandai batal.
        $this->assertNotNull($peristiwa->fresh()->dibatalkan_pada);
    }

    public function test_lahir_tercatat_sekali_pada_tanggal_lahir(): void
    {
        $bayi = Penduduk::factory()->create(['tanggal_lahir' => now()->subDays(7)->format('Y-m-d')]);
        $keluarga = Keluarga::factory()->create();
        $bayi->update(['keluarga_id' => $keluarga->id]);

        $peristiwa = $this->layanan()->catat($bayi, 'lahir', now()->subDays(7), []);
        $this->assertSame($keluarga->id, $peristiwa->keluarga_id);
        $this->assertSame('aktif', $bayi->fresh()->status_aktif);

        $this->expectException(ValidationException::class);
        $this->layanan()->catat($bayi, 'lahir', now()->subDays(7), []);
    }

    public function test_http_izin_dan_catat_peristiwa(): void
    {
        $this->withoutVite();
        $p = Penduduk::factory()->create();
        $lihatSaja = User::factory()->operatorDenganIzin(['penduduk.lihat'])->create();
        $pengubah = User::factory()->operatorDenganIzin(['penduduk.lihat', 'penduduk.ubah'])->create();

        $this->actingAs($lihatSaja)->get("/admin/penduduk/{$p->id}/peristiwa")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Penduduk/Peristiwa')
                ->where('izin.ubah', false)
                ->has('riwayat', 0));
        $this->actingAs($lihatSaja)->post("/admin/penduduk/{$p->id}/peristiwa", [
            'jenis' => 'meninggal', 'tanggal' => now()->format('Y-m-d'), 'versi' => $p->versi,
        ])->assertForbidden();

        $this->actingAs($pengubah)->post("/admin/penduduk/{$p->id}/peristiwa", [
            'jenis' => 'meninggal', 'tanggal' => now()->addDay()->format('Y-m-d'), 'versi' => $p->versi,
        ])->assertSessionHasErrors('tanggal');

        $this->actingAs($pengubah)->post("/admin/penduduk/{$p->id}/peristiwa", [
            'jenis' => 'meninggal', 'tanggal' => now()->format('Y-m-d'), 'versi' => $p->versi,
        ])->assertRedirect("/admin/penduduk/{$p->id}/peristiwa")->assertSessionHasNoErrors();
        $this->assertSame('meninggal', $p->fresh()->status_aktif);
        $this->assertTrue(AuditLog::where('aksi', 'peristiwa_dicatat')
            ->where('user_id', $pengubah->id)->exists());
    }

    public function test_detail_penduduk_memuat_riwayat_peristiwa(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $p = Penduduk::factory()->create();
        $this->layanan()->catat($p, 'pindah_keluar', now(), ['tujuan' => 'Kota', 'user' => $admin]);

        $this->actingAs($admin)->get("/admin/penduduk/{$p->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->component('Penduduk/Detail')
                ->has('riwayat', 1)
                ->where('riwayat.0.jenis', 'pindah_keluar'));
    }

    public function test_tambah_penduduk_baru_dengan_peristiwa_lahir_atomik(): void
    {
        $admin = User::factory()->admin()->create();
        $contoh = Penduduk::factory()->create();
        $keluarga = Keluarga::factory()->create();
        $tanggalLahir = now()->subDays(3)->format('Y-m-d');

        $this->actingAs($admin)->post('/admin/penduduk', [
            'nama' => 'Bayi Baru', 'nik' => '3201010101260001', 'jenis_kelamin' => 'P',
            'tempat_lahir' => 'Bogor', 'tanggal_lahir' => $tanggalLahir,
            'agama_id' => $contoh->agama_id, 'pendidikan_id' => $contoh->pendidikan_id,
            'pekerjaan_id' => $contoh->pekerjaan_id,
            'status_perkawinan_id' => $contoh->status_perkawinan_id,
            'hubungan_keluarga_id' => $contoh->hubungan_keluarga_id,
            'status_domisili_id' => $contoh->status_domisili_id,
            'dusun_id' => $contoh->dusun_id, 'rw_id' => $contoh->rw_id, 'rt_id' => $contoh->rt_id,
            'keluarga_id' => $keluarga->id,
            'peristiwa_jenis' => 'lahir', 'peristiwa_tanggal' => $tanggalLahir,
        ])->assertSessionHasNoErrors();

        $bayi = Penduduk::where('nik', '3201010101260001')->firstOrFail();
        $this->assertSame($keluarga->id, $bayi->keluarga_id);
        $this->assertDatabaseHas('peristiwa_penduduk', [
            'penduduk_id' => $bayi->id, 'jenis' => 'lahir', 'keluarga_id' => $keluarga->id,
        ]);
    }

    public function test_status_aktif_tidak_bisa_diubah_lewat_form_ubah(): void
    {
        $admin = User::factory()->admin()->create();
        $p = Penduduk::factory()->create();

        $this->actingAs($admin)->patch("/admin/penduduk/{$p->id}", [
            'status_aktif' => 'meninggal', 'versi' => $p->versi,
        ])->assertSessionHasErrors('status_aktif');
        $this->assertSame('aktif', $p->fresh()->status_aktif);
    }

    public function test_keluarga_tanpa_kepala_terlihat_di_daftar_dan_detail(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        [$keluarga, $kepala] = $this->keluargaBerkepala();
        $this->layanan()->catat($kepala, 'meninggal', now(), ['user' => $admin]);

        $this->actingAs($admin)->get('/admin/keluarga')
            ->assertInertia(fn (Assert $page) => $page
                ->where('keluarga.data.0.tanpa_kepala_sejak', now()->format('Y-m-d')));
        $this->actingAs($admin)->get("/admin/keluarga/{$keluarga->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('keluarga.tanpa_kepala_sejak', now()->format('Y-m-d')));

        // Menunjuk kepala baru lewat ubah keluarga menghapus tanda.
        // Simpan ubahan menegakkan kelengkapan, jadi wilayah yang
        // belum terisi pada data lama ikut dilengkapi.
        $anggota = Penduduk::where('keluarga_id', $keluarga->id)
            ->where('status_aktif', 'aktif')->firstOrFail();
        $this->actingAs($admin)->patch("/admin/keluarga/{$keluarga->id}", [
            'kepala_keluarga_id' => $anggota->id,
            'dusun_id' => $anggota->dusun_id,
            'rw_id' => $anggota->rw_id,
            'rt_id' => $anggota->rt_id,
            'versi' => $keluarga->fresh()->versi,
        ])->assertSessionHasNoErrors();
        $this->assertNull($keluarga->fresh()->tanpa_kepala_sejak);
    }

    /** @return array<string, mixed> */
    private function muatanBaru(Penduduk $contoh, array $timpah = []): array
    {
        return array_merge([
            'nama' => 'Pendatang Baru', 'nik' => '3201010101900007',
            'jenis_kelamin' => 'L', 'tempat_lahir' => 'Bogor',
            'tanggal_lahir' => '1990-01-01',
            'agama_id' => $contoh->agama_id, 'pendidikan_id' => $contoh->pendidikan_id,
            'pekerjaan_id' => $contoh->pekerjaan_id,
            'status_perkawinan_id' => $contoh->status_perkawinan_id,
            'hubungan_keluarga_id' => $contoh->hubungan_keluarga_id,
            'status_domisili_id' => $contoh->status_domisili_id,
            'dusun_id' => $contoh->dusun_id, 'rw_id' => $contoh->rw_id,
            'rt_id' => $contoh->rt_id,
        ], $timpah);
    }

    public function test_pindah_datang_penduduk_baru_atomik_dan_gagal_rollback(): void
    {
        Storage::fake('privat');
        $admin = User::factory()->admin()->create();
        $contoh = Penduduk::factory()->create();
        $keluarga = Keluarga::factory()->create();

        $this->actingAs($admin)->post('/admin/penduduk', $this->muatanBaru($contoh, [
            'keluarga_id' => $keluarga->id,
            'peristiwa_jenis' => 'pindah_datang',
            'peristiwa_tanggal' => now()->subDays(2)->format('Y-m-d'),
            'peristiwa_asal' => 'Kota Sebelah',
        ]))->assertSessionHasNoErrors();

        $baru = Penduduk::where('nik', '3201010101900007')->firstOrFail();
        $this->assertSame('aktif', $baru->status_aktif);
        $this->assertSame($keluarga->id, $baru->keluarga_id);
        $this->assertDatabaseHas('peristiwa_penduduk', [
            'penduduk_id' => $baru->id, 'jenis' => 'pindah_datang',
            'keluarga_id' => $keluarga->id,
        ]);

        // Tanggal masa depan: galat tampil di kolom form, penduduk dan
        // foto yang terlanjur tersimpan ikut dibersihkan (atomik).
        $gambar = imagecreatetruecolor(10, 10);
        ob_start();
        imagejpeg($gambar);
        $jpeg = ob_get_clean();
        imagedestroy($gambar);
        $pathSementara = tempnam(sys_get_temp_dir(), 'foto');
        file_put_contents($pathSementara, $jpeg);
        $foto = new UploadedFile($pathSementara, 'foto.jpg', 'image/jpeg', null, true);

        $this->actingAs($admin)->post('/admin/penduduk', $this->muatanBaru($contoh, [
            'nik' => '3201010101900008', 'foto' => $foto,
            'peristiwa_jenis' => 'pindah_datang',
            'peristiwa_tanggal' => now()->addDay()->format('Y-m-d'),
        ]))->assertSessionHasErrors('peristiwa_tanggal');
        $this->assertDatabaseMissing('penduduk', ['nik' => '3201010101900008']);
        $this->assertSame([], Storage::disk('privat')->allFiles());
    }

    public function test_batalkan_pindah_keluar_memulihkan_status_dan_kepala(): void
    {
        [$keluarga, $kepala] = $this->keluargaBerkepala();
        $admin = User::factory()->admin()->create();
        $peristiwa = $this->layanan()->catat($kepala, 'pindah_keluar', now(), [
            'tujuan' => 'Kota', 'user' => $admin,
        ]);
        $this->assertSame('pindah', $kepala->fresh()->status_aktif);
        $this->assertNotNull($keluarga->fresh()->tanpa_kepala_sejak);

        $this->layanan()->koreksi($peristiwa, [
            'dibatalkan' => true, 'versi' => $peristiwa->versi,
        ], 'Ternyata hanya merantau sementara', $admin);

        $this->assertSame('aktif', $kepala->fresh()->status_aktif);
        $segar = $keluarga->fresh();
        $this->assertSame($kepala->id, $segar->kepala_keluarga_id);
        $this->assertNull($segar->tanpa_kepala_sejak);
    }

    public function test_batalkan_pindah_datang_memulihkan_keluarga_dan_domisili(): void
    {
        $admin = User::factory()->admin()->create();
        $keluargaLama = Keluarga::factory()->create();
        $p = Penduduk::factory()->create([
            'keluarga_id' => $keluargaLama->id, 'alamat' => 'Alamat Lama',
        ]);
        $this->layanan()->catat($p, 'pindah_keluar', now()->subDays(10), ['tujuan' => 'Kota']);
        $keluargaBaru = Keluarga::factory()->create();
        $datang = $this->layanan()->catat($p, 'pindah_datang', now()->subDays(2), [
            'keluarga_id' => $keluargaBaru->id, 'alamat' => 'Alamat Baru',
            'user' => $admin,
        ]);
        $this->assertSame($keluargaBaru->id, $p->fresh()->keluarga_id);

        $this->layanan()->koreksi($datang, [
            'dibatalkan' => true, 'versi' => $datang->versi,
        ], 'Salah catat, yang datang orang lain', $admin);

        $segar = $p->fresh();
        $this->assertSame('pindah', $segar->status_aktif);
        $this->assertSame($keluargaLama->id, $segar->keluarga_id);
        $this->assertSame('Alamat Lama', $segar->alamat);
    }

    public function test_batalkan_perubahan_data_memulihkan_nilai_lama_tanpa_bocor_nik(): void
    {
        $admin = User::factory()->admin()->create();
        $p = Penduduk::factory()->create(['nama' => 'Nama Asli']);
        $nikLama = $p->nik;
        $peristiwa = $this->layanan()->catat($p, 'perubahan_data', now(), [
            'keterangan' => 'Sesuai KTP baru', 'user' => $admin,
            'perubahan' => ['nama' => 'Nama Salah', 'nik' => '3201010101800099'],
        ]);
        $this->assertSame('Nama Salah', $p->fresh()->nama);

        $this->layanan()->koreksi($peristiwa, [
            'dibatalkan' => true, 'versi' => $peristiwa->versi,
        ], 'Dokumen ternyata milik orang lain', $admin);

        $segar = $p->fresh();
        $this->assertSame('Nama Asli', $segar->nama);
        $this->assertSame($nikLama, $segar->nik);
        // NIK utuh tidak bocor ke riwayat tampil maupun audit.
        $tampil = json_encode($peristiwa->fresh()->ringkas());
        $this->assertStringNotContainsString($nikLama, $tampil);
        $this->assertStringNotContainsString('3201010101800099', $tampil);
        $audit = AuditLog::where('aksi', 'peristiwa_dikoreksi')->firstOrFail();
        $this->assertStringNotContainsString($nikLama, json_encode($audit->perubahan));
    }

    public function test_batalkan_peristiwa_awal_ditolak_eksplisit(): void
    {
        $admin = User::factory()->admin()->create();
        $contoh = Penduduk::factory()->create();
        $this->actingAs($admin)->post('/admin/penduduk', $this->muatanBaru($contoh, [
            'peristiwa_jenis' => 'pindah_datang',
            'peristiwa_tanggal' => now()->format('Y-m-d'),
        ]))->assertSessionHasNoErrors();
        $baru = Penduduk::where('nik', '3201010101900007')->firstOrFail();
        $awal = PeristiwaPenduduk::where('penduduk_id', $baru->id)->firstOrFail();

        try {
            $this->layanan()->koreksi($awal, [
                'dibatalkan' => true, 'versi' => $awal->versi,
            ], 'Ingin membatalkan pencatatan awal', $admin);
            $this->fail('Pembatalan peristiwa awal diterima.');
        } catch (ValidationException) {
            $this->assertNull($awal->fresh()->dibatalkan_pada);
            $this->assertSame('aktif', $baru->fresh()->status_aktif);
        }
    }

    public function test_batalkan_lahir_bukan_awal_boleh(): void
    {
        $admin = User::factory()->admin()->create();
        $bayi = Penduduk::factory()->create([
            'tanggal_lahir' => now()->subDays(7)->format('Y-m-d'),
        ]);
        $lahir = $this->layanan()->catat($bayi, 'lahir', now()->subDays(7), []);
        $this->layanan()->koreksi($lahir, [
            'dibatalkan' => true, 'versi' => $lahir->versi,
        ], 'Duplikat pencatatan lahir', $admin);
        $this->assertNotNull($lahir->fresh()->dibatalkan_pada);
        $this->assertSame('aktif', $bayi->fresh()->status_aktif);
    }

    public function test_batalkan_peristiwa_tengah_yang_merusak_urutan_ditolak(): void
    {
        $admin = User::factory()->admin()->create();
        $p = Penduduk::factory()->create();
        $keluar = $this->layanan()->catat($p, 'pindah_keluar', now()->subDays(10), ['tujuan' => 'Kota']);
        $this->layanan()->catat($p, 'pindah_datang', now()->subDays(2), []);

        // Tanpa pindah keluar, pindah datang berikutnya tidak masuk akal.
        try {
            $this->layanan()->koreksi($keluar, [
                'dibatalkan' => true, 'versi' => $keluar->versi,
            ], 'Coba batalkan yang tengah', $admin);
            $this->fail('Pembatalan perusak urutan diterima.');
        } catch (ValidationException) {
            $this->assertNull($keluar->fresh()->dibatalkan_pada);
            $this->assertSame('aktif', $p->fresh()->status_aktif);
        }

        // Perubahan data yang sudah ditimpa perubahan berikutnya juga
        // tidak dapat dibatalkan diam-diam.
        $q = Penduduk::factory()->create(['nama' => 'Awal']);
        $satu = $this->layanan()->catat($q, 'perubahan_data', now()->subDay(), [
            'keterangan' => 'Koreksi pertama', 'perubahan' => ['nama' => 'Tengah'],
        ]);
        $this->layanan()->catat($q, 'perubahan_data', now(), [
            'keterangan' => 'Koreksi kedua', 'perubahan' => ['nama' => 'Akhir'],
        ]);
        try {
            $this->layanan()->koreksi($satu, [
                'dibatalkan' => true, 'versi' => $satu->versi,
            ], 'Coba batalkan perubahan pertama', $admin);
            $this->fail('Pembatalan perubahan tertimpa diterima.');
        } catch (ValidationException) {
            $this->assertSame('Akhir', $q->fresh()->nama);
        }
    }

    public function test_koreksi_tetangga_berbasis_urutan_tanggal(): void
    {
        $admin = User::factory()->admin()->create();
        $p = Penduduk::factory()->create();
        $keluar = $this->layanan()->catat($p, 'pindah_keluar', now()->subDays(10), ['tujuan' => 'Kota']);
        $datang = $this->layanan()->catat($p, 'pindah_datang', now()->subDays(5), []);
        // Lahir dicatat belakangan (id terbesar) tetapi tanggalnya paling awal.
        $this->layanan()->catat($p, 'lahir', $p->tanggal_lahir->copy(), []);

        foreach ([
            [$datang, now()->subDays(12)],
            [$keluar, now()->subDays(3)],
        ] as [$peristiwa, $tanggal]) {
            try {
                $this->layanan()->koreksi($peristiwa, [
                    'tanggal' => $tanggal, 'versi' => $peristiwa->versi,
                ], 'Geser tanggal melewati tetangga', $admin);
                $this->fail('Koreksi melewati tetangga tanggal diterima.');
            } catch (ValidationException) {
            }
        }
        // Geser yang tetap di antara tetangga diterima.
        $hasil = $this->layanan()->koreksi($keluar, [
            'tanggal' => now()->subDays(8), 'versi' => $keluar->versi,
        ], 'Tanggal surat pindah yang benar', $admin);
        $this->assertSame(now()->subDays(8)->format('Y-m-d'), $hasil->tanggal->format('Y-m-d'));
    }

    public function test_lihat_riwayat_tercatat_audit_dan_koreksi_versi_wajib(): void
    {
        $this->withoutVite();
        $pengubah = User::factory()->operatorDenganIzin(['penduduk.lihat', 'penduduk.ubah'])->create();
        $p = Penduduk::factory()->create();
        $peristiwa = $this->layanan()->catat($p, 'pindah_keluar', now(), ['tujuan' => 'Kota']);

        $this->actingAs($pengubah)->get("/admin/penduduk/{$p->id}/peristiwa")->assertOk();
        $this->assertTrue(AuditLog::where('aksi', 'peristiwa_dilihat')
            ->where('model_id', $p->id)->where('user_id', $pengubah->id)->exists());

        $this->actingAs($pengubah)->post(
            "/admin/penduduk/{$p->id}/peristiwa/{$peristiwa->id}/koreksi",
            ['alasan_koreksi' => 'Tanpa versi', 'dibatalkan' => false],
        )->assertSessionHasErrors('versi');
        try {
            $this->layanan()->koreksi($peristiwa, ['dibatalkan' => true], 'Tanpa versi', $pengubah);
            $this->fail('Koreksi tanpa versi diterima.');
        } catch (ValidationException) {
        }
    }

    public function test_ubah_data_penting_lewat_form_ditolak_alamat_boleh(): void
    {
        $admin = User::factory()->admin()->create();
        $p = Penduduk::factory()->create(['nama' => 'Nama Tetap']);

        foreach ([
            ['nama' => 'Nama Ganti'],
            ['nik' => '3201010101800011'],
            ['tanggal_lahir' => '1980-02-02'],
            ['jenis_kelamin' => $p->jenis_kelamin === 'L' ? 'P' : 'L'],
        ] as $ubahan) {
            $this->actingAs($admin)->patch("/admin/penduduk/{$p->id}", [
                ...$ubahan, 'versi' => $p->fresh()->versi,
            ])->assertSessionHasErrors(array_key_first($ubahan));
        }
        $this->assertSame('Nama Tetap', $p->fresh()->nama);

        $this->actingAs($admin)->patch("/admin/penduduk/{$p->id}", [
            'alamat' => 'Alamat Baru Saja', 'versi' => $p->fresh()->versi,
        ])->assertSessionHasNoErrors();
        $this->assertSame('Alamat Baru Saja', $p->fresh()->alamat);
    }

    public function test_perubahan_tanggal_lahir_selaraskan_lahir_dan_tidak_langgar_riwayat(): void
    {
        $bayi = Penduduk::factory()->create([
            'tanggal_lahir' => now()->subDays(30)->format('Y-m-d'),
        ]);
        $lahir = $this->layanan()->catat($bayi, 'lahir', now()->subDays(30), []);
        $this->layanan()->catat($bayi, 'pindah_keluar', now()->subDays(10), ['tujuan' => 'Kota']);

        // Tanggal lahir baru melewati peristiwa pindah keluar: ditolak.
        try {
            $this->layanan()->catat($bayi, 'perubahan_data', now(), [
                'keterangan' => 'Akta baru',
                'perubahan' => ['tanggal_lahir' => now()->subDays(5)->format('Y-m-d')],
            ]);
            $this->fail('Tanggal lahir melanggar riwayat diterima.');
        } catch (ValidationException) {
        }

        $this->layanan()->catat($bayi, 'perubahan_data', now(), [
            'keterangan' => 'Akta baru',
            'perubahan' => ['tanggal_lahir' => now()->subDays(20)->format('Y-m-d')],
        ]);
        $this->assertSame(
            now()->subDays(20)->format('Y-m-d'),
            $bayi->fresh()->tanggal_lahir->format('Y-m-d'),
        );
        // Peristiwa lahir ikut selaras dengan tanggal lahir baru.
        $this->assertSame(
            now()->subDays(20)->format('Y-m-d'),
            $lahir->fresh()->tanggal->format('Y-m-d'),
        );
    }

    public function test_batalkan_pindah_datang_saat_masih_kepala_tujuan_ditolak(): void
    {
        $admin = User::factory()->admin()->create();
        $keluargaAsal = Keluarga::factory()->create();
        $p = Penduduk::factory()->create(['keluarga_id' => $keluargaAsal->id]);
        $this->layanan()->catat($p, 'pindah_keluar', now()->subDays(10), ['tujuan' => 'Kota']);
        $keluargaTujuan = Keluarga::factory()->create();
        $anggotaTujuan = Penduduk::factory()->create(['keluarga_id' => $keluargaTujuan->id]);
        $datang = $this->layanan()->catat($p, 'pindah_datang', now()->subDays(5), [
            'keluarga_id' => $keluargaTujuan->id, 'user' => $admin,
        ]);
        // Sesudah datang, penduduk ditunjuk jadi kepala keluarga tujuan.
        $keluargaTujuan->update(['kepala_keluarga_id' => $p->id]);

        try {
            $this->layanan()->koreksi($datang, [
                'dibatalkan' => true, 'versi' => $datang->versi,
            ], 'Coba batalkan pindah datang', $admin);
            $this->fail('Pembatalan saat masih kepala tujuan diterima.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString(
                'kepala', implode(' ', $e->errors()['peristiwa'] ?? []),
            );
        }
        // Keadaan utuh: tetap aktif, anggota dan kepala keluarga tujuan.
        $segar = $p->fresh();
        $this->assertSame('aktif', $segar->status_aktif);
        $this->assertSame($keluargaTujuan->id, $segar->keluarga_id);
        $tujuan = $keluargaTujuan->fresh();
        $this->assertSame($p->id, $tujuan->kepala_keluarga_id);
        $this->assertNull($tujuan->tanpa_kepala_sejak);
        $this->assertNull($datang->fresh()->dibatalkan_pada);

        // Setelah kepala diganti, pembatalan berjalan dan memulihkan asal.
        $keluargaTujuan->update(['kepala_keluarga_id' => $anggotaTujuan->id]);
        $this->layanan()->koreksi($datang, [
            'dibatalkan' => true, 'versi' => $datang->versi,
        ], 'Pindah datang ternyata salah catat', $admin);
        $segar = $p->fresh();
        $this->assertSame('pindah', $segar->status_aktif);
        $this->assertSame($keluargaAsal->id, $segar->keluarga_id);
        $this->assertSame($anggotaTujuan->id, $keluargaTujuan->fresh()->kepala_keluarga_id);
    }

    public function test_selaraskan_peristiwa_lahir_tercatat_audit(): void
    {
        $admin = User::factory()->admin()->create();
        $bayi = Penduduk::factory()->create([
            'tanggal_lahir' => now()->subDays(30)->format('Y-m-d'),
        ]);
        $this->layanan()->catat($bayi, 'lahir', now()->subDays(30), ['user' => $admin]);
        $this->layanan()->catat($bayi, 'perubahan_data', now(), [
            'keterangan' => 'Akta baru', 'user' => $admin,
            'perubahan' => ['tanggal_lahir' => now()->subDays(20)->format('Y-m-d')],
        ]);
        $audit = AuditLog::where('aksi', 'peristiwa_disesuaikan')
            ->where('model_id', $bayi->id)->firstOrFail();
        $this->assertSame(
            [now()->subDays(30)->format('Y-m-d'), now()->subDays(20)->format('Y-m-d')],
            $audit->perubahan['tanggal_peristiwa_lahir'],
        );
    }
}
