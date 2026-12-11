<?php

namespace Tests\Feature;

use App\Models\JenisSurat;
use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\PerangkatDesa;
use App\Models\Surat;
use App\Models\User;
use App\Services\SuratService;
use App\Support\KatalogJenisSurat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Kelompok 2 v0.8.2: template surat baku lengkap di database live,
 * bukan hanya di katalog. Keadaan live QA: kelahiran masih 6 field
 * tanpa jam lahir, kematian masih 3 field dan sebab meninggal tidak
 * tercetak, penghasilan SKTM dan jumlah pengikut pindah tidak
 * muncul, kode klasifikasi menerima huruf, isian manual ber-NIK
 * penduduk aktif lolos, dan pembuka selalu menyebut Kepala Desa
 * walau penandatangannya a.n./Plt.
 */
class SuratTemplateV082Test extends TestCase
{
    use RefreshDatabase;

    private SuratService $service;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-11 01:00:00');
        $this->service = app(SuratService::class);
        $this->operator = User::factory()->operator()->create();
        PengaturanDesa::factory()->terpasang()->create([
            'nama_desa' => 'Suka Maju',
            'kecamatan' => 'Cibinong',
            'kabupaten' => 'Bogor',
            'kode_desa_singkat' => 'Ds-SukaMaju',
            'pola_nomor_surat' => '{kode}/{nomor_urut}/{kode_desa}/{bulan_romawi}/{tahun}',
            'nama_kepala_desa' => 'Kepala Pengaturan',
        ]);
    }

    private function jenis(string $kunci): JenisSurat
    {
        return JenisSurat::query()->where('kunci_baku', $kunci)->firstOrFail();
    }

    /** @return array<string, array{kunci: string, label: string, tipe: string, wajib: bool}> */
    private function field(string $kunci): array
    {
        return collect($this->jenis($kunci)->field_tambahan ?? [])
            ->keyBy('kunci')->all();
    }

    public function test_semua_field_baku_muncul_di_redaksi_atau_render(): void
    {
        // Sejak v0.8.3 semua field baku dirujuk redaksi; dua field
        // opsional tetap tidak wajib dan barisnya hilang bila kosong.
        $opsional = ['penghasilan_per_bulan', 'jumlah_pengikut'];

        foreach (KatalogJenisSurat::baku() as $definisi) {
            foreach ($definisi['field_tambahan'] as $field) {
                $this->assertStringContainsString(
                    '{{isian_'.$field['kunci'].'}}',
                    $definisi['template_redaksi'],
                    "{$definisi['kunci_baku']}: {$field['kunci']} tidak muncul di redaksi",
                );
                if (in_array($field['kunci'], $opsional, true)) {
                    $this->assertFalse($field['wajib'], $field['kunci']);
                } else {
                    $this->assertTrue($field['wajib'], $field['kunci']);
                }
            }
        }

        $kelahiran = collect(KatalogJenisSurat::baku())
            ->firstWhere('kunci_baku', 'kelahiran');
        $kematian = collect(KatalogJenisSurat::baku())
            ->firstWhere('kunci_baku', 'kematian');
        $this->assertStringContainsString('{{hari_lahir_bayi}}', $kelahiran['template_redaksi']);
        $this->assertStringContainsString('{{isian_jam_lahir_bayi}}', $kelahiran['template_redaksi']);
        $this->assertStringContainsString('{{hari_meninggal}}', $kematian['template_redaksi']);
        $this->assertStringContainsString('{{isian_jam_meninggal}}', $kematian['template_redaksi']);
        $this->assertStringContainsString('{{isian_sebab_meninggal}}', $kematian['template_redaksi']);
    }

    public function test_sinkronkan_menaikkan_template_lama_persis_keadaan_live(): void
    {
        // Redaksi lama persis bawaan sebelum v0.8.0, termasuk varian
        // alamat "RT {{rt}} RW {{rw}}" (tanpa garis miring) yang
        // terpasang di situs live sebelum kerapian cetak; nama, kode,
        // status, dan urutan sudah diubah desa, plus satu field
        // tambahan buatan desa pada kelahiran.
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
            'Alamat: {{alamat}}, Dusun {{dusun}}, RT {{rt}} RW {{rw}}, '
            .'Desa {{nama_desa}}',
        ]);
        $keperluan = 'Surat keterangan ini dibuat untuk keperluan {{keperluan}}.';
        $penutup = 'Demikian surat keterangan ini dibuat dengan sebenarnya '
            .'untuk dipergunakan sebagaimana mestinya.';

        $this->jenis('kelahiran')->update([
            'nama' => 'Keterangan Lahir Desa Kami',
            'kode_klasifikasi' => '474.1',
            'aktif' => false,
            'urutan' => 42,
            'field_tambahan' => [
                ['kunci' => 'nama_bayi', 'label' => 'Nama bayi', 'tipe' => 'teks', 'wajib' => true],
                ['kunci' => 'jenis_kelamin_bayi', 'label' => 'Jenis kelamin bayi', 'tipe' => 'teks', 'wajib' => true],
                ['kunci' => 'tempat_lahir_bayi', 'label' => 'Tempat lahir bayi', 'tipe' => 'teks', 'wajib' => true],
                ['kunci' => 'tanggal_lahir_bayi', 'label' => 'Tanggal lahir bayi', 'tipe' => 'tanggal', 'wajib' => true],
                ['kunci' => 'nama_ayah', 'label' => 'Nama ayah', 'tipe' => 'teks', 'wajib' => true],
                ['kunci' => 'nama_ibu', 'label' => 'Nama ibu', 'tipe' => 'teks', 'wajib' => true],
                ['kunci' => 'catatan_desa', 'label' => 'Catatan desa', 'tipe' => 'teks', 'wajib' => false],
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
            'nama' => 'Keterangan Meninggal Desa Kami',
            'kode_klasifikasi' => '474.2',
            'aktif' => false,
            'urutan' => 43,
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

        $kelahiran = $this->jenis('kelahiran');
        $this->assertSame('Keterangan Lahir Desa Kami', $kelahiran->nama);
        $this->assertSame('474.1', $kelahiran->kode_klasifikasi);
        $this->assertFalse($kelahiran->aktif);
        $this->assertSame(42, $kelahiran->urutan);
        $field = $this->field('kelahiran');
        $this->assertSame('jam', $field['jam_lahir_bayi']['tipe']);
        $this->assertTrue($field['jam_lahir_bayi']['wajib']);
        $this->assertArrayHasKey('nama_pelapor', $field);
        // Field buatan desa tidak dihapus.
        $this->assertArrayHasKey('catatan_desa', $field);
        foreach (['{{hari_lahir_bayi}}', '{{isian_jam_lahir_bayi}}', '{{isian_nama_pelapor}}'] as $penanda) {
            $this->assertStringContainsString($penanda, $kelahiran->template_redaksi);
        }

        $kematian = $this->jenis('kematian');
        $this->assertSame('Keterangan Meninggal Desa Kami', $kematian->nama);
        $this->assertSame('474.2', $kematian->kode_klasifikasi);
        $this->assertFalse($kematian->aktif);
        $this->assertSame(43, $kematian->urutan);
        $field = $this->field('kematian');
        $this->assertSame('jam', $field['jam_meninggal']['tipe']);
        $this->assertTrue($field['sebab_meninggal']['wajib']);
        $this->assertArrayHasKey('nama_pelapor', $field);
        foreach (['{{hari_meninggal}}', '{{isian_jam_meninggal}}', '{{isian_sebab_meninggal}}'] as $penanda) {
            $this->assertStringContainsString($penanda, $kematian->template_redaksi);
        }
    }

    public function test_sinkronkan_redaksi_buatan_desa_dilengkapi_tanpa_ditimpa(): void
    {
        $redaksiDesa = "Keterangan kematian warga kami.\n\n"
            .'{{nama}} meninggal pada {{isian_tanggal_meninggal}} '
            ."di {{isian_tempat_meninggal}}.\n\n"
            .'Surat keterangan ini dibuat untuk keperluan {{keperluan}}.'."\n\n"
            .'Demikian surat keterangan ini dibuat dengan sebenarnya '
            .'untuk dipergunakan sebagaimana mestinya.';
        $this->jenis('kematian')->update([
            'nama' => 'Meninggal Versi Desa',
            'kode_klasifikasi' => '474.9',
            'aktif' => false,
            'urutan' => 44,
            'field_tambahan' => [
                ['kunci' => 'tanggal_meninggal', 'label' => 'Tanggal meninggal', 'tipe' => 'tanggal', 'wajib' => true],
                ['kunci' => 'tempat_meninggal', 'label' => 'Tempat meninggal', 'tipe' => 'teks', 'wajib' => true],
                ['kunci' => 'sebab_meninggal', 'label' => 'Sebab meninggal', 'tipe' => 'teks', 'wajib' => false],
                ['kunci' => 'catatan_desa', 'label' => 'Catatan desa', 'tipe' => 'teks', 'wajib' => false],
            ],
            'template_redaksi' => $redaksiDesa,
        ]);
        // SKTM desa menghapus field penghasilan dari definisinya.
        $this->jenis('sktm')->update(['field_tambahan' => []]);

        KatalogJenisSurat::sinkronkan();

        $kematian = $this->jenis('kematian');
        $this->assertSame('Meninggal Versi Desa', $kematian->nama);
        $this->assertSame('474.9', $kematian->kode_klasifikasi);
        $this->assertFalse($kematian->aktif);
        $this->assertSame(44, $kematian->urutan);
        // Kalimat desa utuh, placeholder baku yang hilang disisipkan
        // sebelum paragraf keperluan.
        $this->assertStringContainsString('Keterangan kematian warga kami.', $kematian->template_redaksi);
        $this->assertStringContainsString(
            '{{nama}} meninggal pada {{isian_tanggal_meninggal}} di {{isian_tempat_meninggal}}.',
            $kematian->template_redaksi,
        );
        foreach ([
            '{{hari_meninggal}}', '{{isian_jam_meninggal}}',
            '{{isian_sebab_meninggal}}', '{{isian_nama_pelapor}}',
            '{{isian_nik_pelapor}}', '{{isian_hubungan_pelapor}}',
        ] as $penanda) {
            $this->assertStringContainsString($penanda, $kematian->template_redaksi);
        }
        $this->assertLessThan(
            strpos($kematian->template_redaksi, 'dibuat untuk keperluan'),
            strpos($kematian->template_redaksi, '{{isian_sebab_meninggal}}'),
        );
        $field = $this->field('kematian');
        $this->assertArrayHasKey('catatan_desa', $field);
        $this->assertArrayHasKey('jam_meninggal', $field);
        // Sebab meninggal kini dirujuk redaksi, jadi wajib diisi.
        $this->assertTrue($field['sebab_meninggal']['wajib']);

        // Penghasilan kembali sebagai field dan placeholder redaksi
        // (v0.8.3), tetap tidak wajib.
        $this->assertArrayHasKey('penghasilan_per_bulan', $this->field('sktm'));
        $this->assertStringContainsString(
            '{{isian_penghasilan_per_bulan}}',
            $this->jenis('sktm')->template_redaksi,
        );
        $this->assertFalse($this->field('sktm')['penghasilan_per_bulan']['wajib']);

        // Idempoten: sinkronisasi kedua tidak mengubah apa pun.
        $redaksiSekali = $kematian->template_redaksi;
        $fieldSekali = $kematian->field_tambahan;
        KatalogJenisSurat::sinkronkan();
        $kematian->refresh();
        $this->assertSame($redaksiSekali, $kematian->template_redaksi);
        $this->assertSame($fieldSekali, $kematian->field_tambahan);
    }

    public function test_kode_klasifikasi_wajib_angka_tambah_dan_ubah(): void
    {
        $pengelola = User::factory()
            ->operatorDenganIzin(['surat.lihat', 'surat.ubah'])->create();
        $muatan = [
            'nama' => 'Surat Keterangan Bepergian',
            'kode_klasifikasi' => 'ABC',
            'template_redaksi' => 'Menerangkan {{nama}} untuk keperluan {{keperluan}}.',
            'field_tambahan' => [],
            'izinkan_nonaktif' => false,
            'aktif' => true,
            'urutan' => 20,
        ];

        $this->actingAs($pengelola)->post('/admin/surat/jenis', $muatan)
            ->assertSessionHasErrors('kode_klasifikasi');
        $this->assertStringContainsString(
            'angka',
            session('errors')->first('kode_klasifikasi'),
        );
        $this->assertDatabaseMissing('jenis_surat', ['nama' => 'Surat Keterangan Bepergian']);

        $domisili = $this->jenis('domisili');
        $this->actingAs($pengelola)->put("/admin/surat/jenis/{$domisili->id}", [
            ...$muatan,
            'nama' => $domisili->nama,
            'template_redaksi' => $domisili->template_redaksi,
            'urutan' => $domisili->urutan,
        ])->assertSessionHasErrors('kode_klasifikasi');
        $this->assertSame('470', $domisili->fresh()->kode_klasifikasi);
    }

    public function test_kode_lama_non_angka_tidak_menggagalkan_update(): void
    {
        // Instalasi lain mungkin sudah menyimpan kode huruf sebelum
        // aturan angka ada. Sinkronisasi update tidak boleh gagal
        // atau diam-diam mengganti kodenya, dan admin tetap bisa
        // menyimpan perubahan lain selama kodenya tidak diganti;
        // mengganti ke kode huruf lain tetap ditolak.
        $domisili = $this->jenis('domisili');
        $domisili->update(['kode_klasifikasi' => 'ABC']);

        KatalogJenisSurat::sinkronkan();
        $this->assertSame('ABC', $domisili->fresh()->kode_klasifikasi);

        $pengelola = User::factory()
            ->operatorDenganIzin(['surat.lihat', 'surat.ubah'])->create();
        $muatan = [
            'nama' => 'Domisili Nama Baru',
            'kode_klasifikasi' => 'ABC',
            'template_redaksi' => $domisili->fresh()->template_redaksi,
            'field_tambahan' => [],
            'izinkan_nonaktif' => false,
            'aktif' => true,
            'urutan' => $domisili->urutan,
        ];
        $this->actingAs($pengelola)->put("/admin/surat/jenis/{$domisili->id}", $muatan)
            ->assertSessionHasNoErrors();
        $this->assertSame('Domisili Nama Baru', $domisili->fresh()->nama);

        $this->actingAs($pengelola)->put("/admin/surat/jenis/{$domisili->id}", [
            ...$muatan, 'kode_klasifikasi' => 'XYZ',
        ])->assertSessionHasErrors('kode_klasifikasi');
        $this->assertSame('ABC', $domisili->fresh()->kode_klasifikasi);
    }

    public function test_manual_nik_penduduk_aktif_ditolak_pratinjau_dan_terbit(): void
    {
        $aktif = Penduduk::factory()->create([
            'nama' => 'Siti Warga',
            'nik' => '3201014912000011',
            'status_aktif' => 'aktif',
        ]);
        $data = [
            'jenis_surat_id' => $this->jenis('domisili')->id,
            'keperluan' => 'mengurus KTP',
            // Nama bebas berbeda dari data tercatat, seperti temuan QA.
            'isian_manual' => ['nama' => 'Nama Bebas', 'nik' => $aktif->nik],
            'boleh_detail_status_penduduk' => true,
        ];

        foreach (['pratinjau', 'terbitkan'] as $aksi) {
            try {
                $aksi === 'pratinjau'
                    ? $this->service->pratinjau($data)
                    : $this->service->terbitkan($data, $this->operator);
                $this->fail("Manual ber-NIK penduduk aktif harus ditolak saat {$aksi}.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('isian_manual.nik', $e->errors());
                $this->assertStringContainsString(
                    'Pilih penduduk tercatat',
                    $e->errors()['isian_manual.nik'][0],
                );
            }
        }
        $this->assertSame(0, Surat::count());

        // NIK yang belum tercatat tetap boleh manual.
        $surat = $this->service->terbitkan([
            ...$data,
            'isian_manual' => ['nama' => 'Belum Tercatat', 'nik' => '3201014912000099'],
        ], $this->operator);
        $this->assertTrue($surat->sumber_manual);
    }

    public function test_pembuka_mengikuti_penandatangan(): void
    {
        $penduduk = Penduduk::factory()->create(['nama' => 'Siti Warga']);
        PerangkatDesa::factory()->sekretarisDesaAktif()->create(['nama' => 'Sekdes Aktif']);
        $staf = PerangkatDesa::factory()->create(['nama' => 'Staf Plt', 'jabatan' => 'Kasi Pelayanan']);
        $dasar = [
            'jenis_surat_id' => $this->jenis('domisili')->id,
            'penduduk_id' => $penduduk->id,
            'keperluan' => 'mengurus KTP',
        ];

        $kepala = $this->service->pratinjau($dasar)['isi_html'];
        $this->assertStringContainsString(
            'Kepala Desa Suka Maju, Kecamatan Cibinong, Kabupaten Bogor, menerangkan bahwa:',
            $kepala,
        );

        $an = $this->service->pratinjau([...$dasar, 'penandatangan' => 'an_sekdes'])['isi_html'];
        $this->assertStringContainsString(
            'Sekretaris Desa Suka Maju, Kecamatan Cibinong, Kabupaten Bogor, atas nama Kepala Desa, menerangkan bahwa:',
            $an,
        );
        $this->assertStringNotContainsString('Kepala Desa Suka Maju', $an);

        $plt = $this->service->pratinjau([
            ...$dasar, 'penandatangan' => 'plt', 'penandatangan_id' => $staf->id,
        ])['isi_html'];
        $this->assertStringContainsString(
            'Plt. Kepala Desa Suka Maju, Kecamatan Cibinong, Kabupaten Bogor, menerangkan bahwa:',
            $plt,
        );

        // Template tersimpan lama yang masih menulis Kepala Desa
        // secara harfiah ikut benar saat render, tanpa mengubah
        // template tersimpan maupun snapshot surat lama.
        $this->jenis('domisili')->update([
            'template_redaksi' => 'Yang bertanda tangan di bawah ini, Kepala Desa '
                .'{{nama_desa}}, Kecamatan {{kecamatan}}, Kabupaten '
                .'{{kabupaten}}, menerangkan bahwa:'."\n\n"
                .'Nama: {{nama}}'."\n\n"
                .'Surat keterangan ini dibuat untuk keperluan {{keperluan}}.',
        ]);
        $anLama = $this->service->pratinjau([...$dasar, 'penandatangan' => 'an_sekdes'])['isi_html'];
        $this->assertStringContainsString('Sekretaris Desa Suka Maju', $anLama);
        $this->assertStringNotContainsString('Kepala Desa Suka Maju', $anLama);
    }

    public function test_penghasilan_sktm_dan_jumlah_pengikut_pindah_tercetak(): void
    {
        $penduduk = Penduduk::factory()->create(['nama' => 'Siti Warga']);
        $sktm = $this->service->pratinjau([
            'jenis_surat_id' => $this->jenis('sktm')->id,
            'penduduk_id' => $penduduk->id,
            'keperluan' => 'mengurus bantuan',
            'isian_tambahan' => ['penghasilan_per_bulan' => '1500000'],
        ])['isi_html'];
        $this->assertStringContainsString('Penghasilan per bulan: Rp1.500.000', $sktm);

        $pindah = $this->service->pratinjau([
            'jenis_surat_id' => $this->jenis('pengantar_pindah')->id,
            'penduduk_id' => $penduduk->id,
            'keperluan' => 'mengurus pindah',
            'isian_tambahan' => [
                'alamat_tujuan' => 'Jl. Tujuan No. 9',
                'alasan_pindah' => 'pekerjaan',
                'jumlah_pengikut' => '3',
            ],
        ])['isi_html'];
        $this->assertStringContainsString('Jumlah pengikut: 3 orang', $pindah);

        $tanpaPengikut = $this->service->pratinjau([
            'jenis_surat_id' => $this->jenis('pengantar_pindah')->id,
            'penduduk_id' => $penduduk->id,
            'keperluan' => 'mengurus pindah',
            'isian_tambahan' => [
                'alamat_tujuan' => 'Jl. Tujuan No. 9',
                'alasan_pindah' => 'pekerjaan',
            ],
        ])['isi_html'];
        $this->assertStringNotContainsString('Jumlah pengikut', $tanpaPengikut);
    }

    public function test_nomor_dobel_lama_tidak_diubah_dan_berikutnya_unik(): void
    {
        // Arsip lama 470/001 tiga kali dan 470/002 dua kali (temuan
        // QA) adalah arsip resmi: tidak di-renumber. Penghitung per
        // kode sudah di 2, penerbitan berikutnya lanjut 003, 004.
        $domisili = $this->jenis('domisili');
        foreach ([1, 1, 1, 2, 2] as $i => $urut) {
            Surat::create([
                'jenis_surat_id' => $domisili->id,
                'penduduk_id' => null,
                'sumber_manual' => true,
                'isian_manual' => ['nama' => 'Warga Lama'],
                'nomor_urut' => $urut,
                'tahun' => 2026,
                'nomor_lengkap' => sprintf('470/%03d/Ds-SukaMaju/XII/2026', $urut),
                'nomor_lengkap_beku' => sprintf('470/%03d/Ds-SukaMaju/XII/2026', $urut),
                'kode_klasifikasi' => '470',
                'keperluan' => 'arsip lama',
                'isian_tambahan' => [],
                'snapshot' => ['isi_html' => '<p>arsip lama</p>'],
                'kode_verifikasi' => str_repeat((string) $i, 32),
                'status' => Surat::STATUS_TERBIT,
                'penerbit_id' => $this->operator->id,
                'penandatangan' => ['nama' => 'Kepala Desa', 'jabatan' => 'Kepala Desa'],
                'diterbitkan_pada' => now(),
            ]);
        }
        DB::table('penghitung_nomor_surat')->insert([
            'kode_klasifikasi' => '470',
            'tahun' => 2026,
            'nilai_terakhir' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        KatalogJenisSurat::sinkronkan();
        $baru1 = $this->service->terbitkan([
            'jenis_surat_id' => $domisili->id,
            'keperluan' => 'mengurus KTP',
            'isian_manual' => ['nama' => 'Warga Baru'],
        ], $this->operator);
        $baru2 = $this->service->terbitkan([
            'jenis_surat_id' => $this->jenis('sktm')->id,
            'keperluan' => 'mengurus bantuan',
            'isian_manual' => ['nama' => 'Warga Baru'],
        ], $this->operator);

        $this->assertSame('470/003/Ds-SukaMaju/XII/2026', $baru1->nomor_lengkap);
        $this->assertSame('470/004/Ds-SukaMaju/XII/2026', $baru2->nomor_lengkap);
        $this->assertSame(3, Surat::where('nomor_lengkap', '470/001/Ds-SukaMaju/XII/2026')->count());
        $this->assertSame(2, Surat::where('nomor_lengkap', '470/002/Ds-SukaMaju/XII/2026')->count());
        $this->assertSame(
            '<p>arsip lama</p>',
            Surat::where('nomor_urut', 1)->firstOrFail()->snapshot['isi_html'],
        );
    }

    // -----------------------------------------------------------------
    // Review Kelompok 2: anti-oracle, pembuka tanpa koma, penomoran
    // restore, CRLF, batas form sinkronisasi, bilangan bulat.
    // -----------------------------------------------------------------

    public function test_pesan_penolakan_manual_tanpa_izin_penduduk_identik(): void
    {
        // Tanpa penduduk.lihat, menebak NIK lewat isian manual tidak
        // boleh membedakan penduduk aktif dari meninggal/pindah:
        // pesan penolakannya harus identik persis.
        $nik = [];
        foreach (['aktif', 'meninggal', 'pindah'] as $i => $status) {
            $nik[$status] = Penduduk::factory()->create([
                'nik' => '320101491200002'.$i,
                'status_aktif' => $status,
            ])->nik;
        }
        $dasar = [
            'jenis_surat_id' => $this->jenis('domisili')->id,
            'keperluan' => 'mengurus KTP',
        ];

        $pesan = [];
        foreach ($nik as $status => $satuNik) {
            try {
                $this->service->pratinjau([
                    ...$dasar,
                    'isian_manual' => ['nama' => 'Nama Bebas', 'nik' => $satuNik],
                ]);
                $this->fail("Manual ber-NIK {$status} harus ditolak.");
            } catch (ValidationException $e) {
                $pesan[$status] = $e->errors()['isian_manual.nik'][0];
            }
        }
        $this->assertSame($pesan['aktif'], $pesan['meninggal']);
        $this->assertSame($pesan['aktif'], $pesan['pindah']);
        foreach (['aktif', 'meninggal', 'pindah'] as $kataStatus) {
            $this->assertStringNotContainsString($kataStatus, $pesan['aktif']);
        }

        // Dengan izin penduduk.lihat detail status tetap disebut,
        // agar operator berizin terbantu memilih jalur yang benar.
        try {
            $this->service->pratinjau([
                ...$dasar,
                'isian_manual' => ['nama' => 'Nama Bebas', 'nik' => $nik['meninggal']],
                'boleh_detail_status_penduduk' => true,
            ]);
            $this->fail('Manual ber-NIK meninggal harus ditolak untuk domisili.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString(
                'meninggal dunia',
                $e->errors()['isian_manual.nik'][0],
            );
        }
    }

    public function test_pembuka_tanpa_koma_antarwilayah_mengikuti_penandatangan(): void
    {
        $penduduk = Penduduk::factory()->create(['nama' => 'Siti Warga']);
        PerangkatDesa::factory()->sekretarisDesaAktif()->create(['nama' => 'Sekdes Aktif']);
        $staf = PerangkatDesa::factory()->create(['nama' => 'Staf Plt', 'jabatan' => 'Kasi Pelayanan']);

        // Jenis buatan desa: pembuka literal tanpa koma antarwilayah
        // tidak ikut sinkronisasi katalog, jadi render yang harus
        // menggantinya mengikuti penandatangan.
        $buatanDesa = JenisSurat::create([
            'kunci_baku' => null,
            'nama' => 'Keterangan Versi Desa',
            'kode_klasifikasi' => '470',
            'izinkan_nonaktif' => false,
            'aktif' => true,
            'urutan' => 90,
            'field_tambahan' => [],
            'template_redaksi' => 'Yang bertanda tangan di bawah ini, Kepala Desa '
                .'{{nama_desa}} Kecamatan {{kecamatan}} Kabupaten '
                .'{{kabupaten}}, menerangkan bahwa:'."\n\n"
                .'Nama: {{nama}}'."\n\n"
                .'Kalimat khas desa kami tetap utuh.'."\n\n"
                .'Surat keterangan ini dibuat untuk keperluan {{keperluan}}.',
        ]);
        $dasar = [
            'jenis_surat_id' => $buatanDesa->id,
            'penduduk_id' => $penduduk->id,
            'keperluan' => 'mengurus KTP',
        ];

        $an = $this->service->pratinjau([...$dasar, 'penandatangan' => 'an_sekdes'])['isi_html'];
        $this->assertStringContainsString('Sekretaris Desa Suka Maju', $an);
        $this->assertStringNotContainsString('Kepala Desa Suka Maju', $an);
        $this->assertStringContainsString('Kalimat khas desa kami tetap utuh.', $an);

        $plt = $this->service->pratinjau([
            ...$dasar, 'penandatangan' => 'plt', 'penandatangan_id' => $staf->id,
        ])['isi_html'];
        $this->assertStringContainsString('Plt. Kepala Desa Suka Maju', $plt);
        $this->assertStringNotContainsString(
            'di bawah ini, Kepala Desa Suka Maju',
            $plt,
        );

        // Redaksi baku yang diubah desa dengan pembuka tanpa koma:
        // sinkronisasi menyisipkan placeholder pembuka, kalimat desa
        // utuh, idempoten, dan snapshot arsip lama tidak disentuh.
        $arsip = Surat::create([
            'jenis_surat_id' => $this->jenis('domisili')->id,
            'penduduk_id' => null,
            'sumber_manual' => true,
            'isian_manual' => ['nama' => 'Warga Lama'],
            'nomor_urut' => 1,
            'tahun' => 2026,
            'nomor_lengkap' => '470/001/Ds-SukaMaju/XII/2026',
            'nomor_lengkap_beku' => '470/001/Ds-SukaMaju/XII/2026',
            'kode_klasifikasi' => '470',
            'keperluan' => 'arsip lama',
            'isian_tambahan' => [],
            'snapshot' => ['isi_html' => '<p>Kepala Desa Suka Maju menerangkan</p>'],
            'kode_verifikasi' => str_repeat('a', 32),
            'status' => Surat::STATUS_TERBIT,
            'penerbit_id' => $this->operator->id,
            'penandatangan' => ['nama' => 'Kepala Desa', 'jabatan' => 'Kepala Desa'],
            'diterbitkan_pada' => now(),
        ]);
        $this->jenis('domisili')->update([
            'template_redaksi' => 'Yang bertanda tangan di bawah ini, Kepala Desa '
                .'{{nama_desa}} Kecamatan {{kecamatan}} Kabupaten '
                .'{{kabupaten}} menerangkan bahwa:'."\n\n"
                .'Nama: {{nama}}'."\n\n"
                .'Redaksi domisili khas desa kami.'."\n\n"
                .'Surat keterangan ini dibuat untuk keperluan {{keperluan}}.',
        ]);

        KatalogJenisSurat::sinkronkan();

        $domisili = $this->jenis('domisili');
        $this->assertStringContainsString(
            '{{pembuka_penandatangan}}',
            $domisili->template_redaksi,
        );
        $this->assertStringNotContainsString(
            'Kepala Desa {{nama_desa}} Kecamatan',
            $domisili->template_redaksi,
        );
        $this->assertStringContainsString(
            'Redaksi domisili khas desa kami.',
            $domisili->template_redaksi,
        );
        $this->assertSame(
            '<p>Kepala Desa Suka Maju menerangkan</p>',
            $arsip->fresh()->snapshot['isi_html'],
        );

        $sekali = $domisili->template_redaksi;
        KatalogJenisSurat::sinkronkan();
        $this->assertSame($sekali, $this->jenis('domisili')->template_redaksi);
    }

    public function test_nomor_berikutnya_melewati_arsip_saat_penghitung_tertinggal(): void
    {
        // Restore dapat mengembalikan penghitung yang tertinggal dari
        // arsip (atau tanpa baris penghitung sama sekali); nomor
        // berikutnya wajib melewati nomor_urut arsip terbesar untuk
        // kode+tahun yang sama, bukan membuat dobel baru. Arsip kode
        // atau tahun lain tidak ikut dihitung.
        $domisili = $this->jenis('domisili');
        $arsip = [
            ['470', 2026, 3], ['470', 2026, 5],
            ['474', 2026, 99], ['470', 2025, 88],
        ];
        foreach ($arsip as $i => [$kode, $tahun, $urut]) {
            Surat::create([
                'jenis_surat_id' => $domisili->id,
                'penduduk_id' => null,
                'sumber_manual' => true,
                'isian_manual' => ['nama' => 'Warga Lama'],
                'nomor_urut' => $urut,
                'tahun' => $tahun,
                'nomor_lengkap' => "{$kode}/{$urut}/Ds-SukaMaju/XII/{$tahun}",
                'nomor_lengkap_beku' => "{$kode}/{$urut}/Ds-SukaMaju/XII/{$tahun}",
                'kode_klasifikasi' => $kode,
                'keperluan' => 'arsip lama',
                'isian_tambahan' => [],
                'snapshot' => ['isi_html' => '<p>arsip lama</p>'],
                'kode_verifikasi' => str_repeat((string) $i, 32),
                'status' => Surat::STATUS_TERBIT,
                'penerbit_id' => $this->operator->id,
                'penandatangan' => ['nama' => 'Kepala Desa', 'jabatan' => 'Kepala Desa'],
                'diterbitkan_pada' => now(),
            ]);
        }
        DB::table('penghitung_nomor_surat')->insert([
            'kode_klasifikasi' => '470',
            'tahun' => 2026,
            'nilai_terakhir' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $data = [
            'jenis_surat_id' => $domisili->id,
            'keperluan' => 'mengurus KTP',
            'isian_manual' => ['nama' => 'Warga Baru'],
        ];
        $baru = $this->service->terbitkan($data, $this->operator);
        $this->assertSame(6, $baru->nomor_urut);
        $this->assertSame(
            6,
            (int) DB::table('penghitung_nomor_surat')
                ->where('kode_klasifikasi', '470')->where('tahun', 2026)
                ->value('nilai_terakhir'),
        );

        // Baris penghitung hilang sama sekali (restore parsial):
        // arsip terbesar tetap menjadi lantai nomor berikutnya.
        DB::table('penghitung_nomor_surat')
            ->where('kode_klasifikasi', '470')->where('tahun', 2026)
            ->delete();
        $baru2 = $this->service->terbitkan($data, $this->operator);
        $this->assertSame(7, $baru2->nomor_urut);
    }

    public function test_crlf_redaksi_untuk_pencocokan_lama_dan_sisipan(): void
    {
        // Redaksi lama dikenal yang tersimpan CRLF (textarea browser)
        // tetap dikenali dan naik ke redaksi katalog terbaru.
        $definisi = collect(KatalogJenisSurat::baku())
            ->firstWhere('kunci_baku', 'domisili');
        $lamaCrlf = str_replace("\n", "\r\n", str_replace(
            'Yang bertanda tangan di bawah ini, {{pembuka_penandatangan}}, menerangkan bahwa:',
            'Yang bertanda tangan di bawah ini, Kepala Desa {{nama_desa}}, '
            .'Kecamatan {{kecamatan}}, Kabupaten {{kabupaten}}, menerangkan bahwa:',
            $definisi['template_redaksi'],
        ));
        $this->jenis('domisili')->update(['template_redaksi' => $lamaCrlf]);

        // Redaksi buatan desa CRLF: sisipan placeholder baku masuk
        // sebelum paragraf keperluan, bukan menempel sesudah penutup.
        $kematianCrlf = implode("\r\n\r\n", [
            'Keterangan kematian warga kami.',
            '{{nama}} meninggal pada {{isian_tanggal_meninggal}} '
            .'di {{isian_tempat_meninggal}}.',
            'Surat keterangan ini dibuat untuk keperluan {{keperluan}}.',
            'Demikian surat keterangan ini dibuat dengan sebenarnya '
            .'untuk dipergunakan sebagaimana mestinya.',
        ]);
        $this->jenis('kematian')->update(['template_redaksi' => $kematianCrlf]);

        KatalogJenisSurat::sinkronkan();

        $this->assertSame(
            $definisi['template_redaksi'],
            $this->jenis('domisili')->template_redaksi,
        );
        $kematian = $this->jenis('kematian')->template_redaksi;
        $this->assertStringNotContainsString("\r", $kematian);
        $this->assertStringContainsString('{{isian_sebab_meninggal}}', $kematian);
        $this->assertLessThan(
            strpos($kematian, 'dibuat untuk keperluan'),
            strpos($kematian, '{{isian_sebab_meninggal}}'),
        );

        // Sisipan dinamis saat render pada template CRLF juga masuk
        // sebelum keperluan, bukan di akhir surat.
        $penduduk = Penduduk::factory()->create(['nama' => 'Siti Warga']);
        $this->jenis('sktm')->update([
            'template_redaksi' => implode("\r\n\r\n", [
                'Nama: {{nama}}',
                'Surat keterangan ini dibuat untuk keperluan {{keperluan}}.',
                'Demikian surat keterangan ini dibuat dengan sebenarnya.',
            ]),
        ]);
        $isi = $this->service->pratinjau([
            'jenis_surat_id' => $this->jenis('sktm')->id,
            'penduduk_id' => $penduduk->id,
            'keperluan' => 'mengurus bantuan',
            'isian_tambahan' => ['penghasilan_per_bulan' => '1500000'],
        ])['isi_html'];
        $this->assertStringContainsString('Penghasilan per bulan: Rp1.500.000', $isi);
        $this->assertLessThan(
            strpos($isi, 'dibuat untuk keperluan'),
            strpos($isi, 'Penghasilan per bulan'),
        );
    }

    public function test_sinkronisasi_tidak_mengunci_admin_di_form(): void
    {
        // Desa sudah memakai 20 field buatan sendiri pada kelahiran
        // dan redaksi kematian hampir menyentuh batas form; sesudah
        // sinkronisasi menambah field/placeholder baku, admin tetap
        // harus bisa menyimpan form apa adanya.
        $fieldDesa = [];
        for ($i = 1; $i <= 20; $i++) {
            $fieldDesa[] = [
                'kunci' => "catatan_{$i}", 'label' => "Catatan {$i}",
                'tipe' => 'teks', 'wajib' => false,
            ];
        }
        $this->jenis('kelahiran')->update([
            'field_tambahan' => $fieldDesa,
            'template_redaksi' => "Kelahiran warga kami.\n\n"
                .'Surat keterangan ini dibuat untuk keperluan {{keperluan}}.',
        ]);

        $ekor = "\n\nSurat keterangan ini dibuat untuk keperluan {{keperluan}}."
            ."\n\nDemikian surat keterangan ini dibuat dengan sebenarnya.";
        $awal = "Keterangan kematian warga kami.\n\n";
        $redaksiPanjang = $awal
            .str_repeat('a', 19950 - strlen($awal) - strlen($ekor))
            .$ekor;
        $this->jenis('kematian')->update(['template_redaksi' => $redaksiPanjang]);

        KatalogJenisSurat::sinkronkan();

        $kelahiran = $this->jenis('kelahiran');
        $kematian = $this->jenis('kematian');
        $this->assertGreaterThan(20, count($kelahiran->field_tambahan));
        $this->assertGreaterThan(20000, mb_strlen($kematian->template_redaksi));

        $pengelola = User::factory()
            ->operatorDenganIzin(['surat.lihat', 'surat.ubah'])->create();
        foreach ([$kelahiran, $kematian] as $jenis) {
            $this->actingAs($pengelola)->put("/admin/surat/jenis/{$jenis->id}", [
                'nama' => $jenis->nama,
                'kode_klasifikasi' => $jenis->kode_klasifikasi,
                'template_redaksi' => $jenis->template_redaksi,
                'field_tambahan' => $jenis->field_tambahan,
                'izinkan_nonaktif' => (bool) $jenis->izinkan_nonaktif,
                'aktif' => (bool) $jenis->aktif,
                'urutan' => $jenis->urutan,
            ])->assertSessionHasNoErrors();
        }
    }

    public function test_penghasilan_dan_pengikut_wajib_bilangan_bulat_nonnegatif(): void
    {
        $penduduk = Penduduk::factory()->create(['nama' => 'Siti Warga']);
        $kasus = [
            'sktm' => ['penghasilan_per_bulan', []],
            'pengantar_pindah' => ['jumlah_pengikut', [
                'alamat_tujuan' => 'Jl. Tujuan No. 9',
                'alasan_pindah' => 'pekerjaan',
            ]],
        ];
        foreach ($kasus as $kunciJenis => [$kunciField, $isianLain]) {
            foreach (['-1', '1,5', '1.5', '+3'] as $nilaiBuruk) {
                try {
                    $this->service->pratinjau([
                        'jenis_surat_id' => $this->jenis($kunciJenis)->id,
                        'penduduk_id' => $penduduk->id,
                        'keperluan' => 'mengurus berkas',
                        'isian_tambahan' => [...$isianLain, $kunciField => $nilaiBuruk],
                    ]);
                    $this->fail("{$kunciField}={$nilaiBuruk} harus ditolak.");
                } catch (ValidationException $e) {
                    $this->assertArrayHasKey("isian_tambahan.{$kunciField}", $e->errors());
                    $this->assertStringContainsString(
                        'bilangan bulat',
                        $e->errors()["isian_tambahan.{$kunciField}"][0],
                    );
                }
            }
        }

        // Nol sah, pemisah ribuan Indonesia sah untuk penghasilan,
        // dan nol di depan pengikut tidak tercetak apa adanya.
        $sktm = $this->service->pratinjau([
            'jenis_surat_id' => $this->jenis('sktm')->id,
            'penduduk_id' => $penduduk->id,
            'keperluan' => 'mengurus bantuan',
            'isian_tambahan' => ['penghasilan_per_bulan' => '1.500.000'],
        ])['isi_html'];
        $this->assertStringContainsString('Penghasilan per bulan: Rp1.500.000', $sktm);

        $sktmNol = $this->service->pratinjau([
            'jenis_surat_id' => $this->jenis('sktm')->id,
            'penduduk_id' => $penduduk->id,
            'keperluan' => 'mengurus bantuan',
            'isian_tambahan' => ['penghasilan_per_bulan' => '0'],
        ])['isi_html'];
        $this->assertStringContainsString('Penghasilan per bulan: Rp0', $sktmNol);

        $pindah = $this->service->pratinjau([
            'jenis_surat_id' => $this->jenis('pengantar_pindah')->id,
            'penduduk_id' => $penduduk->id,
            'keperluan' => 'mengurus pindah',
            'isian_tambahan' => [
                'alamat_tujuan' => 'Jl. Tujuan No. 9',
                'alasan_pindah' => 'pekerjaan',
                'jumlah_pengikut' => '03',
            ],
        ])['isi_html'];
        $this->assertStringContainsString('Jumlah pengikut: 3 orang', $pindah);
    }
}
