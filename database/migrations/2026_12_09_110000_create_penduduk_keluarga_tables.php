<?php

use App\Support\KategoriReferensi;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kategori_referensi', function (Blueprint $table): void {
            $table->id();
            $table->string('jenis', 40);
            $table->string('kode', 80);
            $table->string('nama', 100);
            $table->unsignedInteger('urutan')->default(0);
            $table->boolean('aktif')->default(true);
            $table->timestamps();
            $table->unique(['jenis', 'kode']);
            $table->index(['jenis', 'aktif', 'urutan']);
        });

        Schema::create('keluarga', function (Blueprint $table): void {
            $table->id();
            // Keluarga boleh belum punya nomor KK; yang ada harus unik
            // di antara keluarga yang belum dihapus (kolom turunan di
            // bawah, portabel MySQL dan SQLite).
            $table->string('nomor_kk', 16)->nullable();
            $table->text('alamat')->nullable();
            $table->foreignId('dusun_id')->nullable()->constrained('dusun')->restrictOnDelete();
            $table->foreignId('rw_id')->nullable()->constrained('rw')->restrictOnDelete();
            $table->foreignId('rt_id')->nullable()->constrained('rt')->restrictOnDelete();
            $table->boolean('domisili_luar')->default(false);
            $table->unsignedInteger('versi')->default(1);
            $table->string('alasan_hapus')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->string('nomor_kk_aktif', 16)->nullable()
                ->storedAs('CASE WHEN deleted_at IS NULL THEN nomor_kk ELSE NULL END');
            $table->unique('nomor_kk_aktif');
            $table->index(['dusun_id', 'rw_id', 'rt_id']);
        });

        Schema::create('penduduk', function (Blueprint $table): void {
            $table->id();
            // Penduduk boleh tanpa KK; wilayah dan kategori tidak boleh
            // dihapus selama masih dipakai penduduk (restrictOnDelete).
            $table->foreignId('keluarga_id')->nullable()->constrained('keluarga')->restrictOnDelete();
            $table->string('nik', 16);
            $table->string('nama', 100);
            $table->string('jenis_kelamin', 1);
            $table->string('tempat_lahir', 100);
            $table->date('tanggal_lahir');
            $table->foreignId('agama_id')->constrained('kategori_referensi')->restrictOnDelete();
            $table->foreignId('pendidikan_id')->constrained('kategori_referensi')->restrictOnDelete();
            $table->foreignId('pekerjaan_id')->constrained('kategori_referensi')->restrictOnDelete();
            $table->foreignId('status_perkawinan_id')->constrained('kategori_referensi')->restrictOnDelete();
            $table->foreignId('hubungan_keluarga_id')->constrained('kategori_referensi')->restrictOnDelete();
            $table->foreignId('status_domisili_id')->constrained('kategori_referensi')->restrictOnDelete();
            $table->foreignId('golongan_darah_id')->nullable()->constrained('kategori_referensi')->restrictOnDelete();
            $table->foreignId('disabilitas_id')->nullable()->constrained('kategori_referensi')->restrictOnDelete();
            $table->foreignId('dusun_id')->constrained('dusun')->restrictOnDelete();
            $table->foreignId('rw_id')->constrained('rw')->restrictOnDelete();
            $table->foreignId('rt_id')->constrained('rt')->restrictOnDelete();
            $table->text('alamat')->nullable();
            $table->boolean('domisili_luar')->default(false);
            $table->boolean('punya_ktp')->default(false);
            $table->boolean('punya_kk')->default(false);
            $table->string('nama_ayah', 100)->nullable();
            $table->string('nama_ibu', 100)->nullable();
            $table->string('telepon', 20)->nullable();
            $table->string('foto')->nullable();
            // aktif, meninggal, atau pindah; peristiwa pengubahnya
            // dibangun pada task berikutnya.
            $table->string('status_aktif', 20)->default('aktif');
            $table->unsignedInteger('versi')->default(1);
            $table->string('alasan_hapus')->nullable();
            $table->timestamps();
            $table->softDeletes();
            // Satu NIK hanya untuk satu catatan yang belum dihapus.
            $table->string('nik_aktif', 16)->nullable()
                ->storedAs('CASE WHEN deleted_at IS NULL THEN nik ELSE NULL END');
            $table->unique('nik_aktif');
            $table->index('nama');
            $table->index(['status_aktif', 'dusun_id', 'rw_id', 'rt_id']);
            $table->index('keluarga_id');
        });

        // Kepala keluarga ditambahkan setelah tabel penduduk ada
        // (rujukan melingkar keluarga dan penduduk).
        Schema::table('keluarga', function (Blueprint $table): void {
            $table->foreignId('kepala_keluarga_id')->nullable()
                ->constrained('penduduk')->restrictOnDelete();
        });

        // Kategori awal langsung tersedia setelah migrasi, termasuk
        // pada pemasangan lama yang hanya menjalankan migrasi.
        KategoriReferensi::sinkronkan();
    }

    public function down(): void
    {
        Schema::table('keluarga', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('kepala_keluarga_id');
        });
        Schema::dropIfExists('penduduk');
        Schema::dropIfExists('keluarga');
        Schema::dropIfExists('kategori_referensi');
    }
};
