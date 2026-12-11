<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Render template redaksi surat ber-placeholder menjadi HTML aman.
 *
 * Template adalah teks polos dengan penanda {{nama}}; template tidak
 * pernah dieksekusi sebagai kode dan tidak boleh memuat HTML — teks
 * template maupun nilai isian selalu di-escape. Placeholder hanya
 * dari daftar putih daftarPlaceholder() ditambah {{isian_<kunci>}}
 * untuk field tambahan jenis surat; placeholder asing dibiarkan
 * tampil apa adanya agar kesalahan terlihat, dan penolakan resminya
 * terjadi saat jenis surat disimpan lewat placeholderTakDikenal().
 *
 * Baris kosong (mis. agama/pekerjaan pada surat sumber manual yang
 * datanya tidak lengkap) tidak meninggalkan label menggantung:
 * baris berlabel yang seluruh placeholder-nya kosong dihilangkan,
 * dan segmen sejenis ", Dusun {{dusun}}" / " RT {{rt}}" dibuang
 * beserta pemisahnya. Template teks tetap tanpa kondisional; aturan
 * ini murni pembersihan hasil render.
 *
 * Kelas murni tanpa akses DB. Pemanggil (service penerbitan)
 * menyiapkan nilai; tanggal boleh DateTime atau string Y-m-d dan
 * akan ditampilkan dalam bahasa Indonesia, umur dihitung dari
 * tanggal_lahir ke tanggal_surat bila tidak diberikan eksplisit.
 */
class RenderSurat
{
    /** @var list<string> */
    private const PLACEHOLDER = [
        'nama', 'nik', 'tempat_lahir', 'tanggal_lahir', 'umur',
        'jenis_kelamin', 'agama', 'pekerjaan', 'status_perkawinan',
        'alamat', 'dusun', 'rw', 'rt', 'keperluan', 'nama_desa',
        'kecamatan', 'kabupaten', 'tanggal_surat', 'nomor_surat',
        'nama_kepala_desa', 'hari_meninggal', 'hari_lahir_bayi',
        'pembuka_penandatangan',
    ];

    /** @var array<int, string> */
    private const NAMA_BULAN = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November',
        12 => 'Desember',
    ];

    /** @var array<int, string> */
    private const NAMA_HARI = [
        1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis',
        5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu',
    ];

    // Grammar placeholder tunggal untuk renderer dan validator:
    // hanya spasi/tab sebaris di dalam kurung, tanpa newline, agar
    // yang lolos validasi selalu benar-benar diganti saat render.
    private const POLA_PLACEHOLDER = '/\{\{[ \t]*([a-z][a-z0-9_]*)[ \t]*\}\}/';

    /**
     * Placeholder daftar putih (tanpa awalan isian_ field tambahan).
     *
     * @return list<string>
     */
    public static function daftarPlaceholder(): array
    {
        return self::PLACEHOLDER;
    }

    /**
     * Normalisasi akhir baris redaksi ke LF. Textarea browser
     * mengirim CRLF, jadi redaksi tersimpan dapat ber-CRLF;
     * pencocokan redaksi lama dan sisipan paragraf bekerja di atas
     * bentuk LF agar keduanya tidak meleset hanya karena akhir
     * baris.
     */
    public static function normalisasiRedaksi(string $template): string
    {
        return str_replace(["\r\n", "\r"], "\n", $template);
    }

    /**
     * Ganti pembuka literal "Yang bertanda tangan di bawah ini,
     * Kepala Desa {{nama_desa}} ..." menjadi placeholder
     * {{pembuka_penandatangan}}, agar surat a.n./Plt. tidak
     * berbunyi seolah kepala desa sendiri yang menerangkan.
     * Koma antarwilayah (dan sebelum "menerangkan") opsional:
     * varian buatan desa tanpa koma tetap dikenali. Segmen
     * Kecamatan/Kabupaten boleh tidak ada. Kalimat lain yang
     * menyebut Kepala Desa di luar pembuka ini tidak disentuh.
     */
    public static function gantiPembukaLiteral(string $template): string
    {
        $template = self::normalisasiRedaksi($template);
        $spasi = '[ \t\n]+';
        $wilayah = '\{\{[ \t]*nama_desa[ \t]*\}\}'
            .'(?:[ \t\n]*,?'.$spasi.'Kecamatan'.$spasi
            .'\{\{[ \t]*kecamatan[ \t]*\}\})?'
            .'(?:[ \t\n]*,?'.$spasi.'Kabupaten'.$spasi
            .'\{\{[ \t]*kabupaten[ \t]*\}\})?';

        return preg_replace(
            '/Yang'.$spasi.'bertanda[ \t]*tangan'.$spasi
            .'di[ \t]*bawah'.$spasi.'ini[ \t\n]*,?'.$spasi
            .'(?:adalah'.$spasi.')?Kepala'.$spasi.'Desa'.$spasi
            .$wilayah.'[ \t\n]*,?'.$spasi
            .'menerangkan(?:'.$spasi.'bahwa)?[ \t]*:/i',
            'Yang bertanda tangan di bawah ini, '
            .'{{pembuka_penandatangan}}, menerangkan bahwa:',
            $template,
        ) ?? $template;
    }

    /**
     * Render template menjadi HTML: paragraf dipisah baris kosong
     * menjadi <p>, baris tunggal di dalam paragraf menjadi <br>.
     *
     * @param  array<string, mixed>  $nilai  kunci placeholder / isian_<kunci>
     */
    public static function render(string $template, array $nilai): string
    {
        $nilai = self::siapkanNilai($nilai);
        $template = self::normalisasiRedaksi($template);

        $paragrafHtml = [];
        foreach (preg_split('/\n[ \t]*\n/', $template) ?: [] as $paragraf) {
            $barisHtml = [];
            foreach (explode("\n", $paragraf) as $baris) {
                $hasil = self::renderBaris($baris, $nilai);
                if ($hasil !== null) {
                    $barisHtml[] = $hasil;
                }
            }
            if ($barisHtml !== []) {
                $paragrafHtml[] = '<p>'.implode('<br>', $barisHtml).'</p>';
            }
        }

        return implode('', $paragrafHtml);
    }

    /**
     * Sisipkan paragraf tepat sebelum paragraf keperluan
     * ("...dibuat untuk keperluan...") atau penutup ("Demikian..."),
     * mana yang lebih dulu; tanpa keduanya, di akhir template.
     * Dipakai melengkapi redaksi (sinkronisasi template baku dan
     * baris dinamis saat render) tanpa mengubah kalimat yang ada.
     */
    public static function sisipkanParagrafSebelumPenutup(
        string $template,
        string $paragraf,
    ): string {
        // Redaksi CRLF dinormalisasi dulu; tanpa ini pemisah
        // paragraf "\n\n" tidak ditemukan dan sisipan menempel di
        // akhir sesudah penutup.
        $template = self::normalisasiRedaksi($template);
        foreach (['dibuat untuk keperluan', 'Demikian'] as $penanda) {
            if (preg_match(
                '/\n\n(?=[^\n]*'.preg_quote($penanda, '/').')/',
                $template,
                $cocok,
                PREG_OFFSET_CAPTURE,
            )) {
                $posisi = $cocok[0][1];

                return substr($template, 0, $posisi)
                    ."\n\n".$paragraf.substr($template, $posisi);
            }
        }

        return $template."\n\n".$paragraf;
    }

    /**
     * Placeholder template yang tidak dikenal: di luar daftar putih
     * dan bukan isian_<kunci> dari field tambahan jenis surat.
     * Penanda tak seimbang ({{ tanpa }}) dan kurung tunggal {nama}
     * juga dilaporkan. Hasil unik, urut kemunculan.
     *
     * @param  array<int, mixed>  $fieldTambahan  daftar definisi
     *                                            [{kunci, label, tipe, wajib}] atau daftar kunci polos
     * @return list<string>
     */
    public static function placeholderTakDikenal(
        string $template,
        array $fieldTambahan,
    ): array {
        $dikenal = array_fill_keys(self::PLACEHOLDER, true);
        foreach ($fieldTambahan as $field) {
            $kunci = is_array($field) ? ($field['kunci'] ?? null) : $field;
            // Kunci di luar [a-z0-9_]+ (huruf besar, tanda hubung)
            // tidak akan pernah cocok grammar render, jadi
            // placeholder-nya dilaporkan asing, bukan diterima.
            if (is_string($kunci)
                && preg_match('/^[a-z0-9_]+$/', $kunci)) {
                $dikenal['isian_'.$kunci] = true;
            }
        }

        $asing = [];
        preg_match_all('/\{\{(.*?)\}\}/s', $template, $cocok);
        foreach ($cocok[1] as $isi) {
            // Hanya bentuk persis grammar render yang sah; isi
            // ber-newline atau berkarakter lain ditolak walau
            // namanya dikenal, karena render tidak menggantinya.
            $sah = preg_match(
                '/^[ \t]*([a-z][a-z0-9_]*)[ \t]*$/',
                $isi,
                $bagian,
            ) && isset($dikenal[$bagian[1]]);
            $nama = trim($isi);
            if (! $sah && ! in_array($nama, $asing, true)) {
                $asing[] = $nama;
            }
        }

        $sisa = preg_replace('/\{\{.*?\}\}/s', '', $template) ?? '';
        if (preg_match('/\{\{[^{}]*|\}\}/', $sisa, $takSeimbang)) {
            $asing[] = trim($takSeimbang[0]);
        } elseif (preg_match_all('/\{[^{}]*\}/', $sisa, $tunggal)) {
            foreach ($tunggal[0] as $penanda) {
                if (! in_array($penanda, $asing, true)) {
                    $asing[] = $penanda;
                }
            }
        }

        return $asing;
    }

    /**
     * Tanggal bahasa Indonesia, mis. "9 Desember 2026". String yang
     * bukan Y-m-d (mis. sudah terformat) diteruskan apa adanya.
     */
    public static function formatTanggalIndonesia(
        DateTimeInterface|string|null $tanggal,
    ): string {
        if ($tanggal === null) {
            return '';
        }
        if ($tanggal instanceof DateTimeInterface) {
            return $tanggal->format('j').' '
                .self::NAMA_BULAN[(int) $tanggal->format('n')].' '
                .$tanggal->format('Y');
        }

        $terparse = self::parseTanggal($tanggal);

        return $terparse !== null
            ? self::formatTanggalIndonesia($terparse)
            : trim($tanggal);
    }

    /** Nama hari bahasa Indonesia dari tanggal, mis. "Senin". */
    public static function namaHariIndonesia(
        DateTimeInterface|string|null $tanggal,
    ): string {
        $terparse = self::parseTanggal($tanggal);

        return $terparse === null
            ? ''
            : self::NAMA_HARI[(int) $terparse->format('N')];
    }

    /**
     * Umur tahun penuh dari tanggal lahir ke tanggal acuan (bawaan
     * hari ini). Null bila tanggal lahir kosong/tidak sah atau
     * sesudah tanggal acuan.
     */
    public static function hitungUmur(
        DateTimeInterface|string|null $tanggalLahir,
        DateTimeInterface|string|null $acuan = null,
    ): ?int {
        $lahir = self::parseTanggal($tanggalLahir);
        if ($lahir === null) {
            return null;
        }
        $acuanTanggal = $acuan === null
            ? new DateTimeImmutable('today')
            : self::parseTanggal($acuan);
        if ($acuanTanggal === null || $lahir > $acuanTanggal) {
            return null;
        }

        return $lahir->diff($acuanTanggal)->y;
    }

    /**
     * Normalisasi nilai: DateTime dan string Y-m-d pada kunci
     * bertanggal menjadi tanggal Indonesia; umur diisi dari
     * tanggal_lahir bila pemanggil tidak memberikannya.
     *
     * @param  array<string, mixed>  $nilai
     * @return array<string, string>
     */
    private static function siapkanNilai(array $nilai): array
    {
        $umurEksplisit = array_key_exists('umur', $nilai)
            && $nilai['umur'] !== null && $nilai['umur'] !== '';
        if (! $umurEksplisit) {
            $umur = self::hitungUmur(
                self::sebagaiTanggal($nilai['tanggal_lahir'] ?? null),
                self::sebagaiTanggal($nilai['tanggal_surat'] ?? null),
            );
            if ($umur !== null) {
                $nilai['umur'] = $umur;
            }
        }

        // Hari meninggal/lahir diturunkan dari tanggal isian
        // agar tidak pernah beda dengan tanggalnya.
        foreach ([
            'hari_meninggal' => 'isian_tanggal_meninggal',
            'hari_lahir_bayi' => 'isian_tanggal_lahir_bayi',
        ] as $hari => $tanggal) {
            if (empty($nilai[$hari]) && ! empty($nilai[$tanggal])) {
                $nilai[$hari] = self::namaHariIndonesia(
                    self::sebagaiTanggal($nilai[$tanggal]),
                );
            }
        }

        $hasil = [];
        foreach ($nilai as $kunci => $isi) {
            if ($isi instanceof DateTimeInterface) {
                $hasil[$kunci] = self::formatTanggalIndonesia($isi);
            } elseif (is_string($isi) && str_contains($kunci, 'tanggal')) {
                $hasil[$kunci] = self::formatTanggalIndonesia($isi);
            } elseif (is_string($isi) && str_contains($kunci, 'jam')
                && preg_match('/^(\d{2}):(\d{2})/', trim($isi), $jam)) {
                // Jam tampil gaya Indonesia: 08.30, bukan 08:30.
                $hasil[$kunci] = $jam[1].'.'.$jam[2];
            } elseif (is_scalar($isi)) {
                $hasil[$kunci] = (string) $isi;
            } else {
                $hasil[$kunci] = '';
            }
        }

        return $hasil;
    }

    private static function sebagaiTanggal(
        mixed $isi,
    ): DateTimeInterface|string|null {
        return $isi instanceof DateTimeInterface || is_string($isi)
            ? $isi
            : null;
    }

    private static function parseTanggal(
        DateTimeInterface|string|null $tanggal,
    ): ?DateTimeImmutable {
        if ($tanggal instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($tanggal)
                ->setTime(0, 0);
        }
        if (! is_string($tanggal)
            || ! preg_match(
                '/^(\d{4})-(\d{2})-(\d{2})(?:[ T]\d{2}:\d{2}(?::\d{2})?)?$/',
                trim($tanggal),
                $bagian,
            )
            || ! checkdate((int) $bagian[2], (int) $bagian[3], (int) $bagian[1])) {
            return null;
        }

        return new DateTimeImmutable(
            "{$bagian[1]}-{$bagian[2]}-{$bagian[3]}",
        );
    }

    /**
     * Rapikan HTML isi surat untuk ditampilkan/dicetak tanpa
     * mengubah snapshot tersimpan: deretan baris label:nilai
     * (blok identitas warga) menjadi tabel agar titik dua sejajar,
     * dan alamat snapshot lama "RT 003 RW 002" menjadi garis
     * miring. Masukan adalah HTML hasil render() (hanya <p>/<br>,
     * teks sudah ter-escape); paragraf lain diteruskan apa adanya
     * selain pembersihan spasi koma/titik. Satu baris label
     * tunggal (mis. "Catatan: ...") tetap paragraf.
     */
    public static function rapikanUntukTampil(string $html): string
    {
        return preg_replace_callback(
            '/<p>(.*?)<\/p>/s',
            function (array $cocok): string {
                $baris = array_map(
                    fn (string $satu): string => self::rapikanBarisTampil($satu),
                    explode('<br>', $cocok[1]),
                );

                $keluaran = [];
                $deretan = [];
                $tutupDeretan = function () use (&$keluaran, &$deretan): void {
                    if (count($deretan) >= 2) {
                        $keluaran[] = '<table class="tabel-identitas"><tbody>'
                            .implode('', array_map(
                                fn (array $satu): string => '<tr><th scope="row">'
                                    .$satu[0].'</th><td>:</td><td>'
                                    .$satu[1].'</td></tr>',
                                $deretan,
                            ))
                            .'</tbody></table>';
                    } else {
                        foreach ($deretan as $satu) {
                            $keluaran[] = '<p>'.$satu[0].': '.$satu[1].'</p>';
                        }
                    }
                    $deretan = [];
                };

                foreach ($baris as $satu) {
                    if (preg_match(
                        '/^([A-Za-z][A-Za-z\/ ]{0,39}):[ \t]+(.+)$/',
                        $satu,
                        $bagian,
                    )) {
                        $deretan[] = [trim($bagian[1]), $bagian[2]];
                    } else {
                        $tutupDeretan();
                        $keluaran[] = '<p>'.$satu.'</p>';
                    }
                }
                $tutupDeretan();

                return implode('', $keluaran);
            },
            $html,
        ) ?? $html;
    }

    /** Pembersihan spasi satu baris tampilan; teks sudah ter-escape. */
    private static function rapikanBarisTampil(string $baris): string
    {
        $baris = preg_replace(
            '/\bRT ([0-9A-Za-z]+) RW ([0-9A-Za-z]+)\b/',
            'RT $1/RW $2',
            $baris,
        ) ?? $baris;
        $baris = preg_replace('/,\s*,/', ',', $baris) ?? $baris;
        $baris = preg_replace('/\s+([.,;:])/', '$1', $baris) ?? $baris;
        $baris = preg_replace('/,([A-Za-z])/', ', $1', $baris) ?? $baris;

        return trim(preg_replace('/[ \t]{2,}/', ' ', $baris) ?? $baris);
    }

    /**
     * Render satu baris; null bila baris dihilangkan (kosong atau
     * label yang seluruh placeholder-nya kosong).
     *
     * @param  array<string, string>  $nilai
     */
    private static function renderBaris(string $baris, array $nilai): ?string
    {
        // Alamat RT/RW selalu garis miring, termasuk template
        // tersimpan lama yang masih memakai spasi.
        $baris = preg_replace(
            '/\bRT (\{\{[ \t]*rt[ \t]*\}\})[ \t]+RW (\{\{[ \t]*rw[ \t]*\}\})/',
            'RT $1/RW $2',
            $baris,
        ) ?? $baris;

        preg_match_all(self::POLA_PLACEHOLDER, $baris, $cocok);
        $namaPlaceholder = $cocok[1];

        $kosong = [];
        $adaTerisiAtauAsing = false;
        foreach ($namaPlaceholder as $nama) {
            if (! self::dikenal($nama)) {
                $adaTerisiAtauAsing = true;
            } elseif (trim($nilai[$nama] ?? '') === '') {
                $kosong[$nama] = true;
            } else {
                $adaTerisiAtauAsing = true;
            }
        }

        if ($namaPlaceholder !== [] && ! $adaTerisiAtauAsing) {
            $sisaTeks = trim(preg_replace(
                self::POLA_PLACEHOLDER,
                '',
                $baris,
            ) ?? '');
            // "Agama:" / "Umur:  tahun" / "Tempat/Tanggal Lahir: ,"
            // tanpa nilai tidak dicetak.
            if (preg_match(
                '/^[^:]{1,60}:\s*(?:tahun)?[\s.,;\/()\[\]-]*$/i',
                $sisaTeks,
            ) || preg_match('/^[\s.,;:\/()\[\]-]*$/', $sisaTeks)) {
                return null;
            }
        }

        // Pasangan RT/RW bergaris miring yang salah satu/keduanya
        // kosong: buang sisi kosong beserta garis miringnya, bukan
        // menyisakan "/RW 002" atau "RT 003/".
        $rtKosong = isset($kosong['rt']);
        $rwKosong = isset($kosong['rw']);
        if ($rtKosong && $rwKosong) {
            // Di awal baris tidak ada koma/spasi di depan yang bisa
            // ikut dibuang; buang pasangan beserta koma sesudahnya.
            $baris = preg_replace(
                '/^[ \t]*RT \{\{[ \t]*rt[ \t]*\}\}\/RW \{\{[ \t]*rw[ \t]*\}\}[ \t]*,?[ \t]*/',
                '',
                $baris,
            ) ?? $baris;
            $baris = preg_replace(
                '/,[ \t]*RT \{\{[ \t]*rt[ \t]*\}\}\/RW \{\{[ \t]*rw[ \t]*\}\}/',
                '',
                $baris,
            ) ?? $baris;
            $baris = preg_replace(
                '/[ \t]+RT \{\{[ \t]*rt[ \t]*\}\}\/RW \{\{[ \t]*rw[ \t]*\}\}/',
                '',
                $baris,
            ) ?? $baris;
        } elseif ($rtKosong) {
            $baris = preg_replace(
                '/RT \{\{[ \t]*rt[ \t]*\}\}\//',
                '',
                $baris,
            ) ?? $baris;
        } elseif ($rwKosong) {
            $baris = preg_replace(
                '/\/RW \{\{[ \t]*rw[ \t]*\}\}/',
                '',
                $baris,
            ) ?? $baris;
        }

        foreach (array_keys($kosong) as $nama) {
            // Buang segmen berlabel satu kata beserta pemisahnya:
            // ", Dusun {{dusun}}", ", Desa {{nama_desa}}", ", {{x}}".
            $baris = preg_replace(
                '/,[ \t]*(?:[A-Za-z]+[ \t]+)?\{\{[ \t]*'.$nama.'[ \t]*\}\}/',
                '',
                $baris,
            ) ?? $baris;
            // Sisa segmen tanpa koma di depan: " RT {{rt}}/RW {{rw}}".
            $baris = preg_replace(
                '/[ \t]+(?:RT|RW|Dusun|Desa)[ \t]+\{\{[ \t]*'.$nama.'[ \t]*\}\}/',
                '',
                $baris,
            ) ?? $baris;
        }

        // ENT_SUBSTITUTE: UTF-8 tidak valid diganti U+FFFD, bukan
        // mengosongkan seluruh nilai/template diam-diam.
        $terEscape = htmlspecialchars(
            $baris,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8',
        );
        $hasil = preg_replace_callback(
            self::POLA_PLACEHOLDER,
            fn (array $m): string => self::dikenal($m[1])
                ? htmlspecialchars(
                    $nilai[$m[1]] ?? '',
                    ENT_QUOTES | ENT_SUBSTITUTE,
                    'UTF-8',
                )
                : $m[0],
            $terEscape,
        ) ?? $terEscape;

        // Pembersihan pemisah yang tertinggal placeholder kosong.
        $hasil = preg_replace('/:\s*,\s*/', ': ', $hasil) ?? $hasil;
        $hasil = preg_replace('/,\s*,/', ',', $hasil) ?? $hasil;
        $hasil = preg_replace('/\s+([.,;:])/', '$1', $hasil) ?? $hasil;
        // Koma selalu diikuti satu spasi (bukan koma desimal angka).
        $hasil = preg_replace('/,([A-Za-z])/', ', $1', $hasil) ?? $hasil;
        $hasil = preg_replace('/[ \t]{2,}/', ' ', $hasil) ?? $hasil;
        $hasil = trim($hasil);

        // Periksa ulang sesudah pembersihan segmen: baris alamat
        // katalog yang semua placeholder-nya kosong menyisakan
        // "Alamat:" saja dan harus hilang, bukan menggantung.
        // Baris label tanpa placeholder (mis. "Kepala Desa:")
        // tidak disentuh karena namaPlaceholder-nya kosong.
        if ($namaPlaceholder !== [] && ! $adaTerisiAtauAsing
            && preg_match('/^[^:]{1,60}:[\s.,;\/()\[\]-]*$/', $hasil)) {
            return null;
        }

        return $hasil === '' ? null : $hasil;
    }

    private static function dikenal(string $nama): bool
    {
        return in_array($nama, self::PLACEHOLDER, true)
            || (str_starts_with($nama, 'isian_') && $nama !== 'isian_');
    }
}
