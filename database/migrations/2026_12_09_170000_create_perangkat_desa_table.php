<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('perangkat_desa', function (Blueprint $table): void {
            $table->id();
            // Tautan opsional: perangkat boleh belum tercatat sebagai
            // penduduk dan boleh tidak punya akun. Data tertaut tidak
            // dapat dihapus selama masih dirujuk.
            $table->foreignId('penduduk_id')->nullable()
                ->constrained('penduduk')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()
                ->constrained('users')->restrictOnDelete();
            // Jabatan bebas disesuaikan desa; jabatan_normalisasi
            // (rapat spasi, huruf kecil) dipakai membandingkan jabatan
            // yang sama tanpa membedakan penulisan.
            $table->string('jabatan', 100);
            $table->string('jabatan_normalisasi', 100);
            // Jabatan tunggal hanya dipegang satu orang aktif; jabatan
            // yang memang boleh banyak (mis. Kepala Dusun, Staf)
            // dimatikan penandanya.
            $table->boolean('jabatan_tunggal')->default(true);
            $table->string('nama', 100);
            $table->date('mulai');
            $table->date('selesai')->nullable();
            // aktif atau nonaktif; nonaktif adalah riwayat masa tugas
            // dan tetap tersimpan.
            $table->string('status', 20)->default('aktif');
            $table->unsignedInteger('urutan')->default(0);
            // Path foto di disk privat, sama seperti foto penduduk.
            $table->string('foto')->nullable();
            $table->unsignedInteger('versi')->default(1);
            $table->string('alasan_hapus')->nullable();
            $table->timestamps();
            $table->softDeletes();
            // Satu jabatan tunggal hanya satu yang aktif, dijaga
            // database sendiri termasuk race dua penyimpanan; riwayat
            // nonaktif dan jabatan boleh banyak tidak ikut unik.
            $table->string('jabatan_aktif_unik', 100)->nullable()->storedAs(
                "CASE WHEN status = 'aktif' AND jabatan_tunggal = 1 "
                .'AND deleted_at IS NULL THEN jabatan_normalisasi ELSE NULL END'
            );
            $table->unique('jabatan_aktif_unik');
            // Satu akun hanya tertaut ke satu perangkat aktif; riwayat
            // nonaktif boleh memakai akun yang sama.
            $table->unsignedBigInteger('akun_aktif_unik')->nullable()->storedAs(
                "CASE WHEN status = 'aktif' AND deleted_at IS NULL "
                .'THEN user_id ELSE NULL END'
            );
            $table->unique('akun_aktif_unik');
            $table->index(['status', 'urutan']);
            $table->index('jabatan_normalisasi');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('perangkat_desa');
    }
};
