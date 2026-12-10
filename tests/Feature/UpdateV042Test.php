<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Update v0.4.1 -> v0.4.2: migrasi indeks Log Aktivitas pada
 * audit_log yang sudah berisi data, tanpa mengubah isinya.
 */
class UpdateV042Test extends TestCase
{
    use RefreshDatabase;

    private function migrasi(): object
    {
        return require database_path(
            'migrations/2026_12_10_060000_tambah_indeks_log_aktivitas.php',
        );
    }

    public function test_indeks_log_aktivitas_ditambah_saat_update_data_utuh(): void
    {
        // Keadaan versi sebelumnya: indeks belum ada, data sudah ada.
        $this->migrasi()->down();
        foreach ([
            'audit_log_aksi_index',
            'audit_log_username_index',
            'audit_log_username_created_at_index',
        ] as $nama) {
            $this->assertFalse(Schema::hasIndex('audit_log', $nama));
        }

        foreach (range(1, 50) as $i) {
            AuditLog::create([
                'username' => 'operator'.($i % 5),
                'aksi' => $i % 2 === 0 ? 'penduduk_diubah' : 'artikel_dibuat',
                'model_type' => 'App\\Models\\Penduduk',
                'model_id' => $i,
                'perubahan' => ['nama' => ['Lama', 'Baru']],
            ]);
        }

        // Jalur update: migrasi berjalan di atas data lama.
        $this->migrasi()->up();

        foreach ([
            'audit_log_aksi_index',
            'audit_log_username_index',
            'audit_log_username_created_at_index',
        ] as $nama) {
            $this->assertTrue(Schema::hasIndex('audit_log', $nama), $nama);
        }
        $this->assertDatabaseCount('audit_log', 50);

        // Migrasi idempoten: update yang diulang tidak gagal.
        $this->migrasi()->up();
        $this->assertDatabaseCount('audit_log', 50);

        // Halaman Log Aktivitas tetap jalan sesudah update.
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)
            ->get('/admin/pengaturan/log-aktivitas?pengguna=operator1')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Pengaturan/LogAktivitas')
                ->where('log.total', 10));

        $this->assertSame('0.5.1', config('awandesa.versi'));
    }

    public function test_distinct_pengguna_memakai_indeks(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('EXPLAIN QUERY PLAN khusus SQLite.');
        }

        $rencana = collect(DB::select(
            'EXPLAIN QUERY PLAN SELECT DISTINCT username FROM audit_log',
        ))->pluck('detail')->implode(' ');

        $this->assertStringContainsString('audit_log_username', $rencana);
    }
}
