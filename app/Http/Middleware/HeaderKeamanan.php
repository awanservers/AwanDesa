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
        if ($request->secure()) {
            $header['Strict-Transport-Security'] =
                'max-age=31536000; includeSubDomains';
        }

        foreach ($header as $nama => $nilai) {
            if (! $respons->headers->has($nama)) {
                $respons->headers->set($nama, $nilai);
            }
        }

        return $respons;
    }
}
