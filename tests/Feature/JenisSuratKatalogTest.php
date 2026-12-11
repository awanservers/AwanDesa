<?php

namespace Tests\Feature;

use App\Models\JenisSurat;
use App\Models\Surat;
use App\Models\User;
use App\Support\KatalogJenisSurat;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class JenisSuratKatalogTest extends TestCase
{
    use RefreshDatabase;

    /** Placeholder daftar-putih yang dirender RenderSurat (Task 3). */
    private const PLACEHOLDER_DIIZINKAN = [
        'nama', 'nik', 'tempat_lahir', 'tanggal_lahir', 'umur',
        'jenis_kelamin', 'agama', 'pekerjaan', 'status_perkawinan',
        'alamat', 'dusun', 'rw', 'rt', 'keperluan', 'nama_desa',
        'kecamatan', 'kabupaten', 'tanggal_surat', 'nomor_surat',
        'nama_kepala_desa', 'hari_meninggal', 'hari_lahir_bayi',
        'pembuka_penandatangan',
    ];

    public function test_sinkronkan_membuat_delapan_jenis_baku_dan_idempoten(): void
    {
        JenisSurat::query()->delete();
        $this->assertSame(0, JenisSurat::count());

        KatalogJenisSurat::sinkronkan();
        KatalogJenisSurat::sinkronkan();

        $this->assertSame(8, JenisSurat::count());
        $kode = JenisSurat::pluck('kode_klasifikasi', 'kunci_baku')->all();
        ksort($kode);
        $this->assertSame([
            'belum_menikah' => '470',
            'domisili' => '470',
            'kelahiran' => '474',
            'kematian' => '474',
            'pengantar_pindah' => '475',
            'sktm' => '470',
            'umum' => '470',
            'usaha' => '503',
        ], $kode);

        // Hanya kematian dan pengantar pindah yang boleh untuk
        // penduduk nonaktif (meninggal/pindah).
        $izinkan = JenisSurat::where('izinkan_nonaktif', true)
            ->pluck('kunci_baku')->sort()->values()->all();
        $this->assertSame(['kematian', 'pengantar_pindah'], $izinkan);
        $this->assertSame(8, JenisSurat::where('aktif', true)->count());
    }

    public function test_template_hanya_memakai_placeholder_daftar_putih_dan_field_sah(): void
    {
        KatalogJenisSurat::sinkronkan();

        foreach (JenisSurat::all() as $jenis) {
            $field = $jenis->field_tambahan ?? [];
            $kunciField = [];
            foreach ($field as $definisi) {
                $this->assertArrayHasKey('kunci', $definisi, $jenis->kunci_baku);
                $this->assertArrayHasKey('label', $definisi, $jenis->kunci_baku);
                $this->assertContains(
                    $definisi['tipe'] ?? null,
                    ['teks', 'tanggal', 'angka', 'jam'],
                    $jenis->kunci_baku,
                );
                $this->assertIsBool($definisi['wajib'] ?? null, $jenis->kunci_baku);
                $kunciField[$definisi['kunci']] = $definisi;
            }
            $this->assertSame(
                count($kunciField),
                count($field),
                "Kunci field tambahan {$jenis->kunci_baku} harus unik",
            );

            preg_match_all('/\{\{\s*([a-z_]+)\s*\}\}/', $jenis->template_redaksi, $cocok);
            $this->assertNotEmpty($cocok[1], $jenis->kunci_baku);
            foreach ($cocok[1] as $placeholder) {
                if (str_starts_with($placeholder, 'isian_')) {
                    $kunci = substr($placeholder, strlen('isian_'));
                    $this->assertArrayHasKey(
                        $kunci,
                        $kunciField,
                        "{$jenis->kunci_baku}: placeholder {$placeholder} tanpa definisi field",
                    );
                    // Field yang dirujuk redaksi harus wajib, agar
                    // surat tidak tercetak dengan lubang kosong.
                    // Kecuali penghasilan SKTM dan jumlah pengikut
                    // pindah: opsional, barisnya hilang bila kosong.
                    if (! in_array($kunci, ['penghasilan_per_bulan', 'jumlah_pengikut'], true)) {
                        $this->assertTrue(
                            $kunciField[$kunci]['wajib'],
                            "{$jenis->kunci_baku}: field {$kunci} dirujuk redaksi tetapi tidak wajib",
                        );
                    }
                } else {
                    $this->assertContains(
                        $placeholder,
                        self::PLACEHOLDER_DIIZINKAN,
                        "{$jenis->kunci_baku}: placeholder {$placeholder} di luar daftar putih",
                    );
                }
            }
        }
    }

    public function test_jenis_baku_dihapus_tidak_hidup_lagi_saat_sinkronkan(): void
    {
        KatalogJenisSurat::sinkronkan();
        $domisili = JenisSurat::where('kunci_baku', 'domisili')->firstOrFail();

        // Penghapusan keras jenis baku dicatat sebagai tombstone,
        // meniru pola kategori master fase 1.
        KatalogJenisSurat::catatTerhapus($domisili);
        $domisili->delete();
        KatalogJenisSurat::sinkronkan();

        $this->assertDatabaseMissing('jenis_surat', ['kunci_baku' => 'domisili']);
        $this->assertSame(7, JenisSurat::count());

        // Admin membuat ulang secara eksplisit: tombstone dilupakan,
        // sinkronisasi berikutnya boleh menghidupkannya lagi.
        KatalogJenisSurat::lupakanTerhapus('domisili');
        KatalogJenisSurat::sinkronkan();
        $this->assertDatabaseHas('jenis_surat', ['kunci_baku' => 'domisili']);
    }

    public function test_perubahan_admin_dan_jenis_kustom_tidak_ditimpa_sinkronkan(): void
    {
        KatalogJenisSurat::sinkronkan();
        $domisili = JenisSurat::where('kunci_baku', 'domisili')->firstOrFail();
        $domisili->update([
            'nama' => 'Surat Domisili Desa Kami',
            'kode_klasifikasi' => '471',
            'template_redaksi' => 'Redaksi khusus desa untuk {{nama}}.',
            'field_tambahan' => [
                ['kunci' => 'lama_tinggal', 'label' => 'Lama tinggal', 'tipe' => 'teks', 'wajib' => false],
            ],
            'aktif' => false,
        ]);
        $kustom = JenisSurat::create([
            'kunci_baku' => null,
            'nama' => 'Surat Keterangan Khusus',
            'kode_klasifikasi' => '470',
            'template_redaksi' => 'Isi khusus {{nama}}.',
            'field_tambahan' => [],
            'izinkan_nonaktif' => false,
            'aktif' => true,
            'urutan' => 99,
        ]);

        KatalogJenisSurat::sinkronkan();

        $domisili->refresh();
        $this->assertSame('Surat Domisili Desa Kami', $domisili->nama);
        $this->assertSame('471', $domisili->kode_klasifikasi);
        $this->assertSame('Redaksi khusus desa untuk {{nama}}.', $domisili->template_redaksi);
        $this->assertFalse($domisili->aktif);
        $this->assertSame('lama_tinggal', $domisili->field_tambahan[0]['kunci']);
        $this->assertSame(9, JenisSurat::count());
        $this->assertTrue(JenisSurat::whereKey($kustom->id)->exists());
    }

    public function test_skema_surat_manual_dan_keunikan_nomor_serta_kode_verifikasi(): void
    {
        KatalogJenisSurat::sinkronkan();
        $jenis = JenisSurat::where('kunci_baku', 'umum')->firstOrFail();
        $penerbit = User::factory()->create();

        $surat = Surat::create([
            'jenis_surat_id' => $jenis->id,
            'penduduk_id' => null,
            'sumber_manual' => true,
            'isian_manual' => ['nama' => 'Warga Manual', 'nik' => null],
            'nomor_urut' => 1,
            'tahun' => 2026,
            'nomor_lengkap' => '470/001/Ds-XII/2026',
            'keperluan' => 'Mengurus administrasi',
            'isian_tambahan' => [],
            'snapshot' => ['isi' => 'Teks final surat'],
            'kode_verifikasi' => str_repeat('a', 32),
            'status' => Surat::STATUS_TERBIT,
            'alasan_batal' => null,
            'penerbit_id' => $penerbit->id,
            'penandatangan' => ['nama' => 'Kepala Desa', 'jabatan' => 'Kepala Desa'],
            'diterbitkan_pada' => now(),
            'dibatalkan_pada' => null,
        ]);

        $this->assertTrue($surat->sumber_manual);
        $this->assertSame('Warga Manual', $surat->isian_manual['nama']);
        $this->assertSame('Teks final surat', $surat->snapshot['isi']);
        $this->assertSame($jenis->id, $surat->jenisSurat->id);
        $this->assertSame($penerbit->id, $surat->penerbit->id);
        $this->assertNull($surat->penduduk);

        $dasar = [
            'jenis_surat_id' => $jenis->id,
            'penduduk_id' => null,
            'sumber_manual' => true,
            'isian_manual' => ['nama' => 'Lain'],
            'keperluan' => 'Lain',
            'isian_tambahan' => [],
            'snapshot' => ['isi' => 'Lain'],
            'status' => Surat::STATUS_TERBIT,
            'penerbit_id' => $penerbit->id,
            'penandatangan' => ['nama' => 'Kepala Desa', 'jabatan' => 'Kepala Desa'],
            'diterbitkan_pada' => now(),
        ];

        // Nomor lengkap TIDAK unik global di basis data: nomor
        // identik warisan v0.2.0 (penghitung per jenis) memang
        // sudah terbit dan tidak di-renumber migrasi v0.2.1.
        // Penerbitan baru tidak lagi dobel karena penghitungnya
        // per kode klasifikasi (lihat PenomoranSuratKodeTest).
        $domisili = JenisSurat::where('kunci_baku', 'domisili')->firstOrFail();
        $this->assertSame($jenis->kode_klasifikasi, $domisili->kode_klasifikasi);
        Surat::create([
            ...$dasar,
            'jenis_surat_id' => $domisili->id,
            'nomor_urut' => 1,
            'tahun' => 2026,
            'nomor_lengkap' => '470/001/Ds-XII/2026',
            'kode_verifikasi' => str_repeat('b', 32),
        ]);
        $this->assertSame(
            2,
            Surat::where('nomor_lengkap', '470/001/Ds-XII/2026')->count(),
        );
        // Kode verifikasi unik.
        $this->assertQueryGagal(fn () => Surat::create([
            ...$dasar,
            'nomor_urut' => 2,
            'tahun' => 2026,
            'nomor_lengkap' => '470/002/Ds-XII/2026',
            'kode_verifikasi' => str_repeat('a', 32),
        ]));
        // Unik lama (jenis, tahun, nomor_urut) sengaja dilepas
        // migrasi v0.2.1: jenis yang berganti kode klasifikasi sah
        // mendapat nomor urut yang sama di bawah kode barunya.
        // Anti-dobel penerbitan baru dijaga penghitung per kode
        // yang dikunci SuratService, bukan unik tabel surat.
    }

    public function test_penghitung_nomor_unik_per_kode_dan_tahun(): void
    {
        KatalogJenisSurat::sinkronkan();

        DB::table('penghitung_nomor_surat')->insert([
            'kode_klasifikasi' => '470',
            'tahun' => 2026,
            'nilai_terakhir' => 3,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Kode+tahun yang sama tidak boleh punya dua baris
        // penghitung, walau jenis suratnya berbeda.
        $this->assertQueryGagal(fn () => DB::table('penghitung_nomor_surat')->insert([
            'kode_klasifikasi' => '470',
            'tahun' => 2026,
            'nilai_terakhir' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]));
    }

    private function assertQueryGagal(callable $aksi): void
    {
        try {
            $aksi();
        } catch (QueryException) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail('Query seharusnya gagal karena batasan unik');
    }
}
