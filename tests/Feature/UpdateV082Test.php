<?php

namespace Tests\Feature;

use App\Models\JenisSurat;
use App\Models\Keluarga;
use App\Models\PengaturanDesa;
use App\Models\Surat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Uji update dari v0.8.1 ke v0.8.2: database lama berisi template
 * surat baku yang belum lengkap, keluarga lama tanpa kepala dan
 * wilayah, serta nomor surat lama yang terlanjur dobel. Jalur
 * update (migrasi saja, tanpa db:seed) tidak boleh gagal, template
 * menjadi lengkap, keluarga lama tetap bisa dibuka, dan nomor
 * dobel lama utuh sebagai arsip.
 */
class UpdateV082Test extends TestCase
{
    use RefreshDatabase;

    private const MIGRASI_V082 = 'database/migrations/2026_12_11_110000_lengkapi_template_surat_baku_v082.php';

    private function jenis(string $kunci): JenisSurat
    {
        return JenisSurat::query()->where('kunci_baku', $kunci)->firstOrFail();
    }

    /** @return list<string> */
    private function kunciField(string $kunci): array
    {
        return collect($this->jenis($kunci)->field_tambahan ?? [])
            ->pluck('kunci')->all();
    }

    public function test_update_dari_v081_template_lengkap_keluarga_lama_dan_nomor_dobel_utuh(): void
    {
        $this->withoutVite();
        $this->travelTo('2026-12-11 10:00:00');
        $admin = User::factory()->admin()->create();
        PengaturanDesa::factory()->terpasang()->create([
            'versi_terpasang' => '0.8.1',
        ]);

        // Keadaan v0.8.1: migrasi pelengkap template belum jalan.
        $kode = Artisan::call('migrate:rollback', [
            '--path' => self::MIGRASI_V082,
            '--force' => true,
        ]);
        $this->assertSame(0, $kode, Artisan::output());

        // Template lama persis keadaan live sebelum v0.8.2:
        // kelahiran tanpa jam lahir dan data pelapor, kematian
        // tanpa jam dan sebab meninggal di redaksi, SKTM tanpa
        // penghasilan, pindah tanpa jumlah pengikut.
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
        $this->jenis('sktm')->update(['field_tambahan' => []]);
        $this->jenis('pengantar_pindah')->update([
            'field_tambahan' => [
                ['kunci' => 'alamat_tujuan', 'label' => 'Alamat tujuan pindah', 'tipe' => 'teks', 'wajib' => true],
                ['kunci' => 'alasan_pindah', 'label' => 'Alasan pindah', 'tipe' => 'teks', 'wajib' => true],
            ],
        ]);

        // Keluarga lama hanya beralamat, tanpa kepala dan wilayah.
        $keluargaLama = Keluarga::factory()->create([
            'alamat' => 'Alamat Lama Sebelum Update',
        ]);
        $this->assertNull($keluargaLama->kepala_keluarga_id);
        $this->assertNull($keluargaLama->dusun_id);

        // Nomor surat lama terlanjur dobel: 470/001 tiga kali dan
        // 470/002 dua kali, arsip resmi yang tidak boleh diubah.
        $domisili = $this->jenis('domisili');
        foreach ([1, 1, 1, 2, 2] as $i => $urut) {
            Surat::create([
                'jenis_surat_id' => $domisili->id,
                'penduduk_id' => null,
                'sumber_manual' => true,
                'isian_manual' => ['nama' => 'Warga Lama'],
                'nomor_urut' => $urut,
                'tahun' => 2026,
                'nomor_lengkap' => sprintf('470/%03d/Ds-Lama/XII/2026', $urut),
                'nomor_lengkap_beku' => sprintf('470/%03d/Ds-Lama/XII/2026', $urut),
                'kode_klasifikasi' => '470',
                'keperluan' => 'arsip lama',
                'isian_tambahan' => [],
                'snapshot' => ['isi_html' => '<p>arsip lama</p>'],
                'kode_verifikasi' => str_repeat((string) $i, 32),
                'status' => Surat::STATUS_TERBIT,
                'penerbit_id' => $admin->id,
                'penandatangan' => ['nama' => 'Kepala Desa', 'jabatan' => 'Kepala Desa'],
                'diterbitkan_pada' => now(),
            ]);
        }

        // Jalur update: migrasi saja, tanpa db:seed.
        $kode = Artisan::call('migrate', ['--force' => true]);
        $this->assertSame(0, $kode, Artisan::output());

        // Migrasi aman diulang (update terputus di tengah).
        $kode = Artisan::call('migrate', ['--force' => true]);
        $this->assertSame(0, $kode, Artisan::output());

        // Template baku lengkap sesudah update.
        $this->assertContains('jam_lahir_bayi', $this->kunciField('kelahiran'));
        $this->assertContains('nama_pelapor', $this->kunciField('kelahiran'));
        $this->assertStringContainsString(
            '{{isian_jam_lahir_bayi}}',
            $this->jenis('kelahiran')->template_redaksi,
        );
        $this->assertContains('jam_meninggal', $this->kunciField('kematian'));
        $this->assertContains('sebab_meninggal', $this->kunciField('kematian'));
        $this->assertStringContainsString(
            '{{isian_jam_meninggal}}',
            $this->jenis('kematian')->template_redaksi,
        );
        $this->assertStringContainsString(
            '{{isian_sebab_meninggal}}',
            $this->jenis('kematian')->template_redaksi,
        );
        $this->assertContains(
            'penghasilan_per_bulan', $this->kunciField('sktm'),
        );
        $this->assertContains(
            'jumlah_pengikut', $this->kunciField('pengantar_pindah'),
        );

        // Keluarga lama tetap ada dan bisa dibuka untuk dilengkapi.
        $this->assertDatabaseHas('keluarga', [
            'id' => $keluargaLama->id,
            'alamat' => 'Alamat Lama Sebelum Update',
        ]);
        $this->actingAs($admin)
            ->get("/admin/keluarga/{$keluargaLama->id}")
            ->assertOk();
        $this->actingAs($admin)
            ->get("/admin/keluarga/{$keluargaLama->id}/ubah")
            ->assertOk();

        // Nomor dobel lama utuh, isi arsip tidak berubah.
        $this->assertSame(
            3,
            Surat::where('nomor_lengkap', '470/001/Ds-Lama/XII/2026')->count(),
        );
        $this->assertSame(
            2,
            Surat::where('nomor_lengkap', '470/002/Ds-Lama/XII/2026')->count(),
        );
        $this->assertSame(
            '<p>arsip lama</p>',
            Surat::where('nomor_urut', 1)->firstOrFail()->snapshot['isi_html'],
        );
    }

    public function test_versi_aplikasi_v083(): void
    {
        $this->assertSame('0.9.0', config('awandesa.versi'));
    }
}
