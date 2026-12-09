<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom pengaturan untuk layanan surat (fase 2): kode pos tampil di
 * kop surat, kode desa singkat dan pola nomor dipakai penomoran surat.
 * Migrasi aditif saja agar update dari versi sebelumnya aman.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengaturan_desa', function (Blueprint $table): void {
            $table->string('kode_pos', 10)->nullable();
            $table->string('kode_desa_singkat', 20)->nullable();
            $table->string('pola_nomor_surat', 100)
                ->default('{kode}/{nomor_urut}/{kode_desa}/{bulan_romawi}/{tahun}');
        });
    }

    public function down(): void
    {
        Schema::table('pengaturan_desa', function (Blueprint $table): void {
            $table->dropColumn(['kode_pos', 'kode_desa_singkat', 'pola_nomor_surat']);
        });
    }
};
