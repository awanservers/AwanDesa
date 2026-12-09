<?php

namespace App\Providers;

use App\Models\User;
use App\Support\KatalogIzin;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Admin memegang semua izin; operator dicek per izin katalog
        // (modul.aksi) lewat gate dan middleware can: di backend.
        Gate::before(fn (User $user): ?bool => $user->isAdmin() ? true : null);

        // Gate per izin katalog didelegasikan ke Policy per modul agar
        // policy benar-benar dipakai, bukan sekadar berkas yatim.
        foreach (KatalogIzin::MODUL as $modul => $definisi) {
            $policy = 'App\\Policies\\'.ucfirst($modul).'Policy';
            foreach (array_keys($definisi['aksi']) as $aksi) {
                Gate::define(
                    "{$modul}.{$aksi}",
                    fn (User $user): bool => (new $policy)->{$aksi}($user)
                );
            }
        }

        // Batas percobaan login berlapis: ketat per username+IP, lebih
        // longgar secara agregat per username (menahan serangan dari
        // banyak IP) dengan jendela makin panjang, tanpa mengunci total
        // satu IP kantor desa untuk username lain.
        RateLimiter::for('login', function (Request $request): array {
            $username = strtolower(trim((string) $request->input('username')));

            return [
                Limit::perMinute(5)->by("{$username}|{$request->ip()}"),
                Limit::perMinute(20)->by("agregat|{$username}"),
                Limit::perHour(60)->by("agregat-jam|{$username}"),
            ];
        });

        // Pemulihan admin: batas per IP plus agregat global agar token
        // tidak dapat ditebak dari banyak IP sekaligus.
        // Installer belum terautentikasi sebelum terpasang: batasi POST
        // per IP plus agregat agar tes koneksi/pemasangan tidak disalahgunakan.
        RateLimiter::for('installer', fn (Request $request): array => [
            Limit::perMinute(10)->by('installer|'.$request->ip()),
            Limit::perHour(60)->by('installer|agregat'),
        ]);

        RateLimiter::for('pemulihan', fn (Request $request): array => [
            Limit::perMinute(5)->by('pemulihan|'.$request->ip()),
            Limit::perMinute(10)->by('pemulihan|agregat'),
            Limit::perHour(30)->by('pemulihan|agregat-jam'),
        ]);
    }
}
