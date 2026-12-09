<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nilai lama asli (termasuk NIK/telepon utuh dan domisili
        // sebelum pindah datang) hanya untuk memulihkan keadaan saat
        // peristiwa dibatalkan. Kolom ini tidak pernah ditampilkan di
        // antarmuka maupun audit; yang tampil tetap versi tersamar
        // pada kolom data.
        Schema::table('peristiwa_penduduk', function (Blueprint $table): void {
            $table->json('data_privat')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('peristiwa_penduduk', function (Blueprint $table): void {
            $table->dropColumn('data_privat');
        });
    }
};
