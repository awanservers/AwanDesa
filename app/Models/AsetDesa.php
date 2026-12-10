<?php

namespace App\Models;

use Database\Factories\AsetDesaFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Aset desa untuk inventaris panel (v0.5.0). Tidak tampil publik;
 * nilai aset hanya untuk panel berizin inventaris. Foto aset
 * (foto_path) path relatif disk privat, disajikan hanya lewat
 * rute berizin. Aset yang dihapuskan keluar dari daftar aktif
 * tetapi catatannya tetap ada untuk audit.
 */
class AsetDesa extends Model
{
    /** @use HasFactory<AsetDesaFactory> */
    use HasFactory;

    protected $table = 'aset_desa';

    public const STATUS_AKTIF = 'aktif';

    public const STATUS_DIHAPUSKAN = 'dihapuskan';

    public const KONDISI_BAIK = 'baik';

    public const KONDISI_RUSAK_RINGAN = 'rusak_ringan';

    public const KONDISI_RUSAK_BERAT = 'rusak_berat';

    /** Slug kategori => label tampil. */
    public const KATEGORI = [
        'tanah' => 'Tanah',
        'bangunan' => 'Bangunan',
        'kendaraan' => 'Kendaraan',
        'elektronik' => 'Peralatan elektronik',
        'peralatan' => 'Peralatan & mebel (massal)',
        'lainnya' => 'Lainnya',
    ];

    /**
     * Kategori satu data satu barang: tiap barang punya kode
     * inventaris sendiri (mis. 3 laptop = 3 data), jumlah
     * terkunci 1. Kategori lain boleh massal (mis. kursi
     * semerk satu data dengan jumlah banyak).
     */
    public const KATEGORI_SATUAN = [
        'elektronik', 'kendaraan', 'tanah', 'bangunan',
    ];

    public static function satuan(string $kategori): bool
    {
        return in_array($kategori, self::KATEGORI_SATUAN, true);
    }

    /** Slug kondisi => label tampil. */
    public const KONDISI = [
        self::KONDISI_BAIK => 'Baik',
        self::KONDISI_RUSAK_RINGAN => 'Rusak ringan',
        self::KONDISI_RUSAK_BERAT => 'Rusak berat',
    ];

    /** Slug status => label tampil. */
    public const STATUS = [
        self::STATUS_AKTIF => 'Aktif',
        self::STATUS_DIHAPUSKAN => 'Dihapuskan',
    ];

    protected $fillable = [
        'kode', 'nama', 'kategori', 'jumlah', 'satuan', 'kondisi',
        'lokasi', 'penanggung_jawab', 'tahun_perolehan',
        'sumber_perolehan', 'nilai_perolehan', 'foto_path',
        'keterangan', 'status', 'alasan_penghapusan',
        'tanggal_penghapusan',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'jumlah' => 1,
        'satuan' => 'unit',
        'kondisi' => self::KONDISI_BAIK,
        'nilai_perolehan' => 0,
        'status' => self::STATUS_AKTIF,
    ];

    protected static function booted(): void
    {
        static::saving(function (AsetDesa $aset): void {
            $aset->kode = self::normalisasiKode((string) $aset->kode);
        });
    }

    /**
     * Bentuk baku kode aset: tanpa spasi tepi, huruf besar.
     * Kode tersimpan selalu ternormalisasi, jadi indeks unik
     * kode tidak peka huruf besar/kecil di semua database
     * (SQLite uniknya peka huruf, MySQL collation-nya tidak)
     * dan pencarian kode cukup menormalisasi kata kuncinya.
     */
    public static function normalisasiKode(string $kode): string
    {
        return mb_strtoupper(trim($kode));
    }

    public function labelKategori(): string
    {
        return self::KATEGORI[$this->kategori] ?? $this->kategori;
    }

    public function labelKondisi(): string
    {
        return self::KONDISI[$this->kondisi] ?? $this->kondisi;
    }

    public function labelStatus(): string
    {
        return self::STATUS[$this->status] ?? $this->status;
    }

    /**
     * Aset yang masih tercatat aktif (daftar dan ringkasan panel).
     *
     * @param  Builder<AsetDesa>  $query
     * @return Builder<AsetDesa>
     */
    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_AKTIF);
    }

    /**
     * Aset yang sudah dihapuskan, catatannya tetap untuk audit.
     *
     * @param  Builder<AsetDesa>  $query
     * @return Builder<AsetDesa>
     */
    public function scopeDihapuskan(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_DIHAPUSKAN);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'jumlah' => 'integer',
            'tahun_perolehan' => 'integer',
            'nilai_perolehan' => 'integer',
            'tanggal_penghapusan' => 'date:Y-m-d',
        ];
    }
}
