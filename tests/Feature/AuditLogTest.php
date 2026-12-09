<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Dusun;
use App\Models\PengaturanDesa;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_perubahan_tercatat_di_audit_log(): void
    {
        $user = User::factory()->create();
        $dusun = Dusun::factory()->create();
        Audit::catat($user, 'ubah', $dusun, ['nama' => ['Lama', 'Baru']]);
        $this->assertDatabaseHas('audit_log', ['user_id' => $user->id, 'aksi' => 'ubah']);
    }

    public function test_audit_menyimpan_model_perubahan_dan_konteks_request(): void
    {
        $user = User::factory()->create();
        $dusun = Dusun::factory()->create();

        Audit::catat($user, 'tambah', $dusun, ['nama' => [null, $dusun->nama]]);

        $log = AuditLog::sole();
        $this->assertSame(Dusun::class, $log->model_type);
        $this->assertSame($dusun->id, $log->model_id);
        $this->assertSame(['nama' => [null, $dusun->nama]], $log->perubahan);
        $this->assertNotNull($log->ip);
        $this->assertNotNull($log->created_at);
        $this->assertTrue($log->user->is($user));
        $this->assertTrue($log->model->is($dusun));
    }

    public function test_audit_log_tidak_dapat_diubah_dari_aplikasi(): void
    {
        $log = $this->buatLog();

        $this->expectException(LogicException::class);
        $log->update(['aksi' => 'hapus']);
    }

    public function test_audit_log_tidak_dapat_dihapus_dari_aplikasi(): void
    {
        $log = $this->buatLog();

        $this->expectException(LogicException::class);
        $log->delete();
    }

    public function test_pengaturan_desa_current_membuat_baris_default_sekali(): void
    {
        $pertama = PengaturanDesa::current();
        $kedua = PengaturanDesa::current();

        $this->assertTrue($pertama->is($kedua));
        $this->assertSame(1, PengaturanDesa::count());
        // Nama aplikasi AwanDesa terpisah dari nama desa: belum terpasang,
        // jadi nama desa masih kosong.
        $this->assertNull($pertama->nama_desa);
        $this->assertNull($pertama->terpasang_at);
    }

    public function test_pengaturan_desa_current_mengembalikan_baris_yang_sudah_ada(): void
    {
        $dibuat = PengaturanDesa::factory()->terpasang()->create();

        $this->assertTrue(PengaturanDesa::current()->is($dibuat));
        $this->assertSame(1, PengaturanDesa::count());
    }

    public function test_pengaturan_desa_hanya_satu_baris(): void
    {
        PengaturanDesa::current();

        $this->expectException(LogicException::class);
        PengaturanDesa::factory()->create();
    }

    public function test_factory_pengaturan_desa_state_terpasang(): void
    {
        $pengaturan = PengaturanDesa::factory()->terpasang()->create();

        $this->assertNotNull($pengaturan->nama_desa);
        $this->assertNotNull($pengaturan->terpasang_at);
        $this->assertNotNull($pengaturan->versi_terpasang);
    }

    public function test_wilayah_berjenjang_dusun_rw_rt(): void
    {
        $rt = Rt::factory()->create();

        $this->assertInstanceOf(Rw::class, $rt->rw);
        $this->assertInstanceOf(Dusun::class, $rt->rw->dusun);
        $this->assertTrue($rt->rw->rt->contains($rt));
        $this->assertTrue($rt->rw->dusun->rw->contains($rt->rw));
    }

    public function test_nama_dusun_unik(): void
    {
        Dusun::factory()->create(['nama' => 'Krajan']);

        $this->expectException(QueryException::class);
        Dusun::factory()->create(['nama' => 'Krajan']);
    }

    public function test_nama_rw_unik_dalam_dusunnya_saja(): void
    {
        $dusunA = Dusun::factory()->create();
        $dusunB = Dusun::factory()->create();
        Rw::factory()->create(['dusun_id' => $dusunA->id, 'nama' => '001']);
        // Nama sama di dusun lain boleh.
        Rw::factory()->create(['dusun_id' => $dusunB->id, 'nama' => '001']);

        $this->expectException(QueryException::class);
        Rw::factory()->create(['dusun_id' => $dusunA->id, 'nama' => '001']);
    }

    public function test_nama_rt_unik_dalam_rwnya_saja(): void
    {
        $rwA = Rw::factory()->create();
        $rwB = Rw::factory()->create();
        Rt::factory()->create(['rw_id' => $rwA->id, 'nama' => '001']);
        Rt::factory()->create(['rw_id' => $rwB->id, 'nama' => '001']);

        $this->expectException(QueryException::class);
        Rt::factory()->create(['rw_id' => $rwA->id, 'nama' => '001']);
    }

    public function test_dusun_yang_masih_punya_rw_tidak_bisa_dihapus(): void
    {
        $rw = Rw::factory()->create();

        $this->expectException(QueryException::class);
        $rw->dusun->delete();
    }

    public function test_rw_yang_masih_punya_rt_tidak_bisa_dihapus(): void
    {
        $rt = Rt::factory()->create();

        $this->expectException(QueryException::class);
        $rt->rw->delete();
    }

    public function test_baris_kedua_pengaturan_desa_ditolak_database(): void
    {
        PengaturanDesa::current();

        // Lewat query builder (tanpa guard model) pun harus ditolak
        // constraint unik kolom kunci.
        $this->expectException(QueryException::class);
        DB::table('pengaturan_desa')->insert(['nama_desa' => 'Desa Lain']);
    }

    public function test_audit_mass_update_ditolak(): void
    {
        $this->buatLog();

        $this->expectException(LogicException::class);
        AuditLog::query()->update(['aksi' => 'hapus']);
    }

    public function test_audit_mass_delete_ditolak(): void
    {
        $this->buatLog();

        $this->expectException(LogicException::class);
        AuditLog::query()->delete();
    }

    public function test_audit_mass_force_delete_dan_upsert_ditolak(): void
    {
        $log = $this->buatLog();

        try {
            AuditLog::query()->forceDelete();
            $this->fail('forceDelete massal seharusnya ditolak.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(LogicException::class);
        AuditLog::query()->upsert(
            [['id' => $log->id, 'aksi' => 'hapus']],
            ['id'],
            ['aksi']
        );
    }

    public function test_audit_truncate_ditolak(): void
    {
        $this->buatLog();

        $this->expectException(LogicException::class);
        AuditLog::query()->truncate();
    }

    public function test_audit_ubah_dan_hapus_quietly_ditolak(): void
    {
        $log = $this->buatLog();

        try {
            $log->aksi = 'hapus';
            $log->saveQuietly();
            $this->fail('saveQuietly seharusnya ditolak.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(LogicException::class);
        $log->deleteQuietly();
    }

    public function test_audit_menyimpan_snapshot_username_yang_awet_setelah_akun_dihapus(): void
    {
        $user = User::factory()->create(['name' => 'Admin Desa', 'username' => 'admin.desa']);
        $dusun = Dusun::factory()->create();
        Audit::catat($user, 'tambah', $dusun, []);

        $user->delete();

        $log = AuditLog::sole();
        $this->assertNull($log->user_id);
        $this->assertSame('admin.desa', $log->username);
    }

    private function buatLog(): AuditLog
    {
        $user = User::factory()->create();
        $dusun = Dusun::factory()->create();
        Audit::catat($user, 'ubah', $dusun, ['nama' => ['Lama', 'Baru']]);

        return AuditLog::sole();
    }

    public function test_audit_menyamarkan_kunci_sensitif_di_semua_tingkat(): void
    {
        $user = User::factory()->create();
        $dusun = Dusun::factory()->create();
        Audit::catat($user, 'ubah', $dusun, [
            'nama' => ['Lama', 'Baru'],
            'password' => ['sandi-lama', 'sandi-baru'],
            'token_pemulihan' => [null, 'token-rahasia'],
            'rincian' => ['api_key' => 'kunci-rahasia', 'catatan' => 'aman'],
        ]);

        $perubahan = AuditLog::sole()->perubahan;
        $this->assertSame(['Lama', 'Baru'], $perubahan['nama']);
        $this->assertSame('[disamarkan]', $perubahan['password']);
        $this->assertSame('[disamarkan]', $perubahan['token_pemulihan']);
        $this->assertSame('[disamarkan]', $perubahan['rincian']['api_key']);
        $this->assertSame('aman', $perubahan['rincian']['catatan']);
        $this->assertStringNotContainsString(
            'rahasia',
            (string) json_encode($perubahan),
        );
    }
}
