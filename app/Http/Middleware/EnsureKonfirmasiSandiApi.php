<?php

namespace App\Http\Middleware;

use App\Support\KonfirmasiSandiApi;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Penjaga aksi sensitif 🔒 API (kontrak §2.3): rute aksi 🔒
 * memakai middleware('konfirmasi.sandi.api'); tanpa jendela
 * konfirmasi berlaku pada token ini permintaan ditolak 428
 * kode konfirmasi_sandi_dibutuhkan sebelum aksi dijalankan.
 */
class EnsureKonfirmasiSandiApi
{
    public function handle(Request $request, Closure $next): Response
    {
        KonfirmasiSandiApi::wajib($request);

        return $next($request);
    }
}
