<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Dusun;
use App\Models\Keluarga;
use App\Models\Penduduk;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;
use Database\Seeders\KategoriReferensiSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PendudukTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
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

    public function test_izin_dicek_per_aksi_dan_nik_tersamar_di_daftar(): void
    {
        $this->withoutVite();
        $penduduk = Penduduk::factory()->create(['nama' => 'Sari Wulandari']);
        $this->get('/admin/penduduk')->assertRedirect('/login');

        $tanpaLihat = User::factory()->operatorDenganIzin(['penduduk.tambah'])->create();
        $this->actingAs($tanpaLihat)->get('/admin/penduduk')->assertForbidden();

        $lihatSaja = User::factory()->operatorDenganIzin(['penduduk.lihat'])->create();
        $respons = $this->actingAs($lihatSaja)->get('/admin/penduduk');
        $respons->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Penduduk/Index')
                ->where('penduduk.data.0.nama', 'Sari Wulandari')
                ->where('penduduk.data.0.nik_masked', Penduduk::samarkan($penduduk->nik))
                ->missing('penduduk.data.0.nik')
                ->where('izin.tambah', false)
                ->where('izin.ekspor', false));
        $respons->assertDontSee($penduduk->nik);

        $this->actingAs($lihatSaja)->get('/admin/penduduk/tambah')->assertForbidden();
        $this->actingAs($lihatSaja)->get("/admin/penduduk/{$penduduk->id}/ubah")->assertForbidden();
        $this->actingAs($lihatSaja)->post('/admin/penduduk', [])->assertForbidden();
        $this->actingAs($lihatSaja)->patch("/admin/penduduk/{$penduduk->id}", [])->assertForbidden();
        $this->actingAs($lihatSaja)->delete("/admin/penduduk/{$penduduk->id}", [])->assertForbidden();
        $this->actingAs($lihatSaja)->get('/admin/penduduk/ekspor')->assertForbidden();
    }

    public function test_daftar_paginasi_server_cari_dan_filter(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $satu = Penduduk::factory()->create(['nama' => 'Ani Lestari Unik']);
        Penduduk::factory()->count(30)->create();

        $this->actingAs($admin)->get('/admin/penduduk?q=Lestari+Unik')
            ->assertInertia(fn (Assert $page) => $page
                ->has('penduduk.data', 1)
                ->where('penduduk.data.0.id', $satu->id));
        // NIK lengkap lewat POST, URL hasil hanya membawa token.
        $cariNik = $this->actingAs($admin)
            ->post('/admin/penduduk/cari', ['q' => $satu->nik]);
        $cariNik->assertRedirect();
        $this->assertStringNotContainsString(
            $satu->nik, $cariNik->headers->get('Location'),
        );
        $this->actingAs($admin)->get($cariNik->headers->get('Location'))
            ->assertInertia(fn (Assert $page) => $page->has('penduduk.data', 1));
        $this->actingAs($admin)->get("/admin/penduduk?dusun_id={$satu->dusun_id}&status_aktif=aktif")
            ->assertInertia(fn (Assert $page) => $page
                ->where('penduduk.per_page', 25)
                ->where('filter.dusun_id', (string) $satu->dusun_id));
        $this->actingAs($admin)->get('/admin/penduduk?page=2')
            ->assertInertia(fn (Assert $page) => $page->has('penduduk.data', 6));
    }

    public function test_tambah_tanpa_kk_dan_audit_atomik(): void
    {
        $admin = User::factory()->admin()->create();
        $contoh = Penduduk::factory()->create();

        $this->actingAs($admin)->post('/admin/penduduk', $this->muatan($contoh))
            ->assertRedirect('/admin/penduduk')->assertSessionHasNoErrors();

        $baru = Penduduk::where('nik', '3201010101800001')->firstOrFail();
        $this->assertNull($baru->keluarga_id);
        $this->assertSame('aktif', $baru->status_aktif);
        $this->assertSame(1, $baru->versi);
        $audit = AuditLog::where('aksi', 'penduduk_dibuat')
            ->where('model_id', $baru->id)->firstOrFail();
        $this->assertStringNotContainsString('3201010101800001', json_encode($audit->perubahan));
    }

    public function test_nik_harus_16_digit_dan_unik_di_antara_yang_aktif(): void
    {
        $admin = User::factory()->admin()->create();
        $contoh = Penduduk::factory()->create();

        $this->actingAs($admin)->post('/admin/penduduk', $this->muatan($contoh, ['nik' => '123']))
            ->assertSessionHasErrors('nik');
        $this->actingAs($admin)->post('/admin/penduduk', $this->muatan($contoh, ['nik' => $contoh->nik]))
            ->assertSessionHasErrors('nik');

        // Setelah catatan lama dihapus lunak, NIK yang sama boleh dipakai lagi.
        $this->actingAs($admin)->delete("/admin/penduduk/{$contoh->id}", ['alasan_hapus' => 'Data ganda'])
            ->assertRedirect('/admin/penduduk');
        $this->actingAs($admin)->post('/admin/penduduk', $this->muatan($contoh, ['nik' => $contoh->nik]))
            ->assertSessionHasNoErrors();
    }

    public function test_hierarki_wilayah_dan_jenis_kategori_divalidasi(): void
    {
        $admin = User::factory()->admin()->create();
        $contoh = Penduduk::factory()->create();
        $dusunLain = Dusun::factory()->create();

        $this->actingAs($admin)->post('/admin/penduduk', $this->muatan($contoh, [
            'nik' => '3201010101800002', 'dusun_id' => $dusunLain->id,
        ]))->assertSessionHasErrors('rw_id');

        // Kategori agama tidak boleh dipakai sebagai pendidikan.
        $this->actingAs($admin)->post('/admin/penduduk', $this->muatan($contoh, [
            'nik' => '3201010101800003', 'pendidikan_id' => $contoh->agama_id,
        ]))->assertSessionHasErrors('pendidikan_id');
    }

    public function test_ubah_dengan_versi_lama_ditolak_sebagai_konflik(): void
    {
        $penduduk = Penduduk::factory()->create(['versi' => 2]);
        $this->actingAs(User::factory()->admin()->create())
            ->patch("/admin/penduduk/{$penduduk->id}", ['nama' => 'Baru', 'versi' => 1])
            ->assertSessionHasErrors('versi');
        $this->assertSame(2, $penduduk->fresh()->versi);
    }

    public function test_ubah_berhasil_menaikkan_versi_dan_tercatat_audit(): void
    {
        $admin = User::factory()->admin()->create();
        $penduduk = Penduduk::factory()->create(['alamat' => 'Alamat Lama']);

        $this->actingAs($admin)->patch("/admin/penduduk/{$penduduk->id}", [
            'alamat' => 'Alamat Baru', 'versi' => $penduduk->versi,
        ])->assertRedirect('/admin/penduduk')->assertSessionHasNoErrors();

        $segar = $penduduk->fresh();
        $this->assertSame('Alamat Baru', $segar->alamat);
        $this->assertSame($penduduk->versi + 1, $segar->versi);
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'penduduk_diubah', 'model_id' => $penduduk->id,
        ]);
    }

    public function test_detail_menampilkan_nik_utuh_dan_tercatat_audit(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $penduduk = Penduduk::factory()->create();

        $this->actingAs($admin)->get("/admin/penduduk/{$penduduk->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Penduduk/Detail')
                ->where('penduduk.nik', $penduduk->nik));
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'penduduk_dilihat', 'model_id' => $penduduk->id,
            'user_id' => $admin->id,
        ]);
    }

    public function test_ubah_keluarga_alamat_wilayah_tercatat_riwayat_dan_audit(): void
    {
        $admin = User::factory()->admin()->create();
        $keluargaLama = Keluarga::factory()->create();
        $kepalaBaru = Penduduk::factory()->create(['nama' => 'Kepala Baru']);
        $keluargaBaru = Keluarga::factory()->create([
            'kepala_keluarga_id' => $kepalaBaru->id,
            'alamat' => 'Jalan KK Baru 9',
            'dusun_id' => $kepalaBaru->dusun_id,
            'rw_id' => $kepalaBaru->rw_id,
            'rt_id' => $kepalaBaru->rt_id,
        ]);
        $penduduk = Penduduk::factory()->create([
            'keluarga_id' => $keluargaLama->id,
            'alamat' => 'Alamat Lama',
            'dusun_id' => $kepalaBaru->dusun_id,
            'rw_id' => $kepalaBaru->rw_id,
            'rt_id' => $kepalaBaru->rt_id,
        ]);

        $this->actingAs($admin)->patch("/admin/penduduk/{$penduduk->id}", [
            'keluarga_id' => $keluargaBaru->id,
            'alamat' => 'Jalan KK Baru 9',
            'versi' => $penduduk->versi,
        ])->assertRedirect('/admin/penduduk')->assertSessionHasNoErrors();

        $riwayat = $penduduk->peristiwa()->latest('id')->firstOrFail();
        $this->assertSame('perubahan_data', $riwayat->jenis);
        $this->assertSame($keluargaBaru->id, $riwayat->keluarga_id);
        $perubahan = $riwayat->data['perubahan'];
        $this->assertStringContainsString('Kepala Baru', $perubahan['keluarga_id'][1]);
        $this->assertStringNotContainsString(
            $keluargaBaru->nomor_kk, json_encode($riwayat->data),
        );
        $this->assertSame(
            ['Alamat Lama', 'Jalan KK Baru 9'], $perubahan['alamat'],
        );
        $audit = AuditLog::where('aksi', 'penduduk_diubah')
            ->where('model_id', $penduduk->id)->latest('id')->firstOrFail();
        $this->assertSame($riwayat->id, $audit->perubahan['riwayat_peristiwa_id'][1]);
        $this->assertSame($keluargaBaru->id, $audit->perubahan['keluarga_id'][1]);
    }

    public function test_hapus_lunak_wajib_alasan(): void
    {
        $admin = User::factory()->admin()->create();
        $penduduk = Penduduk::factory()->create();

        $this->actingAs($admin)->delete("/admin/penduduk/{$penduduk->id}", [])
            ->assertSessionHasErrors('alasan_hapus');
        $this->assertNotNull(Penduduk::find($penduduk->id));

        $this->actingAs($admin)->delete("/admin/penduduk/{$penduduk->id}", [
            'alasan_hapus' => 'Pindah domisili permanen',
        ])->assertRedirect('/admin/penduduk');
        $this->assertSoftDeleted('penduduk', ['id' => $penduduk->id]);
        $this->assertSame('Pindah domisili permanen', $penduduk->fresh()->alasan_hapus);
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'penduduk_dihapus', 'model_id' => $penduduk->id,
        ]);
    }

    public function test_kepala_keluarga_tidak_bisa_dihapus_atau_dikeluarkan(): void
    {
        $admin = User::factory()->admin()->create();
        $keluarga = Keluarga::factory()->create();
        $kepala = Penduduk::factory()->create(['keluarga_id' => $keluarga->id]);
        $keluarga->update(['kepala_keluarga_id' => $kepala->id]);

        $this->actingAs($admin)->delete("/admin/penduduk/{$kepala->id}", [
            'alasan_hapus' => 'Salah catat',
        ])->assertSessionHasErrors('penduduk');
        $this->actingAs($admin)->patch("/admin/penduduk/{$kepala->id}", [
            'keluarga_id' => null, 'versi' => $kepala->versi,
        ])->assertSessionHasErrors('keluarga_id');
        $this->assertNotNull(Penduduk::find($kepala->id));
    }

    public function test_ekspor_csv_berizin_dan_tercatat_audit(): void
    {
        $penduduk = Penduduk::factory()->create(['nama' => 'Ekspor Saya']);
        $pengekspor = User::factory()->operatorDenganIzin(['penduduk.ekspor'])->create();

        $respons = $this->actingAs($pengekspor)->get('/admin/penduduk/ekspor');
        $respons->assertOk();
        $isi = $respons->streamedContent();
        $this->assertStringContainsString('Ekspor Saya', $isi);
        $this->assertStringContainsString($penduduk->nik, $isi);
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'penduduk_diekspor', 'user_id' => $pengekspor->id,
        ]);
    }

    public function test_ekspor_csv_tidak_bisa_dibobol_kutip_dan_koma(): void
    {
        // Payload breakout CSV yang sama seperti ekspor arsip
        // surat: escape backslash fputcsv membuat spreadsheet
        // membaca =2+2 sebagai sel rumus tersendiri.
        $payload = 'x\\",=2+2,\\"y';
        Penduduk::factory()->create(['nama' => $payload]);
        $pengekspor = User::factory()->operatorDenganIzin(['penduduk.ekspor'])->create();

        $isi = $this->actingAs($pengekspor)->get('/admin/penduduk/ekspor')
            ->assertOk()->streamedContent();

        // Payload harus terbaca kembali persis sebagai satu sel
        // teks saat CSV diurai ulang di bawah.

        $baris = array_values(array_filter(
            array_map('trim', explode("\n", $isi)),
        ));
        $kepala = str_getcsv(ltrim($baris[0], "\xEF\xBB\xBF"), ',', '"', '');
        $data = str_getcsv($baris[1], ',', '"', '');
        $this->assertCount(count($kepala), $data);
        $this->assertSame($payload, $data[1]);
        foreach ($data as $sel) {
            $this->assertStringStartsNotWith('=', (string) $sel);
        }
    }

    public function test_wilayah_berpenduduk_ditolak_dihapus_db_dan_kontroler(): void
    {
        $admin = User::factory()->admin()->create();
        $penduduk = Penduduk::factory()->create();

        foreach ([['dusun', $penduduk->dusun_id], ['rw', $penduduk->rw_id], ['rt', $penduduk->rt_id]] as [$tabel, $id]) {
            try {
                DB::table($tabel)->where('id', $id)->delete();
                $this->fail("Hapus {$tabel} berpenduduk seharusnya ditolak database.");
            } catch (QueryException) {
                $this->assertDatabaseHas($tabel, ['id' => $id]);
            }
        }

        $rt = Rt::findOrFail($penduduk->rt_id);
        $this->actingAs($admin)->delete("/admin/wilayah/rt/{$rt->id}")
            ->assertSessionHasErrors('wilayah');
        $rw = Rw::findOrFail($penduduk->rw_id);
        $this->actingAs($admin)->delete("/admin/wilayah/rw/{$rw->id}")
            ->assertSessionHasErrors('wilayah');
    }

    public function test_foto_opsional_tersimpan_dan_divalidasi(): void
    {
        Storage::fake('privat');
        Storage::fake('public');
        $admin = User::factory()->admin()->create();
        $contoh = Penduduk::factory()->create();

        // JPEG dengan segmen EXIF berpenanda; hasil simpan tidak boleh
        // memuat EXIF dan tidak boleh ada di disk publik.
        $gambar = imagecreatetruecolor(20, 20);
        ob_start();
        imagejpeg($gambar);
        $jpeg = ob_get_clean();
        imagedestroy($gambar);
        $payload = "Exif\0\0PENANDA-EXIF-RAHASIA";
        $jpegExif = substr($jpeg, 0, 2)."\xFF\xE1"
            .pack('n', strlen($payload) + 2).$payload.substr($jpeg, 2);
        $pathSementara = tempnam(sys_get_temp_dir(), 'foto');
        file_put_contents($pathSementara, $jpegExif);
        $berkas = new UploadedFile($pathSementara, 'foto.jpg', 'image/jpeg', null, true);

        $this->actingAs($admin)->post('/admin/penduduk', $this->muatan($contoh, [
            'foto' => $berkas,
        ]))->assertSessionHasNoErrors();
        $baru = Penduduk::where('nik', '3201010101800001')->firstOrFail();
        $this->assertNotNull($baru->foto);
        Storage::disk('privat')->assertExists($baru->foto);
        Storage::disk('public')->assertMissing($baru->foto);
        $isiTersimpan = Storage::disk('privat')->get($baru->foto);
        $this->assertStringNotContainsString('PENANDA-EXIF-RAHASIA', $isiTersimpan);
        $this->assertStringNotContainsString('Exif', $isiTersimpan);

        $this->actingAs($admin)->post('/admin/penduduk', $this->muatan($contoh, [
            'nik' => '3201010101800009',
            'foto' => UploadedFile::fake()->create('dokumen.pdf', 10, 'application/pdf'),
        ]))->assertSessionHasErrors('foto');
    }

    public function test_sapuan_foto_publik_lama_ke_privat_tanpa_akses_rute(): void
    {
        Storage::fake('privat');
        Storage::fake('public');
        $gambar = imagecreatetruecolor(20, 20);
        ob_start();
        imagejpeg($gambar);
        $jpeg = ob_get_clean();
        imagedestroy($gambar);
        $payload = "Exif\0\0PENANDA-EXIF-LAMA";
        $jpegExif = substr($jpeg, 0, 2)."\xFF\xE1"
            .pack('n', strlen($payload) + 2).$payload.substr($jpeg, 2);
        Storage::disk('public')->put('penduduk/foto/lama.jpg', $jpegExif);
        Penduduk::factory()->create(['foto' => 'penduduk/foto/lama.jpg']);

        $this->artisan('penduduk:pindah-foto-privat')->assertSuccessful();

        Storage::disk('public')->assertMissing('penduduk/foto/lama.jpg');
        Storage::disk('privat')->assertExists('penduduk/foto/lama.jpg');
        $isi = Storage::disk('privat')->get('penduduk/foto/lama.jpg');
        $this->assertStringNotContainsString('PENANDA-EXIF-LAMA', $isi);
        $this->assertStringNotContainsString('Exif', $isi);

        // Idempoten: sapuan kedua tidak mengubah apa pun.
        $this->artisan('penduduk:pindah-foto-privat')->assertSuccessful();
        $this->assertSame($isi, Storage::disk('privat')->get('penduduk/foto/lama.jpg'));
    }

    public function test_foto_hanya_disajikan_untuk_izin_lihat(): void
    {
        Storage::fake('privat');
        Storage::disk('privat')->put('penduduk/foto/uji.jpg', 'isi-foto');
        $penduduk = Penduduk::factory()->create(['foto' => 'penduduk/foto/uji.jpg']);

        $this->get("/admin/penduduk/{$penduduk->id}/foto")->assertRedirect('/login');

        $tanpaLihat = User::factory()->operatorDenganIzin(['penduduk.tambah'])->create();
        $this->actingAs($tanpaLihat)->get("/admin/penduduk/{$penduduk->id}/foto")
            ->assertForbidden();

        $berizin = User::factory()->operatorDenganIzin(['penduduk.lihat'])->create();
        $this->actingAs($berizin)->get("/admin/penduduk/{$penduduk->id}/foto")
            ->assertOk();
    }

    public function test_cari_nik_sebagian_tidak_menemukan_apa_pun(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $penduduk = Penduduk::factory()->create(['nama' => 'Nama Biasa Saja']);

        $this->actingAs($admin)->get('/admin/penduduk?q='.substr($penduduk->nik, 0, 12))
            ->assertInertia(fn (Assert $page) => $page->has('penduduk.data', 0));
        $cariNik = $this->actingAs($admin)
            ->post('/admin/penduduk/cari', ['q' => $penduduk->nik]);
        $this->actingAs($admin)->get($cariNik->headers->get('Location'))
            ->assertInertia(fn (Assert $page) => $page->has('penduduk.data', 1));
    }

    public function test_ekspor_audit_tidak_menyimpan_nik_cari_utuh(): void
    {
        $penduduk = Penduduk::factory()->create();
        $pengekspor = User::factory()->operatorDenganIzin(['penduduk.ekspor'])->create();

        // q NIK utuh dialihkan bertoken, ekspor jalan dari token.
        $alihan = $this->actingAs($pengekspor)
            ->get("/admin/penduduk/ekspor?q={$penduduk->nik}");
        $alihan->assertRedirect();
        $this->assertStringNotContainsString(
            $penduduk->nik, $alihan->headers->get('Location'),
        );
        $this->actingAs($pengekspor)
            ->get($alihan->headers->get('Location'))->assertOk();
        $audit = AuditLog::where('aksi', 'penduduk_diekspor')->firstOrFail();
        // Pencarian nomor lengkap tidak menyisakan kata cari di audit.
        $this->assertSame('', $audit->perubahan['filter'][1]['q']);
        $this->assertStringNotContainsString(
            $penduduk->nik, json_encode($audit->perubahan),
        );

        // Kata cari campuran teks dan digit panjang ikut tersamar.
        $this->actingAs($pengekspor)
            ->get('/admin/penduduk/ekspor?q='.urlencode("cari {$penduduk->nik} ya"))
            ->assertOk();
        $auditCampuran = AuditLog::where('aksi', 'penduduk_diekspor')
            ->latest('id')->firstOrFail();
        $this->assertStringNotContainsString(
            $penduduk->nik, json_encode($auditCampuran->perubahan),
        );
        $this->assertStringContainsString(
            Penduduk::samarkan($penduduk->nik),
            $auditCampuran->perubahan['filter'][1]['q'],
        );
    }

    public function test_ekspor_dibatasi_throttle(): void
    {
        $pengekspor = User::factory()->operatorDenganIzin(['penduduk.ekspor'])->create();
        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($pengekspor)->get('/admin/penduduk/ekspor')->assertOk();
        }
        $this->actingAs($pengekspor)->get('/admin/penduduk/ekspor')
            ->assertStatus(429);
    }

    public function test_autocomplete_keluarga_tersamar_dan_berizin(): void
    {
        $keluarga = Keluarga::factory()->create(['alamat' => 'Jalan Autocomplete 1']);
        $tanpaIzin = User::factory()->operatorDenganIzin(['penduduk.lihat'])->create();
        $this->actingAs($tanpaIzin)->postJson('/admin/penduduk/cari-keluarga', ['q' => 'Autocomplete'])
            ->assertForbidden();

        $berizin = User::factory()->operatorDenganIzin(['penduduk.tambah'])->create();
        $respons = $this->actingAs($berizin)
            ->postJson('/admin/penduduk/cari-keluarga', ['q' => 'Autocomplete']);
        $respons->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.nomor_kk_masked', Penduduk::samarkan($keluarga->nomor_kk))
            // Wilayah KK ikut dikirim agar form mengisi otomatis.
            ->assertJsonPath('0.dusun_id', $keluarga->dusun_id)
            ->assertJsonPath('0.rw_id', $keluarga->rw_id)
            ->assertJsonPath('0.rt_id', $keluarga->rt_id)
            ->assertJsonPath('0.alamat', 'Jalan Autocomplete 1');
        $respons->assertDontSee($keluarga->nomor_kk);

        // Nomor KK sebagian tidak menemukan apa pun.
        $this->actingAs($berizin)
            ->postJson('/admin/penduduk/cari-keluarga', ['q' => substr($keluarga->nomor_kk, 0, 12)])
            ->assertOk()->assertJsonCount(0);
    }

    public function test_hapus_dengan_versi_lama_ditolak_dan_foto_bisa_dihapus(): void
    {
        Storage::fake('privat');
        Storage::disk('privat')->put('penduduk/foto/lama.jpg', 'isi');
        $admin = User::factory()->admin()->create();
        $penduduk = Penduduk::factory()->create([
            'foto' => 'penduduk/foto/lama.jpg', 'versi' => 2,
        ]);

        $this->actingAs($admin)->delete("/admin/penduduk/{$penduduk->id}", [
            'alasan_hapus' => 'Salah catat', 'versi' => 1,
        ])->assertSessionHasErrors('versi');
        $this->assertNotNull(Penduduk::find($penduduk->id));

        $this->actingAs($admin)->patch("/admin/penduduk/{$penduduk->id}", [
            'versi' => 2, 'hapus_foto' => true,
        ])->assertSessionHasNoErrors();
        $this->assertNull($penduduk->fresh()->foto);
        Storage::disk('privat')->assertMissing('penduduk/foto/lama.jpg');
    }

    public function test_serialisasi_model_menyembunyikan_nomor_sensitif(): void
    {
        $penduduk = Penduduk::factory()->create([
            'telepon' => '081234567890', 'foto' => 'penduduk/foto/x.jpg',
        ]);
        $array = $penduduk->toArray();
        $this->assertArrayNotHasKey('nik', $array);
        $this->assertArrayNotHasKey('telepon', $array);
        $this->assertArrayNotHasKey('foto', $array);
        $this->assertArrayNotHasKey('nomor_kk', Keluarga::factory()->create()->toArray());
    }

    public function test_seeder_kategori_idempoten_dan_lengkap(): void
    {
        $this->seed(KategoriReferensiSeeder::class);
        $jumlah = DB::table('kategori_referensi')->count();
        $this->seed(KategoriReferensiSeeder::class);
        $this->assertSame($jumlah, DB::table('kategori_referensi')->count());
        foreach (['agama', 'pendidikan', 'pekerjaan', 'status_perkawinan',
            'hubungan_keluarga', 'golongan_darah', 'disabilitas', 'status_domisili'] as $jenis) {
            $this->assertDatabaseHas('kategori_referensi', ['jenis' => $jenis]);
        }
    }
}
