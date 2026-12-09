<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Registri kunci per jabatan ternormalisasi. Mutasi perangkat
        // mengunci baris jabatannya (FOR UPDATE) selama pemeriksaan
        // bentrok jabatan tunggal, sehingga pembuatan jabatan
        // boleh-banyak dan tunggal yang bersamaan terserialisasi.
        // Indeks unik jabatan_aktif_unik saja tidak cukup: baris
        // boleh-banyak bernilai NULL di kolom itu, jadi pasangan
        // asimetris tidak bertabrakan di database.
        Schema::create('jabatan_perangkat_kunci', function (Blueprint $table): void {
            $table->id();
            $table->string('jabatan_normalisasi', 100)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jabatan_perangkat_kunci');
    }
};
