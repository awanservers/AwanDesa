<?php

namespace App\Support;

/**
 * Padanan alamat panel sebelum fase 3 (panel di akar) ke alamat
 * barunya di bawah /admin. Dipakai rute pengalihan alamat lama dan
 * normalisasi tujuan sesudah login/konfirmasi kata sandi, agar
 * bookmark dan sesi lama operator tidak putus.
 */
class AlamatPanelLama
{
    /** Segmen pertama alamat panel lama. */
    // 'statistik' tidak ada di sini sejak fase 3 task 5: alamat itu
    // halaman statistik publik, panelnya di /admin/statistik.
    public const SEGMEN = [
        'logout',
        'konfirmasi-kata-sandi',
        'pengaturan',
        'wilayah',
        'penduduk',
        'keluarga',
        'perangkat',
        'surat',
    ];

    /**
     * Alamat /admin padanan $path lama, atau null bila $path bukan
     * alamat panel lama (termasuk yang sudah di bawah /admin).
     * Akar lama adalah beranda panel, padanannya /admin.
     */
    public static function padanan(string $path): ?string
    {
        if ($path === '/') {
            return '/admin';
        }

        $segmen = explode('/', trim($path, '/'))[0] ?? '';

        if (! in_array($segmen, self::SEGMEN, true)) {
            return null;
        }

        return '/admin'.$path;
    }

    /**
     * Naikkan skema tujuan tersimpan (url.intended) ke https bila
     * APP_URL resmi https. Sesi lama dari masa aplikasi membaca
     * permintaan tunnel sebagai http dapat menyimpan tujuan
     * http://; mengarahkan browser https ke sana adalah downgrade
     * yang dapat diblokir/terdampar. Alamat relatif dan tujuan
     * https tidak diubah; instalasi http lokal tidak terpengaruh.
     */
    public static function skemaSesuaiAppUrl(string $url): string
    {
        if (str_starts_with(strtolower((string) config('app.url')), 'https://')
            && str_starts_with(strtolower($url), 'http://')) {
            return 'https://'.substr($url, strlen('http://'));
        }

        return $url;
    }
}
