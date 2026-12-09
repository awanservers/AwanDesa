<?php

use App\Support\FotoPenduduk;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    /**
     * Foto penduduk versi awal sempat tersimpan di disk publik.
     * Sapuan ini memindahkannya ke disk privat dan membuang EXIF
     * secara otomatis saat pembaruan; kegagalan per berkas tidak
     * menggagalkan migrasi dan dapat diulang lewat perintah
     * penduduk:pindah-foto-privat.
     */
    public function up(): void
    {
        try {
            $hasil = FotoPenduduk::sapuanPublik();
            if ($hasil['gagal'] !== []) {
                Log::warning('Sebagian foto penduduk gagal dipindah ke disk privat.', [
                    'gagal' => $hasil['gagal'],
                ]);
            }
        } catch (Throwable $e) {
            Log::warning('Sapuan foto penduduk ke disk privat gagal.', [
                'galat' => $e->getMessage(),
            ]);
        }
    }

    public function down(): void
    {
        // Sengaja tidak mengembalikan foto ke disk publik.
    }
};
