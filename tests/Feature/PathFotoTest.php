<?php

namespace Tests\Feature;

use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\PerangkatDesa;
use App\Models\User;
use App\Support\FotoKonten;
use App\Support\FotoPenduduk;
use App\Support\PathFoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Regresi traversal path foto: guard prefix saja dapat dilewati
 * segmen .. (perangkat/foto/../../penduduk/foto/...) sehingga foto
 * penduduk privat terbuka lewat rute publik perangkat, dan hapus
 * dapat menghapus berkas di luar direktori foto. Semua jalur foto
 * memakai validasi bersama PathFoto.
 */
class PathFotoTest extends TestCase
{
    use RefreshDatabase;

    /** Path traversal/backslash/encoded yang menunjuk foto warga. */
    private const TRAVERSAL_PERANGKAT = [
        'perangkat/foto/../../penduduk/foto/warga.jpg',
        'perangkat/foto/..\\..\\penduduk\\foto\\warga.jpg',
        'perangkat/foto/%2e%2e/%2e%2e/penduduk/foto/warga.jpg',
        'perangkat/foto/%252e%252e/%252e%252e/penduduk/foto/warga.jpg',
        'perangkat/foto//../../penduduk/foto/warga.jpg',
        'perangkat/foto/./../../penduduk/foto/warga.jpg',
    ];

    public function test_helper_menolak_traversal_dan_menerima_path_sah(): void
    {
        foreach (self::TRAVERSAL_PERANGKAT as $path) {
            $this->assertFalse(
                PathFoto::sah($path, 'perangkat/foto/'),
                "Path traversal harus ditolak: {$path}",
            );
        }

        $ditolak = [
            null,
            '',
            'perangkat/foto/',
            'perangkat/foto',
            '/perangkat/foto/aktif.jpg',
            'perangkat/foto//aktif.jpg',
            'perangkat/foto/./aktif.jpg',
            'perangkat/foto/aktif.jpg/',
            'penduduk/foto/warga.jpg',
            'perangkat/foto-lain/aktif.jpg',
            "perangkat/foto/aktif.jpg\0.png",
        ];
        foreach ($ditolak as $path) {
            $this->assertFalse(
                PathFoto::sah($path, 'perangkat/foto/'),
                'Path tidak sah harus ditolak: '.var_export($path, true),
            );
        }

        $this->assertTrue(PathFoto::sah('perangkat/foto/aktif.jpg', 'perangkat/foto/'));
        $this->assertTrue(PathFoto::sah(
            'konten/artikel/sampul.jpg',
            ['konten/', 'logo/'],
        ));
        $this->assertTrue(PathFoto::sah('logo/logo-desa.png', ['konten/', 'logo/']));
        $this->assertFalse(PathFoto::sah(
            'konten/../../penduduk/foto/warga.jpg',
            ['konten/', 'logo/'],
        ));
    }

    public function test_rute_publik_dan_tautan_profil_menolak_traversal(): void
    {
        PengaturanDesa::factory()->terpasang()->create();
        Storage::fake('privat');
        Storage::disk('privat')->put('perangkat/foto/aktif.jpg', 'isi-foto-aktif');
        Storage::disk('privat')->put('penduduk/foto/warga.jpg', 'isi-foto-warga-rahasia');

        $sah = PerangkatDesa::factory()->create([
            'nama' => 'Budi Santoso',
            'foto' => 'perangkat/foto/aktif.jpg',
        ]);

        foreach (self::TRAVERSAL_PERANGKAT as $i => $path) {
            $menyimpang = PerangkatDesa::factory()->create([
                'nama' => "Perangkat Menyimpang {$i}",
                'foto' => $path,
            ]);

            $this->get("/profil/perangkat/{$menyimpang->id}/foto")
                ->assertNotFound();
            $this->get('/profil')->assertOk()
                ->assertDontSee("/profil/perangkat/{$menyimpang->id}/foto", false);
        }

        // Path sah tetap ditautkan dan disajikan.
        $this->get('/profil')->assertOk()
            ->assertSee("/profil/perangkat/{$sah->id}/foto", false);
        $foto = $this->get("/profil/perangkat/{$sah->id}/foto")->assertOk();
        $this->assertSame('isi-foto-aktif', $foto->streamedContent());
    }

    public function test_rute_panel_penduduk_dan_perangkat_menolak_traversal(): void
    {
        Storage::fake('privat');
        Storage::disk('privat')->put('perangkat/foto/aktif.jpg', 'isi-foto-aktif');
        Storage::disk('privat')->put('penduduk/foto/warga.jpg', 'isi-foto-warga');

        $admin = User::factory()->admin()->create();

        $pendudukTraversal = Penduduk::factory()->create([
            'foto' => 'penduduk/foto/../../perangkat/foto/aktif.jpg',
        ]);
        $pendudukBackslash = Penduduk::factory()->create([
            'foto' => 'penduduk/foto/..\\..\\perangkat\\foto\\aktif.jpg',
        ]);
        $pendudukSah = Penduduk::factory()->create([
            'foto' => 'penduduk/foto/warga.jpg',
        ]);

        $this->actingAs($admin)
            ->get("/admin/penduduk/{$pendudukTraversal->id}/foto")
            ->assertNotFound();
        $this->actingAs($admin)
            ->get("/admin/penduduk/{$pendudukBackslash->id}/foto")
            ->assertNotFound();
        $this->actingAs($admin)
            ->get("/admin/penduduk/{$pendudukSah->id}/foto")
            ->assertOk();

        $perangkatTraversal = PerangkatDesa::factory()->create([
            'foto' => 'perangkat/foto/../../penduduk/foto/warga.jpg',
        ]);
        $perangkatSah = PerangkatDesa::factory()->create([
            'foto' => 'perangkat/foto/aktif.jpg',
        ]);

        $this->actingAs($admin)
            ->get("/admin/perangkat/{$perangkatTraversal->id}/foto")
            ->assertNotFound();
        $this->actingAs($admin)
            ->get("/admin/perangkat/{$perangkatSah->id}/foto")
            ->assertOk();
    }

    public function test_hapus_foto_penduduk_tidak_menghapus_berkas_lain(): void
    {
        Storage::fake('privat');
        Storage::fake('public');
        foreach (['privat', 'public'] as $disk) {
            Storage::disk($disk)->put('penduduk/foto/warga.jpg', 'isi-warga');
            Storage::disk($disk)->put('konten/artikel/sampul.jpg', 'isi-sampul');
        }

        foreach (self::TRAVERSAL_PERANGKAT as $path) {
            FotoPenduduk::hapus($path);
        }
        // Di luar direktori foto privat juga tidak disentuh.
        FotoPenduduk::hapus('konten/artikel/sampul.jpg');
        FotoPenduduk::hapus('../penduduk/foto/warga.jpg');
        FotoPenduduk::hapus(null);

        foreach (['privat', 'public'] as $disk) {
            Storage::disk($disk)->assertExists('penduduk/foto/warga.jpg');
            Storage::disk($disk)->assertExists('konten/artikel/sampul.jpg');
        }

        // Path sah tetap terhapus dari kedua disk.
        FotoPenduduk::hapus('penduduk/foto/warga.jpg');
        foreach (['privat', 'public'] as $disk) {
            Storage::disk($disk)->assertMissing('penduduk/foto/warga.jpg');
            Storage::disk($disk)->assertExists('konten/artikel/sampul.jpg');
        }
    }

    public function test_foto_konten_menolak_traversal_untuk_url_dan_hapus(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('penduduk/foto/warga.jpg', 'isi-warga');
        Storage::disk('public')->put('konten/artikel/sampul.jpg', 'isi-sampul');

        $traversal = [
            'konten/../../penduduk/foto/warga.jpg',
            'konten/..\\..\\penduduk\\foto\\warga.jpg',
            'konten/%2e%2e/%2e%2e/penduduk/foto/warga.jpg',
            'konten//artikel/sampul.jpg',
            'logo/../penduduk/foto/warga.jpg',
        ];
        foreach ($traversal as $path) {
            $this->assertNull(FotoKonten::url($path), "URL harus null: {$path}");
            FotoKonten::hapus($path);
        }
        Storage::disk('public')->assertExists('penduduk/foto/warga.jpg');
        Storage::disk('public')->assertExists('konten/artikel/sampul.jpg');

        $this->assertNotNull(FotoKonten::url('konten/artikel/sampul.jpg'));
        $this->assertNotNull(FotoKonten::url('logo/logo-desa.png'));
        FotoKonten::hapus('konten/artikel/sampul.jpg');
        Storage::disk('public')->assertMissing('konten/artikel/sampul.jpg');
    }
}
