<?php

namespace Tests\Feature;

use App\Models\Artikel;
use App\Models\AsetDesa;
use App\Models\AuditLog;
use App\Models\Galeri;
use App\Models\JenisSurat;
use App\Models\KategoriReferensi;
use App\Models\Keluarga;
use App\Models\PeminjamanAset;
use App\Models\Penduduk;
use App\Models\Pengaduan;
use App\Models\PengaturanDesa;
use App\Models\PerangkatDesa;
use App\Models\Permission;
use App\Models\Surat;
use App\Models\User;
use App\Services\BackupService;
use App\Services\SuratService;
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
        $this->get('/admin/pengaturan/backup')->assertRedirect('/login');
        $operator = User::factory()->operator()->create();
        $this->actingAs($operator)->get('/admin/pengaturan/backup')->assertForbidden();
        $this->actingAs($operator)->post('/admin/pengaturan/backup', [])->assertForbidden();
        $this->actingAs($operator)->get('/admin/pengaturan/update')->assertForbidden();
        $this->actingAs($operator)->post('/admin/pengaturan/update', [])->assertForbidden();
    }

    public function test_tab_backup_restore_dari_query_dan_hapus_backup(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/admin/pengaturan/backup')
            ->assertOk()->assertInertia(fn ($page) => $page
            ->component('Pengaturan/Backup')->where('tab', 'backup'));
        $this->actingAs($admin)->get('/admin/pengaturan/backup?tab=restore')
            ->assertOk()->assertInertia(fn ($page) => $page
            ->component('Pengaturan/Backup')->where('tab', 'restore'));
        $this->actingAs($admin)->get('/admin/pengaturan/backup?tab=ngawur')
            ->assertOk()->assertInertia(fn ($page) => $page->where('tab', 'backup'));

        $nama = $this->buatBackup();
        $this->assertFileExists("{$this->akar}/backup/{$nama}");
        $operator = User::factory()->operator()->create();
        $this->actingAs($operator)
            ->delete("/admin/pengaturan/backup/berkas/{$nama}")->assertForbidden();
        $this->actingAs($admin)
            ->delete("/admin/pengaturan/backup/berkas/{$nama}")
            ->assertRedirect('/admin/pengaturan/backup');
        $this->assertFileDoesNotExist("{$this->akar}/backup/{$nama}");
        $this->assertSame([], app(BackupService::class)->daftar());
        $this->assertDatabaseHas('audit_log', ['aksi' => 'backup.hapus']);
        // Nama di luar pola tidak bisa menghapus berkas lain.
        File::put("{$this->akar}/backup/rahasia.txt", 'x');
        $this->actingAs($admin)
            ->delete('/admin/pengaturan/backup/berkas/rahasia.txt')->assertNotFound();
        $this->assertFileExists("{$this->akar}/backup/rahasia.txt");
    }

    public function test_backup_berantai_terenkripsi_berisi_database_dan_foto_privat_tanpa_env(): void
    {
        File::ensureDirectoryExists("{$this->akar}/privat/foto-penduduk");
        File::put("{$this->akar}/privat/foto-penduduk/1.jpg", 'isi-foto');
        File::put("{$this->akar}/privat/.env", 'APP_KEY=rahasia');
        $admin = User::factory()->admin()->create();
        $this->withoutVite();

        $this->actingAs($admin)->get('/admin/pengaturan/backup')
            ->assertOk()->assertInertia(fn ($p) => $p->component('Pengaturan/Backup'));

        $this->actingAs($admin)->post('/admin/pengaturan/backup', [
            'kata_sandi' => 'sandi-rahasia-123',
            'kata_sandi_confirmation' => 'sandi-rahasia-123',
            'jenis' => 'manual',
        ])->assertRedirect()->assertSessionHasNoErrors();

        // Rantai potongan lewat HTTP sampai selesai (baris per potongan kecil).
        $nama = null;
        for ($i = 0; $i < 200 && $nama === null; $i++) {
            $pekerjaan = app(BackupService::class)->pekerjaanAktif();
            $this->assertNotNull($pekerjaan, 'Pekerjaan backup hilang di tengah jalan');
            $this->actingAs($admin)->postJson("/admin/pengaturan/backup/{$pekerjaan['id']}/potongan", [
                'kata_sandi' => 'sandi-rahasia-123',
            ])->assertOk()->assertJsonStructure(['selesai', 'persen', 'nama', 'pesan']);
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

    /**
     * Regresi QA aaPanel: di belakang Cloudflare Tunnel permintaan
     * datang dari bridge Docker 172.17.0.2 dengan X-Forwarded-Proto
     * https, tetapi URL sebelumnya di sesi masih http lama. Rantai
     * potongan dulu menjawab redirect back() ke URL http itu,
     * browser memblokirnya (mixed content), backup macet 0%.
     * Endpoint kini menjawab JSON persen tanpa redirect, jadi
     * rantai harus berlanjut sampai selesai.
     */
    public function test_rantai_potongan_di_belakang_tunnel_tidak_macet_redirect_http(): void
    {
        $admin = User::factory()->admin()->create();
        $service = app(BackupService::class);
        $id = $service->mulai('pengaman', $admin, 'sandi-rahasia-123');

        $selesai = false;
        for ($i = 0; $i < 200 && ! $selesai; $i++) {
            $respons = $this->actingAs($admin)
                ->withServerVariables([
                    'REMOTE_ADDR' => '172.17.0.2',
                    'HTTP_X_FORWARDED_PROTO' => 'https',
                    'HTTP_X_FORWARDED_FOR' => '203.0.113.10',
                    'HTTP_HOST' => 'qa.awandesa.biz.id',
                ])
                ->withSession([
                    '_previous' => ['url' => 'http://qa.awandesa.biz.id/admin/pengaturan/backup'],
                ])
                ->postJson("/admin/pengaturan/backup/{$id}/potongan", [
                    'kata_sandi' => 'sandi-rahasia-123',
                ]);
            $respons->assertOk();
            $this->assertNull($respons->headers->get('Location'));
            $selesai = (bool) $respons->json('selesai');
            if ($selesai) {
                $this->assertSame(100, $respons->json('persen'));
                $this->assertNotEmpty($respons->json('nama'));
            }
        }
        $this->assertTrue($selesai, 'Rantai potongan backup tidak selesai di belakang tunnel');
        $this->assertNotEmpty($service->daftar());
    }

    /**
     * Unduh backup dibatasi per akun, bukan per IP bersama tunnel:
     * admin lain dari IP yang sama tidak ikut terkunci, dan header
     * forwarded palsu tidak mengubah ember akun.
     */
    public function test_unduh_backup_dibatasi_per_akun_bukan_ip_bersama(): void
    {
        $nama = $this->buatBackup();
        $admin = User::factory()->admin()->create();
        $adminLain = User::factory()->admin()->create();

        // Habiskan kuota admin pertama (30/menit) dari IP tunnel.
        for ($i = 0; $i < 30; $i++) {
            $this->actingAs($admin)
                ->withServerVariables(['REMOTE_ADDR' => '172.17.0.2'])
                ->get("/admin/pengaturan/backup/{$nama}/unduh")
                ->assertOk();
        }
        $this->actingAs($admin)
            ->withServerVariables([
                'REMOTE_ADDR' => '172.17.0.2',
                'HTTP_X_FORWARDED_FOR' => '198.51.100.99',
            ])
            ->get("/admin/pengaturan/backup/{$nama}/unduh")
            ->assertStatus(429);

        // Akun lain dari IP bersama yang sama tetap bisa unduh.
        $this->actingAs($adminLain)
            ->withServerVariables(['REMOTE_ADDR' => '172.17.0.2'])
            ->get("/admin/pengaturan/backup/{$nama}/unduh")
            ->assertOk()->assertDownload($nama);
    }

    public function test_unduh_hanya_admin_dan_tercatat_audit(): void
    {
        $nama = $this->buatBackup();
        $admin = User::factory()->admin()->create();
        $operator = User::factory()->operator()->create();

        $this->actingAs($operator)->get("/admin/pengaturan/backup/{$nama}/unduh")->assertForbidden();
        $this->actingAs($admin)->get("/admin/pengaturan/backup/{$nama}/unduh")
            ->assertOk()->assertDownload($nama);
        $this->assertDatabaseHas('audit_log', ['aksi' => 'backup.unduh']);
        $this->actingAs($admin)->get('/admin/pengaturan/backup/..%2F.env/unduh')->assertNotFound();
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

        $this->actingAs($admin)->post('/admin/pengaturan/backup/restore', [
            'paket' => $this->unggahan("{$this->akar}/backup/{$nama}"),
            'kata_sandi' => 'sandi-rahasia-123',
            'konfirmasi' => 'PULIHKAN',
            'backup_pengaman' => $pengaman,
        ])->assertRedirect('/login')->assertSessionHasNoErrors();

        $this->assertSame('Sukamaju', PengaturanDesa::current()->nama_desa);
        $this->assertSame('foto-asli', File::get("{$this->akar}/privat/foto-penduduk/1.jpg"));
        $this->assertDatabaseHas('audit_log', ['aksi' => 'backup.restore']);
    }

    public function test_restore_tabel_kolom_turunan_otomatis_tidak_gagal(): void
    {
        // Regresi 2026-12-12: restore backup web utama ke QA gagal
        // di MariaDB karena dump ikut membawa kolom turunan otomatis
        // (nomor_kk_aktif, nik_aktif, jabatan_aktif_unik,
        // akun_aktif_unik) dan restore mengisinya eksplisit, padahal
        // database menghitungnya sendiri dan menolak isian itu.
        // Tes lama tidak menangkapnya karena tabel-tabel ini kosong.
        $admin = User::factory()->admin()->create();
        $keluarga = Keluarga::factory()->create();
        $penduduk = Penduduk::factory()->create(['keluarga_id' => $keluarga->id]);
        $perangkat = PerangkatDesa::factory()->kepalaDesaAktif()->create();
        $nama = $this->buatBackup();

        Penduduk::query()->forceDelete();
        Keluarga::query()->forceDelete();
        PerangkatDesa::query()->forceDelete();
        $pengaman = $this->buatBackup('pengaman', 'sandi-pengaman-123');

        $this->actingAs($admin)->post('/admin/pengaturan/backup/restore', [
            'paket' => $this->unggahan("{$this->akar}/backup/{$nama}"),
            'kata_sandi' => 'sandi-rahasia-123',
            'konfirmasi' => 'PULIHKAN',
            'backup_pengaman' => $pengaman,
        ])->assertRedirect('/login')->assertSessionHasNoErrors();

        $this->assertDatabaseHas('keluarga', [
            'id' => $keluarga->id,
            'nomor_kk' => $keluarga->nomor_kk,
            'nomor_kk_aktif' => $keluarga->nomor_kk,
        ]);
        $this->assertDatabaseHas('penduduk', [
            'id' => $penduduk->id,
            'nik' => $penduduk->nik,
            'nik_aktif' => $penduduk->nik,
        ]);
        $this->assertDatabaseHas('perangkat_desa', [
            'id' => $perangkat->id,
            'jabatan_aktif_unik' => 'kepala desa',
        ]);
    }

    public function test_restore_paket_lama_yang_dumpnya_memuat_kolom_turunan(): void
    {
        // Paket buatan versi sebelum perbaikan (mis. backup web
        // utama v0.9.1 yang sudah terlanjur dibuat) dump-nya masih
        // memuat kolom turunan. Restore wajib melewatinya, bukan
        // menuntut backup dibuat ulang.
        $dir = "{$this->akar}/dump-lama";
        File::ensureDirectoryExists($dir);
        File::put("{$dir}/keluarga.json", json_encode([
            'id' => 7,
            'nomor_kk' => '3201490515010417',
            'nomor_kk_aktif' => '3201490515010417',
            'alamat' => 'Jalan Lama 1',
            'domisili_luar' => 0,
            'versi' => 1,
        ])."\n");

        $metode = new \ReflectionMethod(BackupService::class, 'gantiDatabase');
        $metode->invoke(app(BackupService::class), $dir, ['keluarga']);

        $this->assertDatabaseHas('keluarga', [
            'id' => 7,
            'nomor_kk_aktif' => '3201490515010417',
        ]);
    }

    public function test_restore_mencabut_token_hp_aplikasi_android(): void
    {
        $admin = User::factory()->admin()->create();
        $nama = $this->buatBackup();
        $admin->createToken('HP Uji');
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $pengaman = $this->buatBackup('pengaman', 'sandi-pengaman-123');

        $this->actingAs($admin)->post('/admin/pengaturan/backup/restore', [
            'paket' => $this->unggahan("{$this->akar}/backup/{$nama}"),
            'kata_sandi' => 'sandi-rahasia-123',
            'konfirmasi' => 'PULIHKAN',
            'backup_pengaman' => $pengaman,
        ])->assertRedirect('/login')->assertSessionHasNoErrors();

        // Akun/kata sandi bisa berubah oleh restore: token HP
        // lama tidak boleh tetap sah, sama seperti sesi panel.
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_backup_dan_restore_memuat_foto_konten_publik(): void
    {
        // Foto konten website publik di disk publik: sampul artikel,
        // galeri, sampul beranda, dan logo desa.
        $berkasKonten = [
            'konten/artikel/sampul.jpg' => 'foto-sampul-artikel',
            'konten/galeri/foto.jpg' => 'foto-galeri',
            'konten/beranda/sampul.jpg' => 'foto-sampul-beranda',
            'logo/logo-desa.png' => 'logo-desa',
        ];
        foreach ($berkasKonten as $relatif => $isi) {
            File::ensureDirectoryExists(
                "{$this->akar}/publik/".dirname($relatif)
            );
            File::put("{$this->akar}/publik/{$relatif}", $isi);
        }
        Artikel::factory()->terbit()->create([
            'judul' => 'Panen Raya',
            'foto_sampul_path' => 'konten/artikel/sampul.jpg',
        ]);
        Galeri::factory()->create([
            'foto_path' => 'konten/galeri/foto.jpg',
            'keterangan' => 'Panen raya',
        ]);
        PengaturanDesa::current()->update([
            'logo_path' => 'logo/logo-desa.png',
            'foto_sampul_beranda_path' => 'konten/beranda/sampul.jpg',
        ]);
        $admin = User::factory()->admin()->create();
        $nama = $this->buatBackup();

        // Paket memuat berkas konten dan tabel kontennya.
        $zip = new ZipArchive;
        $this->assertTrue($zip->open("{$this->akar}/backup/{$nama}"));
        $entri = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entri[] = $zip->statIndex($i)['name'];
        }
        $zip->close();
        foreach (array_keys($berkasKonten) as $relatif) {
            $this->assertContains("berkas/publik/{$relatif}", $entri);
        }
        $this->assertContains('database/artikel.json', $entri);
        $this->assertContains('database/galeri.json', $entri);

        // Rusak keadaan: berkas hilang/berubah, baris konten terhapus.
        File::delete("{$this->akar}/publik/konten/artikel/sampul.jpg");
        File::put("{$this->akar}/publik/konten/galeri/foto.jpg", 'rusak');
        Artikel::query()->delete();
        Galeri::query()->delete();
        $pengaman = $this->buatBackup('pengaman', 'sandi-pengaman-123');

        $this->actingAs($admin)->post('/admin/pengaturan/backup/restore', [
            'paket' => $this->unggahan("{$this->akar}/backup/{$nama}"),
            'kata_sandi' => 'sandi-rahasia-123',
            'konfirmasi' => 'PULIHKAN',
            'backup_pengaman' => $pengaman,
        ])->assertRedirect('/login')->assertSessionHasNoErrors();

        foreach ($berkasKonten as $relatif => $isi) {
            $this->assertSame(
                $isi,
                File::get("{$this->akar}/publik/{$relatif}"),
                "Berkas konten {$relatif} tidak pulih"
            );
        }
        $this->assertDatabaseHas('artikel', [
            'judul' => 'Panen Raya',
            'foto_sampul_path' => 'konten/artikel/sampul.jpg',
        ]);
        $this->assertDatabaseHas('galeri', [
            'foto_path' => 'konten/galeri/foto.jpg',
        ]);
        $this->assertSame(
            'konten/beranda/sampul.jpg',
            PengaturanDesa::current()->foto_sampul_beranda_path
        );
    }

    public function test_backup_dan_restore_memuat_pengaduan_dan_foto_privatnya(): void
    {
        // Pengaduan warga v0.4.0: baris tabel pengaduan dan foto
        // lampiran privat prefix pengaduan/foto wajib ikut backup
        // dan pulih utuh sesudah restore.
        File::ensureDirectoryExists("{$this->akar}/privat/pengaduan/foto");
        File::put(
            "{$this->akar}/privat/pengaduan/foto/lampiran-acak.jpg",
            'foto-pengaduan-asli'
        );
        $pengaduan = Pengaduan::factory()->create([
            'nama' => 'Budi Pengadu',
            'hp' => '+6281234567890',
            'kategori' => 'infrastruktur',
            'judul' => 'Jalan berlubang',
            'foto_path' => 'pengaduan/foto/lampiran-acak.jpg',
            'status' => Pengaduan::STATUS_DIPROSES,
            'catatan_internal' => 'Sudah disurvei perangkat desa.',
        ]);
        $admin = User::factory()->admin()->create();
        $nama = $this->buatBackup();

        // Paket memuat tabel pengaduan dan foto privatnya, terenkripsi.
        $zip = new ZipArchive;
        $this->assertTrue($zip->open("{$this->akar}/backup/{$nama}"));
        $entri = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $entri[] = $stat['name'];
            $this->assertNotSame(
                0,
                $stat['encryption_method'],
                "Entri {$stat['name']} tidak terenkripsi"
            );
        }
        $zip->setPassword('sandi-rahasia-123');
        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
        $zip->close();
        $this->assertContains('database/pengaduan.json', $entri);
        $this->assertContains('pengaduan', $manifest['tabel']);
        $this->assertContains(
            'berkas/privat/pengaduan/foto/lampiran-acak.jpg',
            $entri
        );

        // Rusak keadaan: baris terhapus, foto hilang, lalu ada
        // pengaduan lain yang tidak ada di paket.
        Pengaduan::query()->delete();
        File::delete("{$this->akar}/privat/pengaduan/foto/lampiran-acak.jpg");
        Pengaduan::factory()->create(['judul' => 'Pengaduan sesudah backup']);
        $pengaman = $this->buatBackup('pengaman', 'sandi-pengaman-123');

        $this->actingAs($admin)->post('/admin/pengaturan/backup/restore', [
            'paket' => $this->unggahan("{$this->akar}/backup/{$nama}"),
            'kata_sandi' => 'sandi-rahasia-123',
            'konfirmasi' => 'PULIHKAN',
            'backup_pengaman' => $pengaman,
        ])->assertRedirect('/login')->assertSessionHasNoErrors();

        $this->assertDatabaseCount('pengaduan', 1);
        $this->assertDatabaseHas('pengaduan', [
            'id' => $pengaduan->id,
            'nama' => 'Budi Pengadu',
            'hp' => '+6281234567890',
            'foto_path' => 'pengaduan/foto/lampiran-acak.jpg',
            'status' => Pengaduan::STATUS_DIPROSES,
            'catatan_internal' => 'Sudah disurvei perangkat desa.',
        ]);
        $this->assertSame(
            'foto-pengaduan-asli',
            File::get("{$this->akar}/privat/pengaduan/foto/lampiran-acak.jpg")
        );
        // Foto pengaduan tetap privat: tidak muncul di disk publik.
        $this->assertFileDoesNotExist(
            "{$this->akar}/publik/pengaduan/foto/lampiran-acak.jpg"
        );
    }

    public function test_backup_dan_restore_memuat_inventaris_dan_foto_privatnya(): void
    {
        // Inventaris aset desa v0.5.0: baris tabel aset_desa dan
        // foto privat prefix inventaris/foto wajib ikut backup dan
        // pulih utuh sesudah restore. Berkas di luar daftar putih
        // ekstensi (php, htaccess, dotfile) di folder yang sama
        // tidak boleh ikut terbackup.
        File::ensureDirectoryExists("{$this->akar}/privat/inventaris/foto");
        File::put(
            "{$this->akar}/privat/inventaris/foto/foto-aset-acak.jpg",
            'foto-aset-asli'
        );
        File::put("{$this->akar}/privat/inventaris/foto/jahat.php", '<?php jahat');
        File::put("{$this->akar}/privat/inventaris/foto/.htaccess", 'jahat');
        File::put("{$this->akar}/privat/inventaris/foto/.tersembunyi.jpg", 'jahat');
        $aset = AsetDesa::factory()->create([
            'kode' => 'AST-001',
            'nama' => 'Laptop kantor desa',
            'kategori' => 'peralatan_mesin',
            'pencatatan' => 'massal',
            'jumlah' => 2,
            'satuan' => 'unit',
            'kondisi' => AsetDesa::KONDISI_BAIK,
            'lokasi' => 'Kantor desa',
            'nilai_perolehan' => 15000000,
            'foto_path' => 'inventaris/foto/foto-aset-acak.jpg',
            'status' => AsetDesa::STATUS_AKTIF,
        ]);
        $dihapuskan = AsetDesa::factory()->dihapuskan()->create([
            'kode' => 'AST-002',
            'nama' => 'Printer lama',
        ]);
        $pinjam = PeminjamanAset::factory()->create([
            'aset_desa_id' => $aset->id,
            'nama_peminjam' => 'Slamet Warga',
            'jumlah' => 1,
        ]);
        $admin = User::factory()->admin()->create();
        $nama = $this->buatBackup();

        // Paket memuat tabel aset_desa dan foto privatnya,
        // terenkripsi, tanpa berkas berbahaya.
        $zip = new ZipArchive;
        $this->assertTrue($zip->open("{$this->akar}/backup/{$nama}"));
        $entri = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $entri[] = $stat['name'];
            $this->assertNotSame(
                0,
                $stat['encryption_method'],
                "Entri {$stat['name']} tidak terenkripsi"
            );
        }
        $zip->setPassword('sandi-rahasia-123');
        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
        $zip->close();
        $this->assertContains('database/aset_desa.json', $entri);
        $this->assertContains('aset_desa', $manifest['tabel']);
        $this->assertContains('database/peminjaman_aset.json', $entri);
        $this->assertContains('peminjaman_aset', $manifest['tabel']);
        $this->assertContains(
            'berkas/privat/inventaris/foto/foto-aset-acak.jpg',
            $entri
        );
        foreach ([
            'berkas/privat/inventaris/foto/jahat.php',
            'berkas/privat/inventaris/foto/.htaccess',
            'berkas/privat/inventaris/foto/.tersembunyi.jpg',
        ] as $berbahaya) {
            $this->assertNotContains($berbahaya, $entri);
        }

        // Rusak keadaan: baris terhapus, foto hilang, lalu ada aset
        // lain yang tidak ada di paket.
        AsetDesa::query()->delete();
        File::delete("{$this->akar}/privat/inventaris/foto/foto-aset-acak.jpg");
        AsetDesa::factory()->create([
            'kode' => 'AST-999',
            'nama' => 'Aset sesudah backup',
        ]);
        $pengaman = $this->buatBackup('pengaman', 'sandi-pengaman-123');

        $this->actingAs($admin)->post('/admin/pengaturan/backup/restore', [
            'paket' => $this->unggahan("{$this->akar}/backup/{$nama}"),
            'kata_sandi' => 'sandi-rahasia-123',
            'konfirmasi' => 'PULIHKAN',
            'backup_pengaman' => $pengaman,
        ])->assertRedirect('/login')->assertSessionHasNoErrors();

        $this->assertDatabaseCount('aset_desa', 2);
        $this->assertDatabaseHas('peminjaman_aset', [
            'id' => $pinjam->id,
            'aset_desa_id' => $aset->id,
            'nama_peminjam' => 'Slamet Warga',
            'tanggal_kembali' => null,
        ]);
        $this->assertDatabaseHas('aset_desa', [
            'id' => $aset->id,
            'kode' => 'AST-001',
            'nama' => 'Laptop kantor desa',
            'nilai_perolehan' => 15000000,
            'foto_path' => 'inventaris/foto/foto-aset-acak.jpg',
            'status' => AsetDesa::STATUS_AKTIF,
        ]);
        // Catatan aset dihapuskan ikut pulih untuk audit.
        $this->assertDatabaseHas('aset_desa', [
            'id' => $dihapuskan->id,
            'kode' => 'AST-002',
            'status' => AsetDesa::STATUS_DIHAPUSKAN,
        ]);
        $this->assertSame(
            'foto-aset-asli',
            File::get("{$this->akar}/privat/inventaris/foto/foto-aset-acak.jpg")
        );
        // Foto inventaris tetap privat: tidak muncul di disk publik,
        // dan berkas berbahaya tidak ikut pulih.
        $this->assertFileDoesNotExist(
            "{$this->akar}/publik/inventaris/foto/foto-aset-acak.jpg"
        );
        $this->assertFileDoesNotExist(
            "{$this->akar}/privat/inventaris/foto/jahat.php"
        );
        $this->assertFileDoesNotExist(
            "{$this->akar}/privat/inventaris/foto/.htaccess"
        );
    }

    public function test_restore_backup_slug_kategori_lama_dipetakan_ke_kategori_resmi(): void
    {
        // Backup v0.5.x memuat slug kategori lama (elektronik,
        // peralatan, bangunan, lainnya) tanpa pencatatan yang
        // bermakna. Restore ke skema v0.6.0 wajib memetakannya
        // ke kategori resmi + pencatatan, data tidak hilang.
        $lama = [
            ['LAP-001', 'Laptop kantor', 'elektronik', 1, 7000000],
            ['KRS-001', 'Kursi plastik', 'peralatan', 50, 2500000],
            ['BLI-001', 'Balai desa', 'bangunan', 1, 800000000],
            ['TND-001', 'Tenda kerucut', 'lainnya', 4, 12000000],
            ['MSN-001', 'Mesin potong rumput', 'lainnya', 1, 3500000],
        ];
        foreach ($lama as [$kode, $nama, $kategori, $jumlah, $nilai]) {
            DB::table('aset_desa')->insert([
                'kode' => $kode, 'nama' => $nama,
                'kategori' => $kategori, 'pencatatan' => 'satuan',
                'jumlah' => $jumlah, 'satuan' => 'unit',
                'kondisi' => 'baik', 'nilai_perolehan' => $nilai,
                'status' => 'aktif',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $admin = User::factory()->admin()->create();
        $nama = $this->buatBackup();
        AsetDesa::query()->delete();
        $pengaman = $this->buatBackup('pengaman', 'sandi-pengaman-123');

        $this->actingAs($admin)->post('/admin/pengaturan/backup/restore', [
            'paket' => $this->unggahan("{$this->akar}/backup/{$nama}"),
            'kata_sandi' => 'sandi-rahasia-123',
            'konfirmasi' => 'PULIHKAN',
            'backup_pengaman' => $pengaman,
        ])->assertRedirect('/login')->assertSessionHasNoErrors();

        $this->assertDatabaseCount('aset_desa', 5);
        foreach ([
            ['LAP-001', 'peralatan_mesin', 'satuan', 1, 7000000],
            ['KRS-001', 'peralatan_mesin', 'massal', 50, 2500000],
            ['BLI-001', 'gedung_bangunan', 'satuan', 1, 800000000],
            ['TND-001', 'peralatan_mesin', 'massal', 4, 12000000],
            ['MSN-001', 'peralatan_mesin', 'satuan', 1, 3500000],
        ] as [$kode, $kategori, $pencatatan, $jumlah, $nilai]) {
            $this->assertDatabaseHas('aset_desa', [
                'kode' => $kode, 'kategori' => $kategori,
                'pencatatan' => $pencatatan, 'jumlah' => $jumlah,
                'nilai_perolehan' => $nilai,
            ]);
        }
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
            $this->actingAs($admin)->post('/admin/pengaturan/backup/restore', [
                'paket' => $this->unggahan("{$this->akar}/backup/{$nama}"),
                'kata_sandi' => 'sandi-rahasia-123',
                ...$kasus,
            ])->assertSessionHasErrors();
            $this->assertSame('Berubah', PengaturanDesa::current()->nama_desa);
        }
    }

    public function test_restore_tanpa_backup_pengaman_pesan_server_gamblang(): void
    {
        $admin = User::factory()->admin()->create();
        $nama = $this->buatBackup();

        // Belum memilih pengaman sama sekali.
        $this->actingAs($admin)->post('/admin/pengaturan/backup/restore', [
            'paket' => $this->unggahan("{$this->akar}/backup/{$nama}"),
            'kata_sandi' => 'sandi-rahasia-123',
            'konfirmasi' => 'PULIHKAN',
            'backup_pengaman' => '',
        ])->assertSessionHasErrors('backup_pengaman');
        $this->assertStringContainsString(
            'Backup pengaman belum dipilih',
            session('errors')->first('backup_pengaman')
        );

        // Memilih berkas yang bukan pengaman segar: pesan berbeda.
        $this->actingAs($admin)->post('/admin/pengaturan/backup/restore', [
            'paket' => $this->unggahan("{$this->akar}/backup/{$nama}"),
            'kata_sandi' => 'sandi-rahasia-123',
            'konfirmasi' => 'PULIHKAN',
            'backup_pengaman' => $nama,
        ])->assertSessionHasErrors('backup_pengaman');
        $this->assertStringContainsString(
            'tidak ditemukan atau sudah berumur lebih dari 24 jam',
            session('errors')->first('backup_pengaman')
        );
    }

    public function test_restore_kata_sandi_salah_dan_checksum_rusak_tidak_merusak_data(): void
    {
        $admin = User::factory()->admin()->create();
        $nama = $this->buatBackup();
        $pengaman = $this->buatBackup('pengaman', 'sandi-pengaman-123');
        PengaturanDesa::current()->update(['nama_desa' => 'Berubah']);

        $this->actingAs($admin)->post('/admin/pengaturan/backup/restore', [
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
        $this->actingAs($admin)->post('/admin/pengaturan/backup/restore', [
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
            $this->actingAs($admin)->post('/admin/pengaturan/backup/restore', [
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
        $this->actingAs($admin)->post('/admin/pengaturan/backup/restore', [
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
            // Foto inventaris privat pun hanya ekstensi daftar putih.
            'berkas/privat/inventaris/foto/jahat.php',
            'berkas/privat/inventaris/foto/.htaccess',
            'berkas/privat/inventaris/foto/.tersembunyi.jpg',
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
            $this->actingAs($admin)->post('/admin/pengaturan/backup/restore', [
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
        $this->actingAs($admin)->post('/admin/pengaturan/backup/restore', [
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

        $this->actingAs($admin)->post('/admin/pengaturan/backup/restore', [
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

        $this->actingAs($lain)->post("/admin/pengaturan/backup/{$id}/potongan", [
            'kata_sandi' => 'sandi-rahasia-123',
        ])->assertSessionHasErrors();
        $this->actingAs($pemilik)->post("/admin/pengaturan/backup/{$id}/potongan", [
            'kata_sandi' => 'sandi-yang-salah',
        ])->assertSessionHasErrors();
        $this->actingAs($lain)->delete("/admin/pengaturan/backup/{$id}")
            ->assertSessionHasErrors();
        $this->assertNotNull($service->pekerjaanAktif());
    }

    public function test_unduh_restore_update_wajib_konfirmasi_kata_sandi(): void
    {
        $nama = $this->buatBackup();
        $admin = User::factory()->admin()->create();
        // Tanpa sesi konfirmasi (actingAs bawaan, bukan override helper).
        parent::actingAs($admin);
        // Halaman backup tahu status konfirmasi di depan, agar restore
        // tidak mengunggah paket dulu baru batal di pengalihan sandi.
        $this->withoutVite();
        $this->get('/admin/pengaturan/backup')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Pengaturan/Backup')
                ->where('konfirmasi_sandi_berlaku_sampai', null));
        $this->get("/admin/pengaturan/backup/{$nama}/unduh")
            ->assertRedirect('/admin/konfirmasi-kata-sandi');
        $this->post('/admin/pengaturan/backup/restore', [])
            ->assertRedirect('/admin/konfirmasi-kata-sandi');
        $this->post('/admin/pengaturan/update', [])
            ->assertRedirect('/admin/konfirmasi-kata-sandi');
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
        $this->actingAs($admin)->post('/admin/pengaturan/backup/restore', [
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
        $this->post('/admin/pengaturan/backup/restore', [
            'paket' => $this->unggahan("{$this->akar}/backup/{$nama}"),
            'kata_sandi' => 'sandi-rahasia-123',
            'konfirmasi' => 'PULIHKAN',
            'backup_pengaman' => $pengaman,
        ])->assertRedirect('/admin/konfirmasi-kata-sandi');
        $this->from('/admin/pengaturan/backup')->get('/admin/konfirmasi-kata-sandi')->assertOk();
        // Setelah konfirmasi diarahkan ke halaman GET backup, bukan
        // mengulang POST restore (405).
        $this->post('/admin/konfirmasi-kata-sandi', ['password' => 'password'])
            ->assertRedirect('/admin/pengaturan/backup');
        $this->post('/admin/pengaturan/backup/restore', [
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

        $this->actingAs($admin)->post('/admin/pengaturan/backup/restore', [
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
        $this->actingAs($admin)->post('/admin/pengaturan/backup/TidakAda123456/potongan', [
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

        $this->actingAs($admin)->post('/admin/pengaturan/backup/restore', [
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

        $this->actingAs($admin)->post('/admin/pengaturan/backup/restore', [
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

        $this->actingAs($admin)->post('/admin/pengaturan/backup/restore', [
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

    /**
     * Ubah paket backup hasil aplikasi ini menjadi format v0.2.0:
     * penghitung per jenis (jenis_surat_id, tanpa kode_klasifikasi),
     * surat tanpa kolom beku, migrations tanpa migrasi v0.2.1, dan
     * manifest versi 0.2.0. Kembalikan path paket baru.
     *
     * @param  list<array<string, mixed>>  $penghitungLama
     */
    private function paketFormatV020(string $namaAsli, array $penghitungLama): string
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open("{$this->akar}/backup/{$namaAsli}"));
        $zip->setPassword('sandi-rahasia-123');
        $isi = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entri = $zip->statIndex($i)['name'];
            $isi[$entri] = (string) $zip->getFromName($entri);
        }
        $zip->close();

        $barisJson = fn (string $teks): array => array_values(array_filter(
            array_map(
                fn (string $baris): mixed => json_decode($baris, true),
                explode("\n", trim($teks)),
            ),
            fn (mixed $baris): bool => is_array($baris),
        ));
        $keJson = fn (array $baris): string => implode('', array_map(
            fn (array $satu): string => json_encode($satu)."\n",
            $baris,
        ));

        $isi['database/penghitung_nomor_surat.json'] = $keJson($penghitungLama);
        $isi['database/surat.json'] = $keJson(array_map(
            function (array $surat): array {
                unset($surat['kode_klasifikasi'], $surat['nomor_lengkap_beku']);

                return $surat;
            },
            $barisJson($isi['database/surat.json']),
        ));
        $isi['database/migrations.json'] = $keJson(array_values(array_filter(
            $barisJson($isi['database/migrations.json']),
            fn (array $migrasi): bool => ! str_contains(
                (string) $migrasi['migration'], '2026_12_09_2',
            ) || str_contains((string) $migrasi['migration'], '200000_create_surat_tables'),
        )));

        $manifest = json_decode($isi['manifest.json'], true);
        $manifest['versi_app'] = '0.2.0';
        foreach ($manifest['berkas'] as $entri => $checksum) {
            $manifest['berkas'][$entri] = hash('sha256', $isi[$entri]);
        }
        $isi['manifest.json'] = json_encode($manifest);

        $path = "{$this->akar}/paket-v020.zip";
        $baru = new ZipArchive;
        $this->assertTrue($baru->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        foreach ($isi as $entri => $teks) {
            $baru->addFromString($entri, $teks);
            $baru->setEncryptionName($entri, ZipArchive::EM_AES_256, 'sandi-rahasia-123');
        }
        $baru->close();

        return $path;
    }

    /** Surat terbit format v0.2.0 (belum ada kolom beku) di database. */
    private function suratTerbitLama(User $penerbit): void
    {
        $jenis = JenisSurat::query()->where('kunci_baku', 'domisili')->firstOrFail();
        DB::table('surat')->insert([
            'jenis_surat_id' => $jenis->id,
            'penduduk_id' => null,
            'sumber_manual' => true,
            'isian_manual' => json_encode(['nama' => 'Warga Lama']),
            'nomor_urut' => 1,
            'tahun' => 2026,
            'nomor_lengkap' => '470/001/Ds-Sukamaju/XII/2026',
            'keperluan' => 'mengurus administrasi',
            'isian_tambahan' => json_encode([]),
            'snapshot' => json_encode([
                'jenis' => [
                    'id' => $jenis->id,
                    'nama' => $jenis->nama,
                    'kode_klasifikasi' => '470',
                ],
                'nomor_lengkap' => '470/001/Ds-Sukamaju/XII/2026',
                'nomor_urut' => 1,
                'tahun' => 2026,
            ]),
            'kode_verifikasi' => str_repeat('a', 32),
            'status' => Surat::STATUS_TERBIT,
            'penerbit_id' => $penerbit->id,
            'penandatangan' => json_encode(['nama' => 'Kepala Desa']),
            'diterbitkan_pada' => '2026-12-09 10:00:00',
            'created_at' => '2026-12-09 10:00:00',
            'updated_at' => '2026-12-09 10:00:00',
        ]);
    }

    public function test_restore_paket_v020_penghitung_per_jenis_digabung_per_kode(): void
    {
        $this->travelTo('2026-12-09 10:00:00');
        PengaturanDesa::current()->update([
            'kode_desa_singkat' => 'Ds-Sukamaju',
            'pola_nomor_surat' => '{kode}/{nomor_urut}/{kode_desa}/{bulan_romawi}/{tahun}',
            'nama_kepala_desa' => 'Kepala Desa',
        ]);
        $admin = User::factory()->admin()->create();
        $operator = User::factory()->operatorDenganIzin([
            'surat.lihat', 'surat.tambah', 'surat.ubah', 'surat.ekspor',
        ])->create();
        $this->suratTerbitLama($operator);
        $nama = $this->buatBackup();

        // Keadaan sekarang berubah; restore wajib mengembalikan
        // keadaan paket, bukan mencampur keduanya.
        DB::table('surat')->delete();
        PengaturanDesa::current()->update(['nama_desa' => 'Berubah']);
        $pengaman = $this->buatBackup('pengaman', 'sandi-pengaman-123');

        // Penghitung v0.2.0 per jenis: tiga jenis berkode 470
        // dengan nilai berbeda, satu tahun lain, satu kode lain.
        $jenisId = fn (string $kunci): int => JenisSurat::query()
            ->where('kunci_baku', $kunci)->value('id');
        $lama = fn (int $id, string $kunci, int $tahun, int $nilai): array => [
            'id' => $id,
            'jenis_surat_id' => $jenisId($kunci),
            'tahun' => $tahun,
            'nilai_terakhir' => $nilai,
            'created_at' => '2026-12-09 10:00:00',
            'updated_at' => '2026-12-09 10:00:00',
        ];
        $paket = $this->paketFormatV020($nama, [
            $lama(11, 'domisili', 2026, 1),
            $lama(12, 'sktm', 2026, 3),
            $lama(13, 'umum', 2026, 2),
            $lama(14, 'domisili', 2025, 5),
            $lama(15, 'usaha', 2026, 2),
        ]);

        $this->actingAs($admin)->post('/admin/pengaturan/backup/restore', [
            'paket' => $this->unggahan($paket),
            'kata_sandi' => 'sandi-rahasia-123',
            'konfirmasi' => 'PULIHKAN',
            'backup_pengaman' => $pengaman,
        ])->assertRedirect('/login')->assertSessionHasNoErrors();

        $this->assertSame('Sukamaju', PengaturanDesa::current()->nama_desa);
        // Surat lama dibekukan migrasi pasca-restore apa adanya.
        $surat = Surat::query()->firstOrFail();
        $this->assertSame('470/001/Ds-Sukamaju/XII/2026', $surat->nomor_lengkap_beku);
        $this->assertSame('470', $surat->kode_klasifikasi);
        // Penghitung tergabung per (kode, tahun) nilai terbesar,
        // id lama dibuang (baris baru hasil gabungan).
        $this->assertDatabaseCount('penghitung_nomor_surat', 3);
        $this->assertDatabaseHas('penghitung_nomor_surat', [
            'kode_klasifikasi' => '470', 'tahun' => 2026, 'nilai_terakhir' => 3,
        ]);
        $this->assertDatabaseHas('penghitung_nomor_surat', [
            'kode_klasifikasi' => '470', 'tahun' => 2025, 'nilai_terakhir' => 5,
        ]);
        $this->assertDatabaseHas('penghitung_nomor_surat', [
            'kode_klasifikasi' => '503', 'tahun' => 2026, 'nilai_terakhir' => 2,
        ]);
        $this->assertSame(
            [],
            DB::table('penghitung_nomor_surat')
                ->whereIn('id', [11, 12, 13, 14, 15])->pluck('id')->all(),
        );

        // Terbit berikutnya lanjut urutan per kode tanpa dobel:
        // 470/2026 sudah sampai 3, jadi berikutnya 004.
        $baru = app(SuratService::class)->terbitkan([
            'jenis_surat_id' => $jenisId('umum'),
            'keperluan' => 'mengurus administrasi',
            'isian_manual' => ['nama' => 'Warga Baru'],
        ], User::findOrFail($operator->id));
        $this->assertSame(4, $baru->nomor_urut);
        $this->assertSame('470/004/Ds-Sukamaju/XII/2026', $baru->nomor_lengkap);
        $this->assertSame(
            2,
            Surat::query()->distinct()->count('nomor_lengkap'),
        );
    }

    public function test_restore_paket_v020_rusak_pesan_tidak_membocorkan_sqlstate(): void
    {
        $admin = User::factory()->admin()->create();
        $operator = User::factory()->operator()->create();
        $this->suratTerbitLama($operator);
        $nama = $this->buatBackup();
        PengaturanDesa::current()->update(['nama_desa' => 'Berubah']);
        $pengaman = $this->buatBackup('pengaman', 'sandi-pengaman-123');

        // Tahun kosong pada penghitung lama: insert hasil petakan
        // melanggar NOT NULL di tengah restore.
        $paket = $this->paketFormatV020($nama, [[
            'id' => 11,
            'jenis_surat_id' => JenisSurat::query()
                ->where('kunci_baku', 'domisili')->value('id'),
            'tahun' => null,
            'nilai_terakhir' => 1,
            'created_at' => '2026-12-09 10:00:00',
            'updated_at' => '2026-12-09 10:00:00',
        ]]);

        $this->actingAs($admin)->post('/admin/pengaturan/backup/restore', [
            'paket' => $this->unggahan($paket),
            'kata_sandi' => 'sandi-rahasia-123',
            'konfirmasi' => 'PULIHKAN',
            'backup_pengaman' => $pengaman,
        ])->assertSessionHasErrors('paket');

        $pesan = (string) session('errors')->first('paket');
        $this->assertStringNotContainsString('SQLSTATE', $pesan);
        $this->assertStringNotContainsStringIgnoringCase('insert into', $pesan);
        // Data sebelum restore dipertahankan utuh.
        $this->assertSame('Berubah', PengaturanDesa::current()->nama_desa);
        $this->assertDatabaseCount('surat', 1);
    }
}
