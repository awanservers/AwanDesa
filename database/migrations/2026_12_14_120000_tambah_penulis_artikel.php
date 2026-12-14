<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Snapshot penulis artikel: nama akun pembuat dan jabatan
 * perangkat aktif tertaut saat artikel dibuat. Nullable agar
 * artikel lama tetap sah dan tampil sebagai Pemerintah Desa;
 * snapshot tidak ikut berubah saat akun diganti nama/dihapus
 * atau artikel diubah akun lain. Aditif, aman diulang, dan
 * ikut backup/restore karena kolom tabel dibaca dinamis.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('artikel')) {
            return;
        }

        Schema::table('artikel', function (Blueprint $table): void {
            if (! Schema::hasColumn('artikel', 'penulis_nama')) {
                $table->string('penulis_nama', 100)->nullable();
            }
            if (! Schema::hasColumn('artikel', 'penulis_jabatan')) {
                $table->string('penulis_jabatan', 100)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('artikel')) {
            return;
        }

        $kolom = array_values(array_filter(
            ['penulis_nama', 'penulis_jabatan'],
            fn (string $nama): bool => Schema::hasColumn('artikel', $nama),
        ));
        if ($kolom !== []) {
            Schema::table('artikel', function (Blueprint $table) use ($kolom): void {
                $table->dropColumn($kolom);
            });
        }
    }
};
