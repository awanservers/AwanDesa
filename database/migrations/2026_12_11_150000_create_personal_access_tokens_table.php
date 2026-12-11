<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel token Sanctum untuk aplikasi Android (fondasi API,
 * kontrak docs/kontrak-api-android.md §2.2): satu token per HP
 * per akun, bisa dicabut dari panel. Isi kolom token adalah hash
 * SHA-256, bukan token aslinya.
 *
 * Migrasi aditif dan aman diulang mengikuti pola migrasi lain:
 * update aplikasi menjalankan migrate otomatis (UpdateService),
 * jadi desa lama cukup update untuk mendapat tabel ini. Tabel
 * TIDAK ikut backup/restore (daftar lewati BackupService) agar
 * token yang sudah dicabut tidak hidup lagi sesudah restore.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('personal_access_tokens')) {
            return;
        }

        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->morphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_access_tokens');
    }
};
