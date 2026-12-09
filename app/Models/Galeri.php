<?php

namespace App\Models;

use Database\Factories\GaleriFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** Foto galeri kegiatan website publik. */
class Galeri extends Model
{
    /** @use HasFactory<GaleriFactory> */
    use HasFactory;

    protected $table = 'galeri';

    protected $fillable = ['foto_path', 'keterangan', 'urutan'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['urutan' => 'integer'];
    }
}
