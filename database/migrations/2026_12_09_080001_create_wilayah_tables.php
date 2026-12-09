<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dusun', function (Blueprint $table): void {
            $table->id();
            $table->string('nama');
            $table->timestamps();
            $table->unique('nama');
        });

        Schema::create('rw', function (Blueprint $table): void {
            $table->id();
            // restrictOnDelete: dusun yang masih punya RW tidak bisa dihapus.
            $table->foreignId('dusun_id')->constrained('dusun')->restrictOnDelete();
            $table->string('nama', 50);
            $table->timestamps();
            $table->unique(['dusun_id', 'nama']);
        });

        Schema::create('rt', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rw_id')->constrained('rw')->restrictOnDelete();
            $table->string('nama', 50);
            $table->timestamps();
            $table->unique(['rw_id', 'nama']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rt');
        Schema::dropIfExists('rw');
        Schema::dropIfExists('dusun');
    }
};
