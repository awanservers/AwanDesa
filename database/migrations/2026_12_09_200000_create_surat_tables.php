<?php

use App\Support\KatalogJenisSurat;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Skema layanan surat operator (fase 2): jenis surat, arsip surat
 * terbit, penghitung nomor per jenis per tahun, dan tombstone jenis
 * baku yang dihapus admin.
 *
 * Migrasi aditif saja agar update dari versi sebelumnya aman. Jenis
 * baku langsung disinkronkan di sini (meniru kategori master fase 1)
 * karena jalur installer/update tidak menjalankan db:seed penuh;
 * sinkronisasi yang sama dipanggil lagi sesudah update/restore.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jenis_surat', function (Blueprint $table): void {
            $table->id();
            // Penanda jenis bawaan aplikasi; null untuk jenis buatan
            // desa sendiri. Unik agar sinkronisasi katalog idempoten.
            $table->string('kunci_baku', 50)->nullable()->unique();
            $table->string('nama', 150);
            $table->string('kode_klasifikasi', 20);
            // Redaksi teks dengan placeholder daftar-putih, bukan HTML
            // bebas; dirender ter-escape oleh RenderSurat.
            $table->text('template_redaksi');
            // Definisi isian tambahan khusus jenis ini:
            // [{kunci, label, tipe: teks|tanggal|angka, wajib: bool}]
            $table->json('field_tambahan')->nullable();
            // True hanya untuk jenis yang memang ditujukan bagi
            // penduduk nonaktif (kematian, pengantar pindah).
            $table->boolean('izinkan_nonaktif')->default(false);
            $table->boolean('aktif')->default(true);
            $table->unsignedInteger('urutan')->default(0);
            $table->timestamps();
            $table->index(['aktif', 'urutan']);
        });

        Schema::create('surat', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('jenis_surat_id')->constrained('jenis_surat')->restrictOnDelete();
            // Null bila surat untuk orang yang belum tercatat sebagai
            // penduduk; datanya masuk isian_manual dan sumber_manual
            // menandai arsipnya.
            $table->foreignId('penduduk_id')->nullable()->constrained('penduduk')->restrictOnDelete();
            $table->boolean('sumber_manual')->default(false);
            $table->json('isian_manual')->nullable();
            $table->unsignedInteger('nomor_urut');
            $table->unsignedInteger('tahun');
            // Bukan unik global: nomor urut berjalan per jenis dan
            // kode klasifikasi yang sama dipakai beberapa jenis
            // (470 untuk domisili/SKTM/belum menikah/umum), sehingga
            // surat pertama tiap jenis pada bulan yang sama sah
            // berbagi nomor lengkap yang identik. Jaminan anti-dobel
            // adalah unik komposit (jenis, tahun, nomor_urut) di
            // bawah; indeks ini hanya untuk pencarian arsip.
            $table->string('nomor_lengkap', 100)->index();
            $table->text('keperluan')->nullable();
            $table->json('isian_tambahan')->nullable();
            // Isi final persis seperti saat terbit (kop, redaksi hasil
            // render, penandatangan); arsip tidak berubah walau data
            // penduduk atau template berubah sesudahnya.
            $table->json('snapshot');
            $table->string('kode_verifikasi', 64)->unique();
            // terbit atau dibatalkan; nomor batal tidak dipakai ulang.
            $table->string('status', 20)->default('terbit');
            $table->text('alasan_batal')->nullable();
            $table->foreignId('penerbit_id')->constrained('users')->restrictOnDelete();
            // {nama, jabatan, keterangan} penandatangan saat terbit,
            // termasuk pola a.n. Kepala Desa / Plt. Kepala Desa.
            $table->json('penandatangan')->nullable();
            $table->timestamp('diterbitkan_pada');
            $table->timestamp('dibatalkan_pada')->nullable();
            $table->timestamps();
            // Nomor urut per jenis per tahun tidak boleh ganda walau
            // pola nomor lengkap diubah admin di tengah tahun.
            $table->unique(['jenis_surat_id', 'tahun', 'nomor_urut']);
            $table->index(['status', 'diterbitkan_pada']);
            $table->index('penduduk_id');
        });

        Schema::create('penghitung_nomor_surat', function (Blueprint $table): void {
            $table->id();
            // Jenis yang sudah punya surat tidak dapat dihapus
            // (restrict di tabel surat), jadi cascade di sini hanya
            // membersihkan penghitung jenis yang belum pernah terbit.
            $table->foreignId('jenis_surat_id')->constrained('jenis_surat')->cascadeOnDelete();
            $table->unsignedInteger('tahun');
            $table->unsignedInteger('nilai_terakhir')->default(0);
            $table->timestamps();
            // Satu baris penghitung per jenis per tahun; baris ini
            // dikunci dalam transaksi penerbitan agar dua operator
            // bersamaan tidak mendapat nomor yang sama.
            $table->unique(['jenis_surat_id', 'tahun']);
        });

        Schema::create('jenis_surat_baku_terhapus', function (Blueprint $table): void {
            $table->id();
            $table->string('kunci_baku', 50)->unique();
            $table->timestamps();
        });

        // Katalog awal langsung tersedia setelah migrasi, termasuk
        // pada pemasangan lama yang hanya menjalankan migrasi.
        KatalogJenisSurat::sinkronkan();
    }

    public function down(): void
    {
        Schema::dropIfExists('jenis_surat_baku_terhapus');
        Schema::dropIfExists('penghitung_nomor_surat');
        Schema::dropIfExists('surat');
        Schema::dropIfExists('jenis_surat');
    }
};
