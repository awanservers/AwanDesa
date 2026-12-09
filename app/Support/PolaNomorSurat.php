<?php

namespace App\Support;

use DateTimeInterface;
use InvalidArgumentException;

/**
 * Pola nomor surat, mis. {kode}/{nomor_urut}/{kode_desa}/
 * {bulan_romawi}/{tahun} menjadi 470/001/Ds-Psm/XII/2026.
 *
 * Kelas murni tanpa akses DB; pengambilan nomor urut atomik adalah
 * urusan service penerbitan. Penanda yang boleh dipakai sama dengan
 * PengaturanDesa::PENANDA_NOMOR_SURAT (Task 1).
 */
class PolaNomorSurat
{
    public const POLA_BAWAAN = '{kode}/{nomor_urut}/{kode_desa}/{bulan_romawi}/{tahun}';

    /** @var list<string> */
    public const PENANDA = [
        'kode', 'nomor_urut', 'kode_desa', 'bulan_romawi', 'tahun',
    ];

    /** @var array<int, string> */
    private const ROMAWI = [
        1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V',
        6 => 'VI', 7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X',
        11 => 'XI', 12 => 'XII',
    ];

    /**
     * Bentuk nomor lengkap dari pola dan konteks. Konteks: kode,
     * nomor_urut (padding 3 digit, lebih dari 999 tidak dipotong),
     * kode_desa, bulan (1-12) atau bulan_romawi, tahun; bulan dan
     * tahun juga bisa diturunkan dari konteks tanggal (DateTime
     * atau string Y-m-d). Kunci konteks yang tidak ada menjadi
     * string kosong; penanda asing dibiarkan apa adanya (validasi()
     * menolaknya saat pola disimpan).
     *
     * @param  array<string, mixed>  $konteks
     */
    public static function format(string $pola, array $konteks): string
    {
        $tanggal = $konteks['tanggal'] ?? null;
        $bulan = $konteks['bulan'] ?? self::bagianTanggal($tanggal, 'n');
        $tahun = $konteks['tahun'] ?? self::bagianTanggal($tanggal, 'Y');

        $pengganti = [
            'kode' => self::sebagaiTeks($konteks['kode'] ?? null),
            'nomor_urut' => self::formatNomorUrut($konteks['nomor_urut'] ?? null),
            'kode_desa' => self::sebagaiTeks($konteks['kode_desa'] ?? null),
            'bulan_romawi' => self::sebagaiTeks($konteks['bulan_romawi'] ?? null)
                ?: ($bulan !== null && $bulan !== ''
                    ? self::bulanRomawi((int) $bulan)
                    : ''),
            'tahun' => self::sebagaiTeks($tahun),
        ];

        return preg_replace_callback(
            '/\{([^{}]*)\}/',
            fn (array $m): string => $pengganti[$m[1]] ?? $m[0],
            $pola,
        ) ?? $pola;
    }

    /**
     * Periksa pola; null bila sah, selain itu pesan bahasa Indonesia
     * untuk ditampilkan ke admin. Pola wajib memuat {kode},
     * {nomor_urut}, dan {tahun} — penghitung berjalan per kode
     * klasifikasi per tahun, jadi tanpa {kode}/{tahun} nomor
     * lengkap bisa identik antar-kode atau antar-tahun. Penanda
     * harus dikenal dan kurung kurawal harus seimbang.
     */
    public static function validasi(string $pola): ?string
    {
        if (trim($pola) === '') {
            return 'Pola nomor surat tidak boleh kosong.';
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $pola)) {
            return 'Pola nomor surat tidak boleh memuat baris baru '
                .'atau karakter kontrol.';
        }

        $sisa = preg_replace('/\{[^{}]*\}/', '', $pola) ?? '';
        if (str_contains($sisa, '{') || str_contains($sisa, '}')) {
            return 'Pola nomor surat memuat kurung kurawal yang tidak '
                .'seimbang. Tulis penanda seperti {nomor_urut}.';
        }

        preg_match_all('/\{([^{}]*)\}/', $pola, $cocok);
        foreach ($cocok[1] as $penanda) {
            if (! in_array($penanda, self::PENANDA, true)) {
                return "Penanda {{$penanda}} tidak dikenal. Penanda yang "
                    .'boleh dipakai: {kode}, {nomor_urut}, {kode_desa}, '
                    .'{bulan_romawi}, {tahun}.';
            }
        }

        $kurang = [];
        foreach (['kode', 'nomor_urut', 'tahun'] as $wajib) {
            if (! str_contains($pola, '{'.$wajib.'}')) {
                $kurang[] = '{'.$wajib.'}';
            }
        }
        if ($kurang !== []) {
            return 'Pola nomor surat harus memuat penanda '
                .implode(', ', $kurang)
                .' agar nomor lengkap tidak berulang antar kode '
                .'klasifikasi dan tahun. Contoh pola yang sah: '
                .self::POLA_BAWAAN.'.';
        }

        return null;
    }

    /** Bulan 1-12 menjadi angka romawi I-XII. */
    public static function bulanRomawi(int $bulan): string
    {
        return self::ROMAWI[$bulan]
            ?? throw new InvalidArgumentException(
                "Bulan {$bulan} tidak sah; harus 1 sampai 12."
            );
    }

    private static function formatNomorUrut(mixed $nomor): string
    {
        if ($nomor === null || $nomor === '') {
            return '';
        }
        if (! is_numeric($nomor) || (int) $nomor < 0) {
            throw new InvalidArgumentException(
                'Nomor urut surat harus bilangan tidak negatif.'
            );
        }

        return str_pad((string) (int) $nomor, 3, '0', STR_PAD_LEFT);
    }

    private static function sebagaiTeks(mixed $isi): string
    {
        return is_scalar($isi) ? (string) $isi : '';
    }

    private static function bagianTanggal(mixed $tanggal, string $format): ?string
    {
        if ($tanggal instanceof DateTimeInterface) {
            return $tanggal->format($format);
        }
        if (is_string($tanggal)
            && preg_match('/^(\d{4})-(\d{2})-(\d{2})/', trim($tanggal), $bagian)
            && checkdate((int) $bagian[2], (int) $bagian[3], (int) $bagian[1])) {
            return $format === 'Y'
                ? $bagian[1]
                : (string) (int) $bagian[2];
        }

        return null;
    }
}
