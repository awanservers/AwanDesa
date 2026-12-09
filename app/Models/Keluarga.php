<?php

namespace App\Models;

use Database\Factories\KeluargaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Keluarga extends Model
{
    /** @use HasFactory<KeluargaFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'keluarga';

    protected $fillable = [
        'nomor_kk', 'kepala_keluarga_id', 'alamat', 'dusun_id', 'rw_id',
        'rt_id', 'domisili_luar', 'tanpa_kepala_sejak', 'versi', 'alasan_hapus',
    ];

    protected $hidden = ['nomor_kk_aktif', 'nomor_kk'];

    /** @return BelongsTo<Penduduk, $this> */
    public function kepalaKeluarga(): BelongsTo
    {
        return $this->belongsTo(Penduduk::class, 'kepala_keluarga_id');
    }

    /** @return HasMany<Penduduk, $this> */
    public function anggota(): HasMany
    {
        return $this->hasMany(Penduduk::class, 'keluarga_id');
    }

    /** @return BelongsTo<Dusun, $this> */
    public function dusun(): BelongsTo
    {
        return $this->belongsTo(Dusun::class);
    }

    /** @return BelongsTo<Rw, $this> */
    public function rw(): BelongsTo
    {
        return $this->belongsTo(Rw::class);
    }

    /** @return BelongsTo<Rt, $this> */
    public function rt(): BelongsTo
    {
        return $this->belongsTo(Rt::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'domisili_luar' => 'boolean',
            'tanpa_kepala_sejak' => 'date:Y-m-d',
            'versi' => 'integer',
        ];
    }
}
