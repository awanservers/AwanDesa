<?php

namespace Tests\Feature;

use App\Models\JenisSurat;
use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\Surat;
use App\Models\User;
use App\Services\SuratService;
use App\Support\KatalogJenisSurat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Uji update dari skema v0.1.0 (fase 1, sebelum layanan surat) ke
 * fase 2 lewat jalur yang sama dengan paket update bertanda tangan:
 * migrasi aditif lalu sinkronisasi katalog (jalur update tidak
 * menjalankan db:seed). Data penduduk dan pengaturan lama harus
 * utuh, delapan jenis surat baku muncul, jenis baku yang dihapus
 * admin tidak hidup lagi pada sinkronisasi berikutnya, dan surat
 * domisili dapat diterbitkan serta terverifikasi sesudah update.
 */
class UpdateFase2Test extends TestCase
{
    use RefreshDatabase;

    /** Migrasi fase 2, urut dari yang paling baru untuk rollback. */
    private const MIGRASI_FASE_2 = [
        // Perbaikan penomoran v0.2.1 ikut digulung balik agar
        // fixture benar-benar skema sebelum layanan surat.
        'database/migrations/2026_12_09_210000_penomoran_surat_per_kode_klasifikasi.php',
        'database/migrations/2026_12_09_200000_create_surat_tables.php',
        'database/migrations/2026_12_09_190000_tambah_kode_pos_dan_kode_desa_singkat.php',
    ];

    private User $admin;

    private PengaturanDesa $pengaturan;

    private Penduduk $penduduk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-09 10:00:00');
    }

    /**
     * Bangun fixture desa v0.1.0: data fase 1 terisi, lalu migrasi
     * fase 2 digulung balik sehingga skema persis seperti instalasi
     * lama sebelum paket update dipasang.
     */
    private function buatFixtureV010(): void
    {
        $this->admin = User::factory()->admin()->create([
            'username' => 'admin.desa',
            'name' => 'Admin Desa',
        ]);
        $this->pengaturan = PengaturanDesa::factory()->terpasang()->create([
            'nama_desa' => 'Persemakmuran',
            'kecamatan' => 'Cibinong',
            'kabupaten' => 'Bogor',
            'provinsi' => 'Jawa Barat',
            'alamat' => 'Jl. Raya Desa No. 1',
            'telepon' => '0251-000000',
            'email' => 'persemakmuran@desa.id',
            'nama_kepala_desa' => 'Kepala Desa Lama',
            'versi_terpasang' => '0.1.0',
        ]);
        $this->penduduk = Penduduk::factory()->create([
            'nik' => '3201014912000001',
            'nama' => 'Siti Warga Lama',
            'status_aktif' => 'aktif',
        ]);

        foreach (self::MIGRASI_FASE_2 as $path) {
            $kode = Artisan::call('migrate:rollback', [
                '--path' => $path,
                '--force' => true,
            ]);
            $this->assertSame(0, $kode, Artisan::output());
        }

        // Skema benar-benar kembali ke v0.1.0 sebelum update.
        $this->assertFalse(Schema::hasTable('jenis_surat'));
        $this->assertFalse(Schema::hasTable('surat'));
        $this->assertFalse(Schema::hasColumn('pengaturan_desa', 'kode_pos'));
        $this->assertFalse(Schema::hasColumn('pengaturan_desa', 'pola_nomor_surat'));
    }

    /** Jalur update fase 1: migrasi, lalu sinkronisasi katalog. */
    private function jalankanUpdateFase2(): void
    {
        $kode = Artisan::call('migrate', ['--force' => true]);
        $this->assertSame(0, $kode, Artisan::output());
        // UpdateService::jalankanMigrasi memanggil sinkronisasi ini
        // sesudah migrasi; restore backup lama juga memanggilnya.
        KatalogJenisSurat::sinkronkan();
    }

    public function test_update_dari_v010_data_utuh_dan_delapan_jenis_baku_muncul(): void
    {
        $this->buatFixtureV010();
        $this->jalankanUpdateFase2();

        foreach ([
            'jenis_surat', 'surat', 'penghitung_nomor_surat',
            'jenis_surat_baku_terhapus',
        ] as $tabel) {
            $this->assertTrue(Schema::hasTable($tabel), $tabel);
        }
        foreach (['kode_pos', 'kode_desa_singkat', 'pola_nomor_surat'] as $kolom) {
            $this->assertTrue(Schema::hasColumn('pengaturan_desa', $kolom), $kolom);
        }

        // Pengaturan lama utuh; kolom baru kosong dengan pola nomor
        // bawaan, versi terpasang tetap catatan lama sampai paket
        // update menaikkannya.
        $pengaturan = PengaturanDesa::current();
        $this->assertSame('Persemakmuran', $pengaturan->nama_desa);
        $this->assertSame('Cibinong', $pengaturan->kecamatan);
        $this->assertSame('Bogor', $pengaturan->kabupaten);
        $this->assertSame('Jl. Raya Desa No. 1', $pengaturan->alamat);
        $this->assertSame('0251-000000', $pengaturan->telepon);
        $this->assertSame('persemakmuran@desa.id', $pengaturan->email);
        $this->assertSame('Kepala Desa Lama', $pengaturan->nama_kepala_desa);
        $this->assertSame('0.1.0', $pengaturan->versi_terpasang);
        $this->assertNull($pengaturan->kode_pos);
        $this->assertNull($pengaturan->kode_desa_singkat);
        $this->assertSame(
            '{kode}/{nomor_urut}/{kode_desa}/{bulan_romawi}/{tahun}',
            $pengaturan->pola_nomor_surat,
        );

        // Penduduk dan akun lama utuh.
        $this->assertSame(1, Penduduk::count());
        $penduduk = Penduduk::firstOrFail();
        $this->assertSame('Siti Warga Lama', $penduduk->nama);
        $this->assertSame('3201014912000001', $penduduk->nik);
        $this->assertSame('aktif', $penduduk->status_aktif);
        $this->assertDatabaseHas('users', ['username' => 'admin.desa']);

        // Delapan jenis baku muncul aktif, tanpa duplikat walau
        // sinkronisasi jalur update berjalan lagi.
        KatalogJenisSurat::sinkronkan();
        $kunci = JenisSurat::pluck('kunci_baku')->sort()->values()->all();
        $this->assertSame([
            'belum_menikah', 'domisili', 'kelahiran', 'kematian',
            'pengantar_pindah', 'sktm', 'umum', 'usaha',
        ], $kunci);
        $this->assertSame(8, JenisSurat::where('aktif', true)->count());
    }

    public function test_surat_domisili_terbit_dan_terverifikasi_sesudah_update(): void
    {
        $this->buatFixtureV010();
        $this->jalankanUpdateFase2();

        $domisili = JenisSurat::where('kunci_baku', 'domisili')->firstOrFail();
        $surat = app(SuratService::class)->terbitkan([
            'jenis_surat_id' => $domisili->id,
            'penduduk_id' => $this->penduduk->id,
            'keperluan' => 'mengurus KTP',
        ], $this->admin);

        $this->assertSame(Surat::STATUS_TERBIT, $surat->status);
        $this->assertSame(1, $surat->nomor_urut);
        // Kode desa singkat desa lama masih kosong; nomor memakai
        // turunan nama desa, bukan segmen kosong.
        $this->assertSame('470/001/Ds-Persemakmuran/XII/2026', $surat->nomor_lengkap);
        $this->assertGreaterThanOrEqual(32, strlen($surat->kode_verifikasi));
        $isi = (string) ($surat->snapshot['isi_html'] ?? '');
        $this->assertStringContainsString('Siti Warga Lama', $isi);
        $this->assertStringContainsString('Persemakmuran', $isi);

        // QR verifikasi publik membuka keaslian tanpa NIK.
        $this->get('/verifikasi/'.$surat->kode_verifikasi)
            ->assertOk()
            ->assertSee('Persemakmuran')
            ->assertSee('Surat Keterangan Domisili')
            ->assertSee('470/001/Ds-Persemakmuran/XII/2026')
            ->assertSee('Siti Warga Lama')
            ->assertSee('Terbit')
            ->assertDontSee('3201014912000001');
    }

    public function test_jenis_baku_terhapus_dan_perubahan_desa_dihormati_sinkronisasi_berikutnya(): void
    {
        $this->buatFixtureV010();
        $this->jalankanUpdateFase2();

        // Admin menyesuaikan satu jenis baku, menambah jenis sendiri,
        // dan menghapus keras satu jenis baku (tombstone).
        $sktm = JenisSurat::where('kunci_baku', 'sktm')->firstOrFail();
        $sktm->update([
            'nama' => 'SKTM Versi Desa',
            'template_redaksi' => 'Redaksi desa {{nama}} untuk {{keperluan}}.',
            'aktif' => false,
        ]);
        JenisSurat::create([
            'kunci_baku' => null,
            'nama' => 'Surat Keterangan Desa Sendiri',
            'kode_klasifikasi' => '470',
            'template_redaksi' => 'Redaksi {{nama}} untuk {{keperluan}}.',
            'field_tambahan' => [],
            'izinkan_nonaktif' => false,
            'aktif' => true,
            'urutan' => 99,
        ]);
        $umum = JenisSurat::where('kunci_baku', 'umum')->firstOrFail();
        KatalogJenisSurat::catatTerhapus($umum);
        $umum->delete();

        // Sinkronisasi update/restore berikutnya tidak menghidupkan
        // yang terhapus dan tidak menimpa perubahan desa.
        KatalogJenisSurat::sinkronkan();
        KatalogJenisSurat::sinkronkan();

        $this->assertDatabaseMissing('jenis_surat', ['kunci_baku' => 'umum']);
        $sktm->refresh();
        $this->assertSame('SKTM Versi Desa', $sktm->nama);
        // Kalimat desa utuh; placeholder penghasilan disisipkan
        // sinkronisasi v0.8.3.
        $this->assertSame(
            "Redaksi desa {{nama}} untuk {{keperluan}}.\n\n"
            .'Penghasilan per bulan: Rp{{isian_penghasilan_per_bulan}}',
            $sktm->template_redaksi,
        );
        $this->assertFalse($sktm->aktif);
        $this->assertDatabaseHas('jenis_surat', [
            'nama' => 'Surat Keterangan Desa Sendiri',
        ]);
        $this->assertSame(8, JenisSurat::count());
    }

    public function test_versi_aplikasi_fase_2(): void
    {
        $this->assertSame('0.8.4', config('awandesa.versi'));
    }
}
