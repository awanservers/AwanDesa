<?php

namespace Tests\Feature;

use App\Models\AsetDesa;
use App\Models\AuditLog;
use App\Models\Pengaduan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Halaman Log Aktivitas (v0.4.1): khusus administrator, hanya
 * baca, cari dan saring per pengguna/modul/rentang tanggal,
 * nilai sensitif disamarkan, tanpa rute ubah/hapus.
 */
class LogAktivitasTest extends TestCase
{
    use RefreshDatabase;

    private function catat(array $atribut = []): AuditLog
    {
        return AuditLog::create(array_merge([
            'user_id' => null,
            'username' => 'andrew',
            'aksi' => 'penduduk_diubah',
            'model_type' => 'App\\Models\\Penduduk',
            'model_id' => 7,
            'perubahan' => ['nama' => ['Budi', 'Budi Santoso']],
            'ip' => '203.0.113.9',
            'user_agent' => 'uji',
        ], $atribut));
    }

    public function test_hanya_administrator_yang_bisa_melihat(): void
    {
        $this->withoutVite();
        $this->catat();

        $this->get('/admin/pengaturan/log-aktivitas')
            ->assertRedirect('/login');

        $operator = User::factory()->operatorDenganIzin([
            'pengaturan.lihat', 'pengaturan.ubah',
        ])->create();
        $this->actingAs($operator)
            ->get('/admin/pengaturan/log-aktivitas')
            ->assertForbidden();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)
            ->get('/admin/pengaturan/log-aktivitas')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengaturan/LogAktivitas')
                ->where('log.total', 1)
                // Satu kalimat manusia, tanpa nama model/kolom.
                ->where('log.data.0.ringkasan', 'Andrew mengubah Budi Santoso')
                ->where('log.data.0.teknis', 'Penduduk #7'));
    }

    public function test_cari_dan_saring_pengguna_modul_rentang_tanggal(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $this->catat();
        $this->catat([
            'username' => 'siti',
            'aksi' => 'pengaduan_dihapus',
            'model_type' => Pengaduan::class,
            'model_id' => 3,
            'perubahan' => ['status' => ['baru', null]],
        ]);
        // Catatan lama di luar rentang uji.
        $lama = $this->catat(['username' => 'lama']);
        DB::table('audit_log')->where('id', $lama->id)
            ->update(['created_at' => now()->subDays(30)]);

        $total = fn (string $query) => $this->actingAs($admin)
            ->get('/admin/pengaturan/log-aktivitas'.$query)
            ->assertOk()
            ->viewData('page')['props']['log']['total'];

        $this->assertSame(3, $total(''));
        $this->assertSame(1, $total('?pengguna=siti'));
        $this->assertSame(1, $total('?modul=pengaduan'));
        $this->assertSame(2, $total('?modul=penduduk'));
        $this->assertSame(1, $total('?q=pengaduan_dihapus'));
        $hariIni = now('Asia/Jakarta')->toDateString();
        $this->assertSame(2, $total("?dari={$hariIni}&sampai={$hariIni}"));
        $this->assertSame(0, $total('?dari=2020-01-01&sampai=2020-01-31'));
        // Nilai saring tidak dikenal dibuang, bukan error.
        $this->assertSame(3, $total('?modul=acak&dari=bukan-tanggal'));
    }

    public function test_nilai_sensitif_disamarkan_di_detail(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $this->catat([
            'perubahan' => [
                'nama' => ['Budi', 'Budi Santoso'],
                'nik' => ['3510010101900001', '3510010101900002'],
                'password' => ['lama-rahasia', 'baru-rahasia'],
                'telepon' => ['081200000001', '081200000002'],
            ],
        ]);

        $respons = $this->actingAs($admin)
            ->get('/admin/pengaturan/log-aktivitas')
            ->assertOk();
        $perubahan = $respons->viewData('page')['props']['log']['data'][0]['perubahan'];

        $this->assertSame(['Budi', 'Budi Santoso'], $perubahan['Nama']);
        $this->assertSame('[disamarkan]', $perubahan['Nik']);
        $this->assertSame('[disamarkan]', $perubahan['Password']);
        $this->assertSame('[disamarkan]', $perubahan['Telepon']);
        $respons->assertDontSee('3510010101900001')
            ->assertDontSee('baru-rahasia');
    }

    public function test_tidak_ada_rute_ubah_atau_hapus_log(): void
    {
        $admin = User::factory()->admin()->create();
        $log = $this->catat();

        // 404/405 sama-sama berarti rute ubah/hapus tidak ada.
        $this->actingAs($admin)
            ->put("/admin/pengaturan/log-aktivitas/{$log->id}", [])
            ->assertStatus(405);
        $this->actingAs($admin)
            ->delete("/admin/pengaturan/log-aktivitas/{$log->id}")
            ->assertStatus(405);
        $this->actingAs($admin)
            ->post('/admin/pengaturan/log-aktivitas', [])
            ->assertMethodNotAllowed();

        $this->assertDatabaseHas('audit_log', ['id' => $log->id]);
    }

    public function test_ringkasan_bahasa_manusia_tanpa_teknis(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create(['name' => 'Andrew Putra']);
        $aset = AsetDesa::factory()->create([
            'nama' => 'Genset Balai Desa',
        ]);
        $this->catat([
            'user_id' => $admin->id,
            'aksi' => 'inventaris_dikembalikan',
            'model_type' => AsetDesa::class,
            'model_id' => $aset->id,
            'perubahan' => [
                'kode' => [$aset->kode, $aset->kode],
                'nama_peminjam' => ['Budi', 'Budi'],
            ],
        ]);
        $this->catat([
            'user_id' => $admin->id,
            'aksi' => 'backup.buat',
            'model_type' => 'App\\Models\\PengaturanDesa',
            'model_id' => 1,
            'perubahan' => [],
        ]);

        $data = $this->actingAs($admin)
            ->get('/admin/pengaturan/log-aktivitas')
            ->assertOk()
            ->viewData('page')['props']['log']['data'];

        $ringkasan = array_column($data, 'ringkasan');
        $this->assertContains(
            'Andrew Putra mengembalikan Genset Balai Desa', $ringkasan);
        $this->assertContains('Andrew Putra membuat backup', $ringkasan);
        foreach ($ringkasan as $kalimat) {
            $this->assertStringNotContainsString('AsetDesa', $kalimat);
            $this->assertStringNotContainsString('_', $kalimat);
        }
        // Label bidang detail bahasa manusia.
        $detail = collect($data)->firstWhere(
            'ringkasan', 'Andrew Putra mengembalikan Genset Balai Desa');
        $this->assertArrayHasKey('Nama peminjam', $detail['perubahan']);
        // Filter Bagian label manusia, bukan nilai teknis aksi.
        $modul = $this->actingAs($admin)
            ->get('/admin/pengaturan/log-aktivitas')
            ->viewData('page')['props']['modul'];
        $label = array_column($modul, 'label');
        $this->assertContains('Backup & Restore', $label);
        $this->assertContains('Inventaris Aset', $label);
        foreach ($label as $satu) {
            $this->assertStringNotContainsString('.', $satu);
            $this->assertStringNotContainsString('_', $satu);
        }
    }
}
