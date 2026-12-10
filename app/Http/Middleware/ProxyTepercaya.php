<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

/**
 * Proxy yang header forwarded-nya dipercaya, sengaja sesempit
 * kebutuhan pemasangan yang didukung panduan:
 *
 * - loopback host sendiri (127.0.0.0/8, ::1): proxy lokal panel
 *   hosting / cloudflared yang berjalan langsung di host;
 * - bridge Docker 172.16.0.0/12: cloudflared di kontainer Docker
 *   pada aaPanel/VPS meneruskan HTTPS ke Nginx lokal sebagai HTTP
 *   + X-Forwarded-Proto dari alamat bridge (mis. 172.17.0.2);
 * - rentang publik Cloudflare: permintaan yang tiba langsung dari
 *   edge Cloudflare.
 *
 * Tanpa kepercayaan loopback/bridge itu aplikasi di belakang
 * Cloudflare Tunnel membaca skema http sehingga APP_URL awal
 * installer http, fetch tes koneksi diblokir mixed content (gagal
 * palsu "jaringan"), dan redirect sesudah login terdampar diam di
 * halaman login. Rentang privat lain (10.0.0.0/8, 192.168.0.0/16,
 * fc00::/7, dan sejenisnya) TIDAK dipercaya secara bawaan; operator
 * yang proxy-nya memang berada di rentang itu dapat mengaktifkannya
 * secara sadar lewat .env AWANDESA_PROXY_PRIVAT_TAMBAHAN (daftar
 * CIDR privat dipisah koma, dibaca config/awandesa.php). Nilai
 * publik, '*', atau CIDR yang meluber keluar rentang privat
 * diabaikan agar opt-in tidak dapat membuka spoofing dari internet.
 *
 * Hanya X-Forwarded-For dan X-Forwarded-Proto yang dipercaya.
 * X-Forwarded-Host dan X-Forwarded-Port sengaja TIDAK: host harus
 * datang dari header Host yang diteruskan proxy, bukan dari header
 * yang mudah dipalsukan untuk meracuni URL/redirect, dan port asal
 * tidak dibutuhkan aplikasi.
 *
 * Sisa risiko yang harus jujur diakui: kepercayaan ini melekat pada
 * alamat pengirim langsung (REMOTE_ADDR), bukan pada identitas
 * proxy. Di shared hosting, PHP kerap melihat REMOTE_ADDR loopback
 * karena proxy lokal panel (Apache/LiteSpeed/reverse proxy) berada
 * di depan; di VPS, proses/kontainer lain pada bridge Docker yang
 * sama juga dapat mengirim langsung ke origin. Bila proxy lokal itu
 * meneruskan X-Forwarded-For/X-Forwarded-Proto dari klien apa
 * adanya tanpa menimpa atau menambahkan IP/skema asli, penyerang
 * dapat memalsukan IP yang tercatat untuk rate limit per-IP dan
 * log, serta skema yang terbaca aplikasi. Itu sebabnya origin
 * tidak boleh terbuka melewati tunnel/proxy, proxy harus
 * menimpa/menambah header forwarded dari koneksi aslinya
 * (cloudflared mengisinya dari koneksi Cloudflare), dan batas rate
 * limit agregat per username/global tetap dipertahankan sebagai
 * penahan banjir walau IP per permintaan dipalsukan. Penyerang
 * yang tiba langsung dari IP publik bukan Cloudflare tidak
 * mendapat kepercayaan apa pun: header forwarded-nya diabaikan.
 * Jangan pernah mempercayai semua proxy ('*').
 *
 * Lapis kedua: skema URL yang dibuat aplikasi dipaksa https
 * mengikuti APP_URL (AppServiceProvider), jadi redirect tidak
 * bergantung sepenuhnya pada header forwarded.
 */
class ProxyTepercaya extends TrustProxies
{
    /** Rentang yang selalu dipercaya, tanpa opt-in. */
    private const RENTANG_BAWAAN = [
        // Loopback host sendiri (proxy lokal/cloudflared di host).
        '127.0.0.0/8', '::1/128',
        // Bridge Docker (cloudflared di kontainer, panduan aaPanel).
        '172.16.0.0/12',
        // Rentang publik Cloudflare.
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22',
        '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
        '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22',
        '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32',
        '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29',
        '2c0f:f248::/32',
    ];

    /**
     * Rentang privat/loopback/link-local yang boleh diaktifkan
     * lewat opt-in .env. CIDR opt-in harus utuh berada di dalam
     * salah satu rentang ini.
     */
    private const RENTANG_PRIVAT_DIIZINKAN = [
        '127.0.0.0/8', '10.0.0.0/8', '172.16.0.0/12',
        '192.168.0.0/16', '169.254.0.0/16', '100.64.0.0/10',
        '::1/128', 'fc00::/7', 'fe80::/10',
    ];

    /**
     * Hanya For dan Proto; Host dan Port tidak pernah dipercaya,
     * apa pun konfigurasi statis yang mungkin tertinggal.
     */
    protected function headers(): int
    {
        return Request::HEADER_X_FORWARDED_FOR
            | Request::HEADER_X_FORWARDED_PROTO;
    }

    /** @return array<int, string> */
    protected function proxies(): array
    {
        return [
            ...self::RENTANG_BAWAAN,
            ...$this->rentangTambahanDariConfig(),
        ];
    }

    /**
     * Opt-in rentang privat tambahan dari .env lewat config
     * (AWANDESA_PROXY_PRIVAT_TAMBAHAN, CIDR dipisah koma). Dibaca
     * saat permintaan ditangani, sesudah config/.env termuat.
     *
     * @return array<int, string>
     */
    private function rentangTambahanDariConfig(): array
    {
        $nilai = config('awandesa.proxy_privat_tambahan');
        $daftar = is_array($nilai)
            ? $nilai
            : explode(',', (string) $nilai);

        $hasil = [];
        foreach ($daftar as $entri) {
            $entri = trim((string) $entri);
            if ($entri !== '' && $this->cidrPrivatValid($entri)) {
                $hasil[] = $entri;
            }
        }

        return $hasil;
    }

    /**
     * CIDR/IP valid yang seluruhnya berada di dalam rentang privat
     * yang diizinkan. Menolak '*', alamat publik, dan CIDR yang
     * meluber ke alamat publik (mis. 10.0.0.0/7).
     */
    private function cidrPrivatValid(string $entri): bool
    {
        $bagian = explode('/', $entri);
        if (count($bagian) > 2) {
            return false;
        }

        $alamat = @inet_pton($bagian[0]);
        if ($alamat === false) {
            return false;
        }

        $bitMaks = strlen($alamat) * 8;
        $prefix = $bitMaks;
        if (isset($bagian[1])) {
            if (! ctype_digit($bagian[1])) {
                return false;
            }
            $prefix = (int) $bagian[1];
            if ($prefix > $bitMaks) {
                return false;
            }
        }

        foreach (self::RENTANG_PRIVAT_DIIZINKAN as $rentang) {
            [$dasar, $prefixRentang] = explode('/', $rentang);
            $dasarBiner = @inet_pton($dasar);
            if ($dasarBiner === false
                || strlen($dasarBiner) !== strlen($alamat)
                || $prefix < (int) $prefixRentang) {
                continue;
            }
            if ($this->awalanBitSama($alamat, $dasarBiner, (int) $prefixRentang)) {
                return true;
            }
        }

        return false;
    }

    /** Apakah $bit pertama kedua alamat biner sama persis. */
    private function awalanBitSama(string $a, string $b, int $bit): bool
    {
        $byteUtuh = intdiv($bit, 8);
        if ($byteUtuh > 0
            && substr($a, 0, $byteUtuh) !== substr($b, 0, $byteUtuh)) {
            return false;
        }

        $sisaBit = $bit % 8;
        if ($sisaBit === 0) {
            return true;
        }

        $masker = (0xFF << (8 - $sisaBit)) & 0xFF;

        return (ord($a[$byteUtuh]) & $masker)
            === (ord($b[$byteUtuh]) & $masker);
    }
}
