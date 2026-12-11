<?php

namespace App\Providers;

use App\Models\Dusun;
use App\Models\KategoriReferensi;
use App\Models\Keluarga;
use App\Models\Penduduk;
use App\Models\Pengaduan;
use App\Models\PeristiwaPenduduk;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\TokenApi;
use App\Models\User;
use App\Services\StatistikService;
use App\Support\KatalogIzin;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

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
        // Token API Android memakai model sendiri agar jendela
        // konfirmasi kata sandi melekat pada token (kontrak §2.3).
        Sanctum::usePersonalAccessTokenModel(TokenApi::class);

        // Lapis kedua pengenalan HTTPS di belakang proxy/tunnel:
        // bila APP_URL resmi https, semua URL absolut yang dibuat
        // aplikasi (redirect sesudah login, tautan) memakai https
        // walau header forwarded proxy hilang, agar browser tidak
        // memblokirnya sebagai mixed content. Host tetap mengikuti
        // permintaan; instalasi http lokal tidak terpengaruh.
        if (str_starts_with(
            strtolower((string) config('app.url')),
            'https://'
        )) {
            URL::forceScheme('https');
        }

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
            // Login membawa username di body; ganti/konfirmasi
            // sandi (panel maupun API) memakai akun yang masuk
            // agar batasnya tetap per akun, bukan ember bersama.
            $username = strtolower(trim((string) (
                $request->input('username') ?? $request->user()?->username ?? ''
            )));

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

        // Form pengaduan publik: batas per IP dan per nomor HP
        // ternormalisasi (varian 08/+62 nomor yang sama berbagi
        // batas; nomor di-hash agar tidak tersimpan mentah di
        // kunci cache). Cukup longgar untuk warga yang salah ketik
        // beberapa kali, cukup ketat menahan banjir spam. Ditolak
        // dengan kembali ke form + pesan Indonesia, bukan 429
        // mentah, agar warga tahu harus menunggu.
        RateLimiter::for('pengaduan', function (Request $request): array {
            $hp = Pengaduan::normalisasiHp(
                is_string($request->input('hp')) ? $request->input('hp') : null
            );
            // HP tidak valid tidak masuk ember per-HP (warga yang
            // salah ketik tidak terkunci); percobaannya tetap
            // dihitung batas per IP.
            $kunciHp = $hp !== null
                ? 'pengaduan-hp|'.hash('sha256', $hp)
                : null;
            $tolak = fn (Request $permintaan) => redirect()
                ->back(302, [], route('publik.pengaduan'))
                ->withInput($permintaan->except([
                    'foto', 'cf-turnstile-response', 'alamat_web',
                ]))
                ->withErrors([
                    'pengaduan' => 'Terlalu banyak pengaduan terkirim '
                        .'dalam waktu singkat. Tunggu beberapa saat, '
                        .'lalu coba lagi.',
                ]);

            $batas = [
                Limit::perHour(15)->by('pengaduan-ip|'.$request->ip())
                    ->response($tolak),
                // Agregat se-situs: banjir dari banyak IP/nomor
                // sekaligus tetap tertahan walau tiap sumber di
                // bawah batasnya sendiri.
                Limit::perHour(60)->by('pengaduan|agregat')
                    ->response($tolak),
            ];
            if ($kunciHp !== null) {
                $batas[] = Limit::perHour(5)->by($kunciHp)->response($tolak);
            }

            return $batas;
        });

        // Unduh dan potongan backup khusus admin: batas per AKUN,
        // bukan per IP. Di belakang Cloudflare Tunnel banyak
        // permintaan tampak dari IP bersama yang sama; batas per IP
        // membuat admin sah kena 429 karena lalu lintas lain.
        // Kunci akun tidak bisa dipalsukan lewat header forwarded,
        // jadi tidak membuka spoofing. Tamu (seharusnya sudah
        // ditolak middleware admin) jatuh ke kunci IP.
        RateLimiter::for('unduh-backup', fn (Request $request): array => [
            Limit::perMinute(30)->by(
                'unduh-backup|'.($request->user()?->getKey() ?? 'ip|'.$request->ip())
            ),
        ]);
        RateLimiter::for('potongan-backup', fn (Request $request): array => [
            Limit::perMinute(600)->by(
                'potongan-backup|'.($request->user()?->getKey() ?? 'ip|'.$request->ip())
            ),
        ]);

        RateLimiter::for('pemulihan', fn (Request $request): array => [
            Limit::perMinute(5)->by('pemulihan|'.$request->ip()),
            Limit::perMinute(10)->by('pemulihan|agregat'),
            Limit::perHour(30)->by('pemulihan|agregat-jam'),
        ]);
    }
}
