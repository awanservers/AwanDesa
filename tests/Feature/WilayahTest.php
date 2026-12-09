<?php

namespace Tests\Feature;

use App\Models\Dusun;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WilayahTest extends TestCase
{
    use RefreshDatabase;

    public function test_izin_wilayah_dicek_per_aksi(): void
    {
        $this->withoutVite();
        $dusun = Dusun::factory()->create();
        $rw = Rw::factory()->create(['dusun_id' => $dusun->id]);
        $rt = Rt::factory()->create(['rw_id' => $rw->id]);

        $this->get('/wilayah')->assertRedirect('/login');

        $tanpaLihat = User::factory()->operatorDenganIzin(['wilayah.tambah'])->create();
        $this->actingAs($tanpaLihat)->get('/wilayah')->assertForbidden();

        $lihatSaja = User::factory()->operatorDenganIzin(['wilayah.lihat'])->create();
        $this->actingAs($lihatSaja)->get('/wilayah')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Wilayah/Index')
                ->has('dusun.0.rw.0.rt', 1)
                ->where('izin.tambah', false)
                ->where('izin.ubah', false)
                ->where('izin.hapus', false));
        $this->actingAs($lihatSaja)->post('/wilayah/dusun', ['nama' => 'Baru'])
            ->assertForbidden();
        $this->actingAs($lihatSaja)->put("/wilayah/dusun/{$dusun->id}", ['nama' => 'Baru'])
            ->assertForbidden();
        $this->actingAs($lihatSaja)->delete("/wilayah/rt/{$rt->id}")
            ->assertForbidden();
    }

    public function test_crud_wilayah_berjenjang_dan_audit(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/wilayah/dusun', ['nama' => '  Krajan  '])
            ->assertRedirect('/wilayah');
        $dusun = Dusun::where('nama', 'Krajan')->firstOrFail();

        $this->actingAs($admin)->post('/wilayah/rw', [
            'dusun_id' => $dusun->id, 'nama' => ' 001 ',
        ])->assertRedirect('/wilayah');
        $rw = Rw::where('nama', '001')->firstOrFail();

        $this->actingAs($admin)->post('/wilayah/rt', [
            'rw_id' => $rw->id, 'nama' => ' 002 ',
        ])->assertRedirect('/wilayah');
        $rt = Rt::where('nama', '002')->firstOrFail();

        $this->actingAs($admin)->put("/wilayah/rt/{$rt->id}", [
            'rw_id' => $rw->id, 'nama' => '003',
        ])->assertRedirect('/wilayah');
        $this->assertSame('003', $rt->fresh()->nama);

        $this->actingAs($admin)->delete("/wilayah/rt/{$rt->id}")
            ->assertRedirect('/wilayah');
        $this->assertDatabaseMissing('rt', ['id' => $rt->id]);

        foreach (['dusun_dibuat', 'rw_dibuat', 'rt_dibuat', 'rt_diubah', 'rt_dihapus'] as $aksi) {
            $this->assertDatabaseHas('audit_log', ['aksi' => $aksi, 'user_id' => $admin->id]);
        }
    }

    public function test_nama_unik_dalam_induk_tanpa_membedakan_huruf_dan_spasi_tepi(): void
    {
        $admin = User::factory()->admin()->create();
        $dusun = Dusun::factory()->create(['nama' => 'Krajan']);
        $dusunLain = Dusun::factory()->create(['nama' => 'Pesisir']);
        $rw = Rw::factory()->create(['dusun_id' => $dusun->id, 'nama' => '001']);
        Rw::factory()->create(['dusun_id' => $dusun->id, 'nama' => '002']);
        $rt = Rt::factory()->create(['rw_id' => $rw->id, 'nama' => '001']);

        $this->actingAs($admin)->post('/wilayah/dusun', ['nama' => ' krajan '])
            ->assertSessionHasErrors('nama');
        $this->actingAs($admin)->post('/wilayah/rw', [
            'dusun_id' => $dusun->id, 'nama' => ' 001 ',
        ])->assertSessionHasErrors('nama');
        $this->actingAs($admin)->post('/wilayah/rt', [
            'rw_id' => $rw->id, 'nama' => '001',
        ])->assertSessionHasErrors('nama');

        // Nama sama di induk berbeda diperbolehkan.
        $this->actingAs($admin)->post('/wilayah/rw', [
            'dusun_id' => $dusunLain->id, 'nama' => '001',
        ])->assertRedirect('/wilayah')->assertSessionHasNoErrors();

        // Mengubah ke nama sendiri (beda huruf) diperbolehkan, ke nama
        // saudara dalam induk yang sama ditolak.
        $this->actingAs($admin)->put("/wilayah/dusun/{$dusun->id}", ['nama' => 'KRAJAN'])
            ->assertRedirect('/wilayah')->assertSessionHasNoErrors();
        $rwLain = Rw::where('nama', '002')->firstOrFail();
        $this->actingAs($admin)->put("/wilayah/rw/{$rwLain->id}", [
            'dusun_id' => $dusun->id, 'nama' => '001',
        ])->assertSessionHasErrors('nama');
        $this->assertSame('001', $rt->fresh()->nama);
    }

    public function test_validasi_panjang_dan_induk_wilayah(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/wilayah/dusun', ['nama' => str_repeat('a', 101)])
            ->assertSessionHasErrors('nama');
        $this->actingAs($admin)->post('/wilayah/rw', ['dusun_id' => 999, 'nama' => str_repeat('1', 51)])
            ->assertSessionHasErrors(['dusun_id', 'nama']);
        $this->actingAs($admin)->post('/wilayah/rt', ['nama' => '001'])
            ->assertSessionHasErrors('rw_id');
    }

    public function test_wilayah_beranak_tidak_dapat_dihapus(): void
    {
        $admin = User::factory()->admin()->create();
        $dusun = Dusun::factory()->create();
        $rw = Rw::factory()->create(['dusun_id' => $dusun->id]);
        Rt::factory()->create(['rw_id' => $rw->id]);

        $this->actingAs($admin)->delete("/wilayah/dusun/{$dusun->id}")
            ->assertSessionHasErrors('wilayah');
        $this->actingAs($admin)->delete("/wilayah/rw/{$rw->id}")
            ->assertSessionHasErrors('wilayah');

        $this->assertDatabaseHas('dusun', ['id' => $dusun->id]);
        $this->assertDatabaseHas('rw', ['id' => $rw->id]);
    }

    public function test_nama_normalisasi_tersimpan_dan_unik_di_database(): void
    {
        $dusun = Dusun::factory()->create(['nama' => ' Krajan ']);
        $this->assertSame('Krajan', $dusun->nama);
        $this->assertSame('krajan', $dusun->nama_normalisasi);

        // Indeks unik normalisasi menolak duplikat beda huruf walau
        // pemeriksaan aplikasi dilewati (race dua penyimpanan).
        $this->expectException(QueryException::class);
        DB::table('dusun')->insert([
            'nama' => 'KRAJAN',
            'nama_normalisasi' => 'krajan',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_migrasi_normalisasi_mengisi_data_lama(): void
    {
        $path = 'database/migrations/2026_12_09_100000_tambah_nama_normalisasi_wilayah_dan_versi_pengaturan.php';
        Artisan::call('migrate:rollback', ['--path' => $path, '--force' => true]);
        DB::table('dusun')->insert([
            'nama' => ' Krajan ',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Artisan::call('migrate', ['--path' => $path, '--force' => true]);

        $this->assertSame('krajan', DB::table('dusun')->value('nama_normalisasi'));
    }

    public function test_audit_wilayah_atomik_dengan_perubahannya(): void
    {
        $admin = User::factory()->admin()->create();
        $rt = Rt::factory()->create();
        DB::statement(
            'CREATE TRIGGER gagal_audit BEFORE INSERT ON audit_log '.
            "BEGIN SELECT RAISE(ABORT, 'audit gagal'); END"
        );

        $this->withoutExceptionHandling();
        try {
            $this->actingAs($admin)->post('/wilayah/dusun', ['nama' => 'Atomik']);
            $this->fail('Pembuatan dusun seharusnya gagal bersama auditnya.');
        } catch (QueryException) {
            $this->assertDatabaseMissing('dusun', ['nama' => 'Atomik']);
        }

        try {
            $this->actingAs($admin)->delete("/wilayah/rt/{$rt->id}");
            $this->fail('Penghapusan RT seharusnya gagal bersama auditnya.');
        } catch (QueryException) {
            $this->assertDatabaseHas('rt', ['id' => $rt->id]);
        }
    }

    public function test_rw_dan_rt_dapat_pindah_induk(): void
    {
        $admin = User::factory()->admin()->create();
        $dusunA = Dusun::factory()->create(['nama' => 'Krajan']);
        $dusunB = Dusun::factory()->create(['nama' => 'Pesisir']);
        $rw = Rw::factory()->create(['dusun_id' => $dusunA->id, 'nama' => '001']);
        $rwLain = Rw::factory()->create(['dusun_id' => $dusunB->id, 'nama' => '002']);
        $rt = Rt::factory()->create(['rw_id' => $rw->id, 'nama' => '001']);

        $this->actingAs($admin)->put("/wilayah/rw/{$rw->id}", [
            'dusun_id' => $dusunB->id, 'nama' => '001',
        ])->assertRedirect('/wilayah')->assertSessionHasNoErrors();
        $this->assertSame($dusunB->id, $rw->fresh()->dusun_id);

        $this->actingAs($admin)->put("/wilayah/rt/{$rt->id}", [
            'rw_id' => $rwLain->id, 'nama' => '001',
        ])->assertRedirect('/wilayah')->assertSessionHasNoErrors();
        $this->assertSame($rwLain->id, $rt->fresh()->rw_id);
        $this->assertDatabaseHas('audit_log', ['aksi' => 'rw_diubah', 'model_id' => $rw->id]);
        $this->assertDatabaseHas('audit_log', ['aksi' => 'rt_diubah', 'model_id' => $rt->id]);
    }

    public function test_induk_hilang_saat_menyimpan_jadi_galat_validasi(): void
    {
        $admin = User::factory()->admin()->create();
        $dusun = Dusun::factory()->create();
        // Simulasikan induk dihapus bersamaan setelah validasi exists:
        // dusun hilang tepat sebelum baris RW disisipkan.
        Rw::creating(function () use ($dusun): void {
            Dusun::whereKey($dusun->id)->delete();
        });

        $this->actingAs($admin)->post('/wilayah/rw', [
            'dusun_id' => $dusun->id, 'nama' => '001',
        ])->assertSessionHasErrors('dusun_id');

        $this->assertDatabaseMissing('rw', ['nama' => '001']);
    }

    public function test_rt_tidak_dapat_dihapus_bila_masih_ada_penduduk(): void
    {
        // Tabel penduduk dibangun Task 7; guard harus aktif begitu
        // tabel dan kolom rt_id-nya ada.
        Schema::create('penduduk', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('rt_id')->nullable();
        });
        $rt = Rt::factory()->create();
        DB::table('penduduk')->insert(['rt_id' => $rt->id]);

        $this->actingAs(User::factory()->admin()->create())
            ->delete("/wilayah/rt/{$rt->id}")->assertSessionHasErrors('wilayah');

        $this->assertDatabaseHas('rt', ['id' => $rt->id]);
    }
}
