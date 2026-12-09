<?php

namespace App\Models;

use Database\Factories\PengumumanFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Pengumuman website publik dengan masa tampil. Yang belum mulai
 * atau sudah kedaluwarsa tidak tampil publik; scope aktif() adalah
 * satu-satunya pintu query publik. Kolom masa tampil menyimpan
 * instan UTC; jam dinding Jakarta hanya di formulir/tampilan
 * admin (WaktuKonten).
 */
class Pengumuman extends Model
{
    /** @use HasFactory<PengumumanFactory> */
    use HasFactory;

    protected $table = 'pengumuman';

    protected $fillable = [
        'judul', 'isi', 'mulai_tampil_pada', 'berakhir_tampil_pada',
    ];

    public function aktifPublik(): bool
    {
        return ($this->mulai_tampil_pada === null || ! $this->mulai_tampil_pada->isFuture())
            && ($this->berakhir_tampil_pada === null || ! $this->berakhir_tampil_pada->isPast());
    }

    /**
     * @param  Builder<Pengumuman>  $query
     * @return Builder<Pengumuman>
     */
    public function scopeAktif(Builder $query): Builder
    {
        $sekarang = now('UTC');

        return $query
            ->where(function (Builder $q) use ($sekarang): void {
                $q->whereNull('mulai_tampil_pada')
                    ->orWhere('mulai_tampil_pada', '<=', $sekarang);
            })
            ->where(function (Builder $q) use ($sekarang): void {
                $q->whereNull('berakhir_tampil_pada')
                    ->orWhere('berakhir_tampil_pada', '>=', $sekarang);
            });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'mulai_tampil_pada' => 'datetime',
            'berakhir_tampil_pada' => 'datetime',
        ];
    }
}
