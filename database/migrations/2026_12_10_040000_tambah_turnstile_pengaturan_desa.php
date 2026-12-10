<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Captcha Cloudflare Turnstile opsional (v0.4.0 task 1). Kedua kunci
 * kosong berarti captcha mati. Secret disimpan terenkripsi oleh cast
 * model (APP_KEY), jadi kolomnya text. Migrasi aman diulang: tiap
 * kolom dicek dulu, pola yang sama dengan migrasi jam_layanan.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pengaturan_desa')) {
            return;
        }
        if (! Schema::hasColumn('pengaturan_desa', 'turnstile_site_key')) {
            Schema::table('pengaturan_desa', function (Blueprint $table): void {
                $table->string('turnstile_site_key')->nullable();
            });
        }
        if (! Schema::hasColumn('pengaturan_desa', 'turnstile_secret_key')) {
            Schema::table('pengaturan_desa', function (Blueprint $table): void {
                $table->text('turnstile_secret_key')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('pengaturan_desa')) {
            return;
        }
        foreach (['turnstile_site_key', 'turnstile_secret_key'] as $kolom) {
            if (Schema::hasColumn('pengaturan_desa', $kolom)) {
                Schema::table('pengaturan_desa', function (Blueprint $table) use ($kolom): void {
                    $table->dropColumn($kolom);
                });
            }
        }
    }
};
