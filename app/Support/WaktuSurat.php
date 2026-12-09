<?php

namespace App\Support;

use Carbon\Carbon;
use DateTimeInterface;

/**
 * Zona waktu khusus tanggal surat: Asia/Jakarta.
 *
 * Timestamp aplikasi tetap UTC (config/app.php tidak diubah, agar
 * perilaku fase 1 tidak bergeser); hanya tanggal yang melekat pada
 * surat — tanggal terbit snapshot, bulan/tahun nomor, label hari
 * ini di formulir, tanggal terbit arsip/ekspor, dan batas filter
 * arsip — yang dihitung dalam hari kalender Jakarta. Tanpa ini,
 * surat yang diterbitkan pukul 00.30 WIB tercatat bertanggal
 * kemarin (17.30 UTC hari sebelumnya).
 */
class WaktuSurat
{
    public const ZONA = 'Asia/Jakarta';

    /** Saat ini dalam zona Jakarta, dari satu bacaan jam yang sama. */
    public static function sekarang(): Carbon
    {
        return Carbon::now(self::ZONA);
    }

    /** Salinan waktu yang sama dalam zona Jakarta. */
    public static function keJakarta(DateTimeInterface $waktu): Carbon
    {
        return Carbon::instance(
            $waktu instanceof \DateTime
                ? clone $waktu
                : \DateTime::createFromInterface($waktu)
        )->setTimezone(self::ZONA);
    }

    /** Tanggal kalender Jakarta (Y-m-d) dari timestamp UTC tersimpan. */
    public static function tanggal(?DateTimeInterface $waktu): ?string
    {
        return $waktu === null
            ? null
            : self::keJakarta($waktu)->format('Y-m-d');
    }

    /**
     * Batas bawah inklusif filter arsip: awal hari Jakarta tanggal
     * itu, dinyatakan dalam UTC agar cocok dengan kolom
     * diterbitkan_pada yang tersimpan UTC.
     */
    public static function awalHariUtc(string $tanggal): string
    {
        return Carbon::createFromFormat(
            'Y-m-d H:i:s', $tanggal.' 00:00:00', self::ZONA,
        )->setTimezone('UTC')->format('Y-m-d H:i:s');
    }

    /** Batas atas eksklusif filter arsip: awal hari Jakarta berikutnya. */
    public static function awalHariBerikutnyaUtc(string $tanggal): string
    {
        return Carbon::createFromFormat(
            'Y-m-d H:i:s', $tanggal.' 00:00:00', self::ZONA,
        )->addDay()->setTimezone('UTC')->format('Y-m-d H:i:s');
    }
}
