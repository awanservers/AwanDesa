<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Tulis public/robots.txt kanonis untuk instalasi lama (fase 3
 * task 7, perbaikan review).
 *
 * Berkas statis di repo sudah melarang /admin dan kawan-kawan,
 * tetapi robots.txt tidak masuk paket update: path-nya di luar
 * daftar izinkan UpdateService, dan server lama menolak paket
 * yang memuat path tak diizinkan. Tanpa migrasi ini instalasi
 * lama tetap memakai robots lama yang mengizinkan semua.
 * database/migrations/ masuk paket, dan update menjalankan
 * migrate, jadi penulisan dilakukan di sini.
 *
 * Best-effort: hanya menulis bila isi berbeda, dan kegagalan
 * tulis (folder public tidak bisa ditulis dsb.) tidak
 * menggagalkan migrasi/update — robots yang belum terbarui
 * tidak sebanding dengan update yang batal dan ter-rollback.
 */
return new class extends Migration
{
    public function up(): void
    {
        try {
            $kanonis = <<<'TXT'
                User-agent: *
                Allow: /
                Disallow: /admin
                Disallow: /login
                Disallow: /pemulihan-admin
                Disallow: /install
                Disallow: /verifikasi/
                TXT."\n";

            $tujuan = base_path('public/robots.txt');
            $sekarang = is_file($tujuan) ? @file_get_contents($tujuan) : null;
            if ($sekarang === $kanonis) {
                return;
            }

            @file_put_contents($tujuan, $kanonis);
        } catch (Throwable) {
            // Best-effort: lihat catatan kelas di atas.
        }
    }

    public function down(): void
    {
        // Satu arah: mengembalikan robots yang mengizinkan /admin
        // tidak masuk akal.
    }
};
