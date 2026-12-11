<?php

namespace App\Http\Middleware;

use App\Support\GalatApi;
use App\Support\IzinApi;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Izin modul API dicek per permintaan dari akun pemilik token
 * (kontrak §1): rute modul berikutnya memakai
 * middleware('izin.api:penduduk.lihat') dan seterusnya.
 * Perubahan peran/izin di panel web berlaku permintaan
 * berikutnya; abilities token tidak menentukan apa pun.
 */
class EnsureIzinApi
{
    public function handle(Request $request, Closure $next, string $izin): Response
    {
        $user = $request->user();

        if ($user === null) {
            throw new GalatApi(
                'Sesi berakhir. Silakan masuk lagi.',
                'token_tidak_berlaku',
                401,
            );
        }

        IzinApi::wajib($user, $izin);

        return $next($request);
    }
}
