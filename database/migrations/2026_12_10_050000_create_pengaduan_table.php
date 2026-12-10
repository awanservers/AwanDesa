<?php

use App\Support\KatalogIzin;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel pengaduan warga (v0.4.0 task 2). Pengaduan tidak tampil
 * publik; nama dan nomor HP pengadu hanya terlihat di panel
 * berizin pengaduan. Foto lampiran disimpan privat (path relatif
 * disk privat, tidak bisa diakses publik), null bila tanpa foto.
 *
 * Migrasi aditif saja agar update dari v0.3.8 aman, dan aman
 * diulang (pola migrasi konten fase 3): di MySQL/MariaDB DDL
 * implicit commit, jadi update yang terputus sesudah tabel
 * terbuat tidak ikut rollback; up yang diulang melewati tabel
 * yang sudah ada dan melengkapi sinkronisasi izinnya. Izin modul
 * pengaduan langsung disinkronkan di sini karena jalur update
 * tidak menjalankan db:seed; sinkronisasi yang sama dipanggil
 * lagi oleh UpdateService/BackupService sesudah migrasi/restore.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pengaduan')) {
            Schema::create('pengaduan', function (Blueprint $table): void {
                $table->id();
                $table->string('nama', 100);
                // Nomor HP ternormalisasi format +62 (normalisasi
                // di form publik task 3); cukup untuk +62 dan
                // nomor Indonesia terpanjang.
                $table->string('hp', 20);
                // Slug kategori baku model Pengaduan::KATEGORI.
                $table->string('kategori', 30);
                $table->string('judul', 200);
                $table->text('isi');
                // Path relatif folder privat; berkasnya di-encode
                // ulang saat unggah sehingga EXIF hilang.
                $table->string('foto_path')->nullable();
                // baru, diproses, atau selesai.
                $table->string('status', 20)->default('baru');
                // Catatan tindak lanjut internal panel; tidak
                // pernah tampil publik.
                $table->text('catatan_internal')->nullable();
                $table->timestamps();
                // Daftar panel memfilter status/kategori dan
                // mengurutkan terbaru; throttle form publik
                // menghitung kiriman per nomor HP.
                $table->index(['status', 'created_at']);
                $table->index(['kategori', 'created_at']);
                $table->index(['hp', 'created_at']);
            });
        }

        // Izin dan peran pengaduan tersedia sesudah migrasi,
        // termasuk pada instalasi v0.3.8 yang update tanpa seeder.
        KatalogIzin::sinkronkan(paksa: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('pengaduan');
    }
};
