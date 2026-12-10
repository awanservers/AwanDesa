<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Status konfirmasi kata sandi untuk aksi sensitif. Halaman update
 * dan backup memakainya agar konfirmasi diminta SEBELUM unggahan
 * dimulai: POST multipart yang dialihkan middleware password.confirm
 * tidak dapat diputar ulang sesudah sandi dimasukkan, sehingga paket
 * yang sudah terunggah penuh hilang dan aksi batal diam-diam.
 */
class KonfirmasiKataSandi
{
    /** Unix timestamp batas konfirmasi masih berlaku, null bila belum. */
    public static function berlakuSampai(Request $request): ?int
    {
        $dikonfirmasi = (int) $request->session()->get('auth.password_confirmed_at', 0);
        if ($dikonfirmasi <= 0) {
            return null;
        }
        $batas = $dikonfirmasi + (int) config('auth.password_timeout', 10800);

        return $batas > time() ? $batas : null;
    }
}
