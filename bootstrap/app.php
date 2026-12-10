<?php

use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureAkunAktif;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\HeaderKeamanan;
use App\Http\Middleware\InstallerBootstrap;
use App\Http\Middleware\ProxyTepercaya;
use App\Support\HalamanDilarang;
use App\Support\HalamanTidakDitemukan;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands()
    ->withMiddleware(function (Middleware $middleware): void {
        // Proxy tepercaya sesempit kebutuhan panduan: loopback,
        // bridge Docker 172.16.0.0/12 (cloudflared di kontainer
        // aaPanel), dan rentang Cloudflare; rentang privat lain
        // hanya lewat opt-in .env. Hanya X-Forwarded-For/Proto yang
        // dipercaya, bukan Host/Port. Alasan dan sisa risiko
        // spoofing lewat proxy lokal didokumentasikan jujur di
        // App\Http\Middleware\ProxyTepercaya.
        $middleware->replace(TrustProxies::class, ProxyTepercaya::class);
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
        // 403 penolakan izin memakai halaman bermerek dengan jalan
        // keluar (Beranda/Keluar), bukan halaman polos. Installer
        // dikecualikan: pesannya sendiri yang menjelaskan token
        // dan kunci permanen. Permintaan JSON tetap JSON bawaan.
        $exceptions->render(function (AuthorizationException $e, Request $request) {
            if ($request->expectsJson() || $request->is('install', 'install/*')) {
                return null;
            }

            return HalamanDilarang::respons($request);
        });
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if ($e->getStatusCode() !== 403
                || $request->expectsJson()
                || $request->is('install', 'install/*')) {
                return null;
            }

            return HalamanDilarang::respons($request);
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
