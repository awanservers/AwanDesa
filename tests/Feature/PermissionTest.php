<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\KatalogIzin;
use Database\Seeders\PeranIzinSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_operator_tanpa_izin_ekspor_ditolak_backend(): void
    {
        $operator = User::factory()->operatorTanpaIzin('penduduk.ekspor')->create();

        $this->actingAs($operator)->get('/admin/penduduk/ekspor')->assertForbidden();
    }

    public function test_operator_dengan_izin_ekspor_diizinkan(): void
    {
        $operator = User::factory()->operatorDenganIzin(['penduduk.ekspor'])->create();

        $this->actingAs($operator)->get('/admin/penduduk/ekspor')->assertOk();
    }

    public function test_admin_punya_semua_izin(): void
    {
        $admin = User::factory()->admin()->create();

        $this->assertTrue($admin->isAdmin());
        foreach (KatalogIzin::semua() as $izin) {
            $this->assertTrue($admin->can($izin), "Admin harus bisa {$izin}");
        }
        $this->actingAs($admin)->get('/admin/penduduk/ekspor')->assertOk();
    }

    public function test_tamu_ditolak_ekspor(): void
    {
        $this->get('/admin/penduduk/ekspor')->assertRedirect('/login');
    }

    public function test_paket_peran_siap_pakai_memberi_izin_modulnya(): void
    {
        $kependudukan = User::factory()->denganPeran('operator-kependudukan')->create();
        $this->assertTrue($kependudukan->can('penduduk.tambah'));
        $this->assertTrue($kependudukan->can('keluarga.lihat'));
        $this->assertFalse($kependudukan->can('akun.lihat'));
        $this->assertFalse($kependudukan->can('backup.buat'));

        $surat = User::factory()->denganPeran('operator-surat')->create();
        $this->assertTrue($surat->can('surat.tambah'));
        $this->assertTrue($surat->can('penduduk.lihat'));
        $this->assertFalse($surat->can('penduduk.hapus'));

        $website = User::factory()->denganPeran('operator-website')->create();
        $this->assertTrue($website->can('statistik.lihat'));
        $this->assertFalse($website->can('penduduk.ekspor'));
    }

    public function test_seeder_peran_izin_idempoten(): void
    {
        $this->seed(PeranIzinSeeder::class);
        $this->seed(PeranIzinSeeder::class);

        $this->assertDatabaseCount('roles', count(KatalogIzin::peran()));
        $this->assertDatabaseCount('permissions', count(KatalogIzin::semua()));
    }

    public function test_halaman_akun_hanya_untuk_admin(): void
    {
        $this->withoutVite();
        $operator = User::factory()->operatorDenganIzin(['akun.lihat'])->create();
        $this->actingAs($operator)->get('/admin/pengaturan/akun')->assertForbidden();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/admin/pengaturan/akun')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengaturan/Akun')
                ->has('akun')
                ->has('katalog')
                ->has('paket'));
    }

    public function test_admin_membuat_akun_operator_dengan_izin_dan_tercatat_audit(): void
    {
        $admin = User::factory()->admin()->create(['username' => 'admin.desa']);

        $this->actingAs($admin)->post('/admin/pengaturan/akun', [
            'name' => 'Operator Satu',
            'username' => 'operator1',
            'email' => null,
            'password' => 'sandi-operator',
            'peran' => 'operator',
            'izin' => ['penduduk.lihat', 'penduduk.tambah'],
            'aktif' => true,
        ])->assertRedirect('/admin/pengaturan/akun');

        $operator = User::where('username', 'operator1')->firstOrFail();
        $this->assertTrue($operator->can('penduduk.tambah'));
        $this->assertFalse($operator->can('penduduk.ekspor'));
        $this->assertDatabaseHas('audit_log', [
            'user_id' => $admin->id,
            'username' => 'admin.desa',
            'aksi' => 'akun_dibuat',
            'model_id' => $operator->id,
        ]);
    }

    public function test_admin_mengubah_peran_izin_dan_menonaktifkan_akun(): void
    {
        $admin = User::factory()->admin()->create();
        $operator = User::factory()->operatorDenganIzin(['penduduk.lihat'])->create([
            'username' => 'operator1',
        ]);

        $this->actingAs($admin)->put("/admin/pengaturan/akun/{$operator->id}", [
            'name' => $operator->name,
            'username' => 'operator1',
            'email' => null,
            'password' => null,
            'peran' => 'operator-surat',
            'izin' => [],
            'aktif' => false,
        ])->assertRedirect('/admin/pengaturan/akun');

        $operator->refresh();
        $this->assertFalse($operator->aktif);
        $this->assertTrue($operator->can('surat.tambah'));
        $this->assertFalse($operator->can('penduduk.tambah'));
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'akun_diubah',
            'model_id' => $operator->id,
        ]);
    }

    public function test_admin_tidak_bisa_menonaktifkan_atau_menurunkan_dirinya_sendiri(): void
    {
        $admin = User::factory()->admin()->create(['username' => 'admin.desa']);

        $this->actingAs($admin)->put("/admin/pengaturan/akun/{$admin->id}", [
            'name' => $admin->name,
            'username' => 'admin.desa',
            'email' => null,
            'password' => null,
            'peran' => 'operator',
            'izin' => [],
            'aktif' => false,
        ])->assertSessionHasErrors();

        $admin->refresh();
        $this->assertTrue($admin->aktif);
        $this->assertTrue($admin->isAdmin());
    }

    public function test_username_harus_unik_dan_izin_harus_dari_katalog(): void
    {
        $admin = User::factory()->admin()->create(['username' => 'admin.desa']);

        $this->actingAs($admin)->post('/admin/pengaturan/akun', [
            'name' => 'Duplikat',
            'username' => 'admin.desa',
            'password' => 'sandi-operator',
            'peran' => 'operator',
            'izin' => ['izin.ngawur'],
            'aktif' => true,
        ])->assertSessionHasErrors(['username', 'izin.0']);
    }

    public function test_operator_ditolak_membuat_dan_mengubah_akun_langsung(): void
    {
        $operator = User::factory()->operatorDenganIzin(['akun.tambah', 'akun.ubah'])->create();
        $target = User::factory()->operator()->create(['username' => 'target1']);

        $this->actingAs($operator)->post('/admin/pengaturan/akun', [
            'name' => 'Sisipan',
            'username' => 'sisipan',
            'password' => 'sandi-sisipan',
            'peran' => 'admin',
            'izin' => [],
            'aktif' => true,
        ])->assertForbidden();

        $this->actingAs($operator)->put("/admin/pengaturan/akun/{$target->id}", [
            'name' => 'Diubah Paksa',
            'username' => 'target1',
            'password' => null,
            'peran' => 'admin',
            'izin' => [],
            'aktif' => true,
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['username' => 'sisipan']);
        $this->assertFalse($target->fresh()->isAdmin());
    }

    public function test_izin_langsung_dikosongkan_saat_peran_admin_dan_akun_khusus_admin(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/pengaturan/akun', [
            'name' => 'Admin Kedua',
            'username' => 'admin.kedua',
            'password' => 'sandi-admin-kedua',
            'peran' => 'admin',
            'izin' => ['penduduk.lihat', 'akun.lihat'],
            'aktif' => true,
        ])->assertRedirect('/admin/pengaturan/akun');
        $this->assertSame(
            [],
            User::where('username', 'admin.kedua')->firstOrFail()
                ->permissions->pluck('name')->all()
        );

        $this->actingAs($admin)->post('/admin/pengaturan/akun', [
            'name' => 'Operator Akun',
            'username' => 'operator.akun',
            'password' => 'sandi-operator',
            'peran' => 'operator',
            'izin' => ['penduduk.lihat', 'akun.lihat', 'akun.ubah'],
            'aktif' => true,
        ])->assertRedirect('/admin/pengaturan/akun');
        $operator = User::where('username', 'operator.akun')->firstOrFail();
        $this->assertSame(['penduduk.lihat'], $operator->permissions->pluck('name')->all());
        $this->assertFalse($operator->can('akun.lihat'));
    }

    public function test_nonaktif_dan_ganti_sandi_oleh_admin_mencabut_sesi_target(): void
    {
        $admin = User::factory()->admin()->create();
        $operator = User::factory()->operator()->create([
            'username' => 'operator1',
            'remember_token' => 'token-remember-lama',
        ]);
        DB::table('sessions')->insert([
            'id' => 'sesi-operator',
            'user_id' => $operator->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'uji',
            'payload' => 'x',
            'last_activity' => time(),
        ]);

        $this->actingAs($admin)->put("/admin/pengaturan/akun/{$operator->id}", [
            'name' => $operator->name,
            'username' => 'operator1',
            'email' => null,
            'password' => 'sandi-baru-operator',
            'peran' => 'operator',
            'izin' => [],
            'aktif' => false,
        ])->assertRedirect('/admin/pengaturan/akun');

        $this->assertDatabaseMissing('sessions', ['id' => 'sesi-operator']);
        $this->assertNotSame('token-remember-lama', $operator->fresh()->remember_token);
    }

    public function test_izin_mati_keluar_dari_katalog_dan_gate_admin_terbatas(): void
    {
        foreach ([
            'keluarga.ekspor', 'keluarga.import', 'wilayah.ekspor',
            'wilayah.import', 'perangkat.ekspor', 'perangkat.import',
        ] as $mati) {
            $this->assertNotContains($mati, KatalogIzin::semua());
        }
        // Surat sudah aktif sejak fase 2; akun/backup/update khusus admin.
        $grup = collect(KatalogIzin::terkelompok())->keyBy('modul');
        $this->assertFalse($grup['surat']['belum_aktif']);
        foreach (['akun', 'backup', 'update'] as $modul) {
            $this->assertTrue($grup[$modul]['khusus_admin']);
        }

        $admin = User::factory()->admin()->create();
        $this->assertTrue($admin->can('penduduk.lihat'));
        $this->assertFalse($admin->can('kemampuan.ngawur'));
        $this->assertFalse($admin->can('keluarga.ekspor'));
        $this->assertFalse($admin->punyaIzin('kemampuan.ngawur'));

        // Sisa izin mati di database dibersihkan sinkronisasi paksa.
        DB::table('permissions')->insert([
            'name' => 'keluarga.ekspor', 'label' => 'Mati',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        KatalogIzin::sinkronkan(paksa: true);
        $this->assertDatabaseMissing('permissions', ['name' => 'keluarga.ekspor']);
        $this->assertSame(
            count(KatalogIzin::semua()),
            DB::table('permissions')->count(),
        );
    }

    public function test_izin_khusus_admin_tidak_diberikan_ke_operator(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post('/admin/pengaturan/akun', [
            'name' => 'Operator Cadangan',
            'username' => 'operator.cadangan',
            'password' => 'sandi-operator',
            'peran' => 'operator',
            'izin' => ['penduduk.lihat', 'backup.buat', 'update.jalankan', 'akun.lihat'],
            'aktif' => true,
        ])->assertRedirect('/admin/pengaturan/akun');

        $operator = User::where('username', 'operator.cadangan')->firstOrFail();
        $this->assertSame(
            ['penduduk.lihat'],
            $operator->permissions->pluck('name')->all(),
        );
    }
}
