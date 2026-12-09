<?php

namespace App\Services;

/** Ringkasan pratinjau import: belum ada data yang ditulis. */
class HasilPratinjauImport
{
    /**
     * @param  list<array{baris: int, pesan: string}>  $kesalahan
     * @param  array<string, string|null>  $pemetaan  field => judul kolom berkas
     * @param  list<string>  $wilayahBaru
     * @param  list<string>  $kategoriBaru
     * @param  list<string>  $peringatan
     */
    public function __construct(
        public int $total = 0,
        public int $baru = 0,
        public int $perbarui = 0,
        public int $dilewati = 0,
        public int $gagal = 0,
        public int $keluargaBaru = 0,
        public array $kesalahan = [],
        public array $pemetaan = [],
        public array $wilayahBaru = [],
        public array $kategoriBaru = [],
        public int $barisTerakhir = 0,
        public array $peringatan = [],
    ) {}
}
