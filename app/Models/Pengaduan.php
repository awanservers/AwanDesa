<?php

namespace App\Models;

use Database\Factories\PengaduanFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Pengaduan warga dari form publik. Tidak tampil publik; nama dan
 * nomor HP pengadu hanya untuk panel berizin pengaduan. Foto
 * lampiran (foto_path) path relatif disk privat, disajikan hanya
 * lewat rute berizin.
 */
class Pengaduan extends Model
{
    /** @use HasFactory<PengaduanFactory> */
    use HasFactory;

    protected $table = 'pengaduan';

    public const STATUS_BARU = 'baru';

    public const STATUS_DIPROSES = 'diproses';

    public const STATUS_SELESAI = 'selesai';

    /** Slug kategori => label tampil. */
    public const KATEGORI = [
        'infrastruktur' => 'Infrastruktur',
        'kebersihan' => 'Kebersihan',
        'keamanan' => 'Keamanan',
        'pelayanan' => 'Pelayanan',
        'lainnya' => 'Lainnya',
    ];

    /** Slug status => label tampil. */
    public const STATUS = [
        self::STATUS_BARU => 'Baru',
        self::STATUS_DIPROSES => 'Diproses',
        self::STATUS_SELESAI => 'Selesai',
    ];

    protected $fillable = [
        'nama', 'hp', 'kategori', 'judul', 'isi', 'foto_path',
        'status', 'catatan_internal',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => self::STATUS_BARU,
    ];

    /**
     * Normalisasi nomor HP Indonesia ke bentuk +62, atau null bila
     * bukan nomor seluler Indonesia yang wajar. Penulisan 08, 62,
     * dan +62 dengan spasi/strip/titik/kurung diterima; telepon
     * rumah (021...) dan nomor luar negeri ditolak. Hasil maksimal
     * 14 karakter, muat di kolom hp(20).
     */
    public static function normalisasiHp(?string $hp): ?string
    {
        if ($hp === null) {
            return null;
        }
        $bersih = preg_replace('/[\s.\-()]+/', '', trim($hp)) ?? '';
        if (str_starts_with($bersih, '+62')) {
            $bersih = substr($bersih, 3);
        } elseif (str_starts_with($bersih, '62')) {
            $bersih = substr($bersih, 2);
        } elseif (str_starts_with($bersih, '0')) {
            $bersih = substr($bersih, 1);
        } else {
            return null;
        }

        // Seluler Indonesia: diawali 8, total 9-12 digit sesudah +62
        // (penulisan 08 menjadi 10-13 digit).
        return preg_match('/^8\d{8,11}$/', $bersih) === 1
            ? '+62'.$bersih
            : null;
    }

    public function labelKategori(): string
    {
        return self::KATEGORI[$this->kategori] ?? $this->kategori;
    }

    public function labelStatus(): string
    {
        return self::STATUS[$this->status] ?? $this->status;
    }

    /**
     * Pengaduan yang belum ditangani (badge menu panel).
     *
     * @param  Builder<Pengaduan>  $query
     * @return Builder<Pengaduan>
     */
    public function scopeBaru(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_BARU);
    }
}
