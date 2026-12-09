<?php

namespace App\Models;

use Database\Factories\AgendaFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Agenda kegiatan desa di website publik. Kolom waktu menyimpan
 * instan UTC; jam dinding Jakarta hanya di formulir/tampilan
 * admin (WaktuKonten).
 */
class Agenda extends Model
{
    /** @use HasFactory<AgendaFactory> */
    use HasFactory;

    protected $table = 'agenda';

    protected $fillable = [
        'judul', 'mulai_pada', 'selesai_pada', 'lokasi', 'keterangan',
    ];

    /**
     * Agenda yang belum selesai: mulai mendatang, atau sedang
     * berlangsung (selesai_pada masih mendatang).
     *
     * Tanpa selesai_pada agenda dianggap sesaat: ia mendatang
     * hanya sampai mulai_pada lewat, sesudah itu lampau — bukan
     * berlangsung selamanya. Agenda berdurasi (mis. beberapa hari)
     * wajib mengisi selesai_pada agar tetap tampil selama
     * berlangsung.
     *
     * @param  Builder<Agenda>  $query
     * @return Builder<Agenda>
     */
    public function scopeMendatang(Builder $query): Builder
    {
        $sekarang = now('UTC');

        return $query->where(function (Builder $q) use ($sekarang): void {
            $q->where('mulai_pada', '>=', $sekarang)
                ->orWhere('selesai_pada', '>=', $sekarang);
        });
    }

    /**
     * Kebalikan mendatang(): sudah mulai dan sudah selesai (atau
     * sesaat tanpa selesai_pada yang waktunya sudah lewat).
     *
     * @param  Builder<Agenda>  $query
     * @return Builder<Agenda>
     */
    public function scopeLampau(Builder $query): Builder
    {
        $sekarang = now('UTC');

        return $query
            ->where('mulai_pada', '<', $sekarang)
            ->where(function (Builder $q) use ($sekarang): void {
                $q->whereNull('selesai_pada')
                    ->orWhere('selesai_pada', '<', $sekarang);
            });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'mulai_pada' => 'datetime',
            'selesai_pada' => 'datetime',
        ];
    }
}
