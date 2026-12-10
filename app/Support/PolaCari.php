<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Pola LIKE pencarian teks bebas: %, _, dan backslash dari ketikan
 * pengguna adalah huruf biasa, bukan wildcard. Backslash di-escape
 * lebih dulu agar \% ketikan pengguna tidak berubah makna, dan
 * klausa ESCAPE eksplisit membuat perilaku sama di MySQL dan
 * SQLite (SQLite tidak punya karakter escape bawaan).
 */
class PolaCari
{
    /** Pola mengandung teks, siap dipakai dengan ESCAPE '\'. */
    public static function mengandung(string $teks): string
    {
        return '%'.addcslashes($teks, '\\%_').'%';
    }

    /**
     * Tambahkan syarat kolom LIKE mengandung teks. Nama kolom
     * hanya dari kode internal, dibungkus grammar koneksi.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>|QueryBuilder  $query
     * @return Builder<TModel>|QueryBuilder
     */
    public static function cocok(
        Builder|QueryBuilder $query,
        string $kolom,
        string $teks,
        string $boolean = 'and',
    ): Builder|QueryBuilder {
        $terbungkus = $query->getQuery()->getGrammar()->wrap($kolom);

        return $query->whereRaw(
            "{$terbungkus} LIKE ? ESCAPE ?",
            [self::mengandung($teks), '\\'],
            $boolean,
        );
    }
}
