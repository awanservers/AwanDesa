<?php

use App\Support\KatalogJenisSurat;
use Illuminate\Database\Migrations\Migration;

/**
 * v0.8.2: lengkapi template surat baku yang belum lengkap di
 * database terpasang (kelahiran tanpa jam lahir, kematian tanpa
 * jam dan sebab meninggal di redaksi, dan sebagainya).
 *
 * Sinkronisasi katalog yang sama juga dijalankan jalur update dan
 * restore; migrasi ini memastikan jalur migrate biasa ikut
 * melengkapi. Aturan gabungnya aman untuk ubahan desa dan
 * idempoten, lihat KatalogJenisSurat::lengkapiTemplateBaku.
 * Nomor surat lama yang dobel tidak diubah migrasi ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        KatalogJenisSurat::sinkronkan();
    }

    public function down(): void
    {
        // Pelengkapan template tidak dibalik: redaksi dan field yang
        // sudah dilengkapi adalah isi yang sah, mengembalikannya ke
        // bentuk belum lengkap hanya merugikan desa.
    }
};
