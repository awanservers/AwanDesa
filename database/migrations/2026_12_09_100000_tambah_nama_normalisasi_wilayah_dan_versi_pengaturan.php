<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nama ternormalisasi (trim + huruf kecil) dengan indeks unik
        // per induk: duplikat beda huruf ditolak database sendiri,
        // termasuk race dua penyimpanan bersamaan, sama di MySQL dan
        // SQLite. Kolom boleh kosong agar penyisipan mentah di luar
        // model tidak saling bertabrakan; model selalu mengisinya.
        foreach (['dusun', 'rw', 'rt'] as $tabel) {
            Schema::table($tabel, function (Blueprint $table): void {
                $table->string('nama_normalisasi')->nullable();
            });

            DB::table($tabel)->orderBy('id')->chunkById(500, function ($baris) use ($tabel): void {
                foreach ($baris as $item) {
                    DB::table($tabel)->where('id', $item->id)->update([
                        'nama_normalisasi' => mb_strtolower(trim((string) $item->nama)),
                    ]);
                }
            });
        }

        Schema::table('dusun', function (Blueprint $table): void {
            $table->unique('nama_normalisasi');
        });
        Schema::table('rw', function (Blueprint $table): void {
            $table->unique(['dusun_id', 'nama_normalisasi']);
        });
        Schema::table('rt', function (Blueprint $table): void {
            $table->unique(['rw_id', 'nama_normalisasi']);
        });

        // Versi monotonik pengaturan desa untuk cek simpan basi;
        // updated_at berpresisi detik tidak cukup membedakan dua
        // penyimpanan dalam detik yang sama.
        Schema::table('pengaturan_desa', function (Blueprint $table): void {
            $table->unsignedInteger('versi')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('pengaturan_desa', function (Blueprint $table): void {
            $table->dropColumn('versi');
        });
        Schema::table('rt', function (Blueprint $table): void {
            $table->dropUnique(['rw_id', 'nama_normalisasi']);
            $table->dropColumn('nama_normalisasi');
        });
        Schema::table('rw', function (Blueprint $table): void {
            $table->dropUnique(['dusun_id', 'nama_normalisasi']);
            $table->dropColumn('nama_normalisasi');
        });
        Schema::table('dusun', function (Blueprint $table): void {
            $table->dropUnique(['nama_normalisasi']);
            $table->dropColumn('nama_normalisasi');
        });
    }
};
