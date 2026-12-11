<?php

namespace Tests\Feature;

use App\Models\KategoriReferensi as Kategori;
use App\Models\Keluarga;
use App\Models\Penduduk;
use App\Models\User;
use App\Support\KategoriReferensi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Regresi review v0.8.2 Kelompok 1: token cari kedaluwarsa tidak
 * menampilkan semua data, nomor utuh tidak masuk URL jalur GET
 * lama, dan sinkron hubungan tidak menghidupkan kategori terhapus.
 */
class CariNomorReviewV082Test extends TestCase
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

    public function test_token_asing_penduduk_kosong_dengan_pesan_kedaluwarsa(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        Penduduk::factory()->count(3)->create();

        $this->actingAs($admin)->get('/admin/penduduk?cari=token-asing')
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Penduduk/Index')
            ->has('penduduk.data', 0)
            ->where('penduduk.total', 0)
            ->where('cari_kedaluwarsa', true));

        $cetak = $this->actingAs($admin)
            ->get('/admin/penduduk/cetak?cari=token-asing');
        $cetak->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('baris', 0));
        $cetak->assertSee('kedaluwarsa');

        $ekspor = $this->actingAs($admin)
            ->get('/admin/penduduk/ekspor?cari=token-asing');
        $ekspor->assertRedirect('/admin/penduduk');
        $this->assertStringContainsString(
            'kedaluwarsa', (string) session('status'),
        );
    }

    public function test_token_asing_keluarga_kosong_dengan_pesan_kedaluwarsa(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        Keluarga::factory()->count(3)->create();

        $this->actingAs($admin)->get('/admin/keluarga?cari=token-asing')
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Keluarga/Index')
            ->has('keluarga.data', 0)
            ->where('keluarga.total', 0)
            ->where('cari_kedaluwarsa', true));

        $cetak = $this->actingAs($admin)
            ->get('/admin/keluarga/cetak?cari=token-asing');
        $cetak->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('baris', 0));
        $cetak->assertSee('kedaluwarsa');
    }

    public function test_cetak_dan_ekspor_q_nomor_dialihkan_bertoken(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $penduduk = Penduduk::factory()->create(['nama' => 'Sari Cetak']);
        Penduduk::factory()->count(2)->create();
        $keluarga = Keluarga::factory()->create();
        Keluarga::factory()->count(2)->create();

        foreach (['cetak', 'ekspor'] as $aksi) {
            $respons = $this->actingAs($admin)
                ->get("/admin/penduduk/{$aksi}?q={$penduduk->nik}");
            $respons->assertRedirect();
            $tujuan = $respons->headers->get('Location');
            $this->assertStringNotContainsString($penduduk->nik, $tujuan);
            $this->assertStringContainsString('cari=', $tujuan);
            $this->assertStringContainsString("/penduduk/{$aksi}", $tujuan);
        }

        $respons = $this->actingAs($admin)
            ->get("/admin/keluarga/cetak?q={$keluarga->nomor_kk}");
        $respons->assertRedirect();
        $tujuan = $respons->headers->get('Location');
        $this->assertStringNotContainsString($keluarga->nomor_kk, $tujuan);
        $this->assertStringContainsString('cari=', $tujuan);
        $this->actingAs($admin)->get($tujuan)
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('baris', 1));
    }

    public function test_autocomplete_hanya_post_dan_nomor_lewat_badan(): void
    {
        $admin = User::factory()->admin()->create();
        $penduduk = Penduduk::factory()->create(['nama' => 'Budi Autocomplete']);
        $keluarga = Keluarga::factory()->create([
            'alamat' => 'Jalan Autocomplete 1',
        ]);

        foreach ([
            '/admin/penduduk/cari-keluarga',
            '/admin/keluarga/cari-anggota',
            '/admin/perangkat/cari-penduduk',
            '/admin/surat/cari-penduduk',
        ] as $url) {
            // GET ditolak: 405, atau 404 bila tertangkap rute {id}.
            $status = $this->actingAs($admin)
                ->get("{$url}?q={$penduduk->nik}")->status();
            $this->assertContains($status, [404, 405], $url);
        }

        $this->actingAs($admin)->postJson('/admin/perangkat/cari-penduduk', [
            'q' => $penduduk->nik,
        ])->assertOk()->assertJsonPath('0.id', $penduduk->id);
        $this->actingAs($admin)->postJson('/admin/surat/cari-penduduk', [
            'q' => $penduduk->nik,
        ])->assertOk()->assertJsonPath('0.id', $penduduk->id);
        $this->actingAs($admin)->postJson('/admin/penduduk/cari-keluarga', [
            'q' => $keluarga->nomor_kk,
        ])->assertOk()->assertJsonPath('0.id', $keluarga->id);
        $this->actingAs($admin)->postJson('/admin/keluarga/cari-anggota', [
            'q' => $penduduk->nik,
        ])->assertOk()->assertJsonPath('0.id', $penduduk->id);
    }

    public function test_sinkron_hubungan_tidak_menghidupkan_kategori_terhapus(): void
    {
        $admin = User::factory()->admin()->create();
        $anak = KategoriReferensi::ambil('hubungan_keluarga', 'Anak');
        $calon = Penduduk::factory()->create([
            'hubungan_keluarga_id' => $anak->id,
        ]);
        // Admin menghapus kategori Kepala Keluarga yang tidak
        // terpakai; tombstone-nya tidak boleh hilang karena sinkron.
        $kepala = Kategori::query()->where('jenis', 'hubungan_keluarga')
            ->where('kode', KategoriReferensi::kode('Kepala Keluarga'))
            ->firstOrFail();
        KategoriReferensi::catatTerhapus($kepala);
        $kepala->delete();

        $this->actingAs($admin)
            ->post('/admin/keluarga', $this->muatanLengkap($calon))
            ->assertSessionHasNoErrors();

        $this->assertSame($anak->id, $calon->fresh()->hubungan_keluarga_id);
        $this->assertDatabaseMissing('kategori_referensi', [
            'jenis' => 'hubungan_keluarga',
            'kode' => KategoriReferensi::kode('Kepala Keluarga'),
        ]);
        $this->assertDatabaseHas('kategori_baku_terhapus', [
            'jenis' => 'hubungan_keluarga',
            'kode' => KategoriReferensi::kode('Kepala Keluarga'),
        ]);
    }

    public function test_ganti_kepala_tanpa_kategori_famili_tidak_membuat_baru(): void
    {
        $admin = User::factory()->admin()->create();
        $kepalaLama = Penduduk::factory()->create();
        $kepalaBaru = Penduduk::factory()->create([
            'hubungan_keluarga_id' => KategoriReferensi::ambil(
                'hubungan_keluarga', 'Anak',
            )->id,
        ]);
        $this->actingAs($admin)->post('/admin/keluarga', $this->muatanLengkap(
            $kepalaLama,
            ['anggota_ids' => [$kepalaLama->id, $kepalaBaru->id]],
        ))->assertSessionHasNoErrors();
        $keluarga = Keluarga::firstOrFail();

        $famili = Kategori::query()->where('jenis', 'hubungan_keluarga')
            ->where('kode', KategoriReferensi::kode('Famili Lain'))
            ->firstOrFail();
        KategoriReferensi::catatTerhapus($famili);
        $famili->delete();

        $this->actingAs($admin)->patch("/admin/keluarga/{$keluarga->id}", [
            'kepala_keluarga_id' => $kepalaBaru->id,
            'anggota_ids' => [$kepalaLama->id, $kepalaBaru->id],
            'versi' => $keluarga->versi,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('kategori_referensi', [
            'jenis' => 'hubungan_keluarga',
            'kode' => KategoriReferensi::kode('Famili Lain'),
        ]);
        $this->assertTrue(DB::table('kategori_baku_terhapus')
            ->where('jenis', 'hubungan_keluarga')
            ->where('kode', KategoriReferensi::kode('Famili Lain'))
            ->exists());
    }

    public function test_token_cari_terikat_pengguna_dan_dibuang_saat_login(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $lain = User::factory()->admin()->create();
        $penduduk = Penduduk::factory()->create();
        Penduduk::factory()->count(2)->create();

        $respons = $this->actingAs($admin)->post('/admin/penduduk/cari', [
            'q' => $penduduk->nik,
        ]);
        parse_str(
            (string) parse_url($respons->headers->get('Location'), PHP_URL_QUERY),
            $parameter,
        );
        $token = $parameter['cari'];

        // Pengguna lain pada sesi yang sama tidak dapat memakai token.
        $this->actingAs($lain)->get("/admin/penduduk?cari={$token}")
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('penduduk.data', 0)
            ->where('cari_kedaluwarsa', true));

        // Token dari sesi sebelum login dibuang saat login, walau
        // pemiliknya pengguna yang sama.
        $this->withSession(['cari_nomor' => ['penduduk' => [
            'tokenuji' => ['nomor' => $penduduk->nik, 'user_id' => $admin->id],
        ]]]);
        // Keluar dari actingAs agar rute guest login dapat dipakai.
        auth()->logout();
        $this->post('/login', [
            'username' => $admin->username,
            'password' => 'password',
        ])->assertRedirect();
        $this->get('/admin/penduduk?cari=tokenuji')
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('penduduk.data', 0)
            ->where('cari_kedaluwarsa', true));
    }

    public function test_masukan_array_q_dan_cari_tidak_500(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        Penduduk::factory()->count(2)->create();
        Keluarga::factory()->count(2)->create();

        $this->actingAs($admin)->get('/admin/penduduk?q[]=x')->assertOk();
        $this->actingAs($admin)->get('/admin/penduduk?cari[]=x')
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('penduduk.data', 0)
            ->where('cari_kedaluwarsa', true));
        $this->actingAs($admin)->get('/admin/keluarga?q[]=x')->assertOk();
        $this->actingAs($admin)->get('/admin/keluarga?cari[]=x')
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('keluarga.data', 0)
            ->where('cari_kedaluwarsa', true));
        $this->actingAs($admin)->get('/admin/penduduk/cetak?q[]=x')
            ->assertOk();
        $this->actingAs($admin)->get('/admin/keluarga/cetak?cari[]=x')
            ->assertOk();
        $this->actingAs($admin)->post('/admin/penduduk/cari', ['q' => ['x']])
            ->assertRedirect();
        $this->actingAs($admin)->post('/admin/keluarga/cari', ['q' => ['x']])
            ->assertRedirect();
        foreach ([
            '/admin/penduduk/cari-keluarga',
            '/admin/keluarga/cari-anggota',
            '/admin/perangkat/cari-penduduk',
            '/admin/surat/cari-penduduk',
        ] as $url) {
            $this->actingAs($admin)->postJson($url, ['q' => ['x']])
                ->assertOk();
        }
    }

    public function test_galat_anggota_kosong_update_tampil_bersama_galat_lain(): void
    {
        $admin = User::factory()->admin()->create();
        $kepala = Penduduk::factory()->create();
        $this->actingAs($admin)
            ->post('/admin/keluarga', $this->muatanLengkap($kepala))
            ->assertSessionHasNoErrors();
        $keluarga = Keluarga::firstOrFail();

        $this->actingAs($admin)->patch("/admin/keluarga/{$keluarga->id}", [
            'alamat' => '',
            'anggota_ids' => [],
            'versi' => $keluarga->versi,
        ])->assertSessionHasErrors(['anggota_ids', 'alamat']);
    }
}
