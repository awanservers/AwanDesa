<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\GalatApi;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Akun nonaktif ditolak API pada permintaan berikutnya
 * (kontrak §2.2, invarian 9), sejajar EnsureAkunAktif panel:
 * status aktif dibaca segar dari database dan semua token
 * akun dicabut agar tidak hidup lagi bila akun diaktifkan
 * kembali tanpa login ulang.
 */
class EnsureAkunAktifApi
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null) {
            $aktif = User::query()
                ->whereKey($user->getKey())
                ->value('aktif');

            if (! $aktif) {
                $user->tokens()->delete();

                throw new GalatApi(
                    'Akun Anda tidak aktif. Hubungi admin desa.',
                    'token_tidak_berlaku',
                    401,
                );
            }
        }

        return $next($request);
    }
}
