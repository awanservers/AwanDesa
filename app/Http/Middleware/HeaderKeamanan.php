<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan dasar untuk semua respons web (OWASP): halaman
 * tidak boleh dibingkai situs lain (clickjacking), peramban tidak
 * menebak tipe berkas, dan referrer tidak membocorkan alamat panel.
 * HSTS hanya pada HTTPS agar instalasi HTTP lokal tidak terkunci.
 *
 * CSP sengaja hanya frame-ancestors: widget Turnstile memuat iframe
 * dan skrip Cloudflare, direktif lain yang ketat berisiko
 * mematahkannya di shared hosting tanpa kendali penuh.
 */
class HeaderKeamanan
{
    public function handle(Request $request, Closure $next): Response
    {
        $respons = $next($request);

        $header = [
            'X-Frame-Options' => 'SAMEORIGIN',
            'Content-Security-Policy' => "frame-ancestors 'self'",
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
        ];
        if ($request->is('api/*')) {
            // JSON/CSV/PDF/foto privat API tidak boleh disimpan
            // cache bersama maupun peramban.
            $header['Cache-Control'] = 'no-store';
        }
        if ($request->secure()) {
            $header['Strict-Transport-Security'] =
                'max-age=31536000; includeSubDomains';
        }

        foreach ($header as $nama => $nilai) {
            // Cache-Control API dipaksa no-store menimpa bawaan
            // Laravel (no-cache, private).
            if ($nama === 'Cache-Control'
                || ! $respons->headers->has($nama)) {
                $respons->headers->set($nama, $nilai);
            }
        }

        return $respons;
    }
}
