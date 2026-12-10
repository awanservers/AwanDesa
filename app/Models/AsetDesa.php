<?php

namespace App\Models;

use Database\Factories\AsetDesaFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    /**
     * Slug kategori => label tampil, mengikuti golongan aset
     * tetap resmi (OpenSID): tanah; peralatan dan mesin (termasuk
     * elektronik dan kendaraan); gedung dan bangunan; jalan,
     * irigasi dan jaringan; aset tetap lainnya; konstruksi dalam
     * pengerjaan. Slug terpanjang konstruksi_dalam_pengerjaan
     * (28 karakter) muat di kolom kategori varchar(30).
     */
    public const KATEGORI = [
        'tanah' => 'Tanah',
        'peralatan_mesin' => 'Peralatan dan Mesin',
        'gedung_bangunan' => 'Gedung dan Bangunan',
        'jalan_irigasi_jaringan' => 'Jalan, Irigasi dan Jaringan',
        'aset_tetap_lainnya' => 'Aset Tetap Lainnya',
        'konstruksi_dalam_pengerjaan' => 'Konstruksi dalam Pengerjaan',
    ];

    public const PENCATATAN_SATUAN = 'satuan';

    public const PENCATATAN_MASSAL = 'massal';

    /**
     * Slug pencatatan => label tampil. Satuan: satu data satu
     * barang berkode inventaris sendiri (mis. 3 laptop = 3 data),
     * jumlah terkunci 1. Massal: barang semerk tanpa nomor seri
     * (mis. kursi atau meja) boleh satu data dengan jumlah banyak.
     */
    public const PENCATATAN = [
        self::PENCATATAN_SATUAN => 'Satuan',
        self::PENCATATAN_MASSAL => 'Massal',
    ];

    /**
     * Kategori yang selalu satuan, tidak boleh massal: tanah,
     * gedung dan bangunan, jalan/irigasi/jaringan, dan konstruksi
     * dalam pengerjaan tiap bidang/gedung/ruas/proyek berkode
     * sendiri. Hanya peralatan_mesin dan aset_tetap_lainnya yang
     * boleh dipilih massal.
     */
    public const KATEGORI_TERKUNCI_SATUAN = [
        'tanah', 'gedung_bangunan', 'jalan_irigasi_jaringan',
        'konstruksi_dalam_pengerjaan',
    ];

    /**
     * Aset ini dicatat satuan (jumlah harus 1) bila pencatatannya
     * satuan atau kategorinya terkunci satuan. Pencatatan kosong
     * (data lama) dianggap satuan.
     */
    public static function satuan(
        string $kategori,
        ?string $pencatatan = null,
    ): bool {
        return $pencatatan !== self::PENCATATAN_MASSAL
            || in_array($kategori, self::KATEGORI_TERKUNCI_SATUAN, true);
    }

    /**
     * Petakan kategori slug lama (v0.5.x) dan pencatatan kosong
     * ke kategori resmi + pencatatan sekarang, tanpa mengubah
     * data lain. Dipakai migrasi kategori OpenSID dan restore
     * backup lama; baris yang sudah kategori resmi dengan
     * pencatatan sah dikembalikan apa adanya (idempoten).
     * Kategori tak dikenal masuk aset_tetap_lainnya agar data
     * tidak hilang.
     *
     * @return array{kategori: string, pencatatan: string}
     */
    public static function petakanKategoriLama(
        string $kategori,
        int $jumlah,
        ?string $pencatatan = null,
    ): array {
        $massalBilaBanyak = $jumlah > 1
            ? self::PENCATATAN_MASSAL : self::PENCATATAN_SATUAN;

        return match ($kategori) {
            // Elektronik dan kendaraan kini peralatan_mesin
            // satuan; peralatan (mebel massal lama) massal.
            'elektronik', 'kendaraan' => [
                'kategori' => 'peralatan_mesin',
                'pencatatan' => self::PENCATATAN_SATUAN,
            ],
            'peralatan' => [
                'kategori' => 'peralatan_mesin',
                'pencatatan' => self::PENCATATAN_MASSAL,
            ],
            'lainnya' => [
                'kategori' => 'peralatan_mesin',
                'pencatatan' => $massalBilaBanyak,
            ],
            'bangunan' => [
                'kategori' => 'gedung_bangunan',
                'pencatatan' => self::PENCATATAN_SATUAN,
            ],
            'tanah', 'gedung_bangunan', 'jalan_irigasi_jaringan',
            'konstruksi_dalam_pengerjaan' => [
                'kategori' => $kategori,
                'pencatatan' => self::PENCATATAN_SATUAN,
            ],
            'peralatan_mesin', 'aset_tetap_lainnya' => [
                'kategori' => $kategori,
                'pencatatan' => array_key_exists(
                    (string) $pencatatan, self::PENCATATAN,
                ) ? (string) $pencatatan : $massalBilaBanyak,
            ],
            default => [
                'kategori' => 'aset_tetap_lainnya',
                'pencatatan' => $massalBilaBanyak,
            ],
        };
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
        'kode', 'nama', 'kategori', 'pencatatan', 'jumlah', 'satuan', 'kondisi',
        'lokasi', 'penanggung_jawab', 'tahun_perolehan',
        'sumber_perolehan', 'nilai_perolehan', 'foto_path',
        'keterangan', 'status', 'alasan_penghapusan',
        'tanggal_penghapusan',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'pencatatan' => self::PENCATATAN_SATUAN,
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

    /** @return HasMany<PeminjamanAset, AsetDesa> */
    public function peminjaman(): HasMany
    {
        return $this->hasMany(PeminjamanAset::class, 'aset_desa_id');
    }

    /** Peminjaman yang barangnya belum kembali. */
    public function peminjamanAktif(): HasMany
    {
        return $this->peminjaman()->whereNull('tanggal_kembali');
    }

    /** Total unit yang sedang dipinjam warga. */
    public function jumlahDipinjam(): int
    {
        return (int) $this->peminjamanAktif()->sum('jumlah');
    }

    /** Unit yang masih tersedia untuk dipinjamkan. */
    public function jumlahTersedia(): int
    {
        return max(0, $this->jumlah - $this->jumlahDipinjam());
    }

    public function labelKategori(): string
    {
        return self::KATEGORI[$this->kategori] ?? $this->kategori;
    }

    public function labelPencatatan(): string
    {
        return self::PENCATATAN[$this->pencatatan]
            ?? (string) $this->pencatatan;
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
