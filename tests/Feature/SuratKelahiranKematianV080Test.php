<?php

namespace Tests\Feature;

use App\Models\JenisSurat;
use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\User;
use App\Services\SuratService;
use App\Support\KatalogJenisSurat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SuratKelahiranKematianV080Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-11 01:00:00');
        PengaturanDesa::factory()->terpasang()->create([
            'nama_desa' => 'Suka Maju',
            'kecamatan' => 'Cibinong',
            'kabupaten' => 'Bogor',
        ]);
    }

    private function jenis(string $kunci): JenisSurat
    {
        return JenisSurat::query()->where('kunci_baku', $kunci)->firstOrFail();
    }

    /** @return array<string, string> */
    private function pelapor(): array
    {
        return [
            'nama_pelapor' => 'Budi Pelapor',
            'nik_pelapor' => '3201010101900001',
            'tanggal_lahir_pelapor' => '1990-01-01',
            'pekerjaan_pelapor' => 'Petani',
            'alamat_pelapor' => 'Jl. Kenanga No. 2',
            'hubungan_pelapor' => 'Ayah kandung',
        ];
    }

    public function test_katalog_kelahiran_dan_kematian_lengkap(): void
    {
        foreach (['kelahiran', 'kematian'] as $kunci) {
            $field = collect($this->jenis($kunci)->field_tambahan)
                ->keyBy('kunci');
            foreach ([
                'nama_pelapor', 'nik_pelapor', 'tanggal_lahir_pelapor',
                'pekerjaan_pelapor', 'alamat_pelapor', 'hubungan_pelapor',
            ] as $pelapor) {
                $this->assertArrayHasKey($pelapor, $field, "{$kunci}: {$pelapor}");
                $this->assertTrue($field[$pelapor]['wajib']);
            }
        }
        $kelahiran = collect($this->jenis('kelahiran')->field_tambahan)->keyBy('kunci');
        $this->assertSame('jam', $kelahiran['jam_lahir_bayi']['tipe']);
        $kematian = collect($this->jenis('kematian')->field_tambahan)->keyBy('kunci');
        $this->assertSame('jam', $kematian['jam_meninggal']['tipe']);
        $this->assertTrue($kematian['sebab_meninggal']['wajib']);
        $this->assertSame(
            'Penyebab kematian',
            $kematian['sebab_meninggal']['label'],
        );
    }

    public function test_sinkronkan_menaikkan_template_lama_yang_belum_diubah(): void
    {
        $pembuka = 'Yang bertanda tangan di bawah ini, Kepala Desa '
            .'{{nama_desa}}, Kecamatan {{kecamatan}}, Kabupaten '
            .'{{kabupaten}}, menerangkan bahwa:';
        $identitas = implode("\n", [
            'Nama: {{nama}}',
            'NIK: {{nik}}',
            'Tempat/Tanggal Lahir: {{tempat_lahir}}, {{tanggal_lahir}}',
            'Jenis Kelamin: {{jenis_kelamin}}',
            'Agama: {{agama}}',
            'Pekerjaan: {{pekerjaan}}',
            'Status Perkawinan: {{status_perkawinan}}',
            'Alamat: {{alamat}}, Dusun {{dusun}}, RT {{rt}}/RW {{rw}}, '
            .'Desa {{nama_desa}}',
        ]);
        $keperluan = 'Surat keterangan ini dibuat untuk keperluan {{keperluan}}.';
        $penutup = 'Demikian surat keterangan ini dibuat dengan sebenarnya '
            .'untuk dipergunakan sebagaimana mestinya.';

        $this->jenis('kelahiran')->update([
            'nama' => 'Nama Ubahan Desa',
            'aktif' => false,
            'field_tambahan' => [
                ['kunci' => 'nama_bayi', 'label' => 'Nama bayi', 'tipe' => 'teks', 'wajib' => true],
                ['kunci' => 'jenis_kelamin_bayi', 'label' => 'Jenis kelamin bayi', 'tipe' => 'teks', 'wajib' => true],
                ['kunci' => 'tempat_lahir_bayi', 'label' => 'Tempat lahir bayi', 'tipe' => 'teks', 'wajib' => true],
                ['kunci' => 'tanggal_lahir_bayi', 'label' => 'Tanggal lahir bayi', 'tipe' => 'tanggal', 'wajib' => true],
                ['kunci' => 'nama_ayah', 'label' => 'Nama ayah', 'tipe' => 'teks', 'wajib' => true],
                ['kunci' => 'nama_ibu', 'label' => 'Nama ibu', 'tipe' => 'teks', 'wajib' => true],
            ],
            'template_redaksi' => implode("\n\n", [
                $pembuka,
                'Pada tanggal {{isian_tanggal_lahir_bayi}} di '
                .'{{isian_tempat_lahir_bayi}} telah lahir seorang anak '
                .'{{isian_jenis_kelamin_bayi}} bernama {{isian_nama_bayi}}, '
                .'anak dari {{isian_nama_ayah}} dan {{isian_nama_ibu}}.',
                'Surat keterangan kelahiran ini dibuat berdasarkan '
                ."keterangan pelapor berikut:\n".$identitas,
                $keperluan,
                $penutup,
            ]),
        ]);
        $this->jenis('kematian')->update([
            'nama' => 'Nama Ubahan Desa',
            'aktif' => false,
            'field_tambahan' => [
                ['kunci' => 'tanggal_meninggal', 'label' => 'Tanggal meninggal', 'tipe' => 'tanggal', 'wajib' => true],
                ['kunci' => 'tempat_meninggal', 'label' => 'Tempat meninggal', 'tipe' => 'teks', 'wajib' => true],
                ['kunci' => 'sebab_meninggal', 'label' => 'Sebab meninggal', 'tipe' => 'teks', 'wajib' => false],
            ],
            'template_redaksi' => implode("\n\n", [
                $pembuka,
                $identitas,
                'Yang bersangkutan adalah benar penduduk Desa {{nama_desa}} '
                .'yang telah meninggal dunia pada tanggal '
                .'{{isian_tanggal_meninggal}} di {{isian_tempat_meninggal}}.',
                $keperluan,
                $penutup,
            ]),
        ]);

        KatalogJenisSurat::sinkronkan();

        foreach (['kelahiran', 'kematian'] as $kunci) {
            $jenis = $this->jenis($kunci);
            $field = collect($jenis->field_tambahan)->pluck('kunci');
            $this->assertContains('nama_pelapor', $field, $kunci);
            $this->assertContains('nik_pelapor', $field, $kunci);
            $this->assertStringContainsString(
                'isian_nama_pelapor',
                $jenis->template_redaksi,
            );
            // Nama dan status aktif ubahan desa tidak ditimpa.
            $this->assertSame('Nama Ubahan Desa', $jenis->nama);
            $this->assertFalse($jenis->aktif);
        }
        $this->assertContains(
            'jam_lahir_bayi',
            collect($this->jenis('kelahiran')->field_tambahan)->pluck('kunci'),
        );
        $this->assertContains(
            'jam_meninggal',
            collect($this->jenis('kematian')->field_tambahan)->pluck('kunci'),
        );
    }

    public function test_sinkronkan_redaksi_buatan_desa_dilengkapi_tanpa_ditimpa(): void
    {
        // Aturan v0.8.2: redaksi buatan desa tidak ditimpa, tetapi
        // field baku yang hilang ditambahkan dan placeholder-nya
        // disisipkan, agar template live yang belum lengkap ikut
        // lengkap tanpa menghapus kalimat atau field desa.
        $this->jenis('kelahiran')->update([
            'template_redaksi' => 'Redaksi buatan desa {{nama}}.',
        ]);
        $this->jenis('kematian')->update([
            'field_tambahan' => [
                ['kunci' => 'catatan_desa', 'label' => 'Catatan desa', 'tipe' => 'teks', 'wajib' => false],
            ],
        ]);

        KatalogJenisSurat::sinkronkan();

        $kelahiran = $this->jenis('kelahiran');
        $this->assertStringStartsWith(
            'Redaksi buatan desa {{nama}}.',
            $kelahiran->template_redaksi,
        );
        $this->assertStringContainsString(
            '{{isian_jam_lahir_bayi}}',
            $kelahiran->template_redaksi,
        );
        $kematian = $this->jenis('kematian');
        $kunci = collect($kematian->field_tambahan)->pluck('kunci');
        $this->assertSame('catatan_desa', $kunci[0]);
        $this->assertContains('jam_meninggal', $kunci);
        $this->assertContains('sebab_meninggal', $kunci);
    }

    public function test_terbit_kelahiran_dan_kematian_lengkap(): void
    {
        $operator = User::factory()->operator()->create();
        $ayah = Penduduk::factory()->create(['nama' => 'Budi Pelapor']);
        $meninggal = Penduduk::factory()->create([
            'nama' => 'Siti Warga',
            'status_aktif' => 'meninggal',
        ]);
        $service = app(SuratService::class);

        $kelahiran = $service->terbitkan([
            'jenis_surat_id' => $this->jenis('kelahiran')->id,
            'penduduk_id' => $ayah->id,
            'keperluan' => 'mengurus akta kelahiran',
            'isian_tambahan' => [
                'nama_bayi' => 'Bayi Suka',
                'jenis_kelamin_bayi' => 'Laki-laki',
                'tempat_lahir_bayi' => 'Puskesmas Cibinong',
                // 7 Desember 2026 adalah Senin.
                'tanggal_lahir_bayi' => '2026-12-07',
                'jam_lahir_bayi' => '08:30',
                'nama_ayah' => 'Budi Pelapor',
                'nama_ibu' => 'Sari Ibu',
                ...$this->pelapor(),
            ],
        ], $operator);
        $isi = $kelahiran->snapshot['isi_html'];
        foreach ([
            'Bayi Suka', 'Laki-laki', 'Senin, 7 Desember 2026',
            '08.30 WIB', 'Puskesmas Cibinong', 'Sari Ibu',
            '3201010101900001', '1 Januari 1990', 'Petani',
            'Ayah kandung',
        ] as $teks) {
            $this->assertStringContainsString($teks, $isi);
        }

        $kematian = $service->terbitkan([
            'jenis_surat_id' => $this->jenis('kematian')->id,
            'penduduk_id' => $meninggal->id,
            'keperluan' => 'mengurus akta kematian',
            'isian_tambahan' => [
                // 1 Desember 2026 adalah Selasa.
                'tanggal_meninggal' => '2026-12-01',
                'jam_meninggal' => '23:45',
                'tempat_meninggal' => 'Rumah sakit',
                'sebab_meninggal' => 'sakit jantung',
                ...$this->pelapor(),
                'hubungan_pelapor' => 'Anak kandung',
            ],
        ], $operator);
        $isi = $kematian->snapshot['isi_html'];
        foreach ([
            'Siti Warga', 'Selasa, 1 Desember 2026', '23.45 WIB',
            'Rumah sakit', 'sakit jantung', 'Budi Pelapor',
            '3201010101900001', 'Anak kandung',
        ] as $teks) {
            $this->assertStringContainsString($teks, $isi);
        }
    }

    public function test_jam_dan_nik_pelapor_tidak_sah_ditolak(): void
    {
        $operator = User::factory()->operator()->create();
        $meninggal = Penduduk::factory()->create([
            'status_aktif' => 'meninggal',
        ]);
        $dasar = [
            'jenis_surat_id' => $this->jenis('kematian')->id,
            'penduduk_id' => $meninggal->id,
            'keperluan' => 'mengurus akta kematian',
            'isian_tambahan' => [
                'tanggal_meninggal' => '2026-12-01',
                'jam_meninggal' => '25:99',
                'tempat_meninggal' => 'Rumah sakit',
                'sebab_meninggal' => 'sakit',
                ...$this->pelapor(),
                'nik_pelapor' => '123',
            ],
        ];

        try {
            app(SuratService::class)->terbitkan($dasar, $operator);
            $this->fail('Jam dan NIK pelapor tidak sah harus ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey(
                'isian_tambahan.jam_meninggal',
                $e->errors(),
            );
        }
    }
}
