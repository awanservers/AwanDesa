<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JenisSurat extends Model
{
    protected $table = 'jenis_surat';

    protected $fillable = [
        'kunci_baku', 'nama', 'kode_klasifikasi', 'template_redaksi',
        'field_tambahan', 'izinkan_nonaktif', 'aktif', 'urutan',
    ];

    /** Jenis bawaan aplikasi (bukan buatan desa sendiri). */
    public function baku(): bool
    {
        return $this->kunci_baku !== null;
    }

    /**
     * @param  Builder<JenisSurat>  $query
     * @return Builder<JenisSurat>
     */
    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('aktif', true);
    }

    /** @return HasMany<Surat, $this> */
    public function surat(): HasMany
    {
        return $this->hasMany(Surat::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'field_tambahan' => 'array',
            'izinkan_nonaktif' => 'boolean',
            'aktif' => 'boolean',
            'urutan' => 'integer',
        ];
    }
}
