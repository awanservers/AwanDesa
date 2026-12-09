<?php

namespace Tests\Feature;

use App\Models\Dusun;
use App\Models\JenisSurat;
use App\Models\KategoriReferensi as Kategori;
use App\Models\Keluarga;
use App\Models\Penduduk;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\Surat;
use App\Models\User;
use App\Support\KatalogJenisSurat;
use App\Support\KategoriReferensi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Perbaikan kecil v0.2.1 Task 5: awalan wilayah tidak dobel, urutan
 * golongan darah, kepala keluarga pertama, dan beranda aksi cepat.
 */
class PerbaikanKecilV021Test extends TestCase
{
    use RefreshDatabase;

    public function test_awalan_wilayah_dinormalisasi_saat_simpan_dan_ubah(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/wilayah/dusun', ['nama' => 'Dusun Krajan'])
            ->assertRedirect('/admin/wilayah')->assertSessionHasNoErrors();
        $dusun = Dusun::where('nama', 'Krajan')->firstOrFail();

        $this->actingAs($admin)->post('/admin/wilayah/rw', [
            'dusun_id' => $dusun->id, 'nama' => 'RW 001',
        ])->assertRedirect('/admin/wilayah')->assertSessionHasNoErrors();
        $rw = Rw::where('nama', '001')->firstOrFail();

        $this->actingAs($admin)->post('/admin/wilayah/rt', [
            'rw_id' => $rw->id, 'nama' => 'RT 099',
        ])->assertRedirect('/admin/wilayah')->assertSessionHasNoErrors();
        $rt = Rt::where('nama', '099')->firstOrFail();

        // Bentuk lain dari nama yang sama tetap duplikat sesudah normalisasi.
        $this->actingAs($admin)->post('/admin/wilayah/rt', [
            'rw_id' => $rw->id, 'nama' => 'rt.099',
        ])->assertSessionHasErrors('nama');

        $this->actingAs($admin)->put("/admin/wilayah/rt/{$rt->id}", [
            'rw_id' => $rw->id, 'nama' => 'RT-100',
        ])->assertRedirect('/admin/wilayah')->assertSessionHasNoErrors();
        $this->assertSame('100', $rt->fresh()->nama);

        // Nama yang hanya awalan tanpa isi ditolak, bukan tersimpan kosong.
        $this->actingAs($admin)->post('/admin/wilayah/rt', [
            'rw_id' => $rw->id, 'nama' => 'RT',
        ])->assertSessionHasErrors('nama');
    }

    public function test_migrasi_merapikan_awalan_wilayah_lama_tanpa_tabrakan(): void
    {
        $dusun = Dusun::factory()->create(['nama' => 'Dusun Lama']);
        $rw = Rw::factory()->create(['dusun_id' => $dusun->id, 'nama' => 'RW 002']);
        $rt = Rt::factory()->create(['rw_id' => $rw->id, 'nama' => 'RT 099']);
        // Pasangan yang akan bertabrakan bila dirapikan: keduanya dibiarkan.
        $rwTabrakan = Rw::factory()->create(['dusun_id' => $dusun->id, 'nama' => '003']);
        $rtPolos = Rt::factory()->create(['rw_id' => $rwTabrakan->id, 'nama' => '004']);
        $rtBerawalan = Rt::factory()->create(['rw_id' => $rwTabrakan->id, 'nama' => 'RT 004']);

        $migrasi = require database_path(
            'migrations/2026_12_09_230000_perbaikan_kecil_v021.php'
        );
        $migrasi->up();

        $this->assertSame('Lama', $dusun->fresh()->nama);
        $this->assertSame('lama', $dusun->fresh()->nama_normalisasi);
        $this->assertSame('002', $rw->fresh()->nama);
        $this->assertSame('099', $rt->fresh()->nama);
        $this->assertSame('004', $rtPolos->fresh()->nama);
        $this->assertSame('RT 004', $rtBerawalan->fresh()->nama);
    }

    public function test_golongan_darah_lengkap_urutan_rapat_dan_data_lama_disinkronkan(): void
    {
        KategoriReferensi::sinkronkan();
        $baku = KategoriReferensi::BAKU['golongan_darah'];
        $this->assertSame(
            $baku,
            array_column(KategoriReferensi::pilihan()['golongan_darah'], 'nama')
        );
        // Urutan rapat 1..13: "Tidak Tahu" terakhir tanpa lompatan.
        $this->assertSame(
            range(1, 13),
            Kategori::where('jenis', 'golongan_darah')
                ->orderBy('urutan')->pluck('urutan')
                ->map(fn ($u): int => (int) $u)->all()
        );

        // Data lama v0.2.0: varian +/- tidak pernah tercipta karena
        // kode slug-nya bertabrakan, urutan melompat 4 ke 13.
        Kategori::where('jenis', 'golongan_darah')
            ->whereIn('nama', ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])
            ->delete();
        $this->assertSame(
            [1, 2, 3, 4, 13],
            Kategori::where('jenis', 'golongan_darah')
                ->orderBy('urutan')->pluck('urutan')
                ->map(fn ($u): int => (int) $u)->all()
        );

        // Sinkronisasi update membuat varian yang hilang.
        KategoriReferensi::sinkronkan();
        $this->assertSame(
            $baku,
            array_column(KategoriReferensi::pilihan()['golongan_darah'], 'nama')
        );
        $this->assertSame(
            range(1, 13),
            Kategori::where('jenis', 'golongan_darah')
                ->orderBy('urutan')->pluck('urutan')
                ->map(fn ($u): int => (int) $u)->all()
        );
    }

    public function test_urutan_golongan_darah_ubahan_desa_tidak_ditimpa(): void
    {
        KategoriReferensi::sinkronkan();
        // Desa mengatur urutannya sendiri: sinkronisasi tidak menggeser apa pun.
        Kategori::where('jenis', 'golongan_darah')
            ->where('kode', 'tidak-tahu')->update(['urutan' => 50]);
        Kategori::where('jenis', 'golongan_darah')
            ->where('kode', 'a')->update(['urutan' => 51]);

        KategoriReferensi::sinkronkan();

        $this->assertSame(
            50,
            Kategori::where('jenis', 'golongan_darah')
                ->where('kode', 'tidak-tahu')->value('urutan')
        );
        $this->assertSame(
            51,
            Kategori::where('jenis', 'golongan_darah')
                ->where('kode', 'a')->value('urutan')
        );
    }

    public function test_kepala_keluarga_tampil_pertama_di_daftar_anggota(): void
    {
        $this->withoutVite();
        $keluarga = Keluarga::factory()->create();
        $anggota = Penduduk::factory()->create([
            'keluarga_id' => $keluarga->id, 'nama' => 'Andi Awal',
        ]);
        $kepala = Penduduk::factory()->create([
            'keluarga_id' => $keluarga->id, 'nama' => 'Zulkifli Kepala',
        ]);
        $keluarga->update(['kepala_keluarga_id' => $kepala->id]);

        $pengguna = User::factory()->operatorDenganIzin([
            'keluarga.lihat', 'penduduk.lihat',
        ])->create();
        $this->actingAs($pengguna)->get("/admin/keluarga/{$keluarga->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Keluarga/Detail')
                ->where('keluarga.anggota.0.id', $kepala->id)
                ->where('keluarga.anggota.0.kepala', true)
                ->where('keluarga.anggota.1.id', $anggota->id));
    }

    public function test_beranda_aksi_cepat_dan_jumlah_surat_terbit_sesuai_izin(): void
    {
        $this->withoutVite();
        KatalogJenisSurat::sinkronkan();
        $jenis = JenisSurat::where('kunci_baku', 'domisili')->firstOrFail();
        $penerbit = User::factory()->admin()->create();
        foreach ([Surat::STATUS_TERBIT, Surat::STATUS_TERBIT, Surat::STATUS_DIBATALKAN] as $i => $status) {
            Surat::create([
                'jenis_surat_id' => $jenis->id,
                'penduduk_id' => null,
                'sumber_manual' => true,
                'isian_manual' => ['nama' => 'Warga Uji'],
                'nomor_urut' => $i + 1,
                'tahun' => 2026,
                'nomor_lengkap' => '470/00'.($i + 1).'/Ds/XII/2026',
                'keperluan' => 'Uji',
                'isian_tambahan' => [],
                'snapshot' => ['isi' => 'Uji'],
                'kode_verifikasi' => str_repeat((string) ($i + 1), 32),
                'status' => $status,
                'penerbit_id' => $penerbit->id,
                'diterbitkan_pada' => now(),
            ]);
        }

        // Dashboard statistik: aksi cepat + kartu surat terbit (yang
        // dibatalkan tidak dihitung).
        $lengkap = User::factory()->operatorDenganIzin([
            'statistik.lihat', 'penduduk.tambah', 'surat.tambah', 'surat.lihat',
        ])->create();
        $this->actingAs($lengkap)->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('izin.penduduk_tambah', true)
                ->where('izin.surat_tambah', true)
                ->where('izin.surat_lihat', true)
                ->where('surat_terbit', 2));

        // Beranda biasa (tanpa statistik) tetap dapat aksi cepat dan
        // kartu surat bila berizin surat.lihat.
        $operator = User::factory()->operatorDenganIzin([
            'penduduk.tambah', 'surat.tambah', 'surat.lihat',
        ])->create();
        $this->actingAs($operator)->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Beranda')
                ->missing('ringkasan')
                ->where('izin.penduduk_tambah', true)
                ->where('izin.surat_tambah', true)
                ->where('izin.surat_lihat', true)
                ->where('surat_terbit', 2));

        // Tanpa surat.lihat jumlah surat tidak dibocorkan dan tombol
        // yang tidak berizin tidak ditawarkan.
        $terbatas = User::factory()->operator()->create();
        $this->actingAs($terbatas)->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Beranda')
                ->where('izin.penduduk_tambah', false)
                ->where('izin.surat_tambah', false)
                ->where('izin.surat_lihat', false)
                ->where('surat_terbit', null));
    }
}
