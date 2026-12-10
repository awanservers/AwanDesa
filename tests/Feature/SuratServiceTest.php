<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\JenisSurat;
use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\PerangkatDesa;
use App\Models\Surat;
use App\Models\User;
use App\Services\SuratService;
use App\Support\KatalogIzin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SuratServiceTest extends TestCase
{
    use RefreshDatabase;

    private SuratService $service;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-09 10:00:00');
        $this->service = app(SuratService::class);
        $this->operator = User::factory()->operator()->create();
        PengaturanDesa::factory()->terpasang()->create([
            'nama_desa' => 'Suka Maju',
            'kecamatan' => 'Cibinong',
            'kabupaten' => 'Bogor',
            'provinsi' => 'Jawa Barat',
            'alamat' => 'Jl. Raya Desa No. 1',
            'telepon' => '0251-000000',
            'email' => 'desa@example.id',
            'kode_pos' => '16911',
            // Desa terpasang sebelum fase 2 bisa belum punya kode
            // singkat; service harus menurunkannya dari nama desa.
            'kode_desa_singkat' => null,
            'pola_nomor_surat' => '{kode}/{nomor_urut}/{kode_desa}/{bulan_romawi}/{tahun}',
            'nama_kepala_desa' => 'Kepala Pengaturan',
        ]);
    }

    private function jenis(string $kunciBaku): JenisSurat
    {
        return JenisSurat::query()->where('kunci_baku', $kunciBaku)->firstOrFail();
    }

    private function penduduk(array $atribut = []): Penduduk
    {
        return Penduduk::factory()->create([
            'nik' => '3201014912000001',
            'nama' => 'Siti Warga',
            'jenis_kelamin' => 'P',
            'tempat_lahir' => 'Bogor',
            // Belum berulang tahun pada 9 Desember 2026: umur 25.
            'tanggal_lahir' => '2000-12-10',
            'alamat' => 'Jl. Kenanga No. 2',
            ...$atribut,
        ]);
    }

    /** @param array<string, mixed> $data */
    private function terbitkan(array $data): Surat
    {
        return $this->service->terbitkan([
            'jenis_surat_id' => $this->jenis('domisili')->id,
            'keperluan' => 'mengurus KTP',
            ...$data,
        ], $this->operator);
    }

    public function test_terbit_dua_surat_nomor_berurutan_dan_snapshot_lengkap(): void
    {
        $penduduk = $this->penduduk();

        $pertama = $this->terbitkan(['penduduk_id' => $penduduk->id]);
        $kedua = $this->terbitkan(['penduduk_id' => $penduduk->id]);

        $this->assertSame(1, $pertama->nomor_urut);
        $this->assertSame(2, $kedua->nomor_urut);
        $this->assertSame(2026, $pertama->tahun);
        // kode_desa_singkat null diturunkan dari nama desa, bukan
        // segmen kosong pada nomor.
        $this->assertSame('470/001/Ds-SukaMaju/XII/2026', $pertama->nomor_lengkap);
        $this->assertSame('470/002/Ds-SukaMaju/XII/2026', $kedua->nomor_lengkap);
        $this->assertSame(Surat::STATUS_TERBIT, $pertama->status);
        $this->assertFalse($pertama->sumber_manual);
        $this->assertSame('mengurus KTP', $pertama->keperluan);
        $this->assertSame($this->operator->id, $pertama->penerbit_id);
        $this->assertSame('2026-12-09 10:00:00', $pertama->diterbitkan_pada->format('Y-m-d H:i:s'));

        // Kode verifikasi 128 bit hex dan tidak sama antar surat.
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $pertama->kode_verifikasi);
        $this->assertNotSame($pertama->kode_verifikasi, $kedua->kode_verifikasi);

        $snapshot = $pertama->snapshot;
        $this->assertSame('Suka Maju', $snapshot['kop']['nama_desa']);
        $this->assertSame('16911', $snapshot['kop']['kode_pos']);
        $this->assertSame('Surat Keterangan Domisili', $snapshot['jenis']['nama']);
        $this->assertSame('Siti Warga', $snapshot['warga']['nama']);
        $this->assertSame('3201014912000001', $snapshot['warga']['nik']);
        $this->assertSame(25, $snapshot['warga']['umur']);
        $this->assertStringContainsString('Siti Warga', $snapshot['isi_html']);
        $this->assertStringContainsString('Umur: 25 tahun', $snapshot['isi_html']);
        $this->assertStringContainsString('mengurus KTP', $snapshot['isi_html']);
        // Tanpa perangkat kepala desa aktif, nama dari pengaturan.
        $this->assertSame('Kepala Pengaturan', $snapshot['penandatangan']['nama']);
        $this->assertSame('Kepala Desa', $snapshot['penandatangan']['jabatan']);
        $this->assertSame($snapshot['penandatangan'], $pertama->penandatangan);

        // Penghitung per kode klasifikasi per tahun (v0.2.1),
        // bukan lagi per jenis surat.
        $this->assertDatabaseHas('penghitung_nomor_surat', [
            'kode_klasifikasi' => '470',
            'tahun' => 2026,
            'nilai_terakhir' => 2,
        ]);
    }

    public function test_kode_desa_singkat_pengaturan_dipakai_bila_ada(): void
    {
        PengaturanDesa::current()->update(['kode_desa_singkat' => 'Ds-Psm']);
        $surat = $this->terbitkan(['penduduk_id' => $this->penduduk()->id]);

        $this->assertSame('470/001/Ds-Psm/XII/2026', $surat->nomor_lengkap);
    }

    public function test_kegagalan_validasi_tidak_membakar_nomor(): void
    {
        $penduduk = $this->penduduk();

        // Keperluan wajib: semua template baku merujuknya.
        try {
            $this->terbitkan(['penduduk_id' => $penduduk->id, 'keperluan' => '  ']);
            $this->fail('Keperluan kosong harus ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('keperluan', $e->errors());
        }

        // Field tambahan wajib jenis usaha belum diisi.
        try {
            $this->terbitkan([
                'jenis_surat_id' => $this->jenis('usaha')->id,
                'penduduk_id' => $penduduk->id,
                'isian_tambahan' => ['nama_usaha' => 'Warung Siti'],
            ]);
            $this->fail('Field tambahan wajib kosong harus ditolak.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }

        $this->assertSame(0, Surat::count());
        $surat = $this->terbitkan(['penduduk_id' => $penduduk->id]);
        $this->assertSame(1, $surat->nomor_urut);
    }

    public function test_transaksi_bersarang_dan_rollback_tidak_menggandakan_nomor(): void
    {
        $penduduk = $this->penduduk();

        // Dua penerbitan di dalam satu transaksi luar (simulasi urut
        // paksa): penghitung yang sama dipakai, nomor tidak dobel.
        [$satu, $dua] = DB::transaction(fn (): array => [
            $this->terbitkan(['penduduk_id' => $penduduk->id]),
            $this->terbitkan(['penduduk_id' => $penduduk->id]),
        ]);
        $this->assertSame([1, 2], [$satu->nomor_urut, $dua->nomor_urut]);

        // Penerbitan yang transaksinya digagalkan pemanggil tidak
        // membakar nomor: suratnya memang tidak pernah terbit.
        try {
            DB::transaction(function () use ($penduduk): void {
                $this->terbitkan(['penduduk_id' => $penduduk->id]);
                throw new \RuntimeException('gagal sesudah terbit');
            });
            $this->fail('Transaksi luar harus gagal.');
        } catch (\RuntimeException) {
        }
        $berikutnya = $this->terbitkan(['penduduk_id' => $penduduk->id]);
        $this->assertSame(3, $berikutnya->nomor_urut);
        $this->assertSame(
            [1, 2, 3],
            Surat::orderBy('nomor_urut')->pluck('nomor_urut')->all(),
        );
    }

    public function test_nomor_reset_tiap_tahun(): void
    {
        $penduduk = $this->penduduk();
        $this->terbitkan(['penduduk_id' => $penduduk->id]);
        $this->terbitkan(['penduduk_id' => $penduduk->id]);

        $this->travelTo('2027-01-05 09:00:00');
        $surat = $this->terbitkan(['penduduk_id' => $penduduk->id]);

        $this->assertSame(1, $surat->nomor_urut);
        $this->assertSame(2027, $surat->tahun);
        $this->assertSame('470/001/Ds-SukaMaju/I/2027', $surat->nomor_lengkap);
    }

    public function test_tanggal_terbit_dan_nomor_mengikuti_zona_jakarta(): void
    {
        // 31 Des 2026 17.30 UTC = 1 Jan 2027 00.30 WIB: tanggal
        // surat, bulan romawi, dan tahun nomor sudah tahun baru,
        // sedangkan timestamp tersimpan tetap UTC.
        $this->travelTo('2026-12-31 17:30:00');
        $penduduk = $this->penduduk();

        $pratinjau = $this->service->pratinjau([
            'jenis_surat_id' => $this->jenis('domisili')->id,
            'penduduk_id' => $penduduk->id,
            'keperluan' => 'mengurus KTP',
        ]);
        $this->assertSame('2027-01-01', $pratinjau['tanggal_surat']);

        $surat = $this->terbitkan(['penduduk_id' => $penduduk->id]);
        $this->assertSame('2027-01-01', $surat->snapshot['tanggal_surat']);
        $this->assertSame(2027, $surat->tahun);
        $this->assertSame(1, $surat->nomor_urut);
        $this->assertSame('470/001/Ds-SukaMaju/I/2027', $surat->nomor_lengkap);
        $this->assertSame(
            '2026-12-31 17:30:00',
            $surat->diterbitkan_pada->format('Y-m-d H:i:s'),
        );
    }

    public function test_penduduk_nonaktif_ditolak_kecuali_kematian_dan_pindah(): void
    {
        $meninggal = $this->penduduk(['status_aktif' => 'meninggal', 'nik' => '3201014912000002']);
        $pindah = $this->penduduk(['status_aktif' => 'pindah', 'nik' => '3201014912000003']);

        foreach ([$meninggal, $pindah] as $penduduk) {
            try {
                $this->terbitkan(['penduduk_id' => $penduduk->id]);
                $this->fail('Domisili untuk penduduk nonaktif harus ditolak.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('penduduk_id', $e->errors());
            }
        }

        $kematian = $this->terbitkan([
            'jenis_surat_id' => $this->jenis('kematian')->id,
            'penduduk_id' => $meninggal->id,
            'isian_tambahan' => [
                'tanggal_meninggal' => '2026-12-01',
                'jam_meninggal' => '08:30',
                'tempat_meninggal' => 'Bogor',
                'sebab_meninggal' => 'sakit',
                'nama_pelapor' => 'Budi Pelapor',
                'nik_pelapor' => '3201010101900001',
                'tanggal_lahir_pelapor' => '1990-01-01',
                'pekerjaan_pelapor' => 'Petani',
                'alamat_pelapor' => 'Jl. Kenanga No. 2',
                'hubungan_pelapor' => 'Anak kandung',
            ],
        ]);
        $this->assertSame(Surat::STATUS_TERBIT, $kematian->status);
        // Isian tanggal mentah dirender bahasa Indonesia.
        $this->assertStringContainsString('1 Desember 2026', $kematian->snapshot['isi_html']);

        $pengantar = $this->terbitkan([
            'jenis_surat_id' => $this->jenis('pengantar_pindah')->id,
            'penduduk_id' => $pindah->id,
            'isian_tambahan' => [
                'alamat_tujuan' => 'Jl. Tujuan No. 9, Jakarta',
                'alasan_pindah' => 'pekerjaan',
            ],
        ]);
        $this->assertSame(Surat::STATUS_TERBIT, $pengantar->status);
    }

    public function test_izinkan_nonaktif_jenis_buatan_dihormati_service(): void
    {
        // Jenis buatan desa yang flag-nya dinyalakan admin boleh
        // untuk penduduk meninggal dan pindah; flag mati tetap
        // menolak keduanya.
        $jenisLain = JenisSurat::create([
            'nama' => 'Surat Keterangan Khusus',
            'kode_klasifikasi' => '470',
            'template_redaksi' => 'Nama: {{nama}} untuk keperluan {{keperluan}}.',
            'field_tambahan' => [],
            'izinkan_nonaktif' => true,
            'aktif' => true,
            'urutan' => 99,
        ]);
        $meninggal = $this->penduduk(['status_aktif' => 'meninggal']);
        $pindah = $this->penduduk([
            'status_aktif' => 'pindah', 'nik' => '3201014912000003',
        ]);

        foreach ([$meninggal, $pindah] as $penduduk) {
            $surat = $this->terbitkan([
                'jenis_surat_id' => $jenisLain->id,
                'penduduk_id' => $penduduk->id,
            ]);
            $this->assertSame(Surat::STATUS_TERBIT, $surat->status);
        }

        // Flag dimatikan: penduduk nonaktif ditolak lagi.
        $jenisLain->update(['izinkan_nonaktif' => false]);
        try {
            $this->terbitkan([
                'jenis_surat_id' => $jenisLain->id,
                'penduduk_id' => $meninggal->id,
            ]);
            $this->fail('Flag mati harus menolak penduduk nonaktif.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('penduduk_id', $e->errors());
        }
    }

    public function test_manual_tanpa_penduduk_terbit_bertanda_manual(): void
    {
        $surat = $this->terbitkan([
            'isian_manual' => [
                'nama' => 'Budi Belum Tercatat',
                'nik' => '3201010101900009',
                'tempat_lahir' => 'Depok',
                'tanggal_lahir' => '1990-01-01',
                'alamat' => 'Jl. Singgah No. 3',
            ],
        ]);

        $this->assertTrue($surat->sumber_manual);
        $this->assertNull($surat->penduduk_id);
        $this->assertSame('Budi Belum Tercatat', $surat->isian_manual['nama']);
        $this->assertSame('Budi Belum Tercatat', $surat->snapshot['warga']['nama']);
        $this->assertTrue($surat->snapshot['warga']['sumber_manual']);
        $this->assertStringContainsString('Budi Belum Tercatat', $surat->snapshot['isi_html']);
        // Umur manual ikut terhitung dari tanggal lahir mentah.
        $this->assertStringContainsString('Umur: 36 tahun', $surat->snapshot['isi_html']);
    }

    public function test_manual_tanpa_nama_dan_tanpa_sumber_ditolak(): void
    {
        try {
            $this->terbitkan(['isian_manual' => ['alamat' => 'Jl. Saja']]);
            $this->fail('Manual tanpa nama harus ditolak.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }

        $this->expectException(ValidationException::class);
        $this->terbitkan([]);
    }

    public function test_jenis_nonaktif_dan_tidak_ditemukan_ditolak(): void
    {
        $penduduk = $this->penduduk();
        $this->jenis('domisili')->update(['aktif' => false]);

        try {
            $this->terbitkan(['penduduk_id' => $penduduk->id]);
            $this->fail('Jenis nonaktif harus ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('jenis_surat_id', $e->errors());
        }

        $this->expectException(ValidationException::class);
        $this->terbitkan(['jenis_surat_id' => 999999, 'penduduk_id' => $penduduk->id]);
    }

    public function test_penandatangan_kepala_an_sekdes_dan_plt(): void
    {
        $penduduk = $this->penduduk();
        PerangkatDesa::factory()->kepalaDesaAktif()->create(['nama' => 'Kepala Perangkat']);
        PerangkatDesa::factory()->sekretarisDesaAktif()->create(['nama' => 'Sekdes Aktif']);
        $staf = PerangkatDesa::factory()->create(['nama' => 'Staf Plt', 'jabatan' => 'Kasi Pelayanan']);

        $kepala = $this->terbitkan(['penduduk_id' => $penduduk->id]);
        $this->assertSame('Kepala Perangkat', $kepala->penandatangan['nama']);
        $this->assertSame('Kepala Desa', $kepala->penandatangan['jabatan']);

        $an = $this->terbitkan([
            'penduduk_id' => $penduduk->id,
            'penandatangan' => 'an_sekdes',
        ]);
        $this->assertSame('Sekdes Aktif', $an->penandatangan['nama']);
        $this->assertSame('Sekretaris Desa', $an->penandatangan['jabatan']);
        $this->assertStringContainsString('a.n. Kepala Desa', $an->penandatangan['keterangan']);
        $this->assertSame($an->penandatangan, $an->snapshot['penandatangan']);

        $plt = $this->terbitkan([
            'penduduk_id' => $penduduk->id,
            'penandatangan' => 'plt',
            'penandatangan_id' => $staf->id,
        ]);
        $this->assertSame('Staf Plt', $plt->penandatangan['nama']);
        $this->assertSame('Plt. Kepala Desa', $plt->penandatangan['jabatan']);
    }

    public function test_an_sekdes_tanpa_sekretaris_aktif_ditolak_tanpa_membakar_nomor(): void
    {
        $penduduk = $this->penduduk();

        try {
            $this->terbitkan([
                'penduduk_id' => $penduduk->id,
                'penandatangan' => 'an_sekdes',
            ]);
            $this->fail('a.n. tanpa sekretaris aktif harus ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('penandatangan', $e->errors());
        }

        $surat = $this->terbitkan(['penduduk_id' => $penduduk->id]);
        $this->assertSame(1, $surat->nomor_urut);
    }

    public function test_batal_beralasan_dan_nomor_tidak_dipakai_ulang(): void
    {
        $penduduk = $this->penduduk();
        $surat = $this->terbitkan(['penduduk_id' => $penduduk->id]);

        try {
            $this->service->batalkan($surat, '  ', $this->operator);
            $this->fail('Batal tanpa alasan harus ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('alasan_batal', $e->errors());
        }
        $this->assertSame(Surat::STATUS_TERBIT, $surat->fresh()->status);

        $this->service->batalkan($surat, 'Salah nama warga', $this->operator);
        $batal = $surat->fresh();
        $this->assertSame(Surat::STATUS_DIBATALKAN, $batal->status);
        $this->assertSame('Salah nama warga', $batal->alasan_batal);
        $this->assertNotNull($batal->dibatalkan_pada);

        // Batal kedua ditolak, nomor batal tidak dipakai ulang.
        try {
            $this->service->batalkan($batal, 'Lagi', $this->operator);
            $this->fail('Batal kedua harus ditolak.');
        } catch (ValidationException) {
        }
        $berikutnya = $this->terbitkan(['penduduk_id' => $penduduk->id]);
        $this->assertSame(2, $berikutnya->nomor_urut);
    }

    public function test_snapshot_tidak_berubah_setelah_data_berubah(): void
    {
        $penduduk = $this->penduduk();
        $surat = $this->terbitkan(['penduduk_id' => $penduduk->id]);
        $snapshotAwal = $surat->snapshot;

        $penduduk->update(['nama' => 'Nama Berubah']);
        $this->jenis('domisili')->update(['template_redaksi' => 'Redaksi baru {{nama}}']);
        PengaturanDesa::current()->update(['nama_desa' => 'Desa Berubah']);

        $this->assertSame($snapshotAwal, $surat->fresh()->snapshot);
        $this->assertStringContainsString('Siti Warga', $surat->fresh()->snapshot['isi_html']);
    }

    public function test_audit_terbit_dan_batal_tanpa_nik_penuh(): void
    {
        $penduduk = $this->penduduk();
        $surat = $this->terbitkan(['penduduk_id' => $penduduk->id]);
        $this->service->batalkan($surat, 'Salah keperluan', $this->operator);

        $audit = AuditLog::query()
            ->where('model_type', Surat::class)
            ->where('model_id', $surat->id)
            ->orderBy('id')->get();
        $this->assertSame(['surat_diterbitkan', 'surat_dibatalkan'], $audit->pluck('aksi')->all());
        foreach ($audit as $baris) {
            $this->assertStringNotContainsString(
                '3201014912000001',
                json_encode($baris->perubahan, JSON_UNESCAPED_SLASHES),
            );
            $this->assertSame($this->operator->id, $baris->user_id);
        }
        $this->assertStringContainsString(
            '470/001/Ds-SukaMaju/XII/2026',
            json_encode($audit[0]->perubahan, JSON_UNESCAPED_SLASHES),
        );
    }

    public function test_modul_surat_aktif_di_katalog_izin(): void
    {
        $grup = collect(KatalogIzin::terkelompok())->keyBy('modul');
        $this->assertFalse($grup['surat']['belum_aktif']);
    }

    public function test_manual_bernik_penduduk_nonaktif_tidak_melewati_aturan(): void
    {
        $meninggal = $this->penduduk([
            'status_aktif' => 'meninggal', 'nik' => '3201014912000011',
        ]);
        $manual = [
            'nama' => 'Siti Warga',
            'nik' => $meninggal->nik,
            'alamat' => 'Jl. Kenanga No. 2',
        ];

        // Domisili lewat jalur manual tetap ditolak.
        try {
            $this->terbitkan(['isian_manual' => $manual]);
            $this->fail('Manual ber-NIK penduduk meninggal harus ditolak untuk domisili.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('isian_manual.nik', $e->errors());
        }

        // Pengantar pindah juga bukan untuk yang meninggal.
        try {
            $this->terbitkan([
                'jenis_surat_id' => $this->jenis('pengantar_pindah')->id,
                'isian_manual' => $manual,
                'isian_tambahan' => [
                    'alamat_tujuan' => 'Jl. Tujuan No. 9',
                    'alasan_pindah' => 'pekerjaan',
                ],
            ]);
            $this->fail('Pengantar pindah untuk penduduk meninggal harus ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('isian_manual.nik', $e->errors());
        }

        // Surat kematian untuk NIK yang sama diterima.
        $kematian = $this->terbitkan([
            'jenis_surat_id' => $this->jenis('kematian')->id,
            'isian_manual' => $manual,
            'isian_tambahan' => [
                'tanggal_meninggal' => '2026-12-01',
                'jam_meninggal' => '08:30',
                'tempat_meninggal' => 'Bogor',
                'sebab_meninggal' => 'sakit',
                'nama_pelapor' => 'Budi Pelapor',
                'nik_pelapor' => '3201010101900001',
                'tanggal_lahir_pelapor' => '1990-01-01',
                'pekerjaan_pelapor' => 'Petani',
                'alamat_pelapor' => 'Jl. Kenanga No. 2',
                'hubungan_pelapor' => 'Anak kandung',
            ],
        ]);
        $this->assertSame(Surat::STATUS_TERBIT, $kematian->status);
        $this->assertTrue($kematian->sumber_manual);
    }

    public function test_status_nonaktif_harus_sesuai_jenisnya(): void
    {
        $meninggal = $this->penduduk([
            'status_aktif' => 'meninggal', 'nik' => '3201014912000012',
        ]);
        $pindah = $this->penduduk([
            'status_aktif' => 'pindah', 'nik' => '3201014912000013',
        ]);

        // Meninggal bukan untuk pengantar pindah, pindah keluar
        // bukan untuk surat kematian.
        try {
            $this->terbitkan([
                'jenis_surat_id' => $this->jenis('pengantar_pindah')->id,
                'penduduk_id' => $meninggal->id,
                'isian_tambahan' => [
                    'alamat_tujuan' => 'Jl. Tujuan No. 9',
                    'alasan_pindah' => 'pekerjaan',
                ],
            ]);
            $this->fail('Pengantar pindah untuk penduduk meninggal harus ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('penduduk_id', $e->errors());
        }

        try {
            $this->terbitkan([
                'jenis_surat_id' => $this->jenis('kematian')->id,
                'penduduk_id' => $pindah->id,
                'isian_tambahan' => [
                    'tanggal_meninggal' => '2026-12-01',
                    'jam_meninggal' => '08:30',
                    'tempat_meninggal' => 'Bogor',
                    'sebab_meninggal' => 'sakit',
                    'nama_pelapor' => 'Budi Pelapor',
                    'nik_pelapor' => '3201010101900001',
                    'tanggal_lahir_pelapor' => '1990-01-01',
                    'pekerjaan_pelapor' => 'Petani',
                    'alamat_pelapor' => 'Jl. Kenanga No. 2',
                    'hubungan_pelapor' => 'Anak kandung',
                ],
            ]);
            $this->fail('Surat kematian untuk penduduk pindah harus ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('penduduk_id', $e->errors());
        }

        $this->assertSame(0, Surat::count());
    }

    public function test_logo_dibekukan_ke_salinan_khusus_surat(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('logo/logo-awal.png', 'isi-logo-awal');
        PengaturanDesa::current()->update(['logo_path' => 'logo/logo-awal.png']);
        $penduduk = $this->penduduk();

        $surat = $this->terbitkan(['penduduk_id' => $penduduk->id]);
        $logoSnapshot = $surat->snapshot['kop']['logo_path'];
        $this->assertNotSame('logo/logo-awal.png', $logoSnapshot);
        // Salinan di logo/<hash>.<ext> agar lolos storage/.htaccess
        // document root akar (hanya storage/logo/* yang diloloskan).
        $this->assertMatchesRegularExpression(
            '#^logo/[a-f0-9]{64}\.png$#', $logoSnapshot,
        );
        Storage::disk('public')->assertExists($logoSnapshot);
        $this->assertSame(
            'isi-logo-awal',
            Storage::disk('public')->get($logoSnapshot),
        );

        // Logo pengaturan diganti: berkas lama dihapus controller,
        // salinan snapshot harus tetap ada untuk cetak ulang arsip.
        Storage::disk('public')->delete('logo/logo-awal.png');
        PengaturanDesa::current()->update(['logo_path' => null]);
        Storage::disk('public')->assertExists($logoSnapshot);
        $this->assertSame(
            $logoSnapshot,
            $surat->fresh()->snapshot['kop']['logo_path'],
        );
    }

    public function test_logo_hilang_dari_disk_snapshot_tanpa_logo(): void
    {
        Storage::fake('public');
        PengaturanDesa::current()->update(['logo_path' => 'logo/sudah-hilang.png']);

        $surat = $this->terbitkan(['penduduk_id' => $this->penduduk()->id]);

        $this->assertNull($surat->snapshot['kop']['logo_path']);
    }

    public function test_audit_menyamarkan_pola_16_digit_di_teks_bebas(): void
    {
        $penduduk = $this->penduduk();
        $surat = $this->terbitkan([
            'penduduk_id' => $penduduk->id,
            'keperluan' => 'melampirkan NIK 3201014912000001 untuk bank',
        ]);
        $this->service->batalkan(
            $surat,
            'NIK 3201014912000001 salah ketik',
            $this->operator,
        );

        // Kolom surat sendiri utuh; hanya audit yang disamarkan.
        $this->assertStringContainsString(
            '3201014912000001',
            $surat->fresh()->keperluan,
        );
        $audit = AuditLog::query()
            ->where('model_type', Surat::class)
            ->where('model_id', $surat->id)
            ->orderBy('id')->get();
        $this->assertCount(2, $audit);
        foreach ($audit as $baris) {
            $teks = json_encode($baris->perubahan, JSON_UNESCAPED_SLASHES);
            $this->assertStringNotContainsString('3201014912000001', $teks);
            $this->assertStringContainsString('320101******0001', $teks);
        }
    }
}
