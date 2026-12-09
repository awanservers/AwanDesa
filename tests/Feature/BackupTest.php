<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\JenisSurat;
use App\Models\KategoriReferensi;
use App\Models\PengaturanDesa;
use App\Models\Permission;
use App\Models\User;
use App\Services\BackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use ZipArchive;

class BackupTest extends TestCase
{
    use RefreshDatabase;

    private string $akar;

    public function actingAs($user, $guard = null)
    {
        return parent::actingAs($user, $guard)
            ->withSession(['auth.password_confirmed_at' => time()]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->akar = sys_get_temp_dir().'/awandesa-backup-'.uniqid();
        foreach (['privat', 'publik', 'backup'] as $d) {
            File::ensureDirectoryExists("{$this->akar}/{$d}");
        }
        config([
            'awandesa.backup_path' => "{$this->akar}/backup",
            'awandesa.privat_path' => "{$this->akar}/privat",
            'awandesa.publik_path' => "{$this->akar}/publik",
            'awandesa.backup_baris_per_potongan' => 2,
        ]);
        PengaturanDesa::factory()->terpasang()->create(['nama_desa' => 'Sukamaju']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->akar);
        parent::tearDown();
    }

    /** Jalankan backup lewat service sampai selesai; kembalikan nama berkas. */
    private function buatBackup(string $jenis = 'manual', string $sandi = 'sandi-rahasia-123'): string
    {
        $service = app(BackupService::class);
        $id = $service->mulai($jenis, auth()->user(), $sandi);
        for ($i = 0; $i < 200; $i++) {
            $hasil = $service->potongan($id, $sandi, auth()->user());
            if ($hasil['selesai']) {
                return $hasil['nama'];
            }
        }
        $this->fail('Backup tidak selesai');
    }

    private function unggahan(string $path, string $nama = 'paket.zip'): UploadedFile
    {
        return new UploadedFile($path, $nama, 'application/zip', null, true);
    }

    public function test_tamu_dan_operator_ditolak(): void
    {
        $this->get('/pengaturan/backup')->assertRedirect('/login');
        $operator = User::factory()->operator()->create();
        $this->actingAs($operator)->get('/pengaturan/backup')->assertForbidden();
        $this->actingAs($operator)->post('/pengaturan/backup', [])->assertForbidden();
        $this->actingAs($operator)->get('/pengaturan/update')->assertForbidden();
        $this->actingAs($operator)->post('/pengaturan/update', [])->assertForbidden();
    }

    public function test_backup_berantai_terenkripsi_berisi_database_dan_foto_privat_tanpa_env(): void
    {
        File::ensureDirectoryExists("{$this->akar}/privat/foto-penduduk");
        File::put("{$this->akar}/privat/foto-penduduk/1.jpg", 'isi-foto');
        File::put("{$this->akar}/privat/.env", 'APP_KEY=rahasia');
        $admin = User::factory()->admin()->create();
        $this->withoutVite();

        $this->actingAs($admin)->get('/pengaturan/backup')
            ->assertOk()->assertInertia(fn ($p) => $p->component('Pengaturan/Backup'));

        $this->actingAs($admin)->post('/pengaturan/backup', [
            'kata_sandi' => 'sandi-rahasia-123',
            'kata_sandi_confirmation' => 'sandi-rahasia-123',
            'jenis' => 'manual',
        ])->assertRedirect()->assertSessionHasNoErrors();

        // Rantai potongan lewat HTTP sampai selesai (baris per potongan kecil).
        $nama = null;
        for ($i = 0; $i < 200 && $nama === null; $i++) {
            $pekerjaan = app(BackupService::class)->pekerjaanAktif();
            $this->assertNotNull($pekerjaan, 'Pekerjaan backup hilang di tengah jalan');
            $this->actingAs($admin)->post("/pengaturan/backup/{$pekerjaan['id']}/potongan", [
                'kata_sandi' => 'sandi-rahasia-123',
            ])->assertRedirect()->assertSessionHasNoErrors();
            $daftar = app(BackupService::class)->daftar();
            $nama = $daftar[0]['nama'] ?? null;
        }
        $this->assertNotNull($nama);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open("{$this->akar}/backup/{$nama}"));
        $namaEntri = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $namaEntri[] = $stat['name'];
            $this->assertNotSame(0, $stat['encryption_method'], "Entri {$stat['name']} tidak terenkripsi");
        }
        $this->assertContains('manifest.json', $namaEntri);
        $this->assertContains('database/pengaturan_desa.json', $namaEntri);
        // Tabel surat fase 2 ikut terbackup.
        foreach ([
            'jenis_surat', 'surat', 'penghitung_nomor_surat',
            'jenis_surat_baku_terhapus',
        ] as $tabelSurat) {
            $this->assertContains("database/{$tabelSurat}.json", $namaEntri);
        }
        $this->assertContains('berkas/privat/foto-penduduk/1.jpg', $namaEntri);
        foreach ($namaEntri as $entri) {
            $this->assertStringNotContainsString('.env', $entri);
        }
        // Tanpa kata sandi isi tidak terbaca; dengan kata sandi manifest valid.
        $this->assertFalse($zip->getFromName('manifest.json'));
        $zip->setPassword('sandi-rahasia-123');
        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
        $this->assertSame('backup', $manifest['jenis']);
        $this->assertSame(config('awandesa.versi'), $manifest['versi_app']);
        foreach ([
            'jenis_surat', 'surat', 'penghitung_nomor_surat',
            'jenis_surat_baku_terhapus',
        ] as $tabelSurat) {
            $this->assertContains($tabelSurat, $manifest['tabel']);
        }
        foreach ($manifest['berkas'] as $entri => $checksum) {
            $this->assertSame($checksum, hash('sha256', (string) $zip->getFromName($entri)), $entri);
        }
        $zip->close();
        $this->assertDatabaseHas('audit_log', ['aksi' => 'backup.buat']);
    }

    public function test_unduh_hanya_admin_dan_tercatat_audit(): void
    {
        $nama = $this->buatBackup();
        $admin = User::factory()->admin()->create();
        $operator = User::factory()->operator()->create();

        $this->actingAs($operator)->get("/pengaturan/backup/{$nama}/unduh")->assertForbidden();
        $this->actingAs($admin)->get("/pengaturan/backup/{$nama}/unduh")
            ->assertOk()->assertDownload($nama);
        $this->assertDatabaseHas('audit_log', ['aksi' => 'backup.unduh']);
        $this->actingAs($admin)->get('/pengaturan/backup/..%2F.env/unduh')->assertNotFound();
    }

    public function test_restore_mengembalikan_data_dan_foto_setelah_backup_pengaman(): void
    {
        File::ensureDirectoryExists("{$this->akar}/privat/foto-penduduk");
        File::put("{$this->akar}/privat/foto-penduduk/1.jpg", 'foto-asli');
        $admin = User::factory()->admin()->create();
        $nama = $this->buatBackup();

        PengaturanDesa::current()->update(['nama_desa' => 'Berubah']);
        File::put("{$this->akar}/privat/foto-penduduk/1.jpg", 'foto-rusak');
        $pengaman = $this->buatBackup('pengaman', 'sandi-pengaman-123');

        $this->actingAs($admin)->post('/pengaturan/backup/restore', [
            'paket' => $this->unggahan("{$this->akar}/backup/{$nama}"),
            'kata_sandi' => 'sandi-rahasia-123',
            'konfirmasi' => 'PULIHKAN',
            'backup_pengaman' => $pengaman,
        ])->assertRedirect('/login')->assertSessionHasNoErrors();

        $this->assertSame('Sukamaju', PengaturanDesa::current()->nama_desa);
        $this->assertSame('foto-asli', File::get("{$this->akar}/privat/foto-penduduk/1.jpg"));
        $this->assertDatabaseHas('audit_log', ['aksi' => 'backup.restore']);
    }

    public function test_restore_ditolak_tanpa_konfirmasi_kuat_atau_backup_pengaman(): void
    {
        $admin = User::factory()->admin()->create();
        $nama = $this->buatBackup();
        PengaturanDesa::current()->update(['nama_desa' => 'Berubah']);

        foreach ([
            ['konfirmasi' => 'ya', 'backup_pengaman' => $nama],
            ['konfirmasi' => 'PULIHKAN', 'backup_pengaman' => ''],
            // Backup manual bukan backup pengaman segar.
            ['konfirmasi' => 'PULIHKAN', 'backup_pengaman' => $nama],
        ] as $kasus) {
            $this->actingAs($admin)->post('/pengaturan/backup/restore', [
                'paket' => $this->unggahan("{$this->akar}/backup/{$nama}"),
                'kata_sandi' => 'sandi-rahasia-123',
                ...$kasus,
            ])->assertSessionHasErrors();
            $this->assertSame('Berubah', PengaturanDesa::current()->nama_desa);
        }
    }

    public function test_restore_kata_sandi_salah_dan_checksum_rusak_tidak_merusak_data(): void
    {
        $admin = User::factory()->admin()->create();
        $nama = $this->buatBackup();
        $pengaman = $this->buatBackup('pengaman', 'sandi-pengaman-123');
        PengaturanDesa::current()->update(['nama_desa' => 'Berubah']);

        $this->actingAs($admin)->post('/pengaturan/backup/restore', [
            'paket' => $this->unggahan("{$this->akar}/backup/{$nama}"),
            'kata_sandi' => 'sandi-salah-sekali',
            'konfirmasi' => 'PULIHKAN',
            'backup_pengaman' => $pengaman,
        ])->assertSessionHasErrors('paket');
        $this->assertSame('Berubah', PengaturanDesa::current()->nama_desa);

        // Paket dengan checksum manifest yang tidak cocok.
        $rusak = "{$this->akar}/rusak.zip";
        $zip = new ZipArchive;
        $zip->open($rusak, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('database/pengaturan_desa.json', '[]');
        $zip->addFromString('manifest.json', json_encode([
            'jenis' => 'backup', 'versi_app' => config('awandesa.versi'),
            'berkas' => ['database/pengaturan_desa.json' => str_repeat('0', 64)],
        ]));
        $zip->close();
        $this->actingAs($admin)->post('/pengaturan/backup/restore', [
            'paket' => $this->unggahan($rusak),
            'kata_sandi' => 'sandi-rahasia-123',
            'konfirmasi' => 'PULIHKAN',
            'backup_pengaman' => $pengaman,
        ])->assertSessionHasErrors('paket');
        $this->assertSame('Berubah', PengaturanDesa::current()->nama_desa);
    }

    public function test_restore_zip_slip_dan_bom_ditolak(): void
    {
        $admin = User::factory()->admin()->create();
        $pengaman = $this->buatBackup('pengaman', 'sandi-pengaman-123');

        foreach (['../jahat.txt', '/absolut.txt', 'berkas/privat/../../jahat.txt'] as $entriJahat) {
            $path = "{$this->akar}/slip.zip";
            $zip = new ZipArchive;
            $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $zip->addFromString($entriJahat, 'jahat');
            $zip->addFromString('manifest.json', json_encode([
                'jenis' => 'backup', 'versi_app' => config('awandesa.versi'),
                'berkas' => [$entriJahat => hash('sha256', 'jahat')],
            ]));
            $zip->close();
            $this->actingAs($admin)->post('/pengaturan/backup/restore', [
                'paket' => $this->unggahan($path),
                'kata_sandi' => 'sandi-rahasia-123',
                'konfirmasi' => 'PULIHKAN',
                'backup_pengaman' => $pengaman,
            ])->assertSessionHasErrors('paket');
            $this->assertFileDoesNotExist("{$this->akar}/jahat.txt");
        }

        config(['awandesa.backup_maks_total_byte' => 1024]);
        $path = "{$this->akar}/bom.zip";
        $isi = str_repeat('A', 100000);
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('berkas/privat/besar.bin', $isi);
        $zip->addFromString('manifest.json', json_encode([
            'jenis' => 'backup', 'versi_app' => config('awandesa.versi'),
            'berkas' => ['berkas/privat/besar.bin' => hash('sha256', $isi)],
        ]));
        $zip->close();
        $this->actingAs($admin)->post('/pengaturan/backup/restore', [
            'paket' => $this->unggahan($path),
            'kata_sandi' => 'sandi-rahasia-123',
            'konfirmasi' => 'PULIHKAN',
            'backup_pengaman' => $pengaman,
        ])->assertSessionHasErrors('paket');
    }

    public function test_retensi_backup_dibatasi(): void
    {
        config(['awandesa.backup_retensi' => 3]);
        for ($i = 0; $i < 5; $i++) {
            $this->buatBackup();
        }
        $this->assertCount(3, app(BackupService::class)->daftar());
        $this->assertCount(3, File::glob("{$this->akar}/backup/*.zip"));
    }

    public function test_audit_tidak_mencatat_kata_sandi(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $this->buatBackup();
        foreach (AuditLog::all() as $log) {
            $this->assertStringNotContainsString('sandi-rahasia', json_encode($log->perubahan));
        }
    }

    public function test_restore_berkas_berbahaya_ditolak(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $admin = User::factory()->admin()->create();
        $pengaman = $this->buatBackup('pengaman', 'sandi-pengaman-123');
        // Paket lengkap dari backup asli, ditambah satu entri berbahaya.
        $asli = $this->buatBackup();
        foreach ([
            'berkas/publik/jahat.php', 'berkas/publik/.htaccess',
            'berkas/publik/logo/.tersembunyi.png', 'berkas/privat/jahat.php',
            'berkas/privat/foto-penduduk/.htaccess', 'berkas/publik/arsip.zip',
            'berkas/privat//ganda.jpg',
        ] as $entri) {
            $path = "{$this->akar}/berbahaya.zip";
            copy("{$this->akar}/backup/{$asli}", $path);
            $zip = new ZipArchive;
            $zip->open($path);
            $zip->setPassword('sandi-rahasia-123');
            $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
            $manifest['berkas'][$entri] = hash('sha256', 'jahat');
            $zip->addFromString($entri, 'jahat');
            $zip->setEncryptionName($entri, ZipArchive::EM_AES_256, 'sandi-rahasia-123');
            $zip->addFromString('manifest.json', json_encode($manifest));
            $zip->setEncryptionName('manifest.json', ZipArchive::EM_AES_256, 'sandi-rahasia-123');
            $zip->close();
            $this->actingAs($admin)->post('/pengaturan/backup/restore', [
                'paket' => $this->unggahan($path),
                'kata_sandi' => 'sandi-rahasia-123',
                'konfirmasi' => 'PULIHKAN',
                'backup_pengaman' => $pengaman,
            ]);
            $this->assertTrue(
                session()->has('errors'), "Entri {$entri} tidak ditolak"
            );
            $this->assertFileDoesNotExist("{$this->akar}/publik/jahat.php");
            $this->assertFileDoesNotExist("{$this->akar}/privat/jahat.php");
        }
    }

    public function test_restore_paket_tidak_lengkap_ditolak(): void
    {
        $admin = User::factory()->admin()->create();
        $pengaman = $this->buatBackup('pengaman', 'sandi-pengaman-123');
        PengaturanDesa::current()->update(['nama_desa' => 'Berubah']);
        // Semua tabel kecuali users: tidak lengkap, wajib ditolak.
        $path = "{$this->akar}/tidak-lengkap.zip";
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $berkas = [];
        foreach (Schema::getTables() as $tabel) {
            if (in_array($tabel['name'], ['users', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens'], true) || str_starts_with($tabel['name'], 'sqlite_')) {
                continue;
            }
            $entri = "database/{$tabel['name']}.json";
            $zip->addFromString($entri, '');
            $berkas[$entri] = hash('sha256', '');
        }
        $zip->addFromString('manifest.json', json_encode([
            'jenis' => 'backup', 'versi_app' => config('awandesa.versi'), 'berkas' => $berkas,
        ]));
        $zip->close();
        $this->actingAs($admin)->post('/pengaturan/backup/restore', [
            'paket' => $this->unggahan($path),
            'kata_sandi' => 'sandi-rahasia-123',
            'konfirmasi' => 'PULIHKAN',
            'backup_pengaman' => $pengaman,
        ])->assertSessionHasErrors('paket');
        $this->assertSame('Berubah', PengaturanDesa::current()->nama_desa);
    }

    public function test_migrasi_restore_gagal_mengembalikan_data_dan_berkas(): void
    {
        File::ensureDirectoryExists("{$this->akar}/privat/foto-penduduk");
        File::put("{$this->akar}/privat/foto-penduduk/1.jpg", 'foto-asli');
        $admin = User::factory()->admin()->create();
        $nama = $this->buatBackup();
        PengaturanDesa::current()->update(['nama_desa' => 'Berubah']);
        File::put("{$this->akar}/privat/foto-penduduk/1.jpg", 'foto-sekarang');
        Schema::create('fitur_baru', function ($t) {
            $t->id();
            $t->string('nama');
        });
        DB::table('fitur_baru')->insert(['nama' => 'data-baru']);
        $pengaman = $this->buatBackup('pengaman', 'sandi-pengaman-123');
        $this->app->instance(BackupService::class, new BackupService(
            migrator: fn () => throw new \RuntimeException('migrasi meledak'),
        ));

        $this->actingAs($admin)->post('/pengaturan/backup/restore', [
            'paket' => $this->unggahan("{$this->akar}/backup/{$nama}"),
            'kata_sandi' => 'sandi-rahasia-123',
            'konfirmasi' => 'PULIHKAN',
            'backup_pengaman' => $pengaman,
        ])->assertSessionHasErrors('paket');
        $this->assertSame('Berubah', PengaturanDesa::current()->nama_desa);
        $this->assertSame('foto-sekarang', File::get("{$this->akar}/privat/foto-penduduk/1.jpg"));
        $this->assertSame('data-baru', DB::table('fitur_baru')->value('nama'));
    }

    public function test_pekerjaan_backup_terikat_pemilik_dan_kata_sandi(): void
    {
        $pemilik = User::factory()->admin()->create();
        $lain = User::factory()->admin()->create();
        $service = app(BackupService::class);
        $id = $service->mulai('manual', $pemilik, 'sandi-rahasia-123');

        $this->actingAs($lain)->post("/pengaturan/backup/{$id}/potongan", [
            'kata_sandi' => 'sandi-rahasia-123',
        ])->assertSessionHasErrors();
        $this->actingAs($pemilik)->post("/pengaturan/backup/{$id}/potongan", [
            'kata_sandi' => 'sandi-yang-salah',
        ])->assertSessionHasErrors();
        $this->actingAs($lain)->delete("/pengaturan/backup/{$id}")
            ->assertSessionHasErrors();
        $this->assertNotNull($service->pekerjaanAktif());
    }

    public function test_unduh_restore_update_wajib_konfirmasi_kata_sandi(): void
    {
        $nama = $this->buatBackup();
        $admin = User::factory()->admin()->create();
        // Tanpa sesi konfirmasi (actingAs bawaan, bukan override helper).
        parent::actingAs($admin);
        $this->get("/pengaturan/backup/{$nama}/unduh")
            ->assertRedirect('/konfirmasi-kata-sandi');
        $this->post('/pengaturan/backup/restore', [])
            ->assertRedirect('/konfirmasi-kata-sandi');
        $this->post('/pengaturan/update', [])
            ->assertRedirect('/konfirmasi-kata-sandi');
    }

    public function test_restore_mencabut_semua_sesi(): void
    {
        $admin = User::factory()->admin()->create();
        $nama = $this->buatBackup();
        $pengaman = $this->buatBackup('pengaman', 'sandi-pengaman-123');
        DB::table('sessions')->insert([
            'id' => 'sesi-lama', 'user_id' => $admin->id, 'ip_address' => '127.0.0.1',
            'user_agent' => 'tes', 'payload' => 'x', 'last_activity' => time(),
        ]);
        $this->actingAs($admin)->post('/pengaturan/backup/restore', [
            'paket' => $this->unggahan("{$this->akar}/backup/{$nama}"),
            'kata_sandi' => 'sandi-rahasia-123',
            'konfirmasi' => 'PULIHKAN',
            'backup_pengaman' => $pengaman,
        ])->assertRedirect('/login');
        $this->assertDatabaseMissing('sessions', ['id' => 'sesi-lama']);
        $this->assertGuest();
    }

    public function test_alur_konfirmasi_kata_sandi_restore_tuntas(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $nama = $this->buatBackup();
        $pengaman = $this->buatBackup('pengaman', 'sandi-pengaman-123');
        PengaturanDesa::current()->update(['nama_desa' => 'Berubah']);

        parent::actingAs($admin);
        $this->post('/pengaturan/backup/restore', [
            'paket' => $this->unggahan("{$this->akar}/backup/{$nama}"),
            'kata_sandi' => 'sandi-rahasia-123',
            'konfirmasi' => 'PULIHKAN',
            'backup_pengaman' => $pengaman,
        ])->assertRedirect('/konfirmasi-kata-sandi');
        $this->from('/pengaturan/backup')->get('/konfirmasi-kata-sandi')->assertOk();
        // Setelah konfirmasi diarahkan ke halaman GET backup, bukan
        // mengulang POST restore (405).
        $this->post('/konfirmasi-kata-sandi', ['password' => 'password'])
            ->assertRedirect('/pengaturan/backup');
        $this->post('/pengaturan/backup/restore', [
            'paket' => $this->unggahan("{$this->akar}/backup/{$nama}"),
            'kata_sandi' => 'sandi-rahasia-123',
            'konfirmasi' => 'PULIHKAN',
            'backup_pengaman' => $pengaman,
        ])->assertRedirect('/login');
        $this->assertSame('Sukamaju', PengaturanDesa::current()->nama_desa);
    }

    public function test_restore_backup_versi_lama_tabel_baru_dikosongkan(): void
    {
        $admin = User::factory()->admin()->create();
        $nama = $this->buatBackup();
        // Tabel dari versi aplikasi lebih baru, belum ada di backup.
        Schema::create('fitur_baru', function ($t) {
            $t->id();
            $t->string('nama');
        });
        DB::table('fitur_baru')->insert(['nama' => 'data-baru']);
        PengaturanDesa::current()->update(['nama_desa' => 'Berubah']);
        $pengaman = $this->buatBackup('pengaman', 'sandi-pengaman-123');

        $this->actingAs($admin)->post('/pengaturan/backup/restore', [
            'paket' => $this->unggahan("{$this->akar}/backup/{$nama}"),
            'kata_sandi' => 'sandi-rahasia-123',
            'konfirmasi' => 'PULIHKAN',
            'backup_pengaman' => $pengaman,
        ])->assertRedirect('/login')->assertSessionHasNoErrors();
        $this->assertSame('Sukamaju', PengaturanDesa::current()->nama_desa);
        // Tabel baru dihapus agar migrasi dapat membuatnya kembali kosong.
        $this->assertFalse(Schema::hasTable('fitur_baru'));
    }

    public function test_potongan_id_tidak_dikenal_tidak_membuat_direktori(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post('/pengaturan/backup/TidakAda123456/potongan', [
            'kata_sandi' => 'sandi-rahasia-123',
        ])->assertSessionHasErrors();
        $this->assertDirectoryDoesNotExist("{$this->akar}/backup/.kerja-TidakAda123456");
    }

    public function test_tukar_direktori_gagal_sebagian_dipulihkan_tuntas(): void
    {
        File::ensureDirectoryExists("{$this->akar}/privat/foto-penduduk");
        File::put("{$this->akar}/privat/foto-penduduk/1.jpg", 'foto-asli');
        $admin = User::factory()->admin()->create();
        $nama = $this->buatBackup();
        File::put("{$this->akar}/privat/foto-penduduk/1.jpg", 'foto-sekarang');
        $pengaman = $this->buatBackup('pengaman', 'sandi-pengaman-123');

        // Penukaran pertama gagal di tengah setelah sebagian berkas
        // lama berpindah ke cadangan (belum dipulihkan, kode 2).
        $service = new class extends BackupService
        {
            public bool $sudahGagal = false;

            protected function tukarDirektori(string $akar, string $sumber, string $cadangan, bool $privat): void
            {
                if ($privat && ! $this->sudahGagal) {
                    $this->sudahGagal = true;
                    File::ensureDirectoryExists("{$cadangan}/foto-penduduk");
                    File::move("{$akar}/foto-penduduk/1.jpg", "{$cadangan}/foto-penduduk/1.jpg");
                    throw new \DomainException('gagal di tengah tukar', 2);
                }
                parent::tukarDirektori($akar, $sumber, $cadangan, $privat);
            }
        };
        $this->app->instance(BackupService::class, $service);

        $this->actingAs($admin)->post('/pengaturan/backup/restore', [
            'paket' => $this->unggahan("{$this->akar}/backup/{$nama}"),
            'kata_sandi' => 'sandi-rahasia-123',
            'konfirmasi' => 'PULIHKAN',
            'backup_pengaman' => $pengaman,
        ])->assertSessionHasErrors('paket');
        // Berkas lama kembali utuh dan salinan rollback dibersihkan
        // karena pemulihan tuntas.
        $this->assertSame('foto-sekarang', File::get("{$this->akar}/privat/foto-penduduk/1.jpg"));
        $this->assertSame([], File::glob("{$this->akar}/backup/.rollback-*") ?: []);
    }

    public function test_tukar_gagal_sebelum_tersentuh_tidak_mengosongkan_direktori(): void
    {
        File::ensureDirectoryExists("{$this->akar}/privat/foto-penduduk");
        File::put("{$this->akar}/privat/foto-penduduk/1.jpg", 'foto-sekarang');
        File::ensureDirectoryExists("{$this->akar}/publik/logo");
        File::put("{$this->akar}/publik/logo/logo.png", 'logo-sekarang');
        $admin = User::factory()->admin()->create();
        $nama = $this->buatBackup();
        $pengaman = $this->buatBackup('pengaman', 'sandi-pengaman-123');

        // Penukaran privat gagal sebelum menyentuh apa pun (kode 1):
        // pemulihan tidak boleh menukar balik privat/publik yang
        // belum terganggu sampai kosong.
        $service = new class extends BackupService
        {
            protected function tukarDirektori(string $akar, string $sumber, string $cadangan, bool $privat): void
            {
                if ($privat) {
                    throw new \DomainException('gagal sebelum pindah', 1);
                }
                parent::tukarDirektori($akar, $sumber, $cadangan, $privat);
            }
        };
        $this->app->instance(BackupService::class, $service);

        $this->actingAs($admin)->post('/pengaturan/backup/restore', [
            'paket' => $this->unggahan("{$this->akar}/backup/{$nama}"),
            'kata_sandi' => 'sandi-rahasia-123',
            'konfirmasi' => 'PULIHKAN',
            'backup_pengaman' => $pengaman,
        ])->assertSessionHasErrors('paket');
        $this->assertSame('foto-sekarang', File::get("{$this->akar}/privat/foto-penduduk/1.jpg"));
        $this->assertSame('logo-sekarang', File::get("{$this->akar}/publik/logo/logo.png"));
        $this->assertSame([], File::glob("{$this->akar}/backup/.rollback-*") ?: []);
    }

    public function test_tukar_direktori_ensure_gagal_dan_move_false_jujur_kode1(): void
    {
        $service = new class extends BackupService
        {
            public function tukar(string $akar, string $sumber, string $cadangan): void
            {
                $this->tukarDirektori($akar, $sumber, $cadangan, false);
            }
        };
        File::ensureDirectoryExists("{$this->akar}/akar/sub");
        File::put("{$this->akar}/akar/sub/berkas.txt", 'isi');
        File::ensureDirectoryExists("{$this->akar}/sumber");

        // ensureDirectoryExists cadangan gagal (induknya berkas):
        // belum ada yang pindah, wajib kode 1 dan akar utuh.
        File::put("{$this->akar}/penghalang", 'berkas');
        try {
            $service->tukar("{$this->akar}/akar", "{$this->akar}/sumber", "{$this->akar}/penghalang/cadangan");
            $this->fail('Seharusnya melempar DomainException');
        } catch (\DomainException $e) {
            $this->assertSame(1, $e->getCode());
        }
        $this->assertSame('isi', File::get("{$this->akar}/akar/sub/berkas.txt"));

        // moveDirectory mengembalikan false (tujuan sudah ada dan
        // tidak kosong): wajib terdeteksi, bukan dianggap berhasil.
        File::ensureDirectoryExists("{$this->akar}/cadangan/sub");
        File::put("{$this->akar}/cadangan/sub/lain.txt", 'lain');
        try {
            $service->tukar("{$this->akar}/akar", "{$this->akar}/sumber", "{$this->akar}/cadangan");
            $this->fail('Seharusnya melempar DomainException');
        } catch (\DomainException $e) {
            $this->assertSame(1, $e->getCode());
        }
        $this->assertSame('isi', File::get("{$this->akar}/akar/sub/berkas.txt"));
    }

    public function test_sinkron_katalog_izin_dan_kategori_setelah_migrasi_restore(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $nama = $this->buatBackup();
        $pengaman = $this->buatBackup('pengaman', 'sandi-pengaman-123');
        // Migrasi pasca-restore seolah menghapus izin/kategori dan
        // menyisakan izin mati; sinkronisasi harus memulihkannya.
        $this->app->instance(BackupService::class, new BackupService(
            migrator: function (): void {
                Permission::where('name', 'penduduk.lihat')->delete();
                DB::table('permissions')->insert([
                    'name' => 'wilayah.ekspor', 'label' => 'Mati',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                KategoriReferensi::where('jenis', 'agama')
                    ->where('kode', 'hindu')->delete();
                JenisSurat::where('kunci_baku', 'umum')->delete();
            },
        ));

        $this->actingAs($admin)->post('/pengaturan/backup/restore', [
            'paket' => $this->unggahan("{$this->akar}/backup/{$nama}"),
            'kata_sandi' => 'sandi-rahasia-123',
            'konfirmasi' => 'PULIHKAN',
            'backup_pengaman' => $pengaman,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('permissions', ['name' => 'penduduk.lihat']);
        $this->assertDatabaseMissing('permissions', ['name' => 'wilayah.ekspor']);
        $this->assertDatabaseHas('kategori_referensi', [
            'jenis' => 'agama', 'kode' => 'hindu', 'aktif' => true,
        ]);
        $this->assertDatabaseHas('jenis_surat', [
            'kunci_baku' => 'umum', 'aktif' => true,
        ]);
    }
}
