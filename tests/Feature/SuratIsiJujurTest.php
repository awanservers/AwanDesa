<?php

namespace Tests\Feature;

use App\Models\JenisSurat;
use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\Surat;
use App\Models\User;
use App\Services\SuratService;
use App\Support\PolaNomorSurat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Perbaikan v0.2.1 Task 2: isi surat jujur untuk sumber manual,
 * penghasilan SKTM tercetak, kode desa tidak terpotong, pesan
 * sukses tidak dobel, dan pola nomor wajib {kode}+{tahun}.
 */
class SuratIsiJujurTest extends TestCase
{
    use RefreshDatabase;

    private SuratService $service;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-09 10:00:00');
        $this->service = app(SuratService::class);
        $this->operator = User::factory()->operatorDenganIzin([
            'surat.lihat', 'surat.tambah', 'penduduk.lihat',
        ])->create();
        PengaturanDesa::factory()->terpasang()->create([
            'nama_desa' => 'Persemakmuran',
            'kecamatan' => 'Cibinong',
            'kabupaten' => 'Bogor',
            'provinsi' => 'Jawa Barat',
            'alamat' => 'Jl. Raya Desa No. 1',
            'kode_desa_singkat' => null,
            'pola_nomor_surat' => '{kode}/{nomor_urut}/{kode_desa}/{bulan_romawi}/{tahun}',
            'nama_kepala_desa' => 'Kepala Pengaturan',
        ]);
    }

    private function jenis(string $kunciBaku): JenisSurat
    {
        return JenisSurat::query()->where('kunci_baku', $kunciBaku)->firstOrFail();
    }

    private function penduduk(): Penduduk
    {
        return Penduduk::factory()->create([
            'nik' => '3201014912000001',
            'nama' => 'Siti Warga',
            'jenis_kelamin' => 'P',
            'tempat_lahir' => 'Bogor',
            'tanggal_lahir' => '2000-12-10',
            'alamat' => 'Jl. Kenanga No. 2',
        ]);
    }

    public function test_manual_tidak_mengklaim_benar_penduduk_dan_field_kosong_bertanda_strip(): void
    {
        $surat = $this->service->terbitkan([
            'jenis_surat_id' => $this->jenis('domisili')->id,
            'keperluan' => 'mengurus KTP',
            'isian_manual' => ['nama' => 'Budi Belum Tercatat'],
        ], $this->operator);

        $isi = $surat->snapshot['isi_html'];
        $this->assertStringNotContainsString('benar penduduk', $isi);
        $this->assertStringContainsString('belum tercatat', $isi);
        $this->assertStringContainsString('Berdasarkan keterangan', $isi);
        // Field manual kosong tampil bertanda strip, tidak hilang diam-diam.
        $this->assertStringContainsString('NIK: -', $isi);
        $this->assertStringContainsString('Agama: -', $isi);
        $this->assertStringContainsString('Pekerjaan: -', $isi);
        $this->assertStringContainsString('Alamat: -', $isi);
    }

    public function test_catatan_manual_sebelum_keperluan_dan_penutup(): void
    {
        // Template buatan desa tanpa frasa baku: catatan belum
        // tercatat disisipkan sebelum keperluan/penutup, bukan
        // sesudah "Demikian...".
        $jenis = JenisSurat::create([
            'nama' => 'Surat Keterangan Khusus',
            'kode_klasifikasi' => '470',
            'template_redaksi' => implode("\n\n", [
                'Yang bertanda tangan menerangkan bahwa:',
                "Nama: {{nama}}\nAlamat: {{alamat}}",
                'Surat keterangan ini dibuat untuk keperluan {{keperluan}}.',
                'Demikian surat keterangan ini dibuat dengan sebenarnya '
                .'untuk dipergunakan sebagaimana mestinya.',
            ]),
            'field_tambahan' => [],
            'izinkan_nonaktif' => false,
            'aktif' => true,
            'urutan' => 99,
        ]);

        $surat = $this->service->terbitkan([
            'jenis_surat_id' => $jenis->id,
            'keperluan' => 'mengurus KTP',
            'isian_manual' => ['nama' => 'Budi Belum Tercatat'],
        ], $this->operator);

        $isi = $surat->snapshot['isi_html'];
        $posisiCatatan = strpos($isi, 'Catatan: surat ini dibuat');
        $this->assertNotFalse($posisiCatatan);
        $this->assertLessThan(
            strpos($isi, 'dibuat untuk keperluan'),
            $posisiCatatan,
        );
        $this->assertLessThan(strpos($isi, 'Demikian'), $posisiCatatan);
    }

    public function test_tercatat_tetap_benar_penduduk(): void
    {
        $surat = $this->service->terbitkan([
            'jenis_surat_id' => $this->jenis('domisili')->id,
            'keperluan' => 'mengurus KTP',
            'penduduk_id' => $this->penduduk()->id,
        ], $this->operator);

        $this->assertStringContainsString(
            'adalah benar penduduk Desa Persemakmuran',
            $surat->snapshot['isi_html'],
        );
    }

    public function test_penghasilan_sktm_yang_diisi_tercetak_dan_kosong_tidak_muncul(): void
    {
        $penduduk = $this->penduduk();
        $dengan = $this->service->terbitkan([
            'jenis_surat_id' => $this->jenis('sktm')->id,
            'keperluan' => 'bantuan sosial',
            'penduduk_id' => $penduduk->id,
            'isian_tambahan' => ['penghasilan_per_bulan' => '1500000'],
        ], $this->operator);
        $this->assertStringContainsString(
            'Penghasilan per bulan: Rp1.500.000',
            $dengan->snapshot['isi_html'],
        );

        $tanpa = $this->service->terbitkan([
            'jenis_surat_id' => $this->jenis('sktm')->id,
            'keperluan' => 'bantuan sosial',
            'penduduk_id' => $penduduk->id,
            'isian_tambahan' => [],
        ], $this->operator);
        $this->assertStringNotContainsString(
            'Penghasilan per bulan',
            $tanpa->snapshot['isi_html'],
        );
    }

    public function test_kode_desa_persemakmuran_tidak_terpotong(): void
    {
        $this->assertSame(
            'Ds-Persemakmuran',
            PengaturanDesa::kodeDesaSingkatDariNama('Persemakmuran'),
        );

        $surat = $this->service->terbitkan([
            'jenis_surat_id' => $this->jenis('domisili')->id,
            'keperluan' => 'mengurus KTP',
            'penduduk_id' => $this->penduduk()->id,
        ], $this->operator);
        $this->assertSame(
            '470/001/Ds-Persemakmuran/XII/2026',
            $surat->nomor_lengkap,
        );
    }

    public function test_pesan_sukses_tidak_dobel_surat(): void
    {
        $this->actingAs($this->operator)->post('/admin/surat', [
            'jenis_surat_id' => $this->jenis('domisili')->id,
            'sumber' => 'tercatat',
            'penduduk_id' => $this->penduduk()->id,
            'isian_manual' => null,
            'keperluan' => 'mengurus KTP',
            'isian_tambahan' => [],
            'penandatangan' => 'kepala',
            'penandatangan_id' => null,
        ])->assertSessionHasNoErrors()
            ->assertSessionHas(
                'status',
                'Surat Keterangan Domisili nomor '
                .'470/001/Ds-Persemakmuran/XII/2026 berhasil diterbitkan.',
            );
    }

    public function test_pola_nomor_wajib_kode_dan_tahun(): void
    {
        $this->assertNotNull(PolaNomorSurat::validasi('{nomor_urut}/{tahun}'));
        $this->assertStringContainsString(
            '{kode}',
            (string) PolaNomorSurat::validasi('{nomor_urut}/{tahun}'),
        );
        $this->assertNotNull(PolaNomorSurat::validasi('{kode}/{nomor_urut}'));
        $this->assertStringContainsString(
            '{tahun}',
            (string) PolaNomorSurat::validasi('{kode}/{nomor_urut}'),
        );
        $this->assertNull(PolaNomorSurat::validasi('{kode}/{nomor_urut}/{tahun}'));
    }

    public function test_pola_lama_tersimpan_pesan_perbaikan_jelas_saat_terbit(): void
    {
        PengaturanDesa::current()->update([
            'pola_nomor_surat' => '{nomor_urut}/{tahun}',
        ]);

        try {
            $this->service->terbitkan([
                'jenis_surat_id' => $this->jenis('domisili')->id,
                'keperluan' => 'mengurus KTP',
                'penduduk_id' => $this->penduduk()->id,
            ], $this->operator);
            $this->fail('Pola lama tanpa {kode} harus ditolak dengan pesan jelas.');
        } catch (ValidationException $e) {
            $pesan = implode(' ', $e->errors()['pola_nomor_surat'] ?? []);
            $this->assertStringContainsString('{kode}', $pesan);
            $this->assertStringContainsString('Pengaturan', $pesan);
        }
        $this->assertSame(0, Surat::count());
    }

    public function test_migrasi_memperbaiki_kode_terpotong_dan_pola_lama(): void
    {
        PengaturanDesa::current()->update([
            'kode_desa_singkat' => 'Ds-Persemakmura',
            'pola_nomor_surat' => '{nomor_urut}/{tahun}',
        ]);

        $migrasi = require database_path(
            'migrations/2026_12_09_220000_perbaiki_kode_desa_dan_pola_nomor_lama.php',
        );
        $migrasi->up();

        $pengaturan = PengaturanDesa::current()->fresh();
        $this->assertSame('Ds-Persemakmuran', $pengaturan->kode_desa_singkat);
        $this->assertSame(
            '{kode}/{nomor_urut}/{tahun}',
            $pengaturan->pola_nomor_surat,
        );

        // Pola yang sudah sah dan kode pilihan admin tidak disentuh.
        PengaturanDesa::current()->update([
            'kode_desa_singkat' => 'Ds-Psm',
            'pola_nomor_surat' => 'BARU/{kode}/{nomor_urut}/{tahun}',
        ]);
        $migrasi->up();
        $pengaturan = PengaturanDesa::current()->fresh();
        $this->assertSame('Ds-Psm', $pengaturan->kode_desa_singkat);
        $this->assertSame(
            'BARU/{kode}/{nomor_urut}/{tahun}',
            $pengaturan->pola_nomor_surat,
        );
    }
}
