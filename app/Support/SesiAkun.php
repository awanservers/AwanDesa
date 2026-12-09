<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Pencabutan sesi akun: rotasi remember_token agar cookie "ingat saya"
 * lama tidak berlaku, dan penghapusan baris sesi pada tabel sessions
 * (driver database). Bila driver sesi bukan database, middleware
 * EnsureAkunAktif tetap menolak akun nonaktif pada permintaan berikutnya
 * dan rotasi remember_token menutup jalur cookie lama.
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
    }
}
