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
            $model->setAttribute('nama', $nama);
            $model->setAttribute('nama_normalisasi', mb_strtolower($nama));
        });
    }
}
