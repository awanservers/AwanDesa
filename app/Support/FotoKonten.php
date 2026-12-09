<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Foto konten website publik (sampul artikel, galeri, sampul
 * beranda): disimpan di folder publik khusus konten agar dapat
 * disajikan langsung ke pengunjung, tetapi tetap di-encode ulang
 * dengan nama acak sehingga EXIF (termasuk lokasi) hilang dan nama
 * berkas asli tidak bocor. Mesin encode-nya sama dengan foto
 * penduduk; bedanya hanya disk tujuan. Foto penduduk tetap privat
 * dan tidak pernah lewat jalur ini.
 */
class FotoKonten
{
    /** Sisi terpanjang foto konten; cukup untuk sampul layar penuh. */
    private const MAKS_SISI = 1600;

    /**
     * Proses dan simpan foto konten; mengembalikan path relatif di
     * disk publik, mis. konten/artikel/<uuid>.jpg.
     */
    public static function simpan(
        UploadedFile $berkas,
        string $direktori,
        string $kolomKesalahan,
    ): string {
        return FotoPenduduk::simpan(
            $berkas,
            $direktori,
            'public',
            $kolomKesalahan,
            self::MAKS_SISI,
        );
    }

    public static function hapus(?string $path): void
    {
        if (! self::pathPublikSah($path)) {
            return;
        }
        Storage::disk('public')->delete($path);
    }

    public static function url(?string $path): ?string
    {
        return self::pathPublikSah($path)
            ? Storage::disk('public')->url($path)
            : null;
    }

    /**
     * Hanya berkas di direktori publik aplikasi (konten/ dan
     * logo/) yang boleh ditautkan/dihapus lewat jalur ini. Path
     * menyimpang dari database (mis. penduduk/foto/...,
     * ../private/..., atau traversal konten/../../...) tidak
     * pernah menjadi URL publik.
     */
    private static function pathPublikSah(?string $path): bool
    {
        return PathFoto::sah($path, ['konten/', 'logo/']);
    }
}
