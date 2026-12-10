<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel peminjaman aset inventaris (v0.7.0): warga meminjam aset
 * desa tercatat nama peminjam, jumlah, tanggal pinjam, rencana
 * kembali, dan pengembaliannya. Peminjaman yang belum kembali
 * (tanggal_kembali null) menandai aset sedang dipinjam di daftar.
 *
 * Migrasi aditif dan aman diulang (pola migrasi inventaris
 * v0.5.0): update dari v0.6.1 hanya menambah tabel ini, data
 * aset lama tidak berubah. Tabel ikut backup/restore otomatis
 * lewat daftarTabel BackupService.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('peminjaman_aset')) {
            return;
        }

        Schema::create('peminjaman_aset', function (Blueprint $table): void {
            $table->id();
            // Hapus permanen aset ikut menghapus riwayat pinjamnya;
            // peminjaman aktif diblokir di controller sebelum itu.
            $table->foreignId('aset_desa_id')
                ->constrained('aset_desa')->cascadeOnDelete();
            $table->string('nama_peminjam', 100);
            $table->string('nomor_hp', 20)->nullable();
            // Jumlah unit yang dipinjam; satuan selalu 1, massal
            // tidak melebihi yang tersedia (dijaga controller).
            $table->unsignedInteger('jumlah')->default(1);
            $table->date('tanggal_pinjam');
            $table->date('tanggal_rencana_kembali');
            // Null berarti masih dipinjam.
            $table->date('tanggal_kembali')->nullable();
            // Slug kondisi AsetDesa::KONDISI saat barang kembali.
            $table->string('kondisi_kembali', 30)->nullable();
            $table->text('keperluan')->nullable();
            $table->text('catatan_kembali')->nullable();
            $table->timestamps();
            $table->index(['aset_desa_id', 'tanggal_kembali']);
            $table->index('tanggal_rencana_kembali');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('peminjaman_aset');
    }
};
