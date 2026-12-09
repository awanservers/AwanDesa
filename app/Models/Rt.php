<?php

namespace App\Models;

use App\Models\Concerns\NamaWilayah;
use Database\Factories\RtFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Rt extends Model
{
    /** @use HasFactory<RtFactory> */
    use HasFactory, NamaWilayah;

    protected $table = 'rt';

    protected $fillable = [
        'rw_id',
        'nama',
    ];

    /**
     * @return BelongsTo<Rw, $this>
     */
    public function rw(): BelongsTo
    {
        return $this->belongsTo(Rw::class);
    }

    /**
     * @return HasMany<Penduduk, $this>
     */
    public function penduduk(): HasMany
    {
        return $this->hasMany(Penduduk::class);
    }
}
