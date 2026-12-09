<?php

namespace App\Support;

use App\Models\JenisSurat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Katalog jenis surat baku layanan surat operator (fase 2).
 *
 * Delapan jenis awal disediakan aplikasi sebagai template teks
 * ber-placeholder; redaksi, kode klasifikasi, dan status aktif dapat
 * diubah admin dan tidak pernah ditimpa sinkronisasi. Jenis baku yang
 * dihapus keras dicatat sebagai tombstone (pola kategori master
 * fase 1) agar tidak hidup lagi saat update/restore, karena jalur
 * update tidak menjalankan db:seed.
 *
 * Placeholder redaksi hanya dari daftar putih RenderSurat (nama, nik,
 * tempat_lahir, tanggal_lahir, umur, jenis_kelamin, agama, pekerjaan,
 * status_perkawinan, alamat, dusun, rw, rt, keperluan, nama_desa,
 * kecamatan, kabupaten, tanggal_surat, nomor_surat, nama_kepala_desa)
 * ditambah {{isian_<kunci>}} untuk field tambahan jenis itu. Field
 * yang dirujuk redaksi selalu wajib, agar surat tidak tercetak dengan
 * lubang kosong; field tidak wajib hanya tercatat di snapshot.
 */
class KatalogJenisSurat
{
    /**
     * Definisi delapan jenis baku, urut tampil.
     *
     * @return list<array{
     *     kunci_baku: string, nama: string, kode_klasifikasi: string,
     *     izinkan_nonaktif: bool,
     *     field_tambahan: list<array{kunci: string, label: string, tipe: string, wajib: bool}>,
     *     template_redaksi: string
     * }>
     */
    public static function baku(): array
    {
        return [
            [
                'kunci_baku' => 'domisili',
                'nama' => 'Surat Keterangan Domisili',
                'kode_klasifikasi' => '470',
                'izinkan_nonaktif' => false,
                'field_tambahan' => [],
                'template_redaksi' => self::redaksi(
                    'adalah benar penduduk Desa {{nama_desa}} yang berdomisili '
                    .'di alamat tersebut di atas.',
                ),
            ],
            [
                'kunci_baku' => 'sktm',
                'nama' => 'Surat Keterangan Tidak Mampu (SKTM)',
                'kode_klasifikasi' => '470',
                'izinkan_nonaktif' => false,
                'field_tambahan' => [
                    ['kunci' => 'penghasilan_per_bulan', 'label' => 'Penghasilan per bulan (Rp)', 'tipe' => 'angka', 'wajib' => false],
                ],
                'template_redaksi' => self::redaksi(
                    'adalah benar penduduk Desa {{nama_desa}} yang termasuk '
                    .'keluarga tidak mampu atau kurang mampu secara ekonomi.',
                ),
            ],
            [
                'kunci_baku' => 'usaha',
                'nama' => 'Surat Keterangan Usaha',
                'kode_klasifikasi' => '503',
                'izinkan_nonaktif' => false,
                'field_tambahan' => [
                    ['kunci' => 'nama_usaha', 'label' => 'Nama usaha', 'tipe' => 'teks', 'wajib' => true],
                    ['kunci' => 'bidang_usaha', 'label' => 'Bidang usaha', 'tipe' => 'teks', 'wajib' => true],
                    ['kunci' => 'alamat_usaha', 'label' => 'Alamat usaha', 'tipe' => 'teks', 'wajib' => true],
                ],
                'template_redaksi' => self::redaksi(
                    'adalah benar penduduk Desa {{nama_desa}} yang memiliki '
                    .'usaha {{isian_nama_usaha}} di bidang {{isian_bidang_usaha}} '
                    .'yang beralamat di {{isian_alamat_usaha}}.',
                ),
            ],
            [
                'kunci_baku' => 'kelahiran',
                'nama' => 'Surat Keterangan Kelahiran',
                'kode_klasifikasi' => '474',
                'izinkan_nonaktif' => false,
                'field_tambahan' => [
                    ['kunci' => 'nama_bayi', 'label' => 'Nama bayi', 'tipe' => 'teks', 'wajib' => true],
                    ['kunci' => 'jenis_kelamin_bayi', 'label' => 'Jenis kelamin bayi', 'tipe' => 'teks', 'wajib' => true],
                    ['kunci' => 'tempat_lahir_bayi', 'label' => 'Tempat lahir bayi', 'tipe' => 'teks', 'wajib' => true],
                    ['kunci' => 'tanggal_lahir_bayi', 'label' => 'Tanggal lahir bayi', 'tipe' => 'tanggal', 'wajib' => true],
                    ['kunci' => 'nama_ayah', 'label' => 'Nama ayah', 'tipe' => 'teks', 'wajib' => true],
                    ['kunci' => 'nama_ibu', 'label' => 'Nama ibu', 'tipe' => 'teks', 'wajib' => true],
                ],
                'template_redaksi' => implode("\n\n", [
                    self::pembuka(),
                    'Pada tanggal {{isian_tanggal_lahir_bayi}} di '
                    .'{{isian_tempat_lahir_bayi}} telah lahir seorang anak '
                    .'{{isian_jenis_kelamin_bayi}} bernama {{isian_nama_bayi}}, '
                    .'anak dari {{isian_nama_ayah}} dan {{isian_nama_ibu}}.',
                    'Surat keterangan kelahiran ini dibuat berdasarkan '
                    ."keterangan pelapor berikut:\n".self::blokIdentitas(denganUmur: false),
                    self::keperluan(),
                    self::penutup(),
                ]),
            ],
            [
                'kunci_baku' => 'kematian',
                'nama' => 'Surat Keterangan Kematian',
                'kode_klasifikasi' => '474',
                'izinkan_nonaktif' => true,
                'field_tambahan' => [
                    ['kunci' => 'tanggal_meninggal', 'label' => 'Tanggal meninggal', 'tipe' => 'tanggal', 'wajib' => true],
                    ['kunci' => 'tempat_meninggal', 'label' => 'Tempat meninggal', 'tipe' => 'teks', 'wajib' => true],
                    ['kunci' => 'sebab_meninggal', 'label' => 'Sebab meninggal', 'tipe' => 'teks', 'wajib' => false],
                ],
                'template_redaksi' => self::redaksi(
                    'adalah benar penduduk Desa {{nama_desa}} yang telah '
                    .'meninggal dunia pada tanggal {{isian_tanggal_meninggal}} '
                    .'di {{isian_tempat_meninggal}}.',
                    denganUmur: false,
                ),
            ],
            [
                'kunci_baku' => 'pengantar_pindah',
                'nama' => 'Surat Pengantar Pindah',
                'kode_klasifikasi' => '475',
                'izinkan_nonaktif' => true,
                'field_tambahan' => [
                    ['kunci' => 'alamat_tujuan', 'label' => 'Alamat tujuan pindah', 'tipe' => 'teks', 'wajib' => true],
                    ['kunci' => 'alasan_pindah', 'label' => 'Alasan pindah', 'tipe' => 'teks', 'wajib' => true],
                    ['kunci' => 'jumlah_pengikut', 'label' => 'Jumlah pengikut', 'tipe' => 'angka', 'wajib' => false],
                ],
                'template_redaksi' => implode("\n\n", [
                    self::pembuka(),
                    self::blokIdentitas(),
                    'Yang bersangkutan bermaksud pindah domisili ke '
                    .'{{isian_alamat_tujuan}} dengan alasan '
                    .'{{isian_alasan_pindah}}. Surat pengantar ini dibuat '
                    .'sebagai pengantar pengurusan pindah domisili (SKPWNI) '
                    .'ke daerah tujuan.',
                    self::keperluan(),
                    'Demikian surat pengantar ini dibuat dengan sebenarnya '
                    .'untuk dipergunakan sebagaimana mestinya.',
                ]),
            ],
            [
                'kunci_baku' => 'belum_menikah',
                'nama' => 'Surat Keterangan Belum Menikah',
                'kode_klasifikasi' => '470',
                'izinkan_nonaktif' => false,
                'field_tambahan' => [],
                'template_redaksi' => self::redaksi(
                    'adalah benar penduduk Desa {{nama_desa}} yang sampai '
                    .'dengan surat ini diterbitkan berstatus belum menikah '
                    .'dan belum pernah menikah.',
                ),
            ],
            [
                'kunci_baku' => 'umum',
                'nama' => 'Surat Keterangan Umum',
                'kode_klasifikasi' => '470',
                'izinkan_nonaktif' => false,
                'field_tambahan' => [],
                'template_redaksi' => self::redaksi(
                    'adalah benar penduduk Desa {{nama_desa}}.',
                ),
            ],
        ];
    }

    /** Apakah kunci ini termasuk katalog baku. */
    public static function kunciBaku(string $kunciBaku): bool
    {
        foreach (self::baku() as $definisi) {
            if ($definisi['kunci_baku'] === $kunciBaku) {
                return true;
            }
        }

        return false;
    }

    /**
     * Catat penghapusan keras jenis baku agar sinkronisasi
     * update/restore tidak menghidupkannya lagi.
     */
    public static function catatTerhapus(JenisSurat $jenis): void
    {
        if ($jenis->kunci_baku === null
            || ! self::kunciBaku($jenis->kunci_baku)
            || ! Schema::hasTable('jenis_surat_baku_terhapus')) {
            return;
        }
        DB::table('jenis_surat_baku_terhapus')->insertOrIgnore([
            'kunci_baku' => $jenis->kunci_baku,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Admin membuat ulang jenis yang pernah dihapus: lupakan tombstone-nya. */
    public static function lupakanTerhapus(string $kunciBaku): void
    {
        if (Schema::hasTable('jenis_surat_baku_terhapus')) {
            DB::table('jenis_surat_baku_terhapus')
                ->where('kunci_baku', $kunciBaku)->delete();
        }
    }

    /**
     * Buat jenis baku yang belum ada; perubahan admin (nama, kode,
     * redaksi, field tambahan, status aktif) tidak ditimpa, dan jenis
     * baku yang dihapus tidak dihidupkan lagi.
     */
    public static function sinkronkan(): void
    {
        if (! Schema::hasTable('jenis_surat')) {
            return;
        }
        $terhapus = Schema::hasTable('jenis_surat_baku_terhapus')
            ? DB::table('jenis_surat_baku_terhapus')
                ->pluck('kunci_baku')->flip()
            : collect();

        foreach (self::baku() as $urutan => $definisi) {
            if ($terhapus->has($definisi['kunci_baku'])) {
                continue;
            }
            JenisSurat::firstOrCreate(
                ['kunci_baku' => $definisi['kunci_baku']],
                [...$definisi, 'aktif' => true, 'urutan' => $urutan + 1],
            );
        }
    }

    private static function pembuka(): string
    {
        return 'Yang bertanda tangan di bawah ini, Kepala Desa '
            .'{{nama_desa}}, Kecamatan {{kecamatan}}, Kabupaten '
            .'{{kabupaten}}, menerangkan bahwa:';
    }

    private static function blokIdentitas(bool $denganUmur = true): string
    {
        $baris = [
            'Nama: {{nama}}',
            'NIK: {{nik}}',
            'Tempat/Tanggal Lahir: {{tempat_lahir}}, {{tanggal_lahir}}',
        ];
        if ($denganUmur) {
            $baris[] = 'Umur: {{umur}} tahun';
        }

        return implode("\n", [
            ...$baris,
            'Jenis Kelamin: {{jenis_kelamin}}',
            'Agama: {{agama}}',
            'Pekerjaan: {{pekerjaan}}',
            'Status Perkawinan: {{status_perkawinan}}',
            'Alamat: {{alamat}}, Dusun {{dusun}}, RT {{rt}} RW {{rw}}, '
            .'Desa {{nama_desa}}',
        ]);
    }

    private static function keperluan(): string
    {
        return 'Surat keterangan ini dibuat untuk keperluan {{keperluan}}.';
    }

    private static function penutup(): string
    {
        return 'Demikian surat keterangan ini dibuat dengan sebenarnya '
            .'untuk dipergunakan sebagaimana mestinya.';
    }

    /** Redaksi baku: pembuka, identitas, keterangan, keperluan, penutup. */
    private static function redaksi(string $keterangan, bool $denganUmur = true): string
    {
        return implode("\n\n", [
            self::pembuka(),
            self::blokIdentitas($denganUmur),
            'Yang bersangkutan '.$keterangan,
            self::keperluan(),
            self::penutup(),
        ]);
    }
}
