<?php

namespace App\Models;

use App\Models\Concerns\NamaWilayah;
use Database\Factories\RwFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Rw extends Model
{
    /** @use HasFactory<RwFactory> */
    use HasFactory, NamaWilayah;

    protected $table = 'rw';

    protected $fillable = [
        'dusun_id',
        'nama',
    ];

    /**
     * @return BelongsTo<Dusun, $this>
     */
    public function dusun(): BelongsTo
    {
        return $this->belongsTo(Dusun::class);
    }

    /**
     * @return HasMany<Rt, $this>
     */
    public function rt(): HasMany
    {
        return $this->hasMany(Rt::class);
    }

    /**
     * @return HasMany<Penduduk, $this>
     */
    public function penduduk(): HasMany
    {
        return $this->hasMany(Penduduk::class);
    }
}
