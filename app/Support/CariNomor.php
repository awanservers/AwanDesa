<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Pencarian nomor identitas lengkap (NIK/KK) tanpa nomor utuh di URL.
 *
 * Nomor dikirim lewat badan POST lalu disimpan di sesi server;
 * URL daftar, cetak, ekspor, dan pagination hanya membawa token
 * acak yang tidak bisa ditebak. Token terikat pengguna yang
 * membuatnya dan dibuang saat login, jadi tautan token tidak
 * berguna bagi akun lain. Beberapa token terakhir disimpan agar
 * tab lain tidak saling membatalkan. Token yang tidak dikenal
 * atau kedaluwarsa tidak pernah berarti "tanpa filter": pemanggil
 * wajib menampilkan hasil kosong dengan pesan cari ulang.
 */
class CariNomor
{
    private const MAKS_TOKEN = 5;

    public const PESAN_KEDALUWARSA = 'Pencarian nomor sudah kedaluwarsa. '
        .'Cari ulang nomornya untuk melihat hasil.';

    public static function nomorLengkap(string $nilai): bool
    {
        return preg_match('/^\d{16}$/', trim($nilai)) === 1;
    }

    /**
     * Teks aman dari masukan yang bisa berupa array/objek; masukan
     * bukan teks dianggap kosong, bukan galat 500.
     */
    public static function teks(mixed $nilai): string
    {
        return is_string($nilai) || is_numeric($nilai)
            ? (string) $nilai : '';
    }

    /** Simpan nomor di sesi terikat pengguna, kembalikan token URL. */
    public static function simpan(Request $request, string $jenis, string $nomor): string
    {
        $token = Str::random(32);
        $daftar = $request->session()->get("cari_nomor.{$jenis}", []);
        if (! is_array($daftar)) {
            $daftar = [];
        }
        $daftar[$token] = [
            'nomor' => trim($nomor),
            'user_id' => $request->user()?->id,
        ];
        // Buang token terlama bila sudah terlalu banyak.
        while (count($daftar) > self::MAKS_TOKEN) {
            array_shift($daftar);
        }
        $request->session()->put("cari_nomor.{$jenis}", $daftar);

        return $token;
    }

    /**
     * Nomor di balik token sesi ini; null bila token tidak dikenal,
     * milik pengguna lain, atau format lama tanpa ikatan pengguna.
     */
    public static function ambil(Request $request, string $jenis, mixed $token): ?string
    {
        if (! is_string($token) || $token === '') {
            return null;
        }
        $tersimpan = $request->session()->get("cari_nomor.{$jenis}.{$token}");
        if (! is_array($tersimpan)
            || ($tersimpan['user_id'] ?? null) !== $request->user()?->id) {
            return null;
        }
        $nomor = $tersimpan['nomor'] ?? null;

        return is_string($nomor) && self::nomorLengkap($nomor) ? $nomor : null;
    }

    /**
     * Parameter cari terisi tetapi tokennya tidak dikenal atau
     * kedaluwarsa (termasuk masukan array). Pemanggil menampilkan
     * hasil kosong dan pesan cari ulang, bukan semua data.
     */
    public static function kedaluwarsa(Request $request, string $jenis): bool
    {
        $token = $request->query('cari');
        if ($token === null || $token === '') {
            return false;
        }

        return self::ambil($request, $jenis, $token) === null;
    }

    /** Buang semua token cari; dipanggil saat login. */
    public static function lupakan(Request $request): void
    {
        $request->session()->forget('cari_nomor');
    }
}
