<?php

namespace Tests\Feature;

use App\Models\Artikel;
use App\Models\JenisSurat;
use App\Models\KategoriReferensi;
use App\Models\PengaturanDesa;
use App\Models\Permission;
use App\Models\User;
use App\Services\BackupService;
use App\Services\UpdateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class UpdateTest extends TestCase
{
    use RefreshDatabase;

    private string $akar;

    private string $kunciRahasia;

    public function actingAs($user, $guard = null)
    {
        return parent::actingAs($user, $guard)
            ->withSession(['auth.password_confirmed_at' => time()]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->akar = sys_get_temp_dir().'/awandesa-update-'.uniqid();
        foreach (['privat', 'publik', 'backup', 'aplikasi/app'] as $d) {
            File::ensureDirectoryExists("{$this->akar}/{$d}");
        }
        File::put("{$this->akar}/aplikasi/app/Contoh.php", "<?php // versi lama\n");
        config([
            'awandesa.backup_path' => "{$this->akar}/backup",
            'awandesa.privat_path' => "{$this->akar}/privat",
            'awandesa.publik_path' => "{$this->akar}/publik",
            'awandesa.update_base_path' => "{$this->akar}/aplikasi",
        ]);
        PengaturanDesa::factory()->terpasang()->create();
        $pasangan = sodium_crypto_sign_keypair();
        $this->kunciRahasia = sodium_crypto_sign_secretkey($pasangan);
        config(['awandesa.update_public_key' => base64_encode(sodium_crypto_sign_publickey($pasangan))]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->akar);
        parent::tearDown();
    }

    private function buatPengaman(): string
    {
        $service = app(BackupService::class);
        $id = $service->mulai('pengaman', auth()->user(), 'sandi-pengaman-123');
        for ($i = 0; $i < 100; $i++) {
            $hasil = $service->potongan($id, 'sandi-pengaman-123');
            if ($hasil['selesai']) {
                return $hasil['nama'];
            }
        }
        $this->fail('Backup pengaman tidak selesai');
    }

    /**
     * @param  array<string, string>  $berkas  path => isi
     * @param  array<string, mixed>  $manifestTambahan
     */
    private function paket(array $berkas, string $versi = '1.1.0', array $manifestTambahan = [], bool $checksumRusak = false): UploadedFile
    {
        $checksums = [];
        foreach ($berkas as $path => $isi) {
            $checksums[$path] = $checksumRusak ? str_repeat('0', 64) : hash('sha256', $isi);
        }
        if (! array_key_exists('tanda_tangan', $manifestTambahan)) {
            $manifestTambahan['tanda_tangan'] = base64_encode(sodium_crypto_sign_detached(
                UpdateService::muatanTandaTangan($versi, $checksums), $this->kunciRahasia
            ));
        }
        $path = "{$this->akar}/paket-".uniqid().'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($berkas as $nama => $isi) {
            $zip->addFromString($nama, $isi);
        }
        $zip->addFromString('manifest.json', json_encode([
            'jenis' => 'update', 'versi' => $versi, 'berkas' => $checksums,
            ...$manifestTambahan,
        ]));
        $zip->close();

        return new UploadedFile($path, 'update.zip', 'application/zip', null, true);
    }

    public function test_update_paket_checksum_salah_ditolak_tanpa_migrasi(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post('/admin/pengaturan/update', [
                'paket' => $this->paket(['app/Contoh.php' => "<?php // baru\n"], checksumRusak: true),
            ])
            ->assertSessionHasErrors('paket');
        $this->assertSame(
            config('awandesa.versi'),
            PengaturanDesa::current()->versi_terpasang
        );
        $this->assertStringContainsString('lama', File::get("{$this->akar}/aplikasi/app/Contoh.php"));
    }

    public function test_update_valid_tanpa_backup_pengaman_ditolak(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post('/admin/pengaturan/update', [
                'paket' => $this->paket(['app/Contoh.php' => "<?php // baru\n"]),
            ])
            ->assertSessionHasErrors('backup_pengaman');
        // Pesan server gamblang: pengaman belum dipilih, bukan sekadar gagal.
        $this->assertStringContainsString(
            'Backup pengaman belum dipilih',
            session('errors')->first('backup_pengaman')
        );
        $this->assertStringContainsString('lama', File::get("{$this->akar}/aplikasi/app/Contoh.php"));
    }

    public function test_update_valid_memasang_berkas_menaikkan_versi_dan_audit(): void
    {
        $admin = User::factory()->admin()->create();
        $pengaman = $this->buatPengaman();

        $this->actingAs($admin)->post('/admin/pengaturan/update', [
            'paket' => $this->paket([
                'app/Contoh.php' => "<?php // baru\n",
                'app/Baru.php' => "<?php // berkas baru\n",
            ]),
            'backup_pengaman' => $pengaman,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertStringContainsString('baru', File::get("{$this->akar}/aplikasi/app/Contoh.php"));
        $this->assertFileExists("{$this->akar}/aplikasi/app/Baru.php");
        $this->assertSame('1.1.0', PengaturanDesa::current()->versi_terpasang);
        $this->assertDatabaseHas('audit_log', ['aksi' => 'update.terpasang']);
    }

    public function test_update_menyegarkan_manifest_paket_basi(): void
    {
        // Instalasi lama punya bootstrap/cache/packages.php tanpa
        // provider paket baru (Sanctum/Dompdf); Laravel tidak
        // membangun ulang manifest yang sudah ada, jadi update
        // wajib menghapusnya agar provider baru terdaftar.
        File::ensureDirectoryExists("{$this->akar}/aplikasi/bootstrap/cache");
        File::put(
            "{$this->akar}/aplikasi/bootstrap/cache/packages.php",
            "<?php return []; // manifest lama tanpa sanctum\n"
        );
        File::put(
            "{$this->akar}/aplikasi/bootstrap/cache/services.php",
            "<?php return [];\n"
        );
        $admin = User::factory()->admin()->create();
        $pengaman = $this->buatPengaman();

        $this->actingAs($admin)->post('/admin/pengaturan/update', [
            'paket' => $this->paket(['app/Contoh.php' => "<?php // baru\n"]),
            'backup_pengaman' => $pengaman,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertFileDoesNotExist(
            "{$this->akar}/aplikasi/bootstrap/cache/packages.php"
        );
        $this->assertFileDoesNotExist(
            "{$this->akar}/aplikasi/bootstrap/cache/services.php"
        );
    }

    public function test_update_tidak_menyentuh_foto_dan_data_konten(): void
    {
        // Foto konten publik dan baris artikelnya adalah data desa,
        // bukan berkas aplikasi: paket update tidak boleh menimpa
        // path storage, dan update sah tidak mengubahnya.
        File::ensureDirectoryExists("{$this->akar}/publik/konten/artikel");
        File::put(
            "{$this->akar}/publik/konten/artikel/sampul.jpg",
            'foto-sampul-artikel'
        );
        Artikel::factory()->terbit()->create([
            'judul' => 'Panen Raya',
            'foto_sampul_path' => 'konten/artikel/sampul.jpg',
        ]);
        $admin = User::factory()->admin()->create();
        $pengaman = $this->buatPengaman();

        $this->actingAs($admin)->post('/admin/pengaturan/update', [
            'paket' => $this->paket([
                'storage/app/public/konten/artikel/sampul.jpg' => 'timpaan',
            ]),
            'backup_pengaman' => $pengaman,
        ])->assertSessionHasErrors('paket');

        $this->actingAs($admin)->post('/admin/pengaturan/update', [
            'paket' => $this->paket(['app/Contoh.php' => "<?php // baru\n"]),
            'backup_pengaman' => $pengaman,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(
            'foto-sampul-artikel',
            File::get("{$this->akar}/publik/konten/artikel/sampul.jpg")
        );
        $this->assertDatabaseHas('artikel', [
            'judul' => 'Panen Raya',
            'foto_sampul_path' => 'konten/artikel/sampul.jpg',
        ]);
    }

    public function test_update_versi_tidak_lebih_baru_dan_path_terlarang_ditolak(): void
    {
        $admin = User::factory()->admin()->create();
        $pengaman = $this->buatPengaman();

        foreach ([
            $this->paket(['app/Contoh.php' => 'x'], versi: '0.2.0'),
            $this->paket(['.env' => 'APP_KEY=jahat']),
            $this->paket(['../jahat.php' => 'x']),
            $this->paket(['storage/app/jahat.php' => 'x']),
            $this->paket(['app/Contoh.php' => 'x'], versi: 'bukan-versi'),
        ] as $paket) {
            $this->actingAs($admin)->post('/admin/pengaturan/update', [
                'paket' => $paket, 'backup_pengaman' => $pengaman,
            ])->assertSessionHasErrors('paket');
        }
        $this->assertFileDoesNotExist("{$this->akar}/aplikasi/.env");
        $this->assertSame('0.9.1', PengaturanDesa::current()->versi_terpasang);
    }

    public function test_migrasi_gagal_mengembalikan_berkas_dan_menunjuk_backup(): void
    {
        $admin = User::factory()->admin()->create();
        $pengaman = $this->buatPengaman();
        $this->app->instance(UpdateService::class, new UpdateService(
            migrator: fn () => throw new RuntimeException('migrasi meledak'),
        ));

        $respons = $this->actingAs($admin)->post('/admin/pengaturan/update', [
            'paket' => $this->paket([
                'app/Contoh.php' => "<?php // baru\n",
                'app/Baru.php' => "<?php // berkas baru\n",
            ]),
            'backup_pengaman' => $pengaman,
        ]);
        $respons->assertSessionHasErrors('paket');
        $pesan = session('errors')->first('paket');
        $this->assertStringContainsString($pengaman, $pesan);
        $this->assertStringContainsString('lama', File::get("{$this->akar}/aplikasi/app/Contoh.php"));
        $this->assertFileDoesNotExist("{$this->akar}/aplikasi/app/Baru.php");
        $this->assertSame('0.9.1', PengaturanDesa::current()->versi_terpasang);
    }

    public function test_tanda_tangan_wajib_bila_kunci_publik_dikonfigurasi(): void
    {
        $admin = User::factory()->admin()->create();
        $pengaman = $this->buatPengaman();

        // Tanpa tanda tangan: ditolak.
        $this->actingAs($admin)->post('/admin/pengaturan/update', [
            'paket' => $this->paket(['app/Contoh.php' => '<?php // baru
'], manifestTambahan: ['tanda_tangan' => '']),
            'backup_pengaman' => $pengaman,
        ])->assertSessionHasErrors('paket');

        // Tanda tangan benar (bawaan helper): diterima.
        $this->actingAs($admin)->post('/admin/pengaturan/update', [
            'paket' => $this->paket(['app/Contoh.php' => '<?php // baru
']),
            'backup_pengaman' => $pengaman,
        ])->assertSessionHasNoErrors();
        $this->assertSame('1.1.0', PengaturanDesa::current()->versi_terpasang);
    }

    public function test_update_ditolak_bila_kunci_publik_belum_ditanam(): void
    {
        $admin = User::factory()->admin()->create();
        $pengaman = $this->buatPengaman();
        config(['awandesa.update_public_key' => null]);

        $this->actingAs($admin)->post('/admin/pengaturan/update', [
            'paket' => $this->paket(['app/Contoh.php' => '<?php // baru
']),
            'backup_pengaman' => $pengaman,
        ])->assertSessionHasErrors('paket');
        $this->assertSame('0.9.1', PengaturanDesa::current()->versi_terpasang);
    }

    public function test_paket_update_kosong_ditolak(): void
    {
        $admin = User::factory()->admin()->create();
        $pengaman = $this->buatPengaman();
        $this->actingAs($admin)->post('/admin/pengaturan/update', [
            'paket' => $this->paket([]),
            'backup_pengaman' => $pengaman,
        ])->assertSessionHasErrors('paket');
    }

    public function test_alur_konfirmasi_kata_sandi_update_tuntas(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $pengaman = $this->buatPengaman();

        parent::actingAs($admin);
        $this->post('/admin/pengaturan/update', [
            'paket' => $this->paket(['app/Contoh.php' => "<?php // baru\n"]),
            'backup_pengaman' => $pengaman,
        ])->assertRedirect('/admin/konfirmasi-kata-sandi');
        // Paket tidak diproses sama sekali tanpa konfirmasi segar.
        $this->assertStringContainsString('lama', File::get("{$this->akar}/aplikasi/app/Contoh.php"));
        $this->from('/admin/pengaturan/update')->get('/admin/konfirmasi-kata-sandi')->assertOk();
        $this->post('/admin/konfirmasi-kata-sandi', ['password' => 'password'])
            ->assertRedirect('/admin/pengaturan/update');
        $this->post('/admin/pengaturan/update', [
            'paket' => $this->paket(['app/Contoh.php' => "<?php // baru\n"]),
            'backup_pengaman' => $pengaman,
        ])->assertSessionHasNoErrors();
        $this->assertSame('1.1.0', PengaturanDesa::current()->versi_terpasang);
    }

    public function test_halaman_update_tahu_status_konfirmasi_sandi_sebelum_unggah(): void
    {
        // Regresi: konfirmasi kedaluwarsa baru ketahuan sesudah paket
        // terunggah penuh, lalu update batal diam-diam. Halaman harus
        // tahu statusnya di depan agar gerbang konfirmasi tampil
        // sebelum berkas dipilih/diunggah.
        $this->withoutVite();
        $admin = User::factory()->admin()->create();

        parent::actingAs($admin);
        $this->get('/admin/pengaturan/update')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Pengaturan/Update')
                ->where('konfirmasi_sandi_berlaku_sampai', null));

        // Konfirmasi kedaluwarsa diperlakukan sama seperti belum.
        $this->withSession([
            'auth.password_confirmed_at' => time() - (int) config('auth.password_timeout') - 60,
        ])->get('/admin/pengaturan/update')->assertOk()
            ->assertInertia(fn ($p) => $p->where('konfirmasi_sandi_berlaku_sampai', null));

        // Sesudah konfirmasi lewat tujuan eksplisit, kembali ke update
        // dan statusnya berlaku, jadi unggahan jalan tanpa interupsi.
        $this->get('/admin/konfirmasi-kata-sandi?tujuan=update')->assertOk();
        $this->post('/admin/konfirmasi-kata-sandi', ['password' => 'password'])
            ->assertRedirect('/admin/pengaturan/update');
        $this->get('/admin/pengaturan/update')->assertOk()
            ->assertInertia(fn ($p) => $p->where(
                'konfirmasi_sandi_berlaku_sampai',
                fn ($batas) => is_int($batas) && $batas > time()
            ));
    }

    public function test_sinkron_katalog_izin_dan_kategori_setelah_migrasi_update(): void
    {
        $admin = User::factory()->admin()->create();
        $pengaman = $this->buatPengaman();
        // Migrasi versi baru seolah menghapus satu izin/kategori dan
        // menyisakan izin mati; sinkronisasi pasca-migrasi harus
        // memulihkan katalog tanpa seeder manual.
        $this->app->instance(UpdateService::class, new UpdateService(
            migrator: function (): void {
                Permission::where('name', 'penduduk.lihat')->delete();
                DB::table('permissions')->insert([
                    'name' => 'keluarga.ekspor', 'label' => 'Mati',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                KategoriReferensi::where('jenis', 'agama')
                    ->where('kode', 'hindu')->delete();
                JenisSurat::where('kunci_baku', 'umum')->delete();
            },
        ));

        $this->actingAs($admin)->post('/admin/pengaturan/update', [
            'paket' => $this->paket(['app/Contoh.php' => "<?php // baru\n"]),
            'backup_pengaman' => $pengaman,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('permissions', ['name' => 'penduduk.lihat']);
        $this->assertDatabaseMissing('permissions', ['name' => 'keluarga.ekspor']);
        $this->assertDatabaseHas('kategori_referensi', [
            'jenis' => 'agama', 'kode' => 'hindu', 'aktif' => true,
        ]);
        $this->assertDatabaseHas('jenis_surat', [
            'kunci_baku' => 'umum', 'aktif' => true,
        ]);
    }
}
