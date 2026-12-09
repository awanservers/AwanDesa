<?php

namespace App\Http\Middleware;

use App\Support\Installer;
use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gerbang pemasangan dan persiapan khusus rute installer.
 *
 * Di hosting segar, .env mungkin belum ada: APP_KEY kosong dan sesi/
 * cache menunjuk database yang tabelnya belum dibuat. Middleware ini
 * berjalan paling awal pada grup web agar installer tetap dapat dibuka:
 * sesi dan cache dialihkan ke berkas, antrean ke sync, dan APP_KEY
 * dibuat bila belum ada.
 *
 * Rute selain installer sebelum terpasang diarahkan ke /install,
 * bukan dibiarkan error (MissingAppKeyException atau tabel sesi yang
 * belum ada). Penanda terpasang fase 1 adalah berkas kunci
 * storage/app/terpasang.lock; bila berkas itu hilang tetapi database
 * sudah berisi akun/identitas terpasang, aplikasi tetap jalan dan
 * berkas kunci ditulis ulang oleh Installer::terkunci().
 */
class InstallerBootstrap
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('install', 'install/*')) {
            if ($this->belumTerpasang()) {
                // APP_KEY tetap harus ada walau hanya redirect: kernel
                // membangun middleware cookie saat terminate, dan itu
                // melempar MissingAppKeyException bila kunci kosong.
                app(Installer::class)->pastikanAppKey();

                return redirect('/install');
            }

            return $next($request);
        }

        if (config('session.driver') === 'database') {
            config(['session.driver' => 'file']);
            // Clone/paket segar mungkin belum punya folder sesi berkas.
            if (! is_dir(storage_path('framework/sessions'))) {
                @mkdir(storage_path('framework/sessions'), 0775, true);
            }
        }

        if (config('cache.default') === 'database') {
            config(['cache.default' => 'file']);

            // RateLimiter sudah terikat ke store database sejak boot
            // provider (definisi limiter terdaftar di instance itu),
            // jadi store-nya ditukar ke berkas tanpa membuang definisi.
            $cache = app('cache');
            $cache->setDefaultDriver('file');
            $cache->purge('database');
            app()->forgetInstance('cache.store');

            if (app()->bound(RateLimiter::class)) {
                $properti = new \ReflectionProperty(RateLimiter::class, 'cache');
                $properti->setValue(app(RateLimiter::class), $cache->store('file'));
            }
        }

        if (config('queue.default') === 'database') {
            config(['queue.default' => 'sync']);
        }

        // Pemeriksaan kunci tidak boleh menggantung lama bila .env lama
        // menunjuk database yang tidak terjangkau.
        config([
            // Union, bukan array_merge: kunci opsi PDO berupa integer
            // dan array_merge akan menomori ulangnya.
            'database.connections.mysql.options' => [\PDO::ATTR_TIMEOUT => 5]
                + (array) config('database.connections.mysql.options', []),
        ]);

        app(Installer::class)->pastikanAppKey();

        return $next($request);
    }

    /**
     * Apakah aplikasi belum terpasang. Berkas kunci adalah jalan
     * cepatnya (tanpa query database di setiap permintaan); tanpa
     * berkas itu, .env/APP_KEY yang belum ada berarti hosting segar,
     * dan selebihnya Installer::terkunci() yang memutuskan dari isi
     * database (termasuk fail-closed bila database terkonfigurasi
     * tetapi error: itu gangguan database, bukan belum terpasang).
     */
    private function belumTerpasang(): bool
    {
        $installer = app(Installer::class);

        if (is_file($installer->lockPath())) {
            return false;
        }

        if (blank(config('app.key')) || ! is_file($installer->envPath())) {
            return true;
        }

        return ! $installer->terkunci();
    }
}
