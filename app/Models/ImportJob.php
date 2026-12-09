<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu pekerjaan import Excel penduduk: pratinjau, opsi duplikat, dan
 * laporan hasil per potongan. Berkas unggahan hanya sementara di disk
 * privat dan dibersihkan setelah pekerjaan berakhir.
 */
class ImportJob extends Model
{
    protected $table = 'import_jobs';

    protected $fillable = [
        'user_id', 'nama_berkas', 'path', 'mode_duplikat', 'buat_wilayah',
        'buat_kategori', 'status', 'total_baris', 'baris_terakhir', 'baru',
        'perbarui', 'dilewati', 'gagal', 'keluarga_baru', 'hasil_baru',
        'hasil_perbarui', 'hasil_dilewati', 'hasil_gagal',
        'hasil_keluarga_baru', 'jumlah_potongan', 'potongan_selesai',
        'pemetaan', 'kesalahan', 'wilayah_baru', 'kategori_baru', 'peringatan',
        'pesan_gagal', 'selesai_pada',
    ];

    protected $hidden = ['path'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function milikAtauAdmin(User $user): bool
    {
        return $user->isAdmin() || $this->user_id === $user->id;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'buat_wilayah' => 'boolean',
            'buat_kategori' => 'boolean',
            'potongan_selesai' => 'array',
            'pemetaan' => 'array',
            'kesalahan' => 'array',
            'wilayah_baru' => 'array',
            'kategori_baru' => 'array',
            'peringatan' => 'array',
            'selesai_pada' => 'datetime',
        ];
    }
}
