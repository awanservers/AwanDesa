<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Slug URL konten publik dari judul/nama: huruf kecil dan tanda
 * hubung, unik di tabel modelnya. Bentrok diberi akhiran -2, -3, dan
 * seterusnya, bukan ditolak, agar operator tidak perlu mengarang
 * judul lain hanya karena judul yang sama pernah dipakai.
 */
class SlugKonten
{
    /**
     * @param  class-string<Model>  $model  model pemilik kolom slug
     * @param  int|null  $abaikanId  baris sendiri yang tidak dianggap bentrok
     * @param  int  $maksPanjang  panjang kolom slug di database
     */
    public static function unik(
        string $sumber,
        string $model,
        ?int $abaikanId,
        int $maksPanjang,
    ): string {
        $dasar = Str::slug($sumber);
        if ($dasar === '') {
            $dasar = 'konten';
        }
        $dasar = rtrim(substr($dasar, 0, $maksPanjang), '-');

        $slug = $dasar;
        $nomor = 2;
        while (self::terpakai($model, $slug, $abaikanId)) {
            $akhiran = '-'.$nomor;
            $slug = rtrim(
                substr($dasar, 0, $maksPanjang - strlen($akhiran)),
                '-',
            ).$akhiran;
            $nomor++;
        }

        return $slug;
    }

    /** @param  class-string<Model>  $model */
    private static function terpakai(string $model, string $slug, ?int $abaikanId): bool
    {
        return $model::query()
            ->where('slug', $slug)
            ->when($abaikanId !== null, fn ($q) => $q->whereKeyNot($abaikanId))
            ->exists();
    }
}
