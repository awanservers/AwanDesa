<?php

use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureAkunAktif;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\InstallerBootstrap;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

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
        $middleware->redirectUsersTo('/');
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
        // Kata sandi tidak pernah di-flash kembali ke formulir.
        $exceptions->dontFlash([
            'db_password',
            'admin_password',
            'admin_password_confirmation',
        ]);
    })->create();
