<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengaturan_desa', function (Blueprint $table): void {
            $table->id();
            // Kunci singleton: selalu 1 dan unik, jadi baris kedua ditolak
            // database sendiri (termasuk kalah race dua current() bersamaan),
            // bukan hanya guard di model. Tidak fillable.
            $table->tinyInteger('kunci')->default(1)->unique();
            // Identitas desa; semua kosong sampai wizard pemasangan (Task 12)
            // mengisinya. Nama aplikasi AwanDesa tidak disimpan di sini.
            $table->string('nama_desa')->nullable();
            $table->string('kecamatan')->nullable();
            $table->string('kabupaten')->nullable();
            $table->string('provinsi')->nullable();
            $table->string('kode_wilayah', 20)->nullable();
            $table->string('alamat')->nullable();
            $table->string('telepon', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('website')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('nama_kepala_desa')->nullable();
            $table->timestamp('terpasang_at')->nullable();
            $table->string('versi_terpasang', 20)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengaturan_desa');
    }
};
