<?php

namespace Tests\Feature;

use App\Models\PengaturanDesa;
use App\Models\User;
use App\Support\VersiApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Regresi "Versi terpasang: tidak diketahui": versi harus selalu
 * terbaca dari config berkas rilis dan/atau kolom database, mana
 * yang lebih baru, dan tidak pernah tampil kosong/tidak diketahui.
 */
class VersiTerpasangTest extends TestCase
{
    use RefreshDatabase;

    private string $akar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->akar = sys_get_temp_dir().'/awandesa-versi-'.uniqid();
        File::ensureDirectoryExists("{$this->akar}/backup");
        config(['awandesa.backup_path' => "{$this->akar}/backup"]);
        PengaturanDesa::factory()->terpasang()->create();
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->akar);
        parent::tearDown();
    }

    private function versiBawaanBerkasConfig(): string
    {
        $isi = (string) file_get_contents(config_path('awandesa.php'));
        $this->assertSame(
            1,
            preg_match("/'versi'\\s*=>\\s*env\\('AWANDESA_VERSI',\\s*'([0-9.]+)'\\)/", $isi, $cocok),
            'Baris versi bawaan config/awandesa.php tidak ditemukan'
        );

        return $cocok[1];
    }

    public function test_versi_dari_config_bila_kolom_database_kosong(): void
    {
        $berkas = $this->versiBawaanBerkasConfig();
        PengaturanDesa::current()->update(['versi_terpasang' => null]);
        config(['awandesa.versi' => $berkas]);

        $this->assertSame($berkas, VersiApp::terpasang());
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/admin/pengaturan/update')
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->component('Pengaturan/Update')
                ->where('versi_terpasang', $berkas)
                ->where('versi_app', $berkas));
        $this->actingAs($admin)->get('/admin/pengaturan/backup')
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->component('Pengaturan/Backup')
                ->where('versi_terpasang', $berkas));
    }

    public function test_env_versi_lama_tidak_menutupi_versi_tertanam_berkas(): void
    {
        // AWANDESA_VERSI lama tertinggal di .env sesudah update:
        // versi tertanam berkas config tetap jadi kandidat.
        PengaturanDesa::current()->update(['versi_terpasang' => null]);
        config(['awandesa.versi' => '0.1.0']);

        $this->assertSame(
            $this->versiBawaanBerkasConfig(),
            VersiApp::terpasang()
        );
    }

    public function test_versi_config_lebih_baru_menang_atas_kolom_database_basi(): void
    {
        // Berkas diganti zip instalasi baru, kolom database tertinggal.
        PengaturanDesa::current()->update(['versi_terpasang' => '0.1.0']);
        config(['awandesa.versi' => '0.5.1']);

        $this->assertSame('0.5.1', VersiApp::terpasang());
    }

    public function test_versi_database_lebih_baru_menang_atas_config(): void
    {
        PengaturanDesa::current()->update(['versi_terpasang' => '0.5.1']);
        config(['awandesa.versi' => '0.2.0']);

        $this->assertSame('0.5.1', VersiApp::terpasang());
    }

    public function test_versi_tidak_pernah_tidak_diketahui_bila_config_dan_database_rusak(): void
    {
        // AWANDESA_VERSI kosong di .env + sisa teks lama di database.
        PengaturanDesa::current()->update(['versi_terpasang' => 'tidak diketahui']);
        config(['awandesa.versi' => '']);

        $versi = VersiApp::terpasang();
        $this->assertSame($this->versiBawaanBerkasConfig(), $versi);
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $versi);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/admin/pengaturan/update')
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('versi_terpasang', $versi)
                ->where('versi_app', $versi));
    }
}
