<?php

namespace App\Support;

use App\Models\PengaturanDesa;
use Throwable;

/**
 * Versi aplikasi yang benar-benar terpasang.
 *
 * Dua sumber dapat berbeda: config `awandesa.versi` ikut berkas rilis
 * (ditanam ulang tiap paket update/instalasi), sedangkan kolom
 * `versi_terpasang` dicatat installer/update di database. Bila berkas
 * diganti manual lewat zip instalasi, kolom database tertinggal lama;
 * bila database dipulihkan dari backup versi lain, config yang lama.
 * Karena itu versi terpasang adalah yang tertinggi di antara keduanya
 * yang berbentuk semver sah — nilai kosong/rusak (termasuk sisa teks
 * "tidak diketahui" dari versi lama) diabaikan, bukan ditampilkan.
 *
 * Versi bawaan berkas config/awandesa.php itu sendiri, tempat
 * skrip rilis menanamnya, SELALU ikut jadi kandidat: AWANDESA_VERSI
 * lama yang tertinggal di .env tidak boleh menutupi versi tertanam
 * pada berkas rilis yang lebih baru. Hasil baca berkas di-cache
 * statis agar tidak membaca berkas pada tiap permintaan.
 */
class VersiApp
{
    private static ?string $versiBerkas = null;

    private static bool $versiBerkasTerbaca = false;

    public static function terpasang(): string
    {
        $kandidat = [];

        $dariConfig = config('awandesa.versi');
        if (is_string($dariConfig) && self::sah($dariConfig)) {
            $kandidat[] = trim($dariConfig);
        }

        try {
            $dariDatabase = PengaturanDesa::query()->value('versi_terpasang');
        } catch (Throwable) {
            // Tabel belum ada (sebelum installer): cukup config.
            $dariDatabase = null;
        }
        if (is_string($dariDatabase) && self::sah($dariDatabase)) {
            $kandidat[] = trim($dariDatabase);
        }

        $bawaan = self::dariBerkasConfig();
        if ($bawaan !== null) {
            $kandidat[] = $bawaan;
        }

        if ($kandidat === []) {
            return '0.0.0';
        }

        usort($kandidat, fn (string $a, string $b): int => version_compare($a, $b));

        return end($kandidat);
    }

    private static function sah(string $versi): bool
    {
        return preg_match('/^\d+\.\d+\.\d+$/', trim($versi)) === 1;
    }

    /** Versi bawaan pada baris 'versi' config/awandesa.php (cache statis). */
    private static function dariBerkasConfig(): ?string
    {
        if (self::$versiBerkasTerbaca) {
            return self::$versiBerkas;
        }
        self::$versiBerkasTerbaca = true;

        $path = config_path('awandesa.php');
        if (! is_file($path)) {
            return null;
        }
        $isi = file_get_contents($path);
        if ($isi === false
            || preg_match("/'versi'\\s*=>\\s*env\\('AWANDESA_VERSI',\\s*'([0-9.]+)'\\)/", $isi, $cocok) !== 1
            || ! self::sah($cocok[1])) {
            return null;
        }

        return self::$versiBerkas = $cocok[1];
    }
}
