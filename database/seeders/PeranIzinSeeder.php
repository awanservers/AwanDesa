<?php

namespace Database\Seeders;

use App\Support\KatalogIzin;
use Illuminate\Database\Seeder;

class PeranIzinSeeder extends Seeder
{
    /**
     * Samakan peran, izin, dan paket siap pakai dengan katalog.
     * Idempoten; aman dijalankan berulang.
     */
    public function run(): void
    {
        KatalogIzin::sinkronkan();
    }
}
