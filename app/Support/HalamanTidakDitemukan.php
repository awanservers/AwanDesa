<?php

namespace App\Support;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Halaman 404 bermerek AwanDesa berbahasa Indonesia, dipakai bersama
 * rute fallback (alamat tidak dikenal) dan penangan pengecualian
 * NotFoundHttpException (data tidak ditemukan, abort(404)). Status
 * tetap 404; jalan pulang menyesuaikan konteks login.
 */
class HalamanTidakDitemukan
{
    public static function respons(Request $request): Response
    {
        return Inertia::render('Kesalahan/TidakDitemukan', [
            'sudah_login' => $request->user() !== null,
        ])->toResponse($request)->setStatusCode(404);
    }
}
