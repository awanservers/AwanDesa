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
}
