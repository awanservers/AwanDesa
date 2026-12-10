<?php

namespace App\Services;

use App\Models\PengaturanDesa;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Verifikasi captcha Cloudflare Turnstile opsional (v0.4.0).
 *
 * Aktif hanya bila site key DAN secret key terisi di pengaturan desa.
 * Nonaktif: periksa() selalu lulus tanpa panggilan jaringan, jadi
 * login dan form pengaduan jalan seperti sebelumnya.
 *
 * Aktif: token hilang atau ditolak Cloudflare berarti gagal; kegagalan
 * jaringan/respons error juga gagal (fail-closed) dengan pesan coba
 * lagi, tidak pernah diam-diam melewati captcha. Secret tidak pernah
 * ditulis ke log.
 */
class TurnstileService
{
    /** Secret diterima Cloudflare; pasangan kunci boleh disimpan. */
    public const KUNCI_VALID = 'valid';

    /** Cloudflare menolak secret (invalid-input-secret). */
    public const KUNCI_TIDAK_VALID = 'secret_tidak_valid';

    /** Cloudflare tidak terjangkau; kunci belum dapat diperiksa. */
    public const KUNCI_TIDAK_TERJANGKAU = 'tidak_terjangkau';

    private const URL_VERIFIKASI = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    /** Apakah captcha aktif (kedua kunci terisi). */
    public function aktif(?PengaturanDesa $pengaturan = null): bool
    {
        return ($pengaturan ?? $this->pengaturan())->turnstileAktif();
    }

    /**
     * Site key untuk widget frontend; null bila captcha nonaktif.
     * Site key memang publik, secret tidak pernah lewat sini.
     */
    public function siteKey(?PengaturanDesa $pengaturan = null): ?string
    {
        $pengaturan ??= $this->pengaturan();

        return $pengaturan->turnstileAktif()
            ? trim((string) $pengaturan->turnstile_site_key)
            : null;
    }

    /**
     * Periksa token dari form (field cf-turnstile-response).
     * Mengembalikan null bila lulus atau captcha nonaktif, atau pesan
     * galat Bahasa Indonesia yang siap ditampilkan ke pengguna.
     */
    public function periksa(
        ?string $token,
        ?string $ip = null,
        ?string $aksi = null,
        ?string $hostname = null,
    ): ?string
    {
        $pengaturan = $this->pengaturan();
        if (! $pengaturan->turnstileAktif()) {
            return null;
        }

        if ($token === null || trim($token) === '') {
            return 'Verifikasi captcha belum selesai. Tunggu kotak captcha '
                .'selesai memeriksa, lalu coba lagi.';
        }

        $secret = $pengaturan->turnstileSecret();
        if ($secret === null) {
            // Secret tersimpan tidak dapat didekripsi (mis. APP_KEY
            // berganti setelah restore ke server lain). Fail-closed:
            // admin harus mengisi ulang secret di Pengaturan Desa.
            Log::warning('Secret Turnstile tidak dapat didekripsi; verifikasi ditolak.');

            return 'Verifikasi captcha sedang bermasalah. Coba lagi nanti, '
                .'atau hubungi admin desa.';
        }

        try {
            $respons = Http::asForm()
                ->connectTimeout(3)
                ->timeout(5)
                ->post(self::URL_VERIFIKASI, array_filter([
                    'secret' => $secret,
                    'response' => trim($token),
                    'remoteip' => $ip,
                ], fn (?string $nilai): bool => $nilai !== null && $nilai !== ''));
        } catch (Throwable $e) {
            Log::warning('Verifikasi Turnstile gagal menghubungi Cloudflare.', [
                'kelas' => $e::class,
            ]);

            return 'Verifikasi captcha gagal karena jaringan. Periksa koneksi '
                .'internet Anda, lalu coba lagi.';
        }

        if (! $respons->successful()) {
            Log::warning('Verifikasi Turnstile dijawab error oleh Cloudflare.', [
                'status' => $respons->status(),
            ]);

            return 'Verifikasi captcha sedang bermasalah. Coba lagi sebentar lagi.';
        }

        if ($respons->json('success') !== true) {
            return 'Verifikasi captcha gagal. Muat ulang halaman, selesaikan '
                .'kotak captcha, lalu coba lagi.';
        }

        // Token harus diterbitkan untuk aksi dan hostname halaman
        // ini; token dari form/situs lain yang memakai site key
        // sama tidak boleh lolos di sini.
        if ($aksi !== null && $respons->json('action') !== $aksi) {
            Log::warning('Token Turnstile untuk aksi lain ditolak.');

            return 'Verifikasi captcha gagal. Muat ulang halaman, selesaikan '
                .'kotak captcha, lalu coba lagi.';
        }
        if ($hostname !== null
            && strtolower((string) $respons->json('hostname'))
                !== strtolower($hostname)) {
            Log::warning('Token Turnstile untuk hostname lain ditolak.');

            return 'Verifikasi captcha gagal. Muat ulang halaman, selesaikan '
                .'kotak captcha, lalu coba lagi.';
        }

        return null;
    }

    /**
     * Periksa secret key sebelum pasangan kunci disimpan (Pengaturan
     * Desa dan installer), agar kunci salah ketik tidak mengaktifkan
     * captcha yang mengunci admin di luar tanpa pemulihan.
     *
     * Caranya mengirim token dummy ke siteverify: Cloudflare
     * membedakan secret salah (invalid-input-secret) dari token
     * salah (invalid-input-response). Token dummy memang ditolak,
     * jadi invalid-input-response berarti secret diterima. Kegagalan
     * jaringan, respons error, atau kode tak dikenal berarti belum
     * terperiksa (tidak_terjangkau), bukan secret salah.
     *
     * @return self::KUNCI_*
     */
    public function periksaSecretKunci(string $secret): string
    {
        try {
            $respons = Http::asForm()
                ->connectTimeout(3)
                ->timeout(5)
                ->post(self::URL_VERIFIKASI, [
                    'secret' => $secret,
                    'response' => 'token-dummy-pemeriksaan-kunci',
                ]);
        } catch (Throwable $e) {
            Log::warning('Pemeriksaan kunci Turnstile gagal menghubungi Cloudflare.', [
                'kelas' => $e::class,
            ]);

            return self::KUNCI_TIDAK_TERJANGKAU;
        }

        if (! $respons->successful()) {
            Log::warning('Pemeriksaan kunci Turnstile dijawab error oleh Cloudflare.', [
                'status' => $respons->status(),
            ]);

            return self::KUNCI_TIDAK_TERJANGKAU;
        }

        if ($respons->json('success') === true) {
            return self::KUNCI_VALID;
        }

        $kode = $respons->json('error-codes');
        $kode = is_array($kode) ? $kode : [];
        if (in_array('invalid-input-secret', $kode, true)
            || in_array('missing-input-secret', $kode, true)) {
            return self::KUNCI_TIDAK_VALID;
        }
        if (in_array('invalid-input-response', $kode, true)
            || in_array('missing-input-response', $kode, true)
            || in_array('timeout-or-duplicate', $kode, true)) {
            // Secret diterima; yang ditolak hanya token dummy-nya.
            return self::KUNCI_VALID;
        }

        Log::warning('Pemeriksaan kunci Turnstile dijawab kode tak dikenal.', [
            'error-codes' => $kode,
        ]);

        return self::KUNCI_TIDAK_TERJANGKAU;
    }

    /** Bentuk boolean dari periksa() untuk pemanggil sederhana. */
    public function verifikasi(?string $token, ?string $ip = null): bool
    {
        return $this->periksa($token, $ip) === null;
    }

    private function pengaturan(): PengaturanDesa
    {
        // Tanpa baris pengaturan (belum terpasang) captcha nonaktif;
        // current() tidak dipakai agar halaman login tidak menulis
        // baris baru hanya untuk membaca kunci.
        return PengaturanDesa::query()->first() ?? new PengaturanDesa;
    }
}
