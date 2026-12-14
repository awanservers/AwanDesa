<?php

namespace App\Models;

use Database\Factories\ArtikelFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Artikel website publik. Draf dan artikel terjadwal (tanggal terbit
 * mendatang) tidak tampil publik; scope terbit() adalah satu-satunya
 * pintu query publik agar aturan itu tidak tersebar. Kolom
 * diterbitkan_pada menyimpan instan UTC; jam dinding Jakarta hanya
 * di formulir/tampilan admin (WaktuKonten).
 */
class Artikel extends Model
{
    /** @use HasFactory<ArtikelFactory> */
    use HasFactory;

    public const STATUS_DRAF = 'draf';

    public const STATUS_TERBIT = 'terbit';

    protected $table = 'artikel';

    protected $fillable = [
        'kategori_artikel_id', 'judul', 'slug', 'ringkasan', 'isi',
        'foto_sampul_path', 'status', 'diterbitkan_pada',
        'penulis_nama', 'penulis_jabatan',
    ];

    protected $attributes = [
        'status' => self::STATUS_DRAF,
    ];

    /** @return BelongsTo<KategoriArtikel, $this> */
    public function kategori(): BelongsTo
    {
        return $this->belongsTo(KategoriArtikel::class, 'kategori_artikel_id');
    }

    public function terbitPublik(): bool
    {
        return $this->status === self::STATUS_TERBIT
            && $this->diterbitkan_pada !== null
            && ! $this->diterbitkan_pada->isFuture();
    }

    /**
     * Artikel yang boleh tampil publik: status terbit dan tanggal
     * terbit sudah lewat.
     *
     * @param  Builder<Artikel>  $query
     * @return Builder<Artikel>
     */
    public function scopeTerbit(Builder $query): Builder
    {
        return $query
            ->where('status', self::STATUS_TERBIT)
            ->whereNotNull('diterbitkan_pada')
            ->where('diterbitkan_pada', '<=', now('UTC'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['diterbitkan_pada' => 'datetime'];
    }
}
