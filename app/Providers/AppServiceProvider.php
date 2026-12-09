<?php

namespace App\Providers;

use App\Models\Dusun;
use App\Models\KategoriReferensi;
use App\Models\Keluarga;
use App\Models\Penduduk;
use App\Models\PeristiwaPenduduk;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;
use App\Services\StatistikService;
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
        // Admin hanya lolos untuk izin yang dikenal katalog; kemampuan
        // di luar katalog tidak ikut terbuka.
        Gate::before(fn (User $user, string $kemampuan): ?bool => $user->isAdmin()
            && in_array($kemampuan, KatalogIzin::semua(), true) ? true : null);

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

        // Cache statistik gugur setiap data sumbernya berubah, agar
        // dashboard tidak menampilkan angka basi setelah data diubah.
        foreach ([
            Penduduk::class, Keluarga::class, PeristiwaPenduduk::class,
            Dusun::class, Rw::class, Rt::class, KategoriReferensi::class,
        ] as $model) {
            $model::saved(fn () => StatistikService::lupakanCache());
            $model::deleted(fn () => StatistikService::lupakanCache());
            if (method_exists($model, 'restored')) {
                $model::restored(fn () => StatistikService::lupakanCache());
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

        // Autocomplete pencarian (cari-anggota, cari-penduduk,
        // cari-keluarga): cukup longgar untuk mengetik, menahan
        // pemindaian massal per akun.
        RateLimiter::for('cari', fn (Request $request): array => [
            Limit::perMinute(60)->by(
                'cari|'.($request->user()?->getKey() ?? 'tamu').'|'.$request->ip()
            ),
        ]);

        // Verifikasi surat publik dari QR: longgar per IP agar banyak
        // pemindaian sah dari satu jaringan kantor tidak terganggu,
        // cukup menahan penebakan kode massal dari satu alamat.
        RateLimiter::for('verifikasi', fn (Request $request): array => [
            Limit::perMinute(30)->by('verifikasi|'.$request->ip()),
        ]);

        RateLimiter::for('pemulihan', fn (Request $request): array => [
            Limit::perMinute(5)->by('pemulihan|'.$request->ip()),
            Limit::perMinute(10)->by('pemulihan|agregat'),
            Limit::perHour(30)->by('pemulihan|agregat-jam'),
        ]);
    }
}
