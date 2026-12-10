<?php

namespace App\Support;

/**
 * Token sekali pakai dari berkas yang dibuat manual lewat File Manager
 * panel hosting cPanel/DirectAdmin/aaPanel (pemulihan admin dan
 * pemasangan). Berkas berisi token acak
 * minimal 32 karakter dengan entropi cukup; token dibandingkan dengan
 * hash_equals dan berkas dimusnahkan secara atomik setelah dipakai.
 */
class TokenBerkas
{
    public const PANJANG_MINIMUM = 32;

    /**
     * Baca token dari berkas; null bila berkas tidak ada, terlalu
     * pendek, atau entropinya rendah.
     */
    public static function baca(string $path): ?string
    {
        if (! is_file($path) || ! is_readable($path)) {
            return null;
        }

        $token = trim((string) file_get_contents($path));

        if (strlen($token) < self::PANJANG_MINIMUM || self::entropiRendah($token)) {
            return null;
        }

        return $token;
    }

    public static function cocok(string $path, string $token): bool
    {
        $tokenBerkas = self::baca($path);

        return $tokenBerkas !== null && hash_equals($tokenBerkas, trim($token));
    }

    /**
     * Klaim berkas secara atomik (rename; permintaan bersamaan kedua
     * gagal rename) lalu musnahkan. Mengembalikan false bila berkas
     * tidak dapat diklaim/dimusnahkan; dalam keadaan itu berkas
     * dikembalikan ke tempat semula bila masih ada.
     */
    public static function klaimDanMusnahkan(string $path): bool
    {
        $klaim = $path.'.klaim-'.bin2hex(random_bytes(8));

        if (! @rename($path, $klaim)) {
            return false;
        }

        if (! @unlink($klaim) && is_file($klaim)) {
            @file_put_contents($klaim, bin2hex(random_bytes(32)));
            @unlink($klaim);
        }

        if (is_file($klaim)) {
            @rename($klaim, $path);

            return false;
        }

        return true;
    }

    /**
     * Token lemah yang mudah ditebak ditolak: karakter unik terlalu
     * sedikit, pola berulang pendek, atau deret menaik panjang.
     */
    public static function entropiRendah(string $token): bool
    {
        if (count(array_unique(str_split($token))) < 10) {
            return true;
        }

        for ($periode = 1; $periode <= 8; $periode++) {
            $pola = substr($token, 0, $periode);
            $ulangan = substr(
                str_repeat($pola, (int) ceil(strlen($token) / $periode)),
                0,
                strlen($token)
            );
            if ($ulangan === $token) {
                return true;
            }
        }

        $deret = 1;
        for ($i = 1; $i < strlen($token); $i++) {
            $deret = ord($token[$i]) === ord($token[$i - 1]) + 1 ? $deret + 1 : 1;
            if ($deret >= 16) {
                return true;
            }
        }

        return false;
    }
}
