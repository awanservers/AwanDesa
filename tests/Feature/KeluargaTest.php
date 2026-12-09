<?php

namespace Tests\Feature;

use App\Models\Keluarga;
use App\Models\Penduduk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class KeluargaTest extends TestCase
{
    use RefreshDatabase;

    public function test_izin_dicek_per_aksi_dan_kk_tersamar_di_daftar(): void
    {
        $this->withoutVite();
        $keluarga = Keluarga::factory()->create();
        $this->get('/admin/keluarga')->assertRedirect('/login');

        $lihatSaja = User::factory()->operatorDenganIzin(['keluarga.lihat'])->create();
        $respons = $this->actingAs($lihatSaja)->get('/admin/keluarga');
        $respons->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Keluarga/Index')
                ->where('keluarga.data.0.nomor_kk_masked', Penduduk::samarkan($keluarga->nomor_kk))
                ->missing('keluarga.data.0.nomor_kk')
                ->where('izin.tambah', false));
        $respons->assertDontSee($keluarga->nomor_kk);

        $this->actingAs($lihatSaja)->post('/admin/keluarga', [])->assertForbidden();
        $this->actingAs($lihatSaja)->patch("/admin/keluarga/{$keluarga->id}", [])->assertForbidden();
        $this->actingAs($lihatSaja)->delete("/admin/keluarga/{$keluarga->id}", [])->assertForbidden();
    }

    public function test_tambah_tanpa_kk_dan_alamat_sama_boleh_banyak_kk(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/keluarga', [
            'alamat' => 'Jalan Kenanga No. 1',
        ])->assertRedirect('/admin/keluarga')->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/admin/keluarga', [
            'nomor_kk' => '3201010101800010', 'alamat' => 'Jalan Kenanga No. 1',
        ])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/admin/keluarga', [
            'nomor_kk' => '3201010101800011', 'alamat' => 'Jalan Kenanga No. 1',
        ])->assertSessionHasNoErrors();

        $this->assertSame(3, Keluarga::where('alamat', 'Jalan Kenanga No. 1')->count());
        $this->assertDatabaseHas('audit_log', ['aksi' => 'keluarga_dibuat']);
    }

    public function test_nomor_kk_unik_di_antara_yang_aktif(): void
    {
        $admin = User::factory()->admin()->create();
        $keluarga = Keluarga::factory()->create();

        $this->actingAs($admin)->post('/admin/keluarga', [
            'nomor_kk' => $keluarga->nomor_kk, 'alamat' => 'Alamat lain',
        ])->assertSessionHasErrors('nomor_kk');
        $this->actingAs($admin)->post('/admin/keluarga', [
            'nomor_kk' => '123', 'alamat' => 'Alamat lain',
        ])->assertSessionHasErrors('nomor_kk');
    }

    public function test_kepala_harus_anggota_aktif_keluarga_ini(): void
    {
        $admin = User::factory()->admin()->create();
        $keluarga = Keluarga::factory()->create();
        $orangLuar = Penduduk::factory()->create();
        $anggota = Penduduk::factory()->create(['keluarga_id' => $keluarga->id]);

        $this->actingAs($admin)->patch("/admin/keluarga/{$keluarga->id}", [
            'kepala_keluarga_id' => $orangLuar->id, 'versi' => $keluarga->versi,
        ])->assertSessionHasErrors('kepala_keluarga_id');

        $this->actingAs($admin)->patch("/admin/keluarga/{$keluarga->id}", [
            'kepala_keluarga_id' => $anggota->id, 'versi' => $keluarga->versi,
        ])->assertSessionHasNoErrors();
        $this->assertSame($anggota->id, $keluarga->fresh()->kepala_keluarga_id);

        // Kepala tidak boleh dikeluarkan dari anggota lewat sinkron anggota.
        $segar = $keluarga->fresh();
        $this->actingAs($admin)->patch("/admin/keluarga/{$keluarga->id}", [
            'anggota_ids' => [], 'versi' => $segar->versi,
        ])->assertSessionHasErrors('anggota_ids');
        $this->assertSame($keluarga->id, $anggota->fresh()->keluarga_id);
    }

    public function test_sinkron_anggota_saat_buat_dan_ubah(): void
    {
        $admin = User::factory()->admin()->create();
        $calon = Penduduk::factory()->create();
        $calonDua = Penduduk::factory()->create();

        $this->actingAs($admin)->post('/admin/keluarga', [
            'alamat' => 'Jalan Melati No. 2',
            'anggota_ids' => [$calon->id],
            'kepala_keluarga_id' => $calon->id,
        ])->assertSessionHasNoErrors();
        $keluarga = Keluarga::where('alamat', 'Jalan Melati No. 2')->firstOrFail();
        $this->assertSame($keluarga->id, $calon->fresh()->keluarga_id);
        $this->assertSame($calon->id, $keluarga->kepala_keluarga_id);

        $this->actingAs($admin)->patch("/admin/keluarga/{$keluarga->id}", [
            'anggota_ids' => [$calon->id, $calonDua->id],
            'versi' => $keluarga->versi,
        ])->assertSessionHasNoErrors();
        $this->assertSame($keluarga->id, $calonDua->fresh()->keluarga_id);
    }

    public function test_ubah_versi_lama_konflik_dan_hapus_wajib_alasan(): void
    {
        $admin = User::factory()->admin()->create();
        $keluarga = Keluarga::factory()->create(['versi' => 3]);

        $this->actingAs($admin)->patch("/admin/keluarga/{$keluarga->id}", [
            'alamat' => 'Baru', 'versi' => 2,
        ])->assertSessionHasErrors('versi');

        $this->actingAs($admin)->delete("/admin/keluarga/{$keluarga->id}", [])
            ->assertSessionHasErrors('alasan_hapus');

        $anggota = Penduduk::factory()->create(['keluarga_id' => $keluarga->id]);
        $this->actingAs($admin)->delete("/admin/keluarga/{$keluarga->id}", [
            'alasan_hapus' => 'Keluarga pindah',
        ])->assertSessionHasErrors('keluarga');

        $anggota->update(['keluarga_id' => null]);
        $this->actingAs($admin)->delete("/admin/keluarga/{$keluarga->id}", [
            'alasan_hapus' => 'Keluarga pindah',
        ])->assertRedirect('/admin/keluarga');
        $this->assertSoftDeleted('keluarga', ['id' => $keluarga->id]);
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'keluarga_dihapus', 'model_id' => $keluarga->id,
        ]);
    }

    public function test_detail_kk_utuh_tercatat_audit_anggota_tersamar(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $keluarga = Keluarga::factory()->create();
        $anggota = Penduduk::factory()->create(['keluarga_id' => $keluarga->id]);

        $respons = $this->actingAs($admin)->get("/admin/keluarga/{$keluarga->id}");
        $respons->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Keluarga/Detail')
                ->where('keluarga.nomor_kk', $keluarga->nomor_kk)
                ->where('keluarga.anggota.0.nik_masked', Penduduk::samarkan($anggota->nik))
                ->missing('keluarga.anggota.0.nik'));
        $respons->assertDontSee($anggota->nik);
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'keluarga_dilihat', 'model_id' => $keluarga->id,
        ]);
    }

    public function test_cari_nomor_kk_sebagian_tidak_menemukan_apa_pun(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $keluarga = Keluarga::factory()->create(['alamat' => 'Alamat Biasa']);

        $this->actingAs($admin)->get('/admin/keluarga?q='.substr($keluarga->nomor_kk, 0, 12))
            ->assertInertia(fn (Assert $page) => $page->has('keluarga.data', 0));
        $this->actingAs($admin)->get("/admin/keluarga?q={$keluarga->nomor_kk}")
            ->assertInertia(fn (Assert $page) => $page->has('keluarga.data', 1));
    }

    public function test_pindah_anggota_dari_keluarga_lain_butuh_izin_ubah_penduduk(): void
    {
        $keluargaLama = Keluarga::factory()->create();
        $anggota = Penduduk::factory()->create(['keluarga_id' => $keluargaLama->id]);

        $tanpaIzin = User::factory()
            ->operatorDenganIzin(['keluarga.tambah'])->create();
        $this->actingAs($tanpaIzin)->post('/admin/keluarga', [
            'alamat' => 'Jalan Pindah 1',
            'anggota_ids' => [$anggota->id],
        ])->assertSessionHasErrors('anggota_ids');
        $this->assertSame($keluargaLama->id, $anggota->fresh()->keluarga_id);

        $berizin = User::factory()
            ->operatorDenganIzin(['keluarga.tambah', 'penduduk.ubah'])->create();
        $this->actingAs($berizin)->post('/admin/keluarga', [
            'alamat' => 'Jalan Pindah 1',
            'anggota_ids' => [$anggota->id],
        ])->assertSessionHasNoErrors();
        $keluargaBaru = Keluarga::where('alamat', 'Jalan Pindah 1')->firstOrFail();
        $this->assertSame($keluargaBaru->id, $anggota->fresh()->keluarga_id);
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'penduduk_pindah_keluarga',
            'model_id' => $anggota->id,
            'user_id' => $berizin->id,
        ]);
    }

    public function test_kepala_keluarga_lain_tidak_bisa_dijadikan_anggota(): void
    {
        $admin = User::factory()->admin()->create();
        $keluargaLama = Keluarga::factory()->create();
        $kepala = Penduduk::factory()->create(['keluarga_id' => $keluargaLama->id]);
        $keluargaLama->update(['kepala_keluarga_id' => $kepala->id]);

        $this->actingAs($admin)->post('/admin/keluarga', [
            'alamat' => 'Jalan Kepala Lain 1',
            'anggota_ids' => [$kepala->id],
        ])->assertSessionHasErrors('anggota_ids');
        $this->assertSame($keluargaLama->id, $kepala->fresh()->keluarga_id);
    }

    public function test_ubah_tanpa_anggota_ids_tidak_memaksa_anggota_lama_aktif(): void
    {
        $admin = User::factory()->admin()->create();
        $keluarga = Keluarga::factory()->create();
        Penduduk::factory()->create([
            'keluarga_id' => $keluarga->id, 'status_aktif' => 'meninggal',
        ]);

        $this->actingAs($admin)->patch("/admin/keluarga/{$keluarga->id}", [
            'alamat' => 'Alamat Diperbarui',
            'versi' => $keluarga->versi,
        ])->assertSessionHasNoErrors();
        $this->assertSame('Alamat Diperbarui', $keluarga->fresh()->alamat);
    }

    public function test_autocomplete_calon_anggota_tersamar_dan_terbatas(): void
    {
        $keluarga = Keluarga::factory()->create();
        $anggota = Penduduk::factory()->create([
            'keluarga_id' => $keluarga->id, 'nama' => 'Anggota Terpilih Unik',
        ]);
        $berkeluargaLain = Penduduk::factory()->create([
            'keluarga_id' => Keluarga::factory()->create()->id,
            'nama' => 'Calon Unik Lain',
        ]);
        $bebas = Penduduk::factory()->create(['nama' => 'Calon Unik Bebas']);

        $tanpaIzin = User::factory()->operatorDenganIzin(['keluarga.lihat'])->create();
        $this->actingAs($tanpaIzin)->get('/admin/keluarga/cari-anggota?q=Unik')
            ->assertForbidden();

        $berizin = User::factory()->operatorDenganIzin(['keluarga.ubah'])->create();
        $respons = $this->actingAs($berizin)
            ->get("/admin/keluarga/cari-anggota?q=Unik&keluarga_id={$keluarga->id}");
        $respons->assertOk();
        $ids = collect($respons->json())->pluck('id')->all();
        $this->assertContains($anggota->id, $ids);
        $this->assertContains($bebas->id, $ids);
        $this->assertNotContains($berkeluargaLain->id, $ids);
        $respons->assertDontSee($bebas->nik);

        // NIK sebagian tidak menemukan apa pun.
        $this->actingAs($berizin)
            ->get('/admin/keluarga/cari-anggota?q='.substr($bebas->nik, 0, 12))
            ->assertOk()->assertJsonCount(0);
    }

    public function test_hapus_keluarga_dengan_versi_lama_ditolak(): void
    {
        $admin = User::factory()->admin()->create();
        $keluarga = Keluarga::factory()->create(['versi' => 2]);

        $this->actingAs($admin)->delete("/admin/keluarga/{$keluarga->id}", [
            'alasan_hapus' => 'Keluarga pindah', 'versi' => 1,
        ])->assertSessionHasErrors('versi');
        $this->assertNotNull(Keluarga::find($keluarga->id));
    }

    public function test_cari_keluarga_dari_nama_kepala(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $keluarga = Keluarga::factory()->create();
        $kepala = Penduduk::factory()->create([
            'keluarga_id' => $keluarga->id, 'nama' => 'Kepala Unik Sekali',
        ]);
        $keluarga->update(['kepala_keluarga_id' => $kepala->id]);
        Keluarga::factory()->count(3)->create();

        $this->actingAs($admin)->get('/admin/keluarga?q=Kepala+Unik')
            ->assertInertia(fn (Assert $page) => $page
                ->has('keluarga.data', 1)
                ->where('keluarga.data.0.id', $keluarga->id));
    }

    public function test_oracle_nik_cari_anggota_dan_nik_masked_keluarga(): void
    {
        $this->withoutVite();
        $keluarga = Keluarga::factory()->create();
        $anggota = Penduduk::factory()->create([
            'keluarga_id' => $keluarga->id, 'nama' => 'Anggota Oracle',
        ]);
        $bebas = Penduduk::factory()->create(['nama' => 'Calon Oracle']);

        // Keluarga tambah/ubah tanpa penduduk.lihat: nama saja,
        // NIK persis tidak menemukan apa pun, nik_masked null.
        $tanpaNik = User::factory()->operatorDenganIzin([
            'keluarga.lihat', 'keluarga.tambah', 'keluarga.ubah',
        ])->create();
        $this->actingAs($tanpaNik)
            ->get("/admin/keluarga/cari-anggota?q={$bebas->nik}")
            ->assertOk()->assertJsonCount(0);
        $respons = $this->actingAs($tanpaNik)
            ->get('/admin/keluarga/cari-anggota?q=Oracle');
        $respons->assertOk();
        foreach ($respons->json() as $baris) {
            $this->assertNull($baris['nik_masked']);
        }
        $respons->assertDontSee($bebas->nik);

        // Detail dan form ubah konsisten: nik_masked null tanpa
        // penduduk.lihat, tersamar dengan izin itu.
        $this->actingAs($tanpaNik)->get("/admin/keluarga/{$keluarga->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('keluarga.anggota.0.nik_masked', null)
                ->where('izin.penduduk_lihat', false));
        $this->actingAs($tanpaNik)->get("/admin/keluarga/{$keluarga->id}/ubah")
            ->assertInertia(fn (Assert $page) => $page
                ->where('anggota_terpilih.0.nik_masked', null));

        $denganNik = User::factory()->operatorDenganIzin([
            'keluarga.lihat', 'keluarga.ubah', 'penduduk.lihat',
        ])->create();
        $this->actingAs($denganNik)
            ->get("/admin/keluarga/cari-anggota?q={$bebas->nik}")
            ->assertOk()
            ->assertJsonPath('0.id', $bebas->id)
            ->assertJsonPath('0.nik_masked', Penduduk::samarkan($bebas->nik));
        $this->actingAs($denganNik)->get("/admin/keluarga/{$keluarga->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where(
                    'keluarga.anggota.0.nik_masked',
                    Penduduk::samarkan($anggota->nik),
                )
                ->where('izin.penduduk_lihat', true));
        $this->actingAs($denganNik)->get("/admin/keluarga/{$keluarga->id}/ubah")
            ->assertInertia(fn (Assert $page) => $page
                ->where(
                    'anggota_terpilih.0.nik_masked',
                    Penduduk::samarkan($anggota->nik),
                ));

        // Autocomplete dibatasi throttle per akun.
        $pemindai = User::factory()->operatorDenganIzin(['keluarga.ubah'])->create();
        for ($i = 0; $i < 60; $i++) {
            $this->actingAs($pemindai)->get('/admin/keluarga/cari-anggota?q=x')
                ->assertOk();
        }
        $this->actingAs($pemindai)->get('/admin/keluarga/cari-anggota?q=x')
            ->assertStatus(429);
    }
}
