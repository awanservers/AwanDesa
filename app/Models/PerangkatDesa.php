<?php

namespace App\Models;

use App\Support\WaktuSurat;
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
     * Masa jabatan sudah lewat: status masih aktif tercatat, tetapi
     * tanggal selesai sebelum hari ini Asia/Jakarta. Status di
     * database tidak diubah diam-diam; perangkat seperti ini tidak
     * tampil publik dan tidak bisa menjadi penandatangan surat
     * sampai masa jabatannya diperpanjang atau dinonaktifkan.
     */
    public function masaJabatanLewat(): bool
    {
        return $this->status === 'aktif'
            && $this->selesai !== null
            && $this->selesai->format('Y-m-d')
                < WaktuSurat::sekarang()->format('Y-m-d');
    }

    /** Masih menjabat hari ini (Jakarta): aktif dan belum lewat. */
    public function masihMenjabat(): bool
    {
        return $this->status === 'aktif' && ! $this->masaJabatanLewat();
    }

    /**
     * Tercatat aktif, termasuk yang masa jabatannya sudah lewat.
     * Dipakai aturan pencatatan (jabatan tunggal, tautan) dan
     * sinkron nama kepala desa di pengaturan, bukan untuk tampil
     * publik atau penandatangan.
     *
     * @param  Builder<PerangkatDesa>  $query
     * @return Builder<PerangkatDesa>
     */
    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('status', 'aktif');
    }

    /**
     * Aktif dan masa jabatannya belum lewat hari ini Jakarta.
     *
     * @param  Builder<PerangkatDesa>  $query
     * @return Builder<PerangkatDesa>
     */
    public function scopeMasihMenjabat(Builder $query): Builder
    {
        return $query->aktif()->where(function (Builder $sub): void {
            $sub->whereNull('selesai')
                ->orWhere('selesai', '>=', WaktuSurat::sekarang()->format('Y-m-d'));
        });
    }

    /**
     * Aktif tercatat tetapi masa jabatannya sudah lewat.
     *
     * @param  Builder<PerangkatDesa>  $query
     * @return Builder<PerangkatDesa>
     */
    public function scopeMasaJabatanLewat(Builder $query): Builder
    {
        return $query->aktif()
            ->whereNotNull('selesai')
            ->where('selesai', '<', WaktuSurat::sekarang()->format('Y-m-d'));
    }

    /** Kepala desa yang masih menjabat, untuk penandatangan surat. */
    public static function kepalaDesaAktif(): ?self
    {
        return static::query()->masihMenjabat()
            ->where('jabatan_normalisasi', 'kepala desa')
            ->first();
    }

    /**
     * Kepala desa tercatat aktif walau masa jabatannya lewat.
     * Hanya untuk menjaga nama di pengaturan/kop tidak terhapus
     * dan memberi peringatan, bukan penandatangan.
     */
    public static function kepalaDesaTercatatAktif(): ?self
    {
        return static::query()->aktif()
            ->where('jabatan_normalisasi', 'kepala desa')
            ->first();
    }

    /** Kepala desa tercatat aktif yang masa jabatannya sudah lewat. */
    public static function kepalaDesaMasaLewat(): ?self
    {
        $tercatat = static::kepalaDesaTercatatAktif();

        return $tercatat !== null && $tercatat->masaJabatanLewat()
            ? $tercatat : null;
    }

    /**
     * Nama kepala desa yang sah dipakai penandatangan cetak,
     * formulir surat, dan variabel template {{nama_kepala_desa}}:
     * kepala yang masih menjabat, atau fallback manual nama
     * pengaturan. Nama pengaturan yang sama dengan kepala yang
     * masa jabatannya lewat bukan jalan pintas (null, bukan nama
     * kepala lewat); nama pengaturan yang berbeda tetap dihormati
     * sebagai isian manual operator, sama seperti SuratService.
     */
    public static function namaKepalaDesaSah(?string $namaPengaturan): ?string
    {
        $kepala = static::kepalaDesaAktif();
        if ($kepala !== null) {
            return $kepala->nama;
        }
        $manual = trim((string) $namaPengaturan);
        $lewat = static::kepalaDesaMasaLewat();
        if ($lewat !== null && ($manual === '' || $manual === $lewat->nama)) {
            return null;
        }

        return $manual === '' ? null : $manual;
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
