<?php

namespace App\Models;

use Database\Factories\PendudukFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Penduduk extends Model
{
    /** @use HasFactory<PendudukFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'penduduk';

    protected $fillable = [
        'keluarga_id', 'nik', 'nama', 'jenis_kelamin', 'tempat_lahir',
        'tanggal_lahir', 'agama_id', 'pendidikan_id', 'pekerjaan_id',
        'status_perkawinan_id', 'hubungan_keluarga_id', 'status_domisili_id',
        'golongan_darah_id', 'disabilitas_id', 'dusun_id', 'rw_id', 'rt_id',
        'alamat', 'domisili_luar', 'punya_ktp', 'punya_kk', 'nama_ayah',
        'nama_ibu', 'telepon', 'foto', 'status_aktif', 'versi',
        'alasan_hapus',
    ];

    protected $hidden = ['nik_aktif', 'nik', 'telepon', 'foto'];

    /** Samarkan nomor 16 digit: enam awal dan empat akhir saja. */
    public static function samarkan(?string $nomor): ?string
    {
        if ($nomor === null || $nomor === '') {
            return null;
        }

        return substr($nomor, 0, 6).'******'.substr($nomor, -4);
    }

    public function nikMasked(): ?string
    {
        return self::samarkan($this->nik);
    }

    /** Aktif berarti masih dihitung sebagai penduduk desa. */
    public function getAktifAttribute(): bool
    {
        return $this->status_aktif === 'aktif';
    }

    /**
     * Hanya penduduk aktif yang dihitung statistik; yang meninggal
     * atau pindah keluar berhenti dihitung sejak tanggal peristiwa.
     *
     * @param  Builder<Penduduk>  $query
     * @return Builder<Penduduk>
     */
    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('status_aktif', 'aktif');
    }

    /** @return HasMany<PeristiwaPenduduk, $this> */
    public function peristiwa(): HasMany
    {
        return $this->hasMany(PeristiwaPenduduk::class)
            ->orderBy('tanggal')->orderBy('id');
    }

    /** @return BelongsTo<Keluarga, $this> */
    public function keluarga(): BelongsTo
    {
        return $this->belongsTo(Keluarga::class);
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

    /** @return BelongsTo<KategoriReferensi, $this> */
    public function agama(): BelongsTo
    {
        return $this->belongsTo(KategoriReferensi::class, 'agama_id');
    }

    /** @return BelongsTo<KategoriReferensi, $this> */
    public function pendidikan(): BelongsTo
    {
        return $this->belongsTo(KategoriReferensi::class, 'pendidikan_id');
    }

    /** @return BelongsTo<KategoriReferensi, $this> */
    public function pekerjaan(): BelongsTo
    {
        return $this->belongsTo(KategoriReferensi::class, 'pekerjaan_id');
    }

    /** @return BelongsTo<KategoriReferensi, $this> */
    public function statusPerkawinan(): BelongsTo
    {
        return $this->belongsTo(KategoriReferensi::class, 'status_perkawinan_id');
    }

    /** @return BelongsTo<KategoriReferensi, $this> */
    public function hubunganKeluarga(): BelongsTo
    {
        return $this->belongsTo(KategoriReferensi::class, 'hubungan_keluarga_id');
    }

    /** @return BelongsTo<KategoriReferensi, $this> */
    public function statusDomisili(): BelongsTo
    {
        return $this->belongsTo(KategoriReferensi::class, 'status_domisili_id');
    }

    /** @return BelongsTo<KategoriReferensi, $this> */
    public function golonganDarah(): BelongsTo
    {
        return $this->belongsTo(KategoriReferensi::class, 'golongan_darah_id');
    }

    /** @return BelongsTo<KategoriReferensi, $this> */
    public function disabilitas(): BelongsTo
    {
        return $this->belongsTo(KategoriReferensi::class, 'disabilitas_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tanggal_lahir' => 'date:Y-m-d',
            'domisili_luar' => 'boolean',
            'punya_ktp' => 'boolean',
            'punya_kk' => 'boolean',
            'versi' => 'integer',
        ];
    }
}
