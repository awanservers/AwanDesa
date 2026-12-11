<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jendela konfirmasi kata sandi aksi sensitif aplikasi Android
 * (kontrak §2.3) disimpan pada baris tokennya sendiri, bukan
 * akun/sesi: konfirmasi di satu HP tidak membuka aksi sensitif
 * di HP lain. Aditif dan aman diulang seperti migrasi lain;
 * tabel token tidak ikut backup/restore.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('personal_access_tokens')
            || Schema::hasColumn('personal_access_tokens', 'konfirmasi_sandi_sampai')) {
            return;
        }

        Schema::table('personal_access_tokens', function (Blueprint $table): void {
            $table->timestamp('konfirmasi_sandi_sampai')->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('personal_access_tokens')
            && Schema::hasColumn('personal_access_tokens', 'konfirmasi_sandi_sampai')) {
            Schema::table('personal_access_tokens', function (Blueprint $table): void {
                $table->dropColumn('konfirmasi_sandi_sampai');
            });
        }
    }
};
