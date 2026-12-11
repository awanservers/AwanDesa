<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Sisi panel fondasi API Android (kontrak §2.1–2.2): tab
 * Aplikasi HP di menu Akun Pengguna menampilkan QR berisi
 * hanya URL dasar desa dan daftar perangkat terhubung semua
 * akun dengan tombol cabut khusus admin; pencabutan tercatat
 * di log aktivitas dan token API langsung tidak berlaku.
 */
class AkunAplikasiHpTest extends TestCase
{
    use RefreshDatabase;

    private function loginApi(string $username): string
    {
        $respons = $this->postJson('/api/v1/auth/login', [
            'username' => $username,
            'password' => 'password',
            'nama_perangkat' => 'HP Budi',
        ])->assertOk();

        return (string) $respons->json('data.token');
    }

    public function test_admin_melihat_qr_url_dasar_dan_daftar_perangkat(): void
    {
        $admin = User::factory()->admin()->create();
        $operator = User::factory()->denganPeran('operator')->create([
            'username' => 'budi',
        ]);
        $tokenPolos = $this->loginApi('budi');
        $hashToken = $operator->tokens()->firstOrFail()->token;

        $respons = $this->actingAs($admin)
            ->get('/admin/pengaturan/akun?tab=aplikasi')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengaturan/Akun')
                ->where('tab', 'aplikasi')
                // QR hanya berisi URL dasar desa: bukan token,
                // bukan kata sandi, tanpa jalur /admin.
                ->where('url_dasar', rtrim(url('/'), '/'))
                ->has('perangkat_terhubung', 1)
                ->where('perangkat_terhubung.0.nama_perangkat', 'HP Budi')
                ->where('perangkat_terhubung.0.akun', $operator->name)
                ->where('perangkat_terhubung.0.username', 'budi')
                ->has('perangkat_terhubung.0.dibuat_pada')
                ->has('perangkat_terhubung.0.terakhir_dipakai_pada'));

        // Nilai token (polos maupun hash) tidak pernah bocor ke panel.
        $isi = $respons->getContent();
        $this->assertStringNotContainsString($tokenPolos, $isi);
        $this->assertStringNotContainsString($hashToken, $isi);
    }

    public function test_non_admin_ditolak_tab_aplikasi_dan_cabut(): void
    {
        $operator = User::factory()->denganPeran('operator')->create([
            'username' => 'budi',
        ]);
        $this->loginApi('budi');
        $tokenId = $operator->tokens()->firstOrFail()->id;

        $this->actingAs($operator)
            ->get('/admin/pengaturan/akun?tab=aplikasi')
            ->assertForbidden();
        $this->actingAs($operator)
            ->delete("/admin/pengaturan/akun/token/{$tokenId}")
            ->assertForbidden();

        $this->assertDatabaseHas('personal_access_tokens', ['id' => $tokenId]);
    }

    public function test_admin_mencabut_token_tercatat_log_dan_api_menolak(): void
    {
        $admin = User::factory()->admin()->create();
        $operator = User::factory()->denganPeran('operator')->create([
            'username' => 'budi',
        ]);
        $tokenPolos = $this->loginApi('budi');
        $tokenId = $operator->tokens()->firstOrFail()->id;

        // Token berlaku sebelum dicabut.
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/auth/saya', [
            'Authorization' => "Bearer {$tokenPolos}",
        ])->assertOk();

        $this->actingAs($admin)
            ->delete("/admin/pengaturan/akun/token/{$tokenId}")
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $tokenId]);

        // Token yang dicabut langsung tidak berlaku di API.
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/auth/saya', [
            'Authorization' => "Bearer {$tokenPolos}",
        ])->assertUnauthorized();

        // Pencabutan tercatat di log aktivitas panel.
        $log = AuditLog::where('aksi', 'akun_token_dicabut')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame($operator->id, $log->model_id);
        $this->assertSame('HP Budi', $log->perubahan['perangkat'][0]);
        $this->assertStringNotContainsString(
            $tokenPolos,
            json_encode($log->perubahan)
        );
    }

    public function test_cabut_token_tidak_dikenal_404(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->delete('/admin/pengaturan/akun/token/99999')
            ->assertNotFound();
    }
}
