<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Satu peristiwa dalam riwayat penduduk. Riwayat tidak boleh dihapus;
 * kesalahan diperbaiki lewat PeristiwaService::koreksi() yang beralasan
 * dan tercatat audit.
 */
class PeristiwaPenduduk extends Model
{
    public const JENIS = [
        'lahir', 'meninggal', 'pindah_datang', 'pindah_keluar',
        'perubahan_data',
    ];

    public const LABEL = [
        'lahir' => 'Kelahiran',
        'meninggal' => 'Meninggal dunia',
        'pindah_datang' => 'Pindah datang',
        'pindah_keluar' => 'Pindah keluar',
        'perubahan_data' => 'Perubahan data penting',
    ];

    protected $table = 'peristiwa_penduduk';

    /** Nilai asli untuk pemulihan pembatalan; tidak pernah tampil. */
    protected $hidden = ['data_privat'];

    protected $fillable = [
        'penduduk_id', 'keluarga_id', 'jenis', 'tanggal', 'keterangan',
        'data', 'data_privat', 'dicatat_oleh', 'alasan_koreksi', 'dikoreksi_oleh',
        'dikoreksi_pada', 'dibatalkan_pada', 'versi',
    ];

    protected static function booted(): void
    {
        static::deleting(function (): void {
            throw new LogicException(
                'Riwayat peristiwa penduduk tidak dapat dihapus. Gunakan koreksi beralasan.',
            );
        });
    }

    /** Bentuk ringkas untuk daftar riwayat di antarmuka. */
    public function ringkas(): array
    {
        return [
            'id' => $this->id,
            'jenis' => $this->jenis,
            'label' => self::LABEL[$this->jenis] ?? $this->jenis,
            'tanggal' => $this->tanggal->format('Y-m-d'),
            'keterangan' => $this->keterangan,
            'data' => $this->data,
            'keluarga_id' => $this->keluarga_id,
            'dicatat_oleh' => $this->pencatat?->name,
            'alasan_koreksi' => $this->alasan_koreksi,
            'dibatalkan' => $this->dibatalkan_pada !== null,
            'versi' => $this->versi,
        ];
    }

    /** @return BelongsTo<Penduduk, $this> */
    public function penduduk(): BelongsTo
    {
        return $this->belongsTo(Penduduk::class);
    }

    /** @return BelongsTo<Keluarga, $this> */
    public function keluarga(): BelongsTo
    {
        return $this->belongsTo(Keluarga::class);
    }

    /** @return BelongsTo<User, $this> */
    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tanggal' => 'date:Y-m-d',
            'data' => 'array',
            'data_privat' => 'array',
            'dikoreksi_pada' => 'datetime',
            'dibatalkan_pada' => 'datetime',
            'versi' => 'integer',
        ];
    }
}
