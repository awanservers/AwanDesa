<?php

namespace App\Models;

use Database\Factories\KategoriReferensiFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class KategoriReferensi extends Model
{
    /** @use HasFactory<KategoriReferensiFactory> */
    use HasFactory;

    protected $table = 'kategori_referensi';

    protected $fillable = ['jenis', 'kode', 'nama', 'urutan', 'aktif'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'urutan' => 'integer',
            'aktif' => 'boolean',
        ];
    }
}
