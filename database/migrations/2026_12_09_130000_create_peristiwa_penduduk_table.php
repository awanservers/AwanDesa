<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Riwayat peristiwa penduduk: lahir, meninggal, pindah datang,
        // pindah keluar, perubahan data penting. Baris tidak dihapus;
        // kesalahan diperbaiki lewat koreksi beralasan (kolom koreksi
        // dan pembatalan), bukan penghapusan.
        Schema::create('peristiwa_penduduk', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('penduduk_id')->constrained('penduduk')->restrictOnDelete();
            // Keluarga saat peristiwa terjadi, agar riwayat keluarga
            // tetap terbaca walau penduduk kemudian berpindah keluarga.
            $table->foreignId('keluarga_id')->nullable()->constrained('keluarga')->restrictOnDelete();
            $table->string('jenis', 30);
            $table->date('tanggal');
            $table->text('keterangan')->nullable();
            // Rincian peristiwa: asal/tujuan pindah, perubahan data
            // (nomor sensitif tersamar), kepala pengganti, dan tanda
            // keluarga tanpa kepala.
            $table->json('data')->nullable();
            $table->foreignId('dicatat_oleh')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('alasan_koreksi')->nullable();
            $table->foreignId('dikoreksi_oleh')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('dikoreksi_pada')->nullable();
            $table->timestamp('dibatalkan_pada')->nullable();
            $table->unsignedInteger('versi')->default(1);
            $table->timestamps();
            $table->index(['penduduk_id', 'tanggal']);
            $table->index(['jenis', 'tanggal']);
        });

        // Keluarga yang kepalanya meninggal/pindah tanpa pengganti
        // ditandai sejak tanggal peristiwa sampai kepala baru ditunjuk,
        // agar tidak diam-diam tanpa kepala.
        Schema::table('keluarga', function (Blueprint $table): void {
            $table->date('tanpa_kepala_sejak')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('keluarga', function (Blueprint $table): void {
            $table->dropColumn('tanpa_kepala_sejak');
        });
        Schema::dropIfExists('peristiwa_penduduk');
    }
};
