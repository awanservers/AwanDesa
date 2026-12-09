<?php

namespace App\Models;

use App\Models\Concerns\NamaWilayah;
use Database\Factories\DusunFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dusun extends Model
{
    /** @use HasFactory<DusunFactory> */
    use HasFactory, NamaWilayah;

    protected $table = 'dusun';

    protected $fillable = [
        'nama',
    ];

    /**
     * @return HasMany<Rw, $this>
     */
    public function rw(): HasMany
    {
        return $this->hasMany(Rw::class);
    }

    /**
     * @return HasMany<Penduduk, $this>
     */
    public function penduduk(): HasMany
    {
        return $this->hasMany(Penduduk::class);
    }
}
