<?php

use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureAkunAktif;
use App\Http\Middleware\HandleInertiaRequests;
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
