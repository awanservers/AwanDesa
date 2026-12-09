<?php

use App\Support\KatalogIzin;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Skema konten website publik (fase 3): kategori artikel, artikel,
 * galeri, agenda, pengumuman, plus sambutan kepala desa dan foto
 * sampul beranda pada pengaturan desa.
 *
 * Migrasi aditif saja agar update dari v0.2.4 aman. Semua FK punya
 * index penopang sendiri (pelajaran v0.2.2: jangan melepas index
 * penopang FK di MySQL/MariaDB). Izin modul konten langsung
 * disinkronkan di sini (meniru katalog jenis surat fase 2) karena
 * jalur update tidak menjalankan db:seed; sinkronisasi yang sama
 * dipanggil lagi oleh UpdateService sesudah migrasi.
 *
 * Setiap langkah dijaga hasTable/hasColumn (pola migrasi fase 2
 * 2026_12_09_210000) agar aman diulang: di MySQL/MariaDB DDL
 * implicit commit, jadi update yang terputus di tengah
 * meninggalkan tabel/kolom yang sudah terbuat tanpa rollback.
 * Up yang diulang melengkapi sisanya, dan down sesudah up
 * sebagian tidak gagal pada tabel/kolom yang belum terbuat.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('kategori_artikel')) {
            Schema::create('kategori_artikel', function (Blueprint $table): void {
                $table->id();
                $table->string('nama', 100);
                // Slug dipakai URL publik /artikel?kategori=... dan unik
                // agar tautan kategori tidak ambigu.
                $table->string('slug', 120)->unique();
                $table->unsignedInteger('urutan')->default(0);
                $table->timestamps();
                $table->index(['urutan', 'nama']);
            });
        }

        if (! Schema::hasTable('artikel')) {
            Schema::create('artikel', function (Blueprint $table): void {
                $table->id();
                // Null bila artikel belum/tidak berkategori; kategori yang
                // dihapus tidak ikut menghapus artikelnya.
                $table->foreignId('kategori_artikel_id')->nullable()
                    ->constrained('kategori_artikel')->nullOnDelete();
                $table->string('judul', 200);
                // Slug unik untuk URL publik /artikel/{slug}.
                $table->string('slug', 220)->unique();
                $table->text('ringkasan')->nullable();
                // Isi teks dengan penekanan sederhana; dirender ter-escape
                // di halaman publik, bukan HTML mentah dari operator.
                $table->longText('isi');
                // Path relatif folder publik khusus konten; berkasnya
                // di-encode ulang saat unggah sehingga EXIF hilang.
                $table->string('foto_sampul_path')->nullable();
                // draf atau terbit; draf tidak tampil publik.
                $table->string('status', 20)->default('draf');
                // Waktu tampil publik; terbit dengan tanggal mendatang
                // berarti terjadwal dan belum tampil.
                $table->dateTime('diterbitkan_pada')->nullable();
                $table->timestamps();
                // Index penopang FK sendiri, terpisah dari index gabungan.
                $table->index('kategori_artikel_id');
                $table->index(['status', 'diterbitkan_pada']);
            });
        }

        if (! Schema::hasTable('galeri')) {
            Schema::create('galeri', function (Blueprint $table): void {
                $table->id();
                $table->string('foto_path');
                $table->string('keterangan')->nullable();
                $table->unsignedInteger('urutan')->default(0);
                $table->timestamps();
                $table->index('urutan');
            });
        }

        if (! Schema::hasTable('agenda')) {
            Schema::create('agenda', function (Blueprint $table): void {
                $table->id();
                $table->string('judul', 200);
                $table->dateTime('mulai_pada');
                // Null bila agenda tidak punya waktu selesai yang pasti.
                $table->dateTime('selesai_pada')->nullable();
                $table->string('lokasi')->nullable();
                $table->text('keterangan')->nullable();
                $table->timestamps();
                $table->index('mulai_pada');
            });
        }

        if (! Schema::hasTable('pengumuman')) {
            Schema::create('pengumuman', function (Blueprint $table): void {
                $table->id();
                $table->string('judul', 200);
                $table->text('isi');
                // Masa tampil; null berarti tanpa batas di sisi itu.
                // Pengumuman kedaluwarsa tidak tampil publik.
                $table->dateTime('mulai_tampil_pada')->nullable();
                $table->dateTime('berakhir_tampil_pada')->nullable();
                $table->timestamps();
                $table->index(['mulai_tampil_pada', 'berakhir_tampil_pada']);
            });
        }

        if (Schema::hasTable('pengaturan_desa')) {
            Schema::table('pengaturan_desa', function (Blueprint $table): void {
                if (! Schema::hasColumn('pengaturan_desa', 'sambutan_kepala_desa')) {
                    $table->text('sambutan_kepala_desa')->nullable();
                }
                if (! Schema::hasColumn('pengaturan_desa', 'foto_sampul_beranda_path')) {
                    $table->string('foto_sampul_beranda_path')->nullable();
                }
            });
        }

        // Izin konten tersedia sesudah migrasi, termasuk pada
        // instalasi v0.2.4 yang update tanpa menjalankan seeder.
        KatalogIzin::sinkronkan(paksa: true);
    }

    public function down(): void
    {
        if (Schema::hasTable('pengaturan_desa')) {
            Schema::table('pengaturan_desa', function (Blueprint $table): void {
                // Hanya kolom yang benar-benar ada yang dilepas;
                // up yang terputus bisa saja baru memasang satu.
                $kolom = array_values(array_filter(
                    ['sambutan_kepala_desa', 'foto_sampul_beranda_path'],
                    fn (string $nama): bool => Schema::hasColumn('pengaturan_desa', $nama),
                ));
                if ($kolom !== []) {
                    $table->dropColumn($kolom);
                }
            });
        }
        Schema::dropIfExists('pengumuman');
        Schema::dropIfExists('agenda');
        Schema::dropIfExists('galeri');
        // Artikel sebelum kategori: FK artikel menunjuk kategori.
        Schema::dropIfExists('artikel');
        Schema::dropIfExists('kategori_artikel');
    }
};
