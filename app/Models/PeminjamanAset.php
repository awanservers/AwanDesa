<?php

namespace App\Models;

use App\Support\WaktuSurat;
use Database\Factories\PeminjamanAsetFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Peminjaman aset desa ke warga (v0.7.0). Satu baris satu kali
 * pinjam; tanggal_kembali null berarti barang masih di peminjam.
 * Riwayatnya tampil di detail aset panel saja, tidak publik.
 */
class PeminjamanAset extends Model
{
    /** @use HasFactory<PeminjamanAsetFactory> */
    use HasFactory;

    protected $table = 'peminjaman_aset';

    protected $fillable = [
        'aset_desa_id', 'nama_peminjam', 'nomor_hp', 'jumlah',
        'tanggal_pinjam', 'tanggal_rencana_kembali',
        'tanggal_kembali', 'kondisi_kembali', 'keperluan',
        'catatan_kembali',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'jumlah' => 1,
    ];

    /** @return BelongsTo<AsetDesa, PeminjamanAset> */
    public function aset(): BelongsTo
    {
        return $this->belongsTo(AsetDesa::class, 'aset_desa_id');
    }

    public function masihDipinjam(): bool
    {
        return $this->tanggal_kembali === null;
    }

    /**
     * Terlambat menurut hari kalender Jakarta: masih dipinjam
     * melewati rencana kembali, atau kembali sesudah rencana.
     */
    public function terlambat(): bool
    {
        $rencana = $this->tanggal_rencana_kembali?->format('Y-m-d');
        if ($rencana === null) {
            return false;
        }
        if ($this->tanggal_kembali !== null) {
            return $this->tanggal_kembali->format('Y-m-d') > $rencana;
        }

        return WaktuSurat::sekarang()->format('Y-m-d') > $rencana;
    }

    public function labelKondisiKembali(): ?string
    {
        return $this->kondisi_kembali === null
            ? null
            : (AsetDesa::KONDISI[$this->kondisi_kembali]
                ?? $this->kondisi_kembali);
    }

    /**
     * Peminjaman yang barangnya belum kembali.
     *
     * @param  Builder<PeminjamanAset>  $query
     * @return Builder<PeminjamanAset>
     */
    public function scopeAktif(Builder $query): Builder
    {
        return $query->whereNull('tanggal_kembali');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'jumlah' => 'integer',
            'tanggal_pinjam' => 'date:Y-m-d',
            'tanggal_rencana_kembali' => 'date:Y-m-d',
            'tanggal_kembali' => 'date:Y-m-d',
        ];
    }
}
