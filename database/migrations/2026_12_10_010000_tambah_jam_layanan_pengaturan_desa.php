<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jam layanan kantor desa untuk halaman kontak publik (fase 3
 * task 7). Teks bebas singkat dari operator, mis. "Senin-Jumat,
 * 08.00-15.00 WIB"; kosong berarti tidak ditampilkan publik.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pengaturan_desa')
            && ! Schema::hasColumn('pengaturan_desa', 'jam_layanan')) {
            Schema::table('pengaturan_desa', function (Blueprint $table): void {
                $table->string('jam_layanan')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pengaturan_desa')
            && Schema::hasColumn('pengaturan_desa', 'jam_layanan')) {
            Schema::table('pengaturan_desa', function (Blueprint $table): void {
                $table->dropColumn('jam_layanan');
            });
        }
    }
};
