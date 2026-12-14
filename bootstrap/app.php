<?php

use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureAkunAktif;
use App\Http\Middleware\EnsureAkunAktifApi;
use App\Http\Middleware\EnsureIzinApi;
use App\Http\Middleware\EnsureKonfirmasiSandiApi;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\HeaderKeamanan;
use App\Http\Middleware\InstallerBootstrap;
use App\Http\Middleware\ProxyTepercaya;
use App\Support\GalatApi;
use App\Support\HalamanDilarang;
use App\Support\HalamanTidakDitemukan;
use App\Support\ResponsApi;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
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
            // API Android: akun aktif, izin per permintaan, dan
            // penjaga aksi sensitif 🔒 (kontrak §1, §2.2–2.3).
            'api.aktif' => EnsureAkunAktifApi::class,
            'izin.api' => EnsureIzinApi::class,
            'konfirmasi.sandi.api' => EnsureKonfirmasiSandiApi::class,
        ]);
        // InstallerBootstrap harus paling awal: rute installer perlu
        // sesi/cache berkas dan APP_KEY sebelum database terpasang.
        // Respons API membawa data sensitif: header keamanan +
        // Cache-Control no-store (HeaderKeamanan).
        $middleware->api(append: [HeaderKeamanan::class]);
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
        // Error rute API memakai amplop kontrak §3 (pesan bahasa
        // manusia + kode stabil); rute web tidak berubah.
        $exceptions->render(function (GalatApi $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ResponsApi::galat($e->getMessage(), $e->kode, $e->status, $e->errors);
        });
        $exceptions->render(function (ValidationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $pesan = collect($e->errors())->flatten()->first()
                ?? 'Isian belum benar. Periksa kembali formulirnya.';

            return ResponsApi::galat($pesan, 'validasi_gagal', 422, $e->errors());
        });
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ResponsApi::galat(
                'Sesi berakhir. Silakan masuk lagi.',
                'token_tidak_berlaku',
                401,
            );
        });
        $exceptions->render(function (AuthorizationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ResponsApi::galat(
                'Akun Anda tidak punya izin untuk tindakan ini.',
                'izin_ditolak',
                403,
            );
        });
        $exceptions->render(function (ModelNotFoundException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ResponsApi::galat('Data tidak ditemukan.', 'tidak_ditemukan', 404);
        });
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ResponsApi::galat('Alamat API tidak ditemukan.', 'tidak_ditemukan', 404);
        });
        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ResponsApi::galat(
                'Cara permintaan ini tidak diizinkan untuk alamat tersebut.',
                'metode_tidak_diizinkan',
                405,
            );
        });
        $exceptions->render(function (TooManyRequestsHttpException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $respons = ResponsApi::galat(
                'Terlalu banyak permintaan. Tunggu sebentar lalu coba lagi.',
                'terlalu_banyak_permintaan',
                429,
            );
            foreach ($e->getHeaders() as $nama => $nilai) {
                $respons->headers->set($nama, $nilai);
            }

            return $respons;
        });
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
            'kata_sandi',
            'kata_sandi_confirmation',
            'token',
            'password',
            'password_confirmation',
            'password_baru',
            'password_baru_confirmation',
            'password_saat_ini',
        ]);
    })->create();
