<?php

use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureAkunAktif;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\HeaderKeamanan;
use App\Http\Middleware\InstallerBootstrap;
use App\Support\HalamanTidakDitemukan;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands()
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(
            at: [
                '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22',
                '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
                '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22',
                '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
                '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
                '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32',
                '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29',
                '2c0f:f248::/32',
            ],
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );
        $middleware->redirectGuestsTo(
            fn (Request $request): string => route('login')
        );
        // Pengguna yang sudah login dan membuka halaman tamu (login)
        // diarahkan ke panel; akar adalah halaman publik.
        $middleware->redirectUsersTo('/admin');
        $middleware->alias([
            'admin' => EnsureAdmin::class,
        ]);
        // InstallerBootstrap harus paling awal: rute installer perlu
        // sesi/cache berkas dan APP_KEY sebelum database terpasang.
        $middleware->web(
            prepend: [InstallerBootstrap::class],
            append: [
                HandleInertiaRequests::class,
                EnsureAkunAktif::class,
                HeaderKeamanan::class,
            ],
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // 404 dari data tidak ditemukan/abort(404) memakai halaman
        // bermerek yang sama dengan rute fallback; permintaan JSON
        // tetap menjawab JSON bawaan.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->expectsJson()) {
                return null;
            }

            return HalamanTidakDitemukan::respons($request);
        });
        // Kata sandi dan secret tidak pernah di-flash kembali ke formulir.
        $exceptions->dontFlash([
            'db_password',
            'admin_password',
            'admin_password_confirmation',
            'turnstile_secret_key',
            'cf-turnstile-response',
        ]);
    })->create();
