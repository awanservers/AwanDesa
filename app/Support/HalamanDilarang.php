<?php

namespace App\Support;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Halaman 403 bermerek AwanDesa berbahasa Indonesia. Sebelumnya
 * penolakan izin tampil polos tanpa jalan keluar (QA akun
 * v0.7.4); sekarang ada tombol kembali ke Beranda dan Keluar.
 * Status tetap 403.
 */
class HalamanDilarang
{
    public static function respons(Request $request): Response
    {
        return Inertia::render('Kesalahan/Dilarang', [
            'sudah_login' => $request->user() !== null,
        ])->toResponse($request)->setStatusCode(403);
    }
}
