<?php

namespace App\Support;

use App\Models\TokenApi;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Jendela konfirmasi kata sandi aksi sensitif 🔒 aplikasi
 * Android (kontrak §2.3): melekat pada token HP yang
 * mengonfirmasi, berlaku singkat (usulan kontrak 15 menit,
 * panel 3 jam). Aksi 🔒 tanpa konfirmasi berlaku ditolak 428
 * kode konfirmasi_sandi_dibutuhkan agar app menampilkan layar
 * sandi lalu mengulang aksinya dari awal.
 */
class KonfirmasiSandiApi
{
    /** Buka jendela konfirmasi untuk token permintaan ini. */
    public static function buka(Request $request): CarbonImmutable
    {
        $token = self::token($request);
        $sampai = CarbonImmutable::now()
            ->addMinutes((int) config('awandesa.api_konfirmasi_sandi_menit', 15));

        $token->forceFill(['konfirmasi_sandi_sampai' => $sampai])->save();

        return $sampai;
    }

    /** Batas jendela token ini bila masih berlaku, null bila tidak. */
    public static function berlakuSampai(Request $request): ?CarbonImmutable
    {
        $token = $request->user()?->currentAccessToken();

        if (! $token instanceof TokenApi || ! $token->konfirmasiSandiBerlaku()) {
            return null;
        }

        return CarbonImmutable::instance($token->konfirmasi_sandi_sampai);
    }

    /**
     * Wajibkan konfirmasi berlaku untuk aksi 🔒. Dipakai
     * middleware konfirmasi.sandi.api dan boleh dipanggil
     * langsung controller modul berikutnya.
     */
    public static function wajib(Request $request): void
    {
        if (self::berlakuSampai($request) === null) {
            throw new GalatApi(
                'Masukkan kata sandi Anda untuk melanjutkan tindakan ini.',
                'konfirmasi_sandi_dibutuhkan',
                428,
            );
        }
    }

    private static function token(Request $request): TokenApi
    {
        $token = $request->user()?->currentAccessToken();

        if (! $token instanceof TokenApi) {
            throw new GalatApi(
                'Sesi berakhir. Silakan masuk lagi.',
                'token_tidak_berlaku',
                401,
            );
        }

        return $token;
    }
}
