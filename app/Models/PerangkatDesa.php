<?php

namespace App\Models;

use Database\Factories\PerangkatDesaFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Perangkat desa: jabatan yang dapat disesuaikan, masa tugas mulai dan
 * selesai, status aktif atau nonaktif (riwayat tetap tersimpan), serta
 * tautan opsional ke penduduk dan akun. Jabatan tunggal hanya satu
 * yang aktif; Kepala Desa dan Sekretaris Desa selalu tunggal.
 */
class PerangkatDesa extends Model
{
    /** @use HasFactory<PerangkatDesaFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'perangkat_desa';

    /** Jabatan yang menurut aturan desa selalu dipegang satu orang. */
    public const JABATAN_TUNGGAL_WAJIB = ['kepala desa', 'sekretaris desa'];

    public const STATUS = ['aktif', 'nonaktif'];

    /**
     * Saran jabatan umum untuk formulir; desa tetap dapat menulis
     * jabatan lain. Nilai kedua adalah penanda tunggal bawaannya.
     *
     * @var list<array{nama: string, tunggal: bool}>
     */
    public const SARAN_JABATAN = [
        ['nama' => 'Kepala Desa', 'tunggal' => true],
        ['nama' => 'Sekretaris Desa', 'tunggal' => true],
        ['nama' => 'Kaur Tata Usaha dan Umum', 'tunggal' => true],
        ['nama' => 'Kaur Keuangan', 'tunggal' => true],
        ['nama' => 'Kaur Perencanaan', 'tunggal' => true],
        ['nama' => 'Kasi Pemerintahan', 'tunggal' => true],
        ['nama' => 'Kasi Kesejahteraan', 'tunggal' => true],
        ['nama' => 'Kasi Pelayanan', 'tunggal' => true],
        ['nama' => 'Kepala Dusun', 'tunggal' => false],
        ['nama' => 'Staf', 'tunggal' => false],
    ];

    protected $fillable = [
        'penduduk_id', 'user_id', 'jabatan', 'jabatan_tunggal', 'nama',
        'mulai', 'selesai', 'status', 'urutan', 'foto', 'versi',
        'alasan_hapus',
    ];

    protected $hidden = ['foto', 'jabatan_aktif_unik', 'akun_aktif_unik'];

    protected static function booted(): void
    {
        static::saving(function (PerangkatDesa $perangkat): void {
            $perangkat->jabatan = self::rapikan((string) $perangkat->jabatan);
            $perangkat->nama = self::rapikan((string) $perangkat->nama);
            $perangkat->jabatan_normalisasi = self::normalisasi($perangkat->jabatan);
            if (in_array($perangkat->jabatan_normalisasi, self::JABATAN_TUNGGAL_WAJIB, true)) {
                $perangkat->jabatan_tunggal = true;
            }
        });
    }

    /** Trim dan rapikan spasi berurutan menjadi satu spasi. */
    public static function rapikan(string $teks): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $teks));
    }

    /**
     * Bentuk pembanding jabatan: huruf kecil, tanda baca menjadi
     * spasi, spasi dirapikan. "Kepala-Desa." dan "kepala  desa"
     * adalah jabatan yang sama.
     */
    public static function normalisasi(string $jabatan): string
    {
        $tanpaTandaBaca = (string) preg_replace(
            '/[^\p{L}\p{N}]+/u',
            ' ',
            $jabatan,
        );

        return mb_strtolower(self::rapikan($tanpaTandaBaca));
    }

    public function getAktifAttribute(): bool
    {
        return $this->status === 'aktif';
    }

    /**
     * @param  Builder<PerangkatDesa>  $query
     * @return Builder<PerangkatDesa>
     */
    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('status', 'aktif');
    }

    /** Kepala desa aktif saat ini, untuk kop surat dan penandatangan. */
    public static function kepalaDesaAktif(): ?self
    {
        return static::query()->aktif()
            ->where('jabatan_normalisasi', 'kepala desa')
            ->first();
    }

    /** @return BelongsTo<Penduduk, $this> */
    public function penduduk(): BelongsTo
    {
        return $this->belongsTo(Penduduk::class);
    }

    /** Akun pengguna tertaut (opsional). @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'jabatan_tunggal' => 'boolean',
            'mulai' => 'date:Y-m-d',
            'selesai' => 'date:Y-m-d',
            'urutan' => 'integer',
            'versi' => 'integer',
        ];
    }
}
