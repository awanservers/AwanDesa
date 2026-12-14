<?php

namespace App\Support;

/**
 * Validasi bersama path berkas foto yang tersimpan di database.
 *
 * Guard prefix saja tidak cukup: path seperti
 * perangkat/foto/../../penduduk/foto/warga.jpg lolos cek prefix
 * perangkat/foto/ tetapi menunjuk foto penduduk privat, dan
 * backslash menjadi pemisah direktori di Windows. Path hanya sah
 * bila berawalan salah satu prefix yang diizinkan dan setiap
 * segmennya bersih: tanpa segmen kosong, "." atau "..", tanpa
 * backslash, dan tanpa karakter ter-encode (%2e, %2f, %5c, termasuk
 * encode ganda %252e) yang dapat berubah menjadi pemisah atau
 * titik di lapisan berikutnya (web server, URL publik).
 */
class PathFoto
{
    /**
     * @param  string|list<string>  $prefix  Prefix direktori yang
     *                                       diizinkan, masing-masing
     *                                       berakhiran "/".
     */
    public static function sah(?string $path, string|array $prefix): bool
    {
        if ($path === null || $path === '') {
            return false;
        }

        // Backslash adalah pemisah direktori di Windows; karakter
        // kontrol (termasuk NUL) tidak pernah ada di path sah.
        if (str_contains($path, '\\')
            || preg_match('/[\x00-\x1F\x7F]/', $path) === 1) {
            return false;
        }

        // Tolak titik/pemisah ter-encode, termasuk encode ganda
        // (%252e ter-decode sekali menjadi %2e).
        if (preg_match('/%(?:2e|2f|5c|252e|252f|255c)/i', $path) === 1) {
            return false;
        }

        $prefixCocok = false;
        foreach ((array) $prefix as $satu) {
            if (str_starts_with($path, $satu)
                && strlen($path) > strlen($satu)) {
                $prefixCocok = true;
                break;
            }
        }
        if (! $prefixCocok) {
            return false;
        }

        // Segmen kosong menangkap //, slash di awal, dan slash di
        // akhir; "." dan ".." adalah traversal itu sendiri.
        foreach (explode('/', $path) as $segmen) {
            if ($segmen === '' || $segmen === '.' || $segmen === '..') {
                return false;
            }
        }

        // Hanya gambar hasil re-encode yang sah; path .html/.svg/.php
        // di DB (mis. dari restore rusak) tidak boleh disajikan
        // seasal sebagai konten aktif.
        $ekstensi = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (! in_array($ekstensi, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return false;
        }

        return true;
    }
}
