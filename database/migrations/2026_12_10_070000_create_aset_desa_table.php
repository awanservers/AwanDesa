<?php

use App\Support\KatalogIzin;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel inventaris aset desa (v0.5.0 task 1). Inventaris panel
 * saja, tidak tampil publik sama sekali; nilai aset tidak
 * diiklankan ke warga. Foto aset disimpan privat (path relatif
 * disk privat, tidak bisa diakses publik), null bila tanpa foto.
 *
 * Migrasi aditif saja agar update dari v0.4.2 aman, dan aman
 * diulang (pola migrasi pengaduan v0.4.0): di MySQL/MariaDB DDL
 * implicit commit, jadi update yang terputus sesudah tabel
 * terbuat tidak ikut rollback; up yang diulang melewati tabel
 * yang sudah ada dan melengkapi sinkronisasi izinnya. Izin modul
 * inventaris langsung disinkronkan di sini karena jalur update
 * tidak menjalankan db:seed; sinkronisasi yang sama dipanggil
 * lagi oleh UpdateService/BackupService sesudah migrasi/restore.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('aset_desa')) {
            Schema::create('aset_desa', function (Blueprint $table): void {
                $table->id();
                // Kode aset unik; model menormalisasi ke huruf
                // besar saat simpan, jadi keunikan tidak peka
                // huruf besar/kecil di semua database.
                $table->string('kode', 50)->unique();
                $table->string('nama', 200);
                // Slug kategori baku model AsetDesa::KATEGORI.
                $table->string('kategori', 30);
                $table->unsignedInteger('jumlah')->default(1);
                // Satuan hitung, mis. unit, bidang, set.
                $table->string('satuan', 30)->default('unit');
                // Slug kondisi baku model AsetDesa::KONDISI.
                $table->string('kondisi', 30)->default('baik');
                $table->string('lokasi', 200)->nullable();
                $table->string('penanggung_jawab', 100)->nullable();
                $table->unsignedSmallInteger('tahun_perolehan')->nullable();
                // Sumber perolehan, mis. APBDes, hibah, bantuan.
                $table->string('sumber_perolehan', 100)->nullable();
                // Nilai perolehan rupiah, bilangan bulat >= 0.
                $table->unsignedBigInteger('nilai_perolehan')->default(0);
                // Path relatif folder privat; berkasnya di-encode
                // ulang saat unggah sehingga EXIF hilang.
                $table->string('foto_path')->nullable();
                $table->text('keterangan')->nullable();
                // aktif atau dihapuskan (slug AsetDesa::STATUS).
                $table->string('status', 20)->default('aktif');
                // Aset dihapuskan keluar dari daftar aktif tetapi
                // catatannya tetap ada untuk audit, beserta alasan
                // dan tanggal penghapusannya.
                $table->text('alasan_penghapusan')->nullable();
                $table->date('tanggal_penghapusan')->nullable();
                $table->timestamps();
                // Daftar panel menyaring kategori, kondisi, lokasi,
                // dan status.
                $table->index('kategori');
                $table->index('kondisi');
                $table->index('lokasi');
                $table->index('status');
            });
        }

        // Izin dan peran inventaris tersedia sesudah migrasi,
        // termasuk pada instalasi v0.4.2 yang update tanpa seeder.
        KatalogIzin::sinkronkan(paksa: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('aset_desa');
    }
};
