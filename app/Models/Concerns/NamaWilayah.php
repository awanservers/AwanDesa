<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Nama wilayah disimpan ter-trim, dan nama_normalisasi (huruf kecil)
 * selalu mengikuti nama agar indeks unik per induk menolak duplikat
 * beda huruf di database, bukan hanya pemeriksaan aplikasi.
 */
trait NamaWilayah
{
    protected static function bootNamaWilayah(): void
    {
        static::saving(function (Model $model): void {
            $nama = trim((string) $model->getAttribute('nama'));
            // Nomor RT/RW murni selalu tiga digit ("1" menjadi
            // "001") agar unik database dan tampilan konsisten,
            // dari jalur mana pun barisnya dibuat.
            if (in_array($model->getTable(), ['rw', 'rt'], true)
                && preg_match('/^\d+$/', $nama) === 1) {
                $tanpaNol = ltrim($nama, '0');
                $nama = str_pad(
                    $tanpaNol === '' ? '0' : $tanpaNol,
                    3, '0', STR_PAD_LEFT);
            }
            $model->setAttribute('nama', $nama);
            $model->setAttribute('nama_normalisasi', mb_strtolower($nama));
        });
    }
}
