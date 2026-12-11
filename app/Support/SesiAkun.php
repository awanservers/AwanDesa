<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Pencabutan sesi akun: rotasi remember_token agar cookie "ingat saya"
 * lama tidak berlaku, penghapusan baris sesi pada tabel sessions
 * (driver database), dan pencabutan semua token API Android akun
 * (kontrak §2.2: akun dinonaktifkan atau sandi diganti di panel
 * ⇒ semua token HP dicabut). Bila driver sesi bukan database,
 * middleware EnsureAkunAktif tetap menolak akun nonaktif pada
 * permintaan berikutnya dan rotasi remember_token menutup jalur
 * cookie lama.
 */
class SesiAkun
{
    public static function cabut(User $user, ?string $kecualiSessionId = null): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->save();

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')
                ->where('user_id', $user->getKey())
                ->when(
                    $kecualiSessionId !== null,
                    fn ($query) => $query->where('id', '!=', $kecualiSessionId)
                )
                ->delete();
        }

        if (Schema::hasTable('personal_access_tokens')) {
            $user->tokens()->delete();
        }
    }
}
