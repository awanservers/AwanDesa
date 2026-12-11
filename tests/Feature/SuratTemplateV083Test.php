<?php

namespace Tests\Feature;

use App\Models\JenisSurat;
use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\User;
use App\Services\SuratService;
use App\Support\KatalogJenisSurat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * v0.8.3: QA regresi live v0.8.2 menemukan redaksi SKTM belum
 * memuat placeholder penghasilan dan redaksi Pindah belum memuat
 * placeholder jumlah pengikut. Akar: v0.8.2 sengaja mengecualikan
 * dua field tidak wajib itu dari redaksi dan mencetaknya dinamis
 * saat render, sehingga operator tidak melihatnya di template.
 * Sekarang placeholder wajib ada di redaksi, field tetap tidak
 * wajib, barisnya hilang bersih bila kosong dan tercetak sekali
 * bila diisi.
 */
class SuratTemplateV083Test extends TestCase
{
    use RefreshDatabase;

    private SuratService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-11 13:30:00');
        $this->service = app(SuratService::class);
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

    public function test_semua_field_baku_muncul_di_redaksi_katalog(): void
    {
        foreach (KatalogJenisSurat::baku() as $definisi) {
            foreach ($definisi['field_tambahan'] as $field) {
                $this->assertStringContainsString(
                    '{{isian_'.$field['kunci'].'}}',
                    $definisi['template_redaksi'],
                    "{$definisi['kunci_baku']}: {$field['kunci']} tidak muncul di redaksi",
                );
            }
        }
    }

    public function test_sinkronisasi_menyisipkan_placeholder_ke_redaksi_live_tanpa_menimpa_ubahan_desa(): void
    {
        // Redaksi persis pola live v0.8.2 (tanpa dua placeholder),
        // ditambah kalimat buatan desa, field buatan desa, dan
        // nama/kode/status/urutan ubahan desa.
        $sktm = $this->jenis('sktm');
        $sktm->update([
            'nama' => 'SKTM Desa Kami',
            'kode_klasifikasi' => '471',
            'aktif' => false,
            'urutan' => 42,
            'field_tambahan' => [
                ['kunci' => 'penghasilan_per_bulan', 'label' => 'Penghasilan per bulan (Rp)', 'tipe' => 'angka', 'wajib' => false],
                ['kunci' => 'catatan_desa', 'label' => 'Catatan desa', 'tipe' => 'teks', 'wajib' => true],
            ],
            'template_redaksi' => "Pembuka desa kami.\n\nYang bersangkutan termasuk keluarga tidak mampu. Catatan: {{isian_catatan_desa}}.\n\nSurat keterangan ini dibuat untuk keperluan {{keperluan}}.\n\nDemikian surat keterangan ini dibuat dengan sebenarnya untuk dipergunakan sebagaimana mestinya.",
        ]);
        $pindah = $this->jenis('pengantar_pindah');
        $pindah->update([
            'nama' => 'Pindah Desa Kami',
            'kode_klasifikasi' => '476',
            'urutan' => 43,
            'template_redaksi' => "Pembuka desa kami.\n\nYang bersangkutan bermaksud pindah ke {{isian_alamat_tujuan}} dengan alasan {{isian_alasan_pindah}}.\n\nSurat keterangan ini dibuat untuk keperluan {{keperluan}}.\n\nDemikian surat pengantar ini dibuat dengan sebenarnya untuk dipergunakan sebagaimana mestinya.",
        ]);

        KatalogJenisSurat::sinkronkan();
        $sekali = [$this->jenis('sktm')->template_redaksi, $this->jenis('pengantar_pindah')->template_redaksi];
        KatalogJenisSurat::sinkronkan();

        $sktm = $this->jenis('sktm');
        $this->assertStringContainsString('{{isian_penghasilan_per_bulan}}', $sktm->template_redaksi);
        $this->assertStringContainsString('Catatan: {{isian_catatan_desa}}', $sktm->template_redaksi);
        $this->assertSame('SKTM Desa Kami', $sktm->nama);
        $this->assertSame('471', $sktm->kode_klasifikasi);
        $this->assertFalse($sktm->aktif);
        $this->assertSame(42, $sktm->urutan);
        $field = collect($sktm->field_tambahan)->keyBy('kunci');
        $this->assertFalse($field['penghasilan_per_bulan']['wajib']);
        $this->assertArrayHasKey('catatan_desa', $field);

        $pindah = $this->jenis('pengantar_pindah');
        $this->assertStringContainsString('{{isian_jumlah_pengikut}}', $pindah->template_redaksi);
        $this->assertSame('Pindah Desa Kami', $pindah->nama);
        $this->assertSame('476', $pindah->kode_klasifikasi);
        $this->assertSame(43, $pindah->urutan);
        $field = collect($pindah->field_tambahan)->keyBy('kunci');
        $this->assertFalse($field['jumlah_pengikut']['wajib']);

        // Idempoten: sinkronisasi kedua tidak mengubah apa pun.
        $this->assertSame($sekali, [$sktm->template_redaksi, $pindah->template_redaksi]);
    }

    public function test_penghasilan_dan_pengikut_tercetak_sekali_bila_diisi_dan_hilang_bila_kosong(): void
    {
        $penduduk = Penduduk::factory()->create(['nama' => 'Siti Warga']);

        $sktm = $this->service->pratinjau([
            'jenis_surat_id' => $this->jenis('sktm')->id,
            'penduduk_id' => $penduduk->id,
            'keperluan' => 'mengurus bantuan',
            'isian_tambahan' => ['penghasilan_per_bulan' => '1500000'],
        ])['isi_html'];
        $this->assertSame(1, substr_count($sktm, 'Penghasilan per bulan: Rp1.500.000'));

        $sktmKosong = $this->service->pratinjau([
            'jenis_surat_id' => $this->jenis('sktm')->id,
            'penduduk_id' => $penduduk->id,
            'keperluan' => 'mengurus bantuan',
            'isian_tambahan' => [],
        ])['isi_html'];
        $this->assertStringNotContainsString('Penghasilan per bulan', $sktmKosong);
        $this->assertStringNotContainsString('{{', $sktmKosong);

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
        $this->assertSame(1, substr_count($pindah, 'Jumlah pengikut: 3 orang'));

        $pindahKosong = $this->service->pratinjau([
            'jenis_surat_id' => $this->jenis('pengantar_pindah')->id,
            'penduduk_id' => $penduduk->id,
            'keperluan' => 'mengurus pindah',
            'isian_tambahan' => [
                'alamat_tujuan' => 'Jl. Tujuan No. 9',
                'alasan_pindah' => 'pekerjaan',
            ],
        ])['isi_html'];
        $this->assertStringNotContainsString('Jumlah pengikut', $pindahKosong);
        $this->assertStringNotContainsString('{{', $pindahKosong);
    }

    public function test_editor_menyimpan_template_dengan_placeholder_tidak_wajib(): void
    {
        $admin = User::factory()->admin()->create();
        $sktm = $this->jenis('sktm');

        $this->actingAs($admin)
            ->put(route('surat.jenis.update', $sktm), [
                'nama' => $sktm->nama,
                'kode_klasifikasi' => $sktm->kode_klasifikasi,
                'template_redaksi' => $sktm->template_redaksi,
                'field_tambahan' => $sktm->field_tambahan,
                'aktif' => true,
            ])
            ->assertSessionHasNoErrors();
    }
}
