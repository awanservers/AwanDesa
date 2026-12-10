<?php

namespace Tests\Feature;

use App\Models\PengaturanDesa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Fase 3 task 1: panel pindah ke /admin, akar menjadi halaman publik,
 * rute lama panel mengalihkan ke padanannya. /login, /pemulihan-admin,
 * /install, dan /verifikasi/{kode} tetap di tempatnya.
 */
class PanelAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_akar_adalah_halaman_publik_tanpa_login(): void
    {
        PengaturanDesa::factory()->terpasang()->create([
            'nama_desa' => 'Sukamaju',
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee('Sukamaju')
            // Login admin rahasia: publik tidak menautkan ke /admin.
            ->assertDontSee('/admin', false);
    }

    public function test_tamu_ke_admin_dialihkan_ke_login(): void
    {
        $this->get('/admin')->assertRedirect('/login');
        $this->get('/admin/penduduk')->assertRedirect('/login');
        $this->get('/admin/pengaturan/backup')->assertRedirect('/login');
    }

    public function test_login_mendarat_di_admin(): void
    {
        User::factory()->admin()->create([
            'username' => 'admin.desa',
            'password' => Hash::make('sandi-rahasia'),
        ]);

        $this->post('/login', [
            'username' => 'admin.desa',
            'password' => 'sandi-rahasia',
        ])->assertRedirect('/admin');
    }

    public function test_login_kembali_ke_tujuan_admin_semula(): void
    {
        User::factory()->admin()->create([
            'username' => 'admin.desa',
            'password' => Hash::make('sandi-rahasia'),
        ]);

        $this->get('/admin/penduduk')->assertRedirect('/login');

        $this->post('/login', [
            'username' => 'admin.desa',
            'password' => 'sandi-rahasia',
        ])->assertRedirect('/admin/penduduk');
    }

    public function test_login_dengan_tujuan_alamat_lama_dinormalisasi(): void
    {
        User::factory()->admin()->create([
            'username' => 'admin.desa',
            'password' => Hash::make('sandi-rahasia'),
        ]);

        // Sesi dari sebelum panel pindah bisa menyimpan alamat lama.
        $this->withSession(['url.intended' => url('/penduduk?cari=budi')])
            ->post('/login', [
                'username' => 'admin.desa',
                'password' => 'sandi-rahasia',
            ])->assertRedirect('/admin/penduduk?cari=budi');
    }

    public function test_pengguna_login_yang_membuka_login_diarahkan_ke_admin(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get('/login')
            ->assertRedirect('/admin');
    }

    public function test_beranda_panel_di_admin_dan_logout_dari_admin(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Dashboard'));

        $this->actingAs($admin)->post('/admin/logout')
            ->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_rute_lama_panel_mengalihkan_ke_admin(): void
    {
        // Tamu pun dialihkan ke padanan /admin (bukan langsung login),
        // agar tujuan sesudah login adalah alamat barunya.
        foreach ([
            '/penduduk' => '/admin/penduduk',
            '/penduduk/5/ubah' => '/admin/penduduk/5/ubah',
            '/keluarga/3' => '/admin/keluarga/3',
            '/wilayah' => '/admin/wilayah',
            '/perangkat' => '/admin/perangkat',
            '/surat' => '/admin/surat',
            '/surat/7/cetak' => '/admin/surat/7/cetak',
            // /statistik bukan lagi alamat lama panel: sejak fase 3
            // task 5 ia halaman statistik publik (PublikBerandaTest).
            '/pengaturan/desa' => '/admin/pengaturan/desa',
            '/pengaturan/backup' => '/admin/pengaturan/backup',
            '/konfirmasi-kata-sandi' => '/admin/konfirmasi-kata-sandi',
        ] as $lama => $baru) {
            $this->get($lama)
                ->assertStatus(301)
                ->assertRedirect($baru);
        }

        // Query string ikut terbawa.
        $this->get('/penduduk?cari=budi&halaman=2')
            ->assertStatus(301)
            ->assertRedirect('/admin/penduduk?cari=budi&halaman=2');
    }

    public function test_rute_lama_non_get_mengalihkan_tanpa_mengubah_metode(): void
    {
        $admin = User::factory()->admin()->create();

        // 308 mempertahankan metode dan isi permintaan.
        $this->actingAs($admin)->post('/penduduk', ['nama' => 'Budi'])
            ->assertStatus(308)
            ->assertRedirect('/admin/penduduk');

        $this->actingAs($admin)->post('/logout')
            ->assertStatus(308)
            ->assertRedirect('/admin/logout');
    }

    public function test_nama_rute_panel_tetap_dan_rute_publik_tidak_pindah(): void
    {
        $this->assertSame(url('/admin'), route('beranda'));
        $this->assertSame(url('/admin/penduduk'), route('penduduk.index'));
        $this->assertSame(url('/admin/surat/7/cetak'), route('surat.cetak', 7));
        $this->assertSame(url('/admin/logout'), route('logout'));
        $this->assertSame(
            url('/admin/konfirmasi-kata-sandi'),
            route('password.confirm')
        );

        $this->assertSame(url('/login'), route('login'));
        $this->assertSame(url('/pemulihan-admin'), route('pemulihan-admin'));
        $this->assertSame(url('/install'), route('installer'));
        $this->assertSame(
            url('/verifikasi/abc123'),
            route('verifikasi-surat', 'abc123')
        );
    }

    public function test_navigasi_bawah_panel_hp_dan_lembar_lainnya(): void
    {
        // Permintaan pengguna v0.3.3: panel HP menu bawah ala
        // aplikasi seperti publik, bukan hamburger.
        $layout = file_get_contents(resource_path('js/layouts/AdminLayout.tsx'));

        // Menu utama bawah sesuai izin + Lainnya; label Surat singkat.
        foreach (["labelPendek: 'Surat'", 'utama: true', 'Lainnya', 'lembar-lainnya-panel'] as $penanda) {
            $this->assertStringContainsString($penanda, $layout);
        }
        // Menu tanpa izin tidak tampil: menu dibangun dari izin dan
        // dipisah utama/lainnya, bukan daftar tetap.
        $this->assertStringContainsString("izin.includes('penduduk.lihat')", $layout);
        $this->assertStringContainsString('menu.filter((item) => item.utama)', $layout);
        $this->assertStringContainsString('menu.filter((item) => !item.utama)', $layout);
        // Hamburger lama hilang, sidebar hanya layar lebar.
        $this->assertStringNotContainsString('menu-ponsel', $layout);
        $this->assertStringContainsString('hidden w-64', $layout);
        $this->assertStringContainsString('lg:flex', $layout);
        // Aman notch, ruang bawah isi, tidak ikut cetak.
        $this->assertStringContainsString('safe-area-inset-bottom', $layout);
        $this->assertStringContainsString('print:hidden lg:hidden', $layout);
        $this->assertStringContainsString('print:pb-6', $layout);
    }
}
