<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_jobs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('nama_berkas');
            // Path berkas unggahan di disk privat; dikosongkan setelah
            // berkas sementara dibersihkan (selesai, gagal, atau batal).
            $table->string('path')->nullable();
            $table->string('mode_duplikat', 10)->default('lewati');
            $table->boolean('buat_wilayah')->default(false);
            $table->boolean('buat_kategori')->default(false);
            // pratinjau, menunggu, berjalan, selesai,
            // selesai_dengan_galat, gagal, dibatalkan.
            $table->string('status', 30)->default('pratinjau');
            $table->unsignedInteger('total_baris')->default(0);
            $table->unsignedInteger('baris_terakhir')->default(0);
            // Ringkasan pratinjau sebelum eksekusi.
            $table->unsignedInteger('baru')->default(0);
            $table->unsignedInteger('perbarui')->default(0);
            $table->unsignedInteger('dilewati')->default(0);
            $table->unsignedInteger('gagal')->default(0);
            $table->unsignedInteger('keluarga_baru')->default(0);
            // Laporan hasil eksekusi per potongan.
            $table->unsignedInteger('hasil_baru')->default(0);
            $table->unsignedInteger('hasil_perbarui')->default(0);
            $table->unsignedInteger('hasil_dilewati')->default(0);
            $table->unsignedInteger('hasil_gagal')->default(0);
            $table->unsignedInteger('hasil_keluarga_baru')->default(0);
            $table->unsignedInteger('jumlah_potongan')->default(0);
            $table->json('potongan_selesai')->nullable();
            $table->json('pemetaan')->nullable();
            $table->json('kesalahan')->nullable();
            $table->json('wilayah_baru')->nullable();
            $table->json('kategori_baru')->nullable();
            $table->text('pesan_gagal')->nullable();
            $table->timestamp('selesai_pada')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_jobs');
    }
};
