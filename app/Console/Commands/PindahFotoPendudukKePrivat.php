<?php

namespace App\Console\Commands;

use App\Support\FotoPenduduk;
use Illuminate\Console\Command;

/**
 * Sapuan proaktif foto penduduk lama di disk publik: dipindah ke disk
 * privat dengan encode ulang (EXIF dibuang), berkas publik dihapus
 * setelah berhasil. Idempoten dan aman dijalankan berulang, misalnya
 * setelah pembaruan aplikasi.
 */
class PindahFotoPendudukKePrivat extends Command
{
    protected $signature = 'penduduk:pindah-foto-privat';

    protected $description = 'Pindahkan foto penduduk dari disk publik ke disk privat dan buang metadata EXIF';

    public function handle(): int
    {
        $hasil = FotoPenduduk::sapuanPublik();

        $this->info("Foto dipindah/dibersihkan: {$hasil['dipindah']}");
        foreach ($hasil['gagal'] as $path) {
            $this->error("Gagal memproses: {$path}");
        }

        return $hasil['gagal'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
