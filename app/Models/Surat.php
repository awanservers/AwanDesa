<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Surat extends Model
{
    public const STATUS_TERBIT = 'terbit';

    public const STATUS_DIBATALKAN = 'dibatalkan';

    protected $table = 'surat';

    protected $fillable = [
        'jenis_surat_id', 'penduduk_id', 'sumber_manual', 'isian_manual',
        'nomor_urut', 'tahun', 'nomor_lengkap', 'nomor_lengkap_beku',
        'kode_klasifikasi', 'keperluan',
        'isian_tambahan', 'snapshot', 'kode_verifikasi', 'status',
        'alasan_batal', 'penerbit_id', 'penandatangan',
        'diterbitkan_pada', 'dibatalkan_pada',
    ];

    /**
     * Nomor lengkap beku saat terbit: kolom nomor_lengkap_beku
     * adalah sumber kebenaran tampilan (arsip, detail, cetak,
     * ekspor, verifikasi), bukan render ulang dari kode jenis atau
     * pola nomor saat ini. Cadangannya snapshot lalu kolom lama
     * untuk baris yang dibuat di luar SuratService.
     */
    public function nomorLengkapBeku(): ?string
    {
        $beku = trim((string) ($this->attributes['nomor_lengkap_beku'] ?? ''));
        if ($beku !== '') {
            return $beku;
        }
        $snapshot = $this->snapshot;
        $dariSnapshot = is_array($snapshot)
            ? trim((string) ($snapshot['nomor_lengkap'] ?? ''))
            : '';
        if ($dariSnapshot !== '') {
            return $dariSnapshot;
        }
        $lama = trim((string) ($this->attributes['nomor_lengkap'] ?? ''));

        return $lama !== '' ? $lama : null;
    }

    /** @return BelongsTo<JenisSurat, $this> */
    public function jenisSurat(): BelongsTo
    {
        return $this->belongsTo(JenisSurat::class);
    }

    /** @return BelongsTo<Penduduk, $this> */
    public function penduduk(): BelongsTo
    {
        return $this->belongsTo(Penduduk::class);
    }

    /** @return BelongsTo<User, $this> */
    public function penerbit(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penerbit_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'sumber_manual' => 'boolean',
            'isian_manual' => 'array',
            'nomor_urut' => 'integer',
            'tahun' => 'integer',
            'isian_tambahan' => 'array',
            'snapshot' => 'array',
            'penandatangan' => 'array',
            'diterbitkan_pada' => 'datetime',
            'dibatalkan_pada' => 'datetime',
        ];
    }
}
