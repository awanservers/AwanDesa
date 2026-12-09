<?php

namespace Database\Seeders;

use App\Support\KategoriReferensi;
use Illuminate\Database\Seeder;

class KategoriReferensiSeeder extends Seeder
{
    /** Kategori master awal; idempoten dan tidak menimpa ubahan admin. */
    public function run(): void
    {
        KategoriReferensi::sinkronkan();
    }
}
