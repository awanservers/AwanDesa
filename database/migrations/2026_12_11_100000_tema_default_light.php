<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.8.1: tema default berubah dark -> light.
 *
 * Hanya DEFAULT kolom users.tema yang diubah, supaya akun baru
 * (dan baris yang dibuat tanpa menyebut tema) mulai dari light.
 * Baris yang sudah ada tidak disentuh sama sekali: akun yang
 * sudah menyimpan pilihan dark tetap dark, yang light tetap light.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'tema')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->string('tema', 10)->default('light')->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('users', 'tema')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->string('tema', 10)->default('dark')->change();
        });
    }
};
