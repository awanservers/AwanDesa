<?php

namespace App\Models;

use Database\Factories\PengaturanDesaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use LogicException;

/**
 * Pengaturan desa satu baris (singleton). Selalu ambil lewat current();
 * nama aplikasi AwanDesa terpisah dari nama_desa di sini.
 */
class PengaturanDesa extends Model
{
    /** @use HasFactory<PengaturanDesaFactory> */
    use HasFactory;

    protected $table = 'pengaturan_desa';

    protected $fillable = [
        'nama_desa',
        'kecamatan',
        'kabupaten',
        'provinsi',
        'kode_wilayah',
        'alamat',
        'telepon',
        'email',
        'website',
        'logo_path',
        'nama_kepala_desa',
        'terpasang_at',
        'versi_terpasang',
    ];

    protected static function booted(): void
    {
        static::creating(function (): void {
            if (static::query()->exists()) {
                throw new LogicException(
                    'Pengaturan desa hanya boleh satu baris; gunakan PengaturanDesa::current().'
                );
            }
        });
    }

    /**
     * Baris pengaturan desa; dibuat kosong bila belum ada (sebelum
     * wizard pemasangan mengisi identitas desa).
     */
    public static function current(): self
    {
        $pengaturan = static::query()->first();

        if ($pengaturan !== null) {
            return $pengaturan;
        }

        try {
            return static::query()->create();
        } catch (QueryException|LogicException $e) {
            // Kalah race: request lain membuat barisnya lebih dulu, lalu
            // guard model atau constraint unik kolom kunci menolak insert
            // kita. Ambil baris pemenang; kalau tetap tidak ada, errornya
            // bukan race.
            return static::query()->first() ?? throw $e;
        }
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'terpasang_at' => 'datetime',
            'versi' => 'integer',
        ];
    }
}
