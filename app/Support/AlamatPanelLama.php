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
}
