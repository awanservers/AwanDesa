<?php

namespace Tests\Feature;

use App\Models\AsetDesa;
use App\Models\AuditLog;
use App\Models\JenisSurat;
use App\Models\PeminjamanAset;
use App\Models\PengaturanDesa;
use App\Models\PerangkatDesa;
use App\Models\User;
use App\Services\BackupService;
use App\Services\SuratService;
use App\Services\UpdateService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Kelompok 3 QA kritis v0.8.2: perangkat masa jabatan lewat,
 * inventaris massal/pulihkan/hapus permanen, dan backup pengaman
 * berumur lebih dari 24 jam.
 */
class QaKritisKelompok3V082Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // 00.30 WIB 11 Desember = 17.30 UTC 10 Desember: batas masa
        // jabatan mengikuti hari kalender Jakarta, bukan UTC.
        $this->travelTo(Carbon::parse('2026-12-11 00:30:00', 'Asia/Jakarta'));
        PengaturanDesa::factory()->terpasang()->create([
            'nama_desa' => 'Suka Maju',
            'kecamatan' => 'Cibinong',
            'kabupaten' => 'Bogor',
            'nama_kepala_desa' => 'Kepala Lewat',
            'sambutan_kepala_desa' => 'Selamat datang di desa kami.',
            'pola_nomor_surat' => '{kode}/{nomor_urut}/{kode_desa}/{bulan_romawi}/{tahun}',
        ]);
    }

    private function perangkatLewat(array $atribut = []): PerangkatDesa
    {
        return PerangkatDesa::factory()->create([
            'jabatan' => 'Staf',
            'jabatan_tunggal' => false,
            'nama' => 'Staf Lewat',
            'mulai' => '2020-01-01',
            // Kemarin menurut Jakarta, walau UTC masih tanggal ini.
            'selesai' => '2026-12-10',
            'status' => 'aktif',
            ...$atribut,
        ]);
    }

    public function test_perangkat_masa_lewat_ditandai_panel_tidak_tampil_publik_dan_status_tidak_diubah(): void
    {
        $this->withoutVite();
        $lewat = $this->perangkatLewat(['foto' => 'perangkat/foto/lewat.jpg']);
        $masih = PerangkatDesa::factory()->create([
            'nama' => 'Staf Masih Menjabat',
            'selesai' => '2026-12-11',
            'status' => 'aktif',
        ]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/admin/perangkat')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Perangkat/Index')
                ->where('jumlah_masa_lewat', 1)
                ->where('perangkat.0.masa_lewat', true)
                ->where('perangkat.1.masa_lewat', false));

        // Beranda: aktif hanya yang masih menjabat, masa lewat
        // dihitung terpisah agar angkanya tidak menyesatkan.
        $this->actingAs($admin)->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('modul.perangkat.aktif', 1)
                ->where('modul.perangkat.masa_lewat', 1)
                ->where('modul.perangkat.total', 2));

        $this->get('/profil')
            ->assertOk()
            ->assertSee('Staf Masih Menjabat')
            ->assertDontSee('Staf Lewat');
        $this->get("/profil/perangkat/{$lewat->id}/foto")->assertNotFound();

        // Data tidak dihapus dan status tidak diubah diam-diam.
        $this->assertSame('aktif', $lewat->fresh()->status);
        $this->assertSame('aktif', $masih->fresh()->status);
    }

    public function test_kepala_masa_lewat_tidak_bisa_penandatangan_pengaturan_tetap_dan_bisa_diperpanjang(): void
    {
        $this->withoutVite();
        $kepala = $this->perangkatLewat([
            'jabatan' => 'Kepala Desa', 'jabatan_tunggal' => true,
            'nama' => 'Kepala Lewat', 'urutan' => 1,
        ]);
        $sekdesLewat = $this->perangkatLewat([
            'jabatan' => 'Sekretaris Desa', 'jabatan_tunggal' => true,
            'nama' => 'Sekdes Lewat', 'urutan' => 2,
        ]);
        $staf = PerangkatDesa::factory()->create([
            'nama' => 'Staf Plt', 'selesai' => null, 'status' => 'aktif',
        ]);
        $admin = User::factory()->admin()->create();
        $jenis = JenisSurat::query()->where('kunci_baku', 'domisili')->firstOrFail();
        $dasar = [
            'jenis_surat_id' => $jenis->id,
            'keperluan' => 'mengurus KTP',
            'isian_manual' => ['nama' => 'Warga Manual'],
        ];
        $service = app(SuratService::class);

        foreach ([
            ['penandatangan' => 'kepala'],
            ['penandatangan' => 'an_sekdes'],
            ['penandatangan' => 'plt', 'penandatangan_id' => $sekdesLewat->id],
        ] as $pilihan) {
            try {
                $service->pratinjau([...$dasar, ...$pilihan]);
                $this->fail('Penandatangan masa lewat seharusnya ditolak: '.json_encode($pilihan));
            } catch (ValidationException $e) {
                $this->assertStringContainsString(
                    'masa jabatan',
                    mb_strtolower(collect($e->errors())->flatten()->implode(' ')),
                );
            }
        }

        // Plt yang masih menjabat tetap bisa, dan kop tidak rusak.
        $pratinjau = $service->pratinjau([
            ...$dasar, 'penandatangan' => 'plt', 'penandatangan_id' => $staf->id,
        ]);
        $this->assertSame('Staf Plt', $pratinjau['penandatangan']['nama']);
        $this->assertSame('Suka Maju', $pratinjau['kop']['nama_desa']);
        $this->assertSame('Kepala Lewat', PengaturanDesa::current()->nama_kepala_desa);

        // Formulir surat tidak menawarkan yang masa lewat.
        $this->actingAs($admin)->get('/admin/surat/buat')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('penandatangan.kepala_nama', null)
                ->where('penandatangan.kepala_masa_lewat', true)
                ->where('penandatangan.sekdes_nama', null)
                ->has('perangkat', 1)
                ->where('perangkat.0.id', $staf->id));

        // Jalan memperpanjang: ubah tanggal selesai, lalu kepala
        // bisa menandatangani lagi dan nama pengaturan utuh.
        $this->actingAs($admin)->put("/admin/perangkat/{$kepala->id}", [
            'jabatan' => 'Kepala Desa', 'jabatan_tunggal' => true,
            'nama' => 'Kepala Lewat', 'mulai' => '2020-01-01',
            'selesai' => '2030-12-31', 'status' => 'aktif',
            'urutan' => 1, 'versi' => $kepala->versi,
        ])->assertSessionHasNoErrors();
        $this->assertSame('Kepala Lewat', PengaturanDesa::current()->nama_kepala_desa);
        $pratinjau = $service->pratinjau([...$dasar, 'penandatangan' => 'kepala']);
        $this->assertSame('Kepala Lewat', $pratinjau['penandatangan']['nama']);
    }

    public function test_kepala_dibuat_atau_diubah_menjadi_masa_lewat_tidak_mengosongkan_pengaturan(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post('/admin/perangkat', [
            'jabatan' => 'Kepala Desa', 'nama' => 'Kepala Lewat',
            'mulai' => '2020-01-01', 'selesai' => '2026-12-10',
            'status' => 'aktif',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Kepala Lewat', PengaturanDesa::current()->nama_kepala_desa);
        // Dan tidak tampil di Profil publik, termasuk atribusi sambutan.
        $this->get('/profil')->assertOk()->assertDontSee('Kepala Lewat');
    }

    public function test_sambutan_dan_atribusi_kepala_masa_lewat_disembunyikan_di_beranda_dan_profil(): void
    {
        $kepala = $this->perangkatLewat([
            'jabatan' => 'Kepala Desa', 'jabatan_tunggal' => true,
            'nama' => 'Kepala Lewat', 'urutan' => 1,
        ]);

        foreach (['/', '/profil'] as $url) {
            $this->get($url)->assertOk()
                ->assertDontSee('Selamat datang di desa kami.')
                ->assertDontSee('Kepala Lewat');
        }
        // Isi pengaturan/konten tidak dihapus, hanya disembunyikan.
        $pengaturan = PengaturanDesa::current();
        $this->assertSame('Kepala Lewat', $pengaturan->nama_kepala_desa);
        $this->assertSame(
            'Selamat datang di desa kami.',
            $pengaturan->sambutan_kepala_desa,
        );

        // Diperpanjang: sambutan dan atribusi tampil lagi.
        $kepala->update(['selesai' => '2030-12-31']);
        foreach (['/', '/profil'] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('Selamat datang di desa kami.')
                ->assertSee('Kepala Lewat');
        }

        // Lewat lagi lalu dinonaktifkan: tidak lagi disembunyikan
        // atas nama masa jabatan lewat.
        $kepala->update(['selesai' => '2026-12-10', 'status' => 'nonaktif']);
        foreach (['/', '/profil'] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('Selamat datang di desa kami.')
                ->assertSee('Kepala Lewat');
        }
    }

    public function test_kepala_masa_lewat_tidak_jadi_penandatangan_cetak_dan_variabel_template(): void
    {
        $this->withoutVite();
        $this->perangkatLewat([
            'jabatan' => 'Kepala Desa', 'jabatan_tunggal' => true,
            'nama' => 'Kepala Lewat', 'urutan' => 1,
        ]);
        $plt = PerangkatDesa::factory()->create([
            'nama' => 'Staf Plt', 'selesai' => null, 'status' => 'aktif',
        ]);
        $admin = User::factory()->admin()->create();

        // Nama pengaturan sama dengan kepala lewat bukan jalan
        // pintas di cetak daftar maupun cetak inventaris.
        foreach (['/admin/perangkat/cetak', '/admin/inventaris/cetak'] as $url) {
            $this->actingAs($admin)->get($url)
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('penandatangan.nama', null)
                    ->where('penandatangan.jabatan', 'Kepala Desa'));
        }

        // Variabel template tidak terisi kepala lewat walau
        // penandatangan Plt sah; yang tampil penandatangannya.
        $jenis = JenisSurat::query()->where('kunci_baku', 'domisili')->firstOrFail();
        $jenis->update([
            'template_redaksi' => 'Kepala desa: {{nama_kepala_desa}}.'
                ."\n\nUntuk keperluan {{keperluan}}.",
        ]);
        $dasar = [
            'jenis_surat_id' => $jenis->id,
            'keperluan' => 'mengurus KTP',
            'isian_manual' => ['nama' => 'Warga Manual'],
            'penandatangan' => 'plt',
            'penandatangan_id' => $plt->id,
        ];
        $pratinjau = app(SuratService::class)->pratinjau($dasar);
        $this->assertStringContainsString('Kepala desa: Staf Plt.', $pratinjau['isi_html']);
        $this->assertStringNotContainsString('Kepala Lewat', $pratinjau['isi_html']);

        // Fallback manual nama pengaturan yang berbeda tetap
        // dihormati di cetak dan variabel template.
        PengaturanDesa::current()->update([
            'nama_kepala_desa' => 'Kepala Manual Beda',
        ]);
        foreach (['/admin/perangkat/cetak', '/admin/inventaris/cetak'] as $url) {
            $this->actingAs($admin)->get($url)
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('penandatangan.nama', 'Kepala Manual Beda'));
        }
        $pratinjau = app(SuratService::class)->pratinjau($dasar);
        $this->assertStringContainsString(
            'Kepala desa: Kepala Manual Beda.',
            $pratinjau['isi_html'],
        );
        $this->assertStringNotContainsString('Kepala Lewat', $pratinjau['isi_html']);
    }

    private function operatorInventaris(array $izin): User
    {
        return User::factory()->operatorDenganIzin($izin)->create();
    }

    public function test_massal_jumlah_lebih_dari_satu_tidak_bisa_diubah_satuan_diam_diam(): void
    {
        $aset = AsetDesa::factory()->create([
            'kode' => 'AST-KURSI', 'nama' => 'Kursi plastik',
            'kategori' => 'peralatan_mesin', 'pencatatan' => 'massal',
            'jumlah' => 20, 'satuan' => 'buah',
        ]);
        $pengelola = $this->operatorInventaris([
            'inventaris.lihat', 'inventaris.ubah',
        ]);
        $muatan = [
            'kode' => 'AST-KURSI', 'nama' => 'Kursi plastik',
            'kategori' => 'peralatan_mesin', 'pencatatan' => 'satuan',
            'jumlah' => 1, 'satuan' => 'buah', 'kondisi' => 'baik',
        ];

        // Jumlah dipaksa 1 oleh klien pun server memblokir dan
        // menyebut jumlah sekarang.
        $this->actingAs($pengelola)->put("/admin/inventaris/{$aset->id}", $muatan)
            ->assertSessionHasErrors('pencatatan');
        $this->assertStringContainsString(
            '20 buah',
            session('errors')->first('pencatatan'),
        );

        // Lewat kategori terkunci satuan juga diblokir.
        $this->actingAs($pengelola)->put("/admin/inventaris/{$aset->id}", [
            ...$muatan, 'kategori' => 'tanah', 'pencatatan' => 'massal',
        ])->assertSessionHasErrors('pencatatan');
        $aset->refresh();
        $this->assertSame('massal', $aset->pencatatan);
        $this->assertSame(20, $aset->jumlah);

        // Jalan sah: kurangi jumlah menjadi 1 dulu (tetap massal),
        // baru ubah ke satuan.
        $this->actingAs($pengelola)->put("/admin/inventaris/{$aset->id}", [
            ...$muatan, 'pencatatan' => 'massal', 'jumlah' => 1,
        ])->assertSessionHasNoErrors();
        $this->actingAs($pengelola)->put("/admin/inventaris/{$aset->id}", $muatan)
            ->assertSessionHasNoErrors();
        $this->assertSame('satuan', $aset->fresh()->pencatatan);
    }

    public function test_aset_dihapuskan_bisa_dipulihkan_berizin_dan_tercatat_riwayat(): void
    {
        $aset = AsetDesa::factory()->dihapuskan()->create([
            'kode' => 'AST-PULIH',
            'alasan_penghapusan' => 'Salah catat, ternyata masih ada.',
            'tanggal_penghapusan' => '2026-12-01',
        ]);

        // Tanpa izin ubah tidak bisa.
        $this->actingAs($this->operatorInventaris(['inventaris.lihat']))
            ->post("/admin/inventaris/{$aset->id}/pulihkan")
            ->assertForbidden();
        $this->assertSame(AsetDesa::STATUS_DIHAPUSKAN, $aset->fresh()->status);

        $pengelola = $this->operatorInventaris([
            'inventaris.lihat', 'inventaris.ubah',
        ]);
        $this->actingAs($pengelola)
            ->post("/admin/inventaris/{$aset->id}/pulihkan")
            ->assertSessionHasNoErrors()
            ->assertRedirect("/admin/inventaris/{$aset->id}");
        $aset->refresh();
        $this->assertSame(AsetDesa::STATUS_AKTIF, $aset->status);
        $this->assertNull($aset->alasan_penghapusan);
        $this->assertNull($aset->tanggal_penghapusan);

        $log = AuditLog::where('aksi', 'inventaris_dipulihkan')->firstOrFail();
        $this->assertStringContainsString(
            'Salah catat',
            json_encode($log->perubahan),
        );

        // Memulihkan aset yang sudah aktif ditolak.
        $this->actingAs($pengelola)
            ->post("/admin/inventaris/{$aset->id}/pulihkan")
            ->assertSessionHasErrors('aset');
    }

    public function test_hapus_permanen_wajib_lewat_hapuskan_beralasan_dulu(): void
    {
        $aset = AsetDesa::factory()->create(['kode' => 'AST-HAPUS']);
        $penghapus = $this->operatorInventaris([
            'inventaris.lihat', 'inventaris.ubah', 'inventaris.hapus',
        ]);

        // Langsung dari aktif ditolak server.
        $this->actingAs($penghapus)->delete("/admin/inventaris/{$aset->id}")
            ->assertSessionHasErrors('aset');
        $this->assertStringContainsString(
            'hapuskan',
            mb_strtolower(session('errors')->first('aset')),
        );
        $this->assertDatabaseHas('aset_desa', ['id' => $aset->id]);

        $this->actingAs($penghapus)
            ->post("/admin/inventaris/{$aset->id}/hapuskan", [
                'alasan_penghapusan' => 'Catatan salah dibuat.',
                'tanggal_penghapusan' => '2026-12-11',
            ])->assertSessionHasNoErrors();
        $this->actingAs($penghapus)->delete("/admin/inventaris/{$aset->id}")
            ->assertSessionHasNoErrors()
            ->assertRedirect('/admin/inventaris');
        $this->assertDatabaseMissing('aset_desa', ['id' => $aset->id]);
    }

    public function test_aset_dipinjam_tidak_bisa_dihapuskan_dihapus_permanen_atau_dipulihkan_aneh(): void
    {
        $aset = AsetDesa::factory()->create([
            'kode' => 'AST-PINJAM', 'kategori' => 'peralatan_mesin',
            'pencatatan' => 'massal', 'jumlah' => 5, 'satuan' => 'buah',
        ]);
        PeminjamanAset::factory()->create([
            'aset_desa_id' => $aset->id, 'jumlah' => 2,
            'tanggal_pinjam' => '2026-12-10',
            'tanggal_rencana_kembali' => '2026-12-20',
            'tanggal_kembali' => null,
        ]);
        $pengelola = $this->operatorInventaris([
            'inventaris.lihat', 'inventaris.ubah', 'inventaris.hapus',
        ]);

        $this->actingAs($pengelola)
            ->post("/admin/inventaris/{$aset->id}/hapuskan", [
                'alasan_penghapusan' => 'Rusak berat.',
                'tanggal_penghapusan' => '2026-12-11',
            ])->assertSessionHasErrors('alasan_penghapusan');
        $this->actingAs($pengelola)->delete("/admin/inventaris/{$aset->id}")
            ->assertSessionHasErrors('aset');
        $this->assertDatabaseHas('aset_desa', [
            'id' => $aset->id, 'status' => AsetDesa::STATUS_AKTIF,
        ]);

        // Keadaan aneh di data lama: dihapuskan tetapi masih ada
        // peminjaman aktif. Pulihkan pun ditolak sampai kembali.
        $aset->update([
            'status' => AsetDesa::STATUS_DIHAPUSKAN,
            'alasan_penghapusan' => 'Data lama tidak konsisten.',
            'tanggal_penghapusan' => '2026-12-11',
        ]);
        $this->actingAs($pengelola)
            ->post("/admin/inventaris/{$aset->id}/pulihkan")
            ->assertSessionHasErrors('aset');
        $this->actingAs($pengelola)->delete("/admin/inventaris/{$aset->id}")
            ->assertSessionHasErrors('aset');
        $this->assertSame(AsetDesa::STATUS_DIHAPUSKAN, $aset->fresh()->status);
    }

    public function test_backup_pengaman_lebih_24_jam_tidak_bisa_dipilih_dan_server_menolak(): void
    {
        $this->withoutVite();
        $akar = sys_get_temp_dir().'/awandesa-g3-'.uniqid();
        foreach (['privat', 'publik', 'backup'] as $d) {
            File::ensureDirectoryExists("{$akar}/{$d}");
        }
        config([
            'awandesa.backup_path' => "{$akar}/backup",
            'awandesa.privat_path' => "{$akar}/privat",
            'awandesa.publik_path' => "{$akar}/publik",
        ]);

        try {
            // Nama berkas memakai UTC (8 Des 20.00 UTC), waktu buat
            // sebenarnya 9 Des 03.00 WIB, umur lebih dari 24 jam.
            $lama = 'pengaman-20261208-200000-abc123.zip';
            File::put("{$akar}/backup/{$lama}", 'zip-lama');
            File::put("{$akar}/backup/".pathinfo($lama, PATHINFO_FILENAME).'.json', json_encode([
                'nama' => $lama, 'jenis' => 'pengaman',
                'dibuat' => '2026-12-08T20:00:00+00:00',
                'ukuran' => 8, 'versi_app' => '0.8.0',
            ]));
            $segar = 'pengaman-20261210-100000-def456.zip';
            File::put("{$akar}/backup/{$segar}", 'zip-segar');
            File::put("{$akar}/backup/".pathinfo($segar, PATHINFO_FILENAME).'.json', json_encode([
                'nama' => $segar, 'jenis' => 'pengaman',
                'dibuat' => '2026-12-10T10:00:00+00:00',
                'ukuran' => 9, 'versi_app' => '0.8.1',
            ]));

            $daftar = collect(app(BackupService::class)->daftar())
                ->keyBy('nama');
            $this->assertFalse($daftar[$lama]['dapat_dipilih_pengaman']);
            $this->assertStringContainsString('9 Desember 2026', $daftar[$lama]['dibuat_label']);
            $this->assertStringContainsString('03.00', $daftar[$lama]['dibuat_label']);
            $this->assertStringContainsString('WIB', $daftar[$lama]['dibuat_label']);
            $this->assertStringContainsString('hari', $daftar[$lama]['umur_label']);
            $this->assertSame('0.8.0', $daftar[$lama]['versi_app']);
            $this->assertTrue($daftar[$segar]['dapat_dipilih_pengaman']);
            $this->assertStringContainsString('10 Desember 2026', $daftar[$segar]['dibuat_label']);
            $this->assertStringContainsString('17.00', $daftar[$segar]['dibuat_label']);
            $this->assertStringContainsString('jam', $daftar[$segar]['umur_label']);

            // Server menolak yang lama walau dipaksakan.
            try {
                app(BackupService::class)->pastikanPengamanSegar($lama);
                $this->fail('Backup pengaman lama seharusnya ditolak server.');
            } catch (ValidationException $e) {
                $this->assertStringContainsString(
                    '24 jam',
                    $e->errors()['backup_pengaman'][0],
                );
            }

            $admin = User::factory()->admin()->create();
            $sesi = ['auth.password_confirmed_at' => time()];
            // Pilihan Restore dan Update membawa penanda tidak
            // dapat dipilih beserta tanggal lokal, umur, versi.
            $this->actingAs($admin)->withSession($sesi)
                ->get('/admin/pengaturan/backup?tab=restore')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('daftar.0.nama', $segar)
                    ->where('daftar.1.dapat_dipilih_pengaman', false)
                    ->where('daftar.1.versi_app', '0.8.0'));
            $this->actingAs($admin)->withSession($sesi)
                ->get('/admin/pengaturan/update')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('daftar_pengaman.1.nama', $lama)
                    ->where('daftar_pengaman.1.dapat_dipilih_pengaman', false)
                    ->where('daftar_pengaman.1.versi_app', '0.8.0'));

            // Restore yang dipaksakan memakai pengaman lama ditolak.
            $paket = "{$akar}/paket.zip";
            File::put($paket, 'bukan-zip');
            $this->actingAs($admin)->withSession($sesi)
                ->post('/admin/pengaturan/backup/restore', [
                    'paket' => new UploadedFile($paket, 'paket.zip', 'application/zip', null, true),
                    'kata_sandi' => 'sandi-rahasia-123',
                    'konfirmasi' => 'PULIHKAN',
                    'backup_pengaman' => $lama,
                ])->assertSessionHasErrors('backup_pengaman');
        } finally {
            File::deleteDirectory($akar);
        }
    }

    public function test_meta_backup_rusak_atau_masa_depan_tidak_crash_dan_tidak_bisa_dipilih(): void
    {
        $this->withoutVite();
        $akar = sys_get_temp_dir().'/awandesa-g3-meta-'.uniqid();
        foreach (['privat', 'publik', 'backup'] as $d) {
            File::ensureDirectoryExists("{$akar}/{$d}");
        }
        config([
            'awandesa.backup_path' => "{$akar}/backup",
            'awandesa.privat_path' => "{$akar}/privat",
            'awandesa.publik_path' => "{$akar}/publik",
        ]);

        try {
            // Sekarang 2026-12-10T17:30:00+00:00 (00.30 WIB).
            $kasus = [
                'pengaman-20261210-170000-rusak1.zip' => 'bukan-tanggal',
                'pengaman-20261210-170000-kosong.zip' => '',
                'pengaman-20261210-170000-array1.zip' => ['rusak'],
                // Lebih dari 24 jam di masa depan: dulu umur
                // ter-clamp 0 sehingga bisa dipilih.
                'pengaman-20261212-170000-depan1.zip' => '2026-12-12T17:30:00+00:00',
            ];
            foreach ($kasus as $nama => $dibuat) {
                File::put("{$akar}/backup/{$nama}", 'zip');
                File::put(
                    "{$akar}/backup/".pathinfo($nama, PATHINFO_FILENAME).'.json',
                    json_encode([
                        'nama' => $nama, 'jenis' => 'pengaman',
                        'dibuat' => $dibuat,
                        'ukuran' => 3, 'versi_app' => '0.8.1',
                    ]),
                );
            }

            $daftar = collect(app(BackupService::class)->daftar())
                ->keyBy('nama');
            foreach (array_keys($kasus) as $nama) {
                $this->assertFalse(
                    $daftar[$nama]['dapat_dipilih_pengaman'],
                    $nama,
                );
                $this->assertSame(
                    'umur tidak diketahui',
                    $daftar[$nama]['umur_label'],
                    $nama,
                );
                try {
                    app(BackupService::class)->pastikanPengamanSegar($nama);
                    $this->fail("Pengaman {$nama} seharusnya ditolak server.");
                } catch (ValidationException $e) {
                    $this->assertArrayHasKey('backup_pengaman', $e->errors());
                }
            }
            $this->assertSame(
                'waktu buat tidak diketahui',
                $daftar['pengaman-20261210-170000-rusak1.zip']['dibuat_label'],
            );

            // Daftar Restore dan Update tidak 500.
            $admin = User::factory()->admin()->create();
            $sesi = ['auth.password_confirmed_at' => time()];
            $this->actingAs($admin)->withSession($sesi)
                ->get('/admin/pengaturan/backup?tab=restore')
                ->assertOk();
            $this->actingAs($admin)->withSession($sesi)
                ->get('/admin/pengaturan/update')
                ->assertOk();

            // Restore yang dipaksakan ditolak server.
            $paket = "{$akar}/paket.zip";
            File::put($paket, 'bukan-zip');
            $this->actingAs($admin)->withSession($sesi)
                ->post('/admin/pengaturan/backup/restore', [
                    'paket' => new UploadedFile($paket, 'paket.zip', 'application/zip', null, true),
                    'kata_sandi' => 'sandi-rahasia-123',
                    'konfirmasi' => 'PULIHKAN',
                    'backup_pengaman' => 'pengaman-20261212-170000-depan1.zip',
                ])->assertSessionHasErrors('backup_pengaman');

            // Jalur Update memakai gerbang pengaman yang sama dan
            // menolak sebelum berkas apa pun disentuh.
            try {
                app(UpdateService::class)->terapkan(
                    $paket,
                    'pengaman-20261210-170000-rusak1.zip',
                    $admin,
                    ['versi' => '9.9.9', 'berkas' => []],
                );
                $this->fail('Update dengan pengaman rusak seharusnya ditolak.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('backup_pengaman', $e->errors());
            }
        } finally {
            File::deleteDirectory($akar);
        }
    }
}
