<?php

namespace App\Support;

/**
 * Normalisasi nama wilayah: awalan jenisnya ("Dusun", "RW", "RT")
 * tidak ikut tersimpan, karena tampilan selalu menambahkan awalan
 * itu sendiri. Tanpa ini input "RT 099" tampil sebagai "RT RT 099".
 * Awalan berulang ("RT RT 099") dibuang semua; nama yang hanya
 * berisi awalan menjadi kosong agar validasi menolaknya.
 */
class NamaWilayah
{
    public static function normalisasi(string $jenis, string $nama): string
    {
        $hasil = trim($nama);

        if ($jenis === 'dusun') {
            while (preg_match('/^dusun(?:[\s.\-:]+|$)/i', $hasil, $cocok) === 1) {
                $hasil = trim(substr($hasil, strlen($cocok[0])));
                if ($hasil === '') {
                    break;
                }
            }

            return $hasil;
        }

        // RT/RW: awalan salah satu dari keduanya dibuang, termasuk
        // bentuk menempel angka ("RT099") dan pemisah titik/strip.
        while (preg_match('/^(?:rt|rw)(?:[\s.\-:]+|(?=\d)|$)/i', $hasil, $cocok) === 1) {
            $hasil = trim(substr($hasil, strlen($cocok[0])));
            if ($hasil === '') {
                break;
            }
        }

        return $hasil;
    }
}
