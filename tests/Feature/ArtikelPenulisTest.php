<?php

namespace Tests\Feature;

use App\Models\Artikel;
use App\Models\PengaturanDesa;
use App\Models\PerangkatDesa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Author ringkas artikel publik: snapshot penulis saat dibuat
 * (panel dan API memakai KontenArtikelService yang sama),
 * ubahan akun lain tidak mengganti penulis, artikel lama jatuh
 * ke Pemerintah Desa, strip + meta + JSON-LD mengikuti snapshot.
 */
class ArtikelPenulisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        PengaturanDesa::factory()->terpasang()
            ->create(['nama_desa' => 'Durian']);
    }

    /** @param  array<string, mixed>  $timpah
     * @return array<string, mixed> */
    private function muatan(array $timpah = []): array
    {
        return array_merge([
            'judul' => 'Musyawarah Dusun Krajan',
            'kategori_artikel_id' => null,
            'ringkasan' => 'Warga bermusyawarah.',
            'isi' => "Musyawarah berjalan tertib.\n\nKeputusan diambil bersama.",
            'status' => 'terbit',
            'diterbitkan_pada' => null,
        ], $timpah);
    }

    public function test_buat_panel_snapshot_nama_dan_jabatan_perangkat_tertaut(): void
    {
        $penulis = User::factory()->admin()
            ->create(['name' => 'Andrew Putra']);
        PerangkatDesa::factory()->kepalaDesaAktif()->create([
            'nama' => 'Andrew Putra', 'user_id' => $penulis->id,
        ]);

        $this->actingAs($penulis)
            ->post('/admin/konten/artikel', $this->muatan())
            ->assertRedirect('/admin/konten/artikel')
            ->assertSessionHasNoErrors();

        $artikel = Artikel::firstOrFail();
        $this->assertSame('Andrew Putra', $artikel->penulis_nama);
        $this->assertSame('Kepala Desa', $artikel->penulis_jabatan);
    }

    public function test_buat_api_snapshot_dan_field_penulis_tampil(): void
    {
        User::factory()->admin()->create([
            'name' => 'Ratna Dewi', 'username' => 'ratna-uji',
        ]);
        $token = $this->postJson('/api/v1/auth/login', [
            'username' => 'ratna-uji',
            'password' => 'password',
            'nama_perangkat' => 'HP Uji',
        ])->assertOk()->json('data.token');

        $this->app['auth']->forgetGuards();
        $dibuat = $this->json('POST', '/api/v1/konten/artikel', $this->muatan(), [
            'Authorization' => "Bearer {$token}",
        ])->assertCreated();
        $dibuat->assertJsonPath('data.penulis.nama', 'Ratna Dewi')
            ->assertJsonPath('data.penulis.jabatan', null);

        $artikel = Artikel::firstOrFail();
        $this->assertSame('Ratna Dewi', $artikel->penulis_nama);
        $this->assertNull($artikel->penulis_jabatan);
    }

    public function test_ubah_akun_lain_tidak_mengganti_penulis(): void
    {
        $penulis = User::factory()->admin()
            ->create(['name' => 'Andrew Putra']);
        $this->actingAs($penulis)
            ->post('/admin/konten/artikel', $this->muatan())
            ->assertSessionHasNoErrors();
        $artikel = Artikel::firstOrFail();

        $pengubah = User::factory()->admin()
            ->create(['name' => 'Operator Lain']);
        $this->actingAs($pengubah)
            ->put("/admin/konten/artikel/{$artikel->id}", $this->muatan([
                'judul' => 'Musyawarah Dusun Krajan Diperbarui',
            ]))
            ->assertSessionHasNoErrors();

        $artikel->refresh();
        $this->assertSame('Andrew Putra', $artikel->penulis_nama);

        // Snapshot bertahan walau akun pembuat diganti nama.
        $penulis->update(['name' => 'Nama Baru']);
        $this->assertSame(
            'Andrew Putra',
            $artikel->fresh()->penulis_nama,
        );
    }

    public function test_detail_publik_strip_meta_dan_json_ld_penulis(): void
    {
        Artikel::factory()->terbit()->create([
            'judul' => 'Panen Raya',
            'slug' => 'panen-raya',
            'penulis_nama' => 'Andrew Putra',
            'penulis_jabatan' => 'Kepala Desa',
        ]);

        $this->get('/artikel/panen-raya')->assertOk()
            ->assertSee('Ditulis oleh')
            ->assertSee('Andrew Putra')
            ->assertSee('Kepala Desa · Pemerintah Desa Durian')
            ->assertSee('"@type":"Person"', false)
            ->assertSee('"name":"Andrew Putra"', false)
            ->assertSee('"jobTitle":"Kepala Desa"', false);
    }

    public function test_artikel_lama_fallback_pemerintah_desa(): void
    {
        Artikel::factory()->terbit()->create([
            'judul' => 'Artikel Lama',
            'slug' => 'artikel-lama',
            'penulis_nama' => null,
            'penulis_jabatan' => null,
        ]);

        $this->get('/artikel/artikel-lama')->assertOk()
            ->assertSee('Ditulis oleh')
            ->assertSee('Pemerintah Desa Durian')
            ->assertSee('Portal resmi desa')
            ->assertSee('"@type":"Organization"', false)
            ->assertDontSee('"jobTitle"', false);
    }
}
