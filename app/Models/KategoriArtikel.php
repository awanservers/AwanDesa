<?php

namespace App\Models;

use Database\Factories\KategoriArtikelFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Kategori artikel website publik. */
class KategoriArtikel extends Model
{
    /** @use HasFactory<KategoriArtikelFactory> */
    use HasFactory;

    protected $table = 'kategori_artikel';

    protected $fillable = ['nama', 'slug', 'urutan'];

    /** @return HasMany<Artikel, $this> */
    public function artikel(): HasMany
    {
        return $this->hasMany(Artikel::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['urutan' => 'integer'];
    }
}
