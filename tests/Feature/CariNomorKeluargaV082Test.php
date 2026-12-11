<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Keluarga;
use App\Models\Penduduk;
use App\Models\User;
use App\Support\KategoriReferensi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Regresi v0.8.2 Kelompok 1: pencarian NIK/KK lengkap tidak masuk
 * URL dan keluarga wajib berkepala, berwilayah, dan beranggota.
 */
class CariNomorKeluargaV082Test extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> muatan keluarga lengkap yang sah */
    private function muatanLengkap(Penduduk $kepala, array $tambahan = []): array
    {
        return [
            'alamat' => 'Jalan Kenanga No. 1',
            'dusun_id' => $kepala->dusun_id,
            'rw_id' => $kepala->rw_id,
            'rt_id' => $kepala->rt_id,
            'kepala_keluarga_id' => $kepala->id,
            'anggota_ids' => [$kepala->id],
            ...$tambahan,
        ];
    }

    public function test_cari_nik_lengkap_lewat_post_tidak_masuk_url(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $penduduk = Penduduk::factory()->create(['nama' => 'Sari Pencarian']);
        Penduduk::factory()->count(3)->create();

        $respons = $this->actingAs($admin)->post('/admin/penduduk/cari', [
            'q' => $penduduk->nik,
            'dusun_id' => (string) $penduduk->dusun_id,
            'status_aktif' => 'aktif',
        ]);
        $respons->assertRedirect();
        $tujuan = $respons->headers->get('Location');
        $this->assertStringNotContainsString($penduduk->nik, $tujuan);
        $this->assertStringContainsString('cari=', $tujuan);

        $daftar = $this->actingAs($admin)->get($tujuan);
        $daftar->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Penduduk/Index')
            ->has('penduduk.data', 1)
            ->where('penduduk.data.0.id', $penduduk->id)
            ->where('filter.q', '')
            ->where('filter.cari_label', Penduduk::samarkan($penduduk->nik)));
        $daftar->assertDontSee($penduduk->nik);

        // Cetak dan ekspor memakai token yang sama, tanpa nomor utuh
        // pada label saring maupun audit ekspor.
        parse_str((string) parse_url($tujuan, PHP_URL_QUERY), $parameter);
        $token = $parameter['cari'];
        $cetak = $this->actingAs($admin)
            ->get("/admin/penduduk/cetak?cari={$token}");
        $cetak->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('baris', 1)
            ->where('baris.0.nama', 'Sari Pencarian'));
        $cetak->assertDontSee($penduduk->nik);

        $ekspor = $this->actingAs($admin)
            ->get("/admin/penduduk/ekspor?cari={$token}");
        $ekspor->assertOk();
        $this->assertStringContainsString(
            'Sari Pencarian', $ekspor->streamedContent(),
        );
        $audit = AuditLog::where('aksi', 'penduduk_diekspor')->firstOrFail();
        $this->assertStringNotContainsString(
            $penduduk->nik, json_encode($audit->perubahan),
        );
    }

    public function test_cari_kk_lengkap_lewat_post_menemukan_keluarga(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $kepala = Penduduk::factory()->create(['nama' => 'Kepala Pencarian']);
        $keluarga = Keluarga::factory()->create([
            'alamat' => 'Alamat Biasa',
            'dusun_id' => $kepala->dusun_id,
            'rw_id' => $kepala->rw_id,
            'rt_id' => $kepala->rt_id,
            'kepala_keluarga_id' => $kepala->id,
        ]);
        $kepala->update(['keluarga_id' => $keluarga->id]);
        Keluarga::factory()->count(3)->create();

        $respons = $this->actingAs($admin)->post('/admin/keluarga/cari', [
            'q' => $keluarga->nomor_kk,
            'dusun_id' => (string) $kepala->dusun_id,
        ]);
        $respons->assertRedirect();
        $tujuan = $respons->headers->get('Location');
        $this->assertStringNotContainsString($keluarga->nomor_kk, $tujuan);

        $daftar = $this->actingAs($admin)->get($tujuan);
        $daftar->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Keluarga/Index')
            ->has('keluarga.data', 1)
            ->where('keluarga.data.0.id', $keluarga->id)
            ->where('filter.q', '')
            ->where('filter.cari_label', Penduduk::samarkan($keluarga->nomor_kk)));
        $daftar->assertDontSee($keluarga->nomor_kk);

        parse_str((string) parse_url($tujuan, PHP_URL_QUERY), $parameter);
        $cetak = $this->actingAs($admin)
            ->get("/admin/keluarga/cetak?cari={$parameter['cari']}");
        $cetak->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('baris', 1)
            ->where('baris.0.kepala', 'Kepala Pencarian'));
        $cetak->assertDontSee($keluarga->nomor_kk);
    }

    public function test_tautan_lama_q_nomor_dialihkan_ke_url_bersih(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $penduduk = Penduduk::factory()->create();
        $keluarga = Keluarga::factory()->create();

        $respons = $this->actingAs($admin)
            ->get("/admin/penduduk?q={$penduduk->nik}");
        $respons->assertRedirect();
        $this->assertStringNotContainsString(
            $penduduk->nik, $respons->headers->get('Location'),
        );
        $this->actingAs($admin)->get($respons->headers->get('Location'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('penduduk.data', 1));

        $responsKk = $this->actingAs($admin)
            ->get("/admin/keluarga?q={$keluarga->nomor_kk}");
        $responsKk->assertRedirect();
        $this->assertStringNotContainsString(
            $keluarga->nomor_kk, $responsKk->headers->get('Location'),
        );
        $this->actingAs($admin)->get($responsKk->headers->get('Location'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('keluarga.data', 1));
    }

    public function test_cari_nama_sebagian_tetap_jalan(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        Penduduk::factory()->create(['nama' => 'Ani Lestari Unik']);

        $this->actingAs($admin)->get('/admin/penduduk?q=Lestari')
            ->assertInertia(fn (Assert $page) => $page
                ->has('penduduk.data', 1)
                ->where('filter.q', 'Lestari'));
    }

    public function test_keluarga_baru_wajib_kepala_wilayah_dan_anggota(): void
    {
        $admin = User::factory()->admin()->create();
        $calon = Penduduk::factory()->create();

        // Hanya alamat: tidak boleh lolos lagi.
        $this->actingAs($admin)->post('/admin/keluarga', [
            'alamat' => 'Jalan Tanpa Kepala 1',
        ])->assertSessionHasErrors([
            'kepala_keluarga_id', 'dusun_id', 'anggota_ids',
        ]);
        $this->assertSame(0, Keluarga::count());

        // Beranggota dan berwilayah tetapi tanpa kepala.
        $tanpaKepala = $this->muatanLengkap($calon);
        unset($tanpaKepala['kepala_keluarga_id']);
        $this->actingAs($admin)->post('/admin/keluarga', $tanpaKepala)
            ->assertSessionHasErrors('kepala_keluarga_id');

        // Kepala bukan anggota terpilih.
        $orangLain = Penduduk::factory()->create();
        $this->actingAs($admin)->post('/admin/keluarga', $this->muatanLengkap(
            $calon, ['kepala_keluarga_id' => $orangLain->id],
        ))->assertSessionHasErrors('kepala_keluarga_id');

        // Lengkap: tersimpan, kepala menjadi anggota dan hubungannya
        // disinkronkan menjadi Kepala Keluarga.
        $anak = KategoriReferensi::ambil('hubungan_keluarga', 'Anak');
        $calon->update(['hubungan_keluarga_id' => $anak->id]);
        $this->actingAs($admin)->post('/admin/keluarga', $this->muatanLengkap($calon))
            ->assertSessionHasNoErrors();
        $keluarga = Keluarga::firstOrFail();
        $this->assertSame($calon->id, $keluarga->kepala_keluarga_id);
        $this->assertSame($keluarga->id, $calon->fresh()->keluarga_id);
        $this->assertSame(
            KategoriReferensi::ambil('hubungan_keluarga', 'Kepala Keluarga')->id,
            $calon->fresh()->hubungan_keluarga_id,
        );
    }

    public function test_nomor_kk_dobel_ditolak_saat_tambah_dan_ubah(): void
    {
        $admin = User::factory()->admin()->create();
        $kepalaSatu = Penduduk::factory()->create();
        $kepalaDua = Penduduk::factory()->create();

        $this->actingAs($admin)->post('/admin/keluarga', $this->muatanLengkap(
            $kepalaSatu, ['nomor_kk' => '3201010101800099'],
        ))->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/admin/keluarga', $this->muatanLengkap(
            $kepalaDua, ['nomor_kk' => '3201010101800099'],
        ))->assertSessionHasErrors('nomor_kk');
        $this->assertSame(1, Keluarga::count());

        $this->actingAs($admin)->post('/admin/keluarga', $this->muatanLengkap(
            $kepalaDua, ['nomor_kk' => '3201010101800088'],
        ))->assertSessionHasNoErrors();
        $kedua = Keluarga::where('nomor_kk', '3201010101800088')->firstOrFail();
        $this->actingAs($admin)->patch("/admin/keluarga/{$kedua->id}", [
            'nomor_kk' => '3201010101800099',
            'versi' => $kedua->versi,
        ])->assertSessionHasErrors('nomor_kk');
        $this->assertSame('3201010101800088', $kedua->fresh()->nomor_kk);
    }

    public function test_ganti_kepala_menyinkronkan_hubungan(): void
    {
        $admin = User::factory()->admin()->create();
        $kepalaLama = Penduduk::factory()->create();
        $kepalaBaru = Penduduk::factory()->create([
            'hubungan_keluarga_id' => KategoriReferensi::ambil(
                'hubungan_keluarga', 'Anak',
            )->id,
        ]);
        $this->actingAs($admin)->post('/admin/keluarga', $this->muatanLengkap(
            $kepalaLama, ['anggota_ids' => [$kepalaLama->id, $kepalaBaru->id]],
        ))->assertSessionHasNoErrors();
        $keluarga = Keluarga::firstOrFail();

        $this->actingAs($admin)->patch("/admin/keluarga/{$keluarga->id}", [
            'kepala_keluarga_id' => $kepalaBaru->id,
            'anggota_ids' => [$kepalaLama->id, $kepalaBaru->id],
            'versi' => $keluarga->versi,
        ])->assertSessionHasNoErrors();

        $this->assertSame($kepalaBaru->id, $keluarga->fresh()->kepala_keluarga_id);
        $this->assertSame(
            KategoriReferensi::ambil('hubungan_keluarga', 'Kepala Keluarga')->id,
            $kepalaBaru->fresh()->hubungan_keluarga_id,
        );
        $this->assertSame(
            KategoriReferensi::ambil('hubungan_keluarga', 'Famili Lain')->id,
            $kepalaLama->fresh()->hubungan_keluarga_id,
        );

        // Kepala lama yang dikeluarkan sekalian saat ganti kepala
        // juga tidak lagi berlabel Kepala Keluarga.
        $this->actingAs($admin)->patch("/admin/keluarga/{$keluarga->id}", [
            'kepala_keluarga_id' => $kepalaLama->id,
            'anggota_ids' => [$kepalaLama->id],
            'versi' => $keluarga->fresh()->versi,
        ])->assertSessionHasNoErrors();
        $this->assertNull($kepalaBaru->fresh()->keluarga_id);
        $this->assertSame(
            KategoriReferensi::ambil('hubungan_keluarga', 'Famili Lain')->id,
            $kepalaBaru->fresh()->hubungan_keluarga_id,
        );
        $this->assertSame(
            KategoriReferensi::ambil('hubungan_keluarga', 'Kepala Keluarga')->id,
            $kepalaLama->fresh()->hubungan_keluarga_id,
        );
    }

    public function test_keluarga_lama_tanpa_kepala_bisa_dibuka_dan_diperbaiki(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        // Data lama: hanya alamat, tanpa kepala dan wilayah.
        $keluarga = Keluarga::factory()->create(['alamat' => 'Alamat Lama']);
        $calon = Penduduk::factory()->create();

        $this->actingAs($admin)->get("/admin/keluarga/{$keluarga->id}")
            ->assertOk();
        $this->actingAs($admin)->get("/admin/keluarga/{$keluarga->id}/ubah")
            ->assertOk();

        // Simpan ubahan yang belum lengkap tetap ditolak jelas.
        $this->actingAs($admin)->patch("/admin/keluarga/{$keluarga->id}", [
            'alamat' => 'Alamat Lama Diperbarui',
            'versi' => $keluarga->versi,
        ])->assertSessionHasErrors(['kepala_keluarga_id', 'dusun_id']);

        // Dilengkapi lewat Ubah: berhasil.
        $this->actingAs($admin)->patch(
            "/admin/keluarga/{$keluarga->id}",
            $this->muatanLengkap($calon, ['versi' => $keluarga->versi]),
        )->assertSessionHasNoErrors();
        $segar = $keluarga->fresh();
        $this->assertSame($calon->id, $segar->kepala_keluarga_id);
        $this->assertSame($calon->dusun_id, $segar->dusun_id);
        $this->assertSame($keluarga->id, $calon->fresh()->keluarga_id);
    }
}
