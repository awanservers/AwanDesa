<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indeks halaman Log Aktivitas (v0.4.2): daftar modul dan pengguna
 * membaca DISTINCT aksi/username, saring pengguna diurutkan waktu
 * terbaru. Tanpa indeks ketiganya memindai seluruh audit_log
 * (terukur 238 ms pada 100 ribu baris).
 */
return new class extends Migration
{
    /** @var array<string, list<string>> nama indeks => kolom */
    private const INDEKS = [
        'audit_log_aksi_index' => ['aksi'],
        'audit_log_username_index' => ['username'],
        'audit_log_username_created_at_index' => ['username', 'created_at'],
    ];

    public function up(): void
    {
        foreach (self::INDEKS as $nama => $kolom) {
            if (! Schema::hasIndex('audit_log', $nama)) {
                Schema::table('audit_log', function (Blueprint $table) use ($kolom, $nama): void {
                    $table->index($kolom, $nama);
                });
            }
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::INDEKS) as $nama) {
            if (Schema::hasIndex('audit_log', $nama)) {
                Schema::table('audit_log', function (Blueprint $table) use ($nama): void {
                    $table->dropIndex($nama);
                });
            }
        }
    }
};
