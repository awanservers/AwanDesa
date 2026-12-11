<?php

namespace App\Support;

use App\Models\JenisSurat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Katalog jenis surat baku layanan surat operator (fase 2).
 *
 * Delapan jenis awal disediakan aplikasi sebagai template teks
 * ber-placeholder; nama, kode klasifikasi, status aktif, dan urutan
 * dapat diubah admin dan tidak pernah ditimpa sinkronisasi. Jenis
 * baku yang dihapus keras dicatat sebagai tombstone (pola kategori
 * master fase 1) agar tidak hidup lagi saat update/restore, karena
 * jalur update tidak menjalankan db:seed.
 *
 * Sinkronisasi update melengkapi template baku yang belum lengkap
 * (lihat lengkapiTemplateBaku): redaksi yang masih persis versi baku
 * lama yang dikenal diganti redaksi katalog terbaru, redaksi buatan
 * desa tidak ditimpa melainkan disisipi placeholder field baku wajib
 * yang belum ada, dan field baku yang hilang ditambahkan tanpa
 * menghapus field buatan desa.
 *
 * Placeholder redaksi hanya dari daftar putih RenderSurat (nama, nik,
 * tempat_lahir, tanggal_lahir, umur, jenis_kelamin, agama, pekerjaan,
 * status_perkawinan, alamat, dusun, rw, rt, keperluan, nama_desa,
 * hari_meninggal dan hari_lahir_bayi (turunan tanggal isian),
 * pembuka_penandatangan (jabatan penandatangan + wilayah, mengikuti
 * Kepala Desa/a.n./Plt.), kecamatan, kabupaten, tanggal_surat,
 * nomor_surat, nama_kepala_desa) ditambah {{isian_<kunci>}} untuk
 * field tambahan jenis itu. Semua field baku dirujuk redaksi agar
 * operator melihatnya di template. Dua field tidak wajib
 * (penghasilan_per_bulan SKTM, jumlah_pengikut pindah) tetap tidak
 * wajib: SuratService menghapus barisnya bersih bila kosong dan
 * mencetaknya sekali bila diisi.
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
                'template_redaksi' => implode("\n\n", [
                    self::pembuka(),
                    self::blokIdentitas(),
                    'Yang bersangkutan adalah benar penduduk Desa '
                    .'{{nama_desa}} yang termasuk keluarga tidak mampu '
                    .'atau kurang mampu secara ekonomi.',
                    'Penghasilan per bulan: '
                    .'Rp{{isian_penghasilan_per_bulan}}',
                    self::keperluan(),
                    self::penutup(),
                ]),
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
                    ['kunci' => 'jam_lahir_bayi', 'label' => 'Jam lahir bayi (WIB)', 'tipe' => 'jam', 'wajib' => true],
                    ['kunci' => 'nama_ayah', 'label' => 'Nama ayah', 'tipe' => 'teks', 'wajib' => true],
                    ['kunci' => 'nama_ibu', 'label' => 'Nama ibu', 'tipe' => 'teks', 'wajib' => true],
                    ...self::fieldPelapor('yang lahir'),
                ],
                'template_redaksi' => implode("\n\n", [
                    self::pembuka(),
                    "Telah lahir seorang anak dengan keterangan sebagai berikut:\n"
                    ."Nama: {{isian_nama_bayi}}\n"
                    ."Jenis Kelamin: {{isian_jenis_kelamin_bayi}}\n"
                    ."Hari/Tanggal Lahir: {{hari_lahir_bayi}}, {{isian_tanggal_lahir_bayi}}\n"
                    ."Jam Lahir: {{isian_jam_lahir_bayi}} WIB\n"
                    ."Tempat Lahir: {{isian_tempat_lahir_bayi}}\n"
                    ."Nama Ayah: {{isian_nama_ayah}}\n"
                    .'Nama Ibu: {{isian_nama_ibu}}',
                    'Surat keterangan kelahiran ini dibuat berdasarkan '
                    ."keterangan pelapor berikut:\n".self::blokPelapor(),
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
                    ['kunci' => 'jam_meninggal', 'label' => 'Jam meninggal (WIB)', 'tipe' => 'jam', 'wajib' => true],
                    ['kunci' => 'tempat_meninggal', 'label' => 'Tempat meninggal', 'tipe' => 'teks', 'wajib' => true],
                    ['kunci' => 'sebab_meninggal', 'label' => 'Penyebab kematian', 'tipe' => 'teks', 'wajib' => true],
                    ...self::fieldPelapor('yang meninggal'),
                ],
                'template_redaksi' => implode("\n\n", [
                    self::pembuka(),
                    self::blokIdentitas(denganUmur: false),
                    "Yang bersangkutan telah meninggal dunia pada:\n"
                    ."Hari/Tanggal: {{hari_meninggal}}, {{isian_tanggal_meninggal}}\n"
                    ."Jam: {{isian_jam_meninggal}} WIB\n"
                    ."Tempat: {{isian_tempat_meninggal}}\n"
                    .'Penyebab kematian: {{isian_sebab_meninggal}}',
                    'Surat keterangan kematian ini dibuat berdasarkan '
                    ."keterangan pelapor berikut:\n".self::blokPelapor(),
                    self::keperluan(),
                    self::penutup(),
                ]),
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
                    'Jumlah pengikut: {{isian_jumlah_pengikut}} orang',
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
            $jenis = JenisSurat::firstOrCreate(
                ['kunci_baku' => $definisi['kunci_baku']],
                [...$definisi, 'aktif' => true, 'urutan' => $urutan + 1],
            );
            self::lengkapiTemplateBaku($jenis, $definisi);
        }
    }

    /**
     * Redaksi baku lama yang dikenal untuk satu jenis: versi
     * sebelum v0.8.2 (pembuka masih menulis Kepala Desa secara
     * harfiah) dan, untuk kelahiran/kematian, versi sebelum v0.8.0
     * (tanpa jam dan data pelapor lengkap). Tiap versi juga dikenal
     * dalam varian alamat lama "RT {{rt}} RW {{rw}}" tanpa garis
     * miring, karena template yang terpasang sebelum kerapian cetak
     * memakai bentuk itu dan pencocokan persis satu bentuk saja
     * membuat template live tidak pernah naik (temuan QA v0.8.2).
     *
     * @param  array{kunci_baku: string, template_redaksi: string}  $definisi
     * @return list<string>
     */
    private static function redaksiLamaDikenal(array $definisi): array
    {
        $versi = [str_replace(
            self::pembuka(),
            self::pembukaLama(),
            $definisi['template_redaksi'],
        )];

        // Versi v0.8.2: pembuka sudah baru, tetapi baris field
        // tidak wajib (penghasilan SKTM, jumlah pengikut pindah)
        // belum ada di redaksi.
        $tanpaOpsional = preg_replace(
            '/^[^\n]*\{\{[ \t]*isian_(?:penghasilan_per_bulan|jumlah_pengikut)[ \t]*\}\}[^\n]*\n\n/m',
            '',
            $definisi['template_redaksi'],
        );
        if ($tanpaOpsional !== null
            && $tanpaOpsional !== $definisi['template_redaksi']) {
            $versi[] = $tanpaOpsional;
            $versi[] = str_replace(
                self::pembuka(),
                self::pembukaLama(),
                $tanpaOpsional,
            );
        }

        if ($definisi['kunci_baku'] === 'kelahiran') {
            $versi[] = implode("\n\n", [
                self::pembukaLama(),
                'Pada tanggal {{isian_tanggal_lahir_bayi}} di '
                .'{{isian_tempat_lahir_bayi}} telah lahir seorang anak '
                .'{{isian_jenis_kelamin_bayi}} bernama {{isian_nama_bayi}}, '
                .'anak dari {{isian_nama_ayah}} dan {{isian_nama_ibu}}.',
                'Surat keterangan kelahiran ini dibuat berdasarkan '
                ."keterangan pelapor berikut:\n".self::blokIdentitas(denganUmur: false),
                self::keperluan(),
                self::penutup(),
            ]);
        }
        if ($definisi['kunci_baku'] === 'kematian') {
            $versi[] = implode("\n\n", [
                self::pembukaLama(),
                self::blokIdentitas(denganUmur: false),
                'Yang bersangkutan adalah benar penduduk Desa {{nama_desa}} '
                .'yang telah meninggal dunia pada tanggal '
                .'{{isian_tanggal_meninggal}} di {{isian_tempat_meninggal}}.',
                self::keperluan(),
                self::penutup(),
            ]);
        }

        $dikenal = [];
        foreach ($versi as $redaksi) {
            $dikenal[] = $redaksi;
            $dikenal[] = str_replace(
                'RT {{rt}}/RW {{rw}}',
                'RT {{rt}} RW {{rw}}',
                $redaksi,
            );
        }

        return array_values(array_unique($dikenal));
    }

    /**
     * Lengkapi template baku yang belum lengkap tanpa menimpa
     * ubahan desa. Aturannya:
     *
     * - Nama, kode klasifikasi, status aktif, dan urutan tidak
     *   pernah disentuh.
     * - Field baku yang hilang ditambahkan di akhir daftar field;
     *   definisi field yang sudah ada (termasuk field buatan desa)
     *   dipertahankan apa adanya, kecuali flag wajib field baku yang
     *   placeholder-nya dirujuk redaksi dinaikkan menjadi wajib
     *   agar surat tidak tercetak dengan lubang kosong.
     * - Redaksi yang masih persis salah satu versi baku lama yang
     *   dikenal diganti redaksi katalog terbaru utuh. Pencocokan
     *   dan sisipan bekerja di atas redaksi ternormalisasi CRLF
     *   ke LF, karena textarea browser menyimpan CRLF.
     * - Redaksi buatan desa tidak ditimpa: pembuka literal Kepala
     *   Desa (termasuk varian tanpa koma antarwilayah) diganti
     *   placeholder pembuka_penandatangan agar a.n./Plt. benar,
     *   dan placeholder semua field baku yang belum ada (dan
     *   penanda hari kelahiran/kematian) disisipkan sebagai baris
     *   berlabel sebelum paragraf keperluan/penutup, termasuk
     *   field tidak wajib penghasilan SKTM dan jumlah pengikut
     *   pindah agar operator melihatnya di template.
     *
     * Idempoten: sinkronisasi berikutnya tidak mengubah apa pun.
     *
     * @param  array{kunci_baku: string, field_tambahan: list<array{kunci: string, label: string, tipe: string, wajib: bool}>, template_redaksi: string}  $definisi
     */
    private static function lengkapiTemplateBaku(
        JenisSurat $jenis,
        array $definisi,
    ): void {
        // Jenis yang baru dibuat sudah memakai definisi lengkap.
        if ($jenis->wasRecentlyCreated) {
            return;
        }

        $field = self::normalisasiField($jenis->field_tambahan);
        $indeks = [];
        foreach ($field as $i => $satu) {
            $indeks[$satu['kunci']] ??= $i;
        }
        foreach ($definisi['field_tambahan'] as $baku) {
            if (! isset($indeks[$baku['kunci']])) {
                $indeks[$baku['kunci']] = count($field);
                $field[] = $baku;
            }
        }

        $redaksi = RenderSurat::normalisasiRedaksi(
            (string) $jenis->template_redaksi,
        );
        if (in_array(trim($redaksi), self::redaksiLamaDikenal($definisi), true)) {
            $redaksi = $definisi['template_redaksi'];
        } elseif (trim($redaksi) !== trim($definisi['template_redaksi'])) {
            $redaksi = RenderSurat::gantiPembukaLiteral($redaksi);
            $baris = [];
            $hari = match ($definisi['kunci_baku']) {
                'kelahiran' => ['hari_lahir_bayi', 'Hari lahir bayi'],
                'kematian' => ['hari_meninggal', 'Hari meninggal'],
                default => null,
            };
            if ($hari !== null
                && ! self::placeholderAda($redaksi, $hari[0])) {
                $baris[] = $hari[1].': {{'.$hari[0].'}}';
            }
            foreach ($definisi['field_tambahan'] as $baku) {
                if (! self::placeholderAda($redaksi, 'isian_'.$baku['kunci'])) {
                    $baris[] = match ($baku['kunci']) {
                        'penghasilan_per_bulan' => 'Penghasilan per bulan: '
                            .'Rp{{isian_penghasilan_per_bulan}}',
                        'jumlah_pengikut' => 'Jumlah pengikut: '
                            .'{{isian_jumlah_pengikut}} orang',
                        default => $field[$indeks[$baku['kunci']]]['label']
                            .': {{isian_'.$baku['kunci'].'}}',
                    };
                }
            }
            if ($baris !== []) {
                $redaksi = RenderSurat::sisipkanParagrafSebelumPenutup(
                    $redaksi,
                    implode("\n", $baris),
                );
            }
        }

        foreach ($definisi['field_tambahan'] as $baku) {
            $i = $indeks[$baku['kunci']];
            // Dua field opsional tetap tidak wajib walau dirujuk
            // redaksi; barisnya dihapus saat render bila kosong.
            if (! $field[$i]['wajib']
                && ! in_array($baku['kunci'], ['penghasilan_per_bulan', 'jumlah_pengikut'], true)
                && self::placeholderAda($redaksi, 'isian_'.$baku['kunci'])) {
                $field[$i]['wajib'] = true;
            }
        }

        if ($field !== self::normalisasiField($jenis->field_tambahan)
            || $redaksi !== (string) $jenis->template_redaksi) {
            $jenis->update([
                'field_tambahan' => $field,
                'template_redaksi' => $redaksi,
            ]);
        }
    }

    private static function placeholderAda(string $redaksi, string $nama): bool
    {
        return preg_match(
            '/\{\{[ \t]*'.preg_quote($nama, '/').'[ \t]*\}\}/',
            $redaksi,
        ) === 1;
    }

    /** @return list<array{kunci: string, label: string, tipe: string, wajib: bool}> */
    private static function normalisasiField(mixed $field): array
    {
        if (! is_array($field)) {
            return [];
        }

        $hasil = [];
        foreach ($field as $satu) {
            if (! is_array($satu)) {
                continue;
            }
            $hasil[] = [
                'kunci' => (string) ($satu['kunci'] ?? ''),
                'label' => (string) ($satu['label'] ?? ''),
                'tipe' => (string) ($satu['tipe'] ?? ''),
                'wajib' => (bool) ($satu['wajib'] ?? false),
            ];
        }

        return $hasil;
    }

    /**
     * Field data pelapor lengkap untuk kelahiran dan kematian.
     *
     * @return list<array{kunci: string, label: string, tipe: string, wajib: bool}>
     */
    private static function fieldPelapor(string $hubunganDengan): array
    {
        return [
            ['kunci' => 'nama_pelapor', 'label' => 'Nama pelapor', 'tipe' => 'teks', 'wajib' => true],
            ['kunci' => 'nik_pelapor', 'label' => 'NIK pelapor', 'tipe' => 'teks', 'wajib' => true],
            ['kunci' => 'tanggal_lahir_pelapor', 'label' => 'Tanggal lahir pelapor', 'tipe' => 'tanggal', 'wajib' => true],
            ['kunci' => 'pekerjaan_pelapor', 'label' => 'Pekerjaan pelapor', 'tipe' => 'teks', 'wajib' => true],
            ['kunci' => 'alamat_pelapor', 'label' => 'Alamat pelapor', 'tipe' => 'teks', 'wajib' => true],
            ['kunci' => 'hubungan_pelapor', 'label' => "Hubungan pelapor dengan {$hubunganDengan}", 'tipe' => 'teks', 'wajib' => true],
        ];
    }

    private static function blokPelapor(): string
    {
        return implode("\n", [
            'Nama: {{isian_nama_pelapor}}',
            'NIK: {{isian_nik_pelapor}}',
            'Tanggal Lahir: {{isian_tanggal_lahir_pelapor}}',
            'Pekerjaan: {{isian_pekerjaan_pelapor}}',
            'Alamat: {{isian_alamat_pelapor}}',
            'Hubungan: {{isian_hubungan_pelapor}}',
        ]);
    }

    /**
     * Pembuka mengikuti penandatangan: SuratService mengisi
     * {{pembuka_penandatangan}} dengan "Kepala Desa ...",
     * "Sekretaris Desa ..., atas nama Kepala Desa", atau
     * "Plt. Kepala Desa ..." beserta kecamatan dan kabupatennya.
     */
    private static function pembuka(): string
    {
        return 'Yang bertanda tangan di bawah ini, '
            .'{{pembuka_penandatangan}}, menerangkan bahwa:';
    }

    /** Pembuka versi sebelum v0.8.2, untuk mengenali redaksi lama. */
    private static function pembukaLama(): string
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
            'Alamat: {{alamat}}, Dusun {{dusun}}, RT {{rt}}/RW {{rw}}, '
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
