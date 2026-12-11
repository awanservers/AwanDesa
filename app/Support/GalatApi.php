<?php

namespace App\Support;

use RuntimeException;

/**
 * Error API yang disengaja controller/service (kontrak §3):
 * pesan bahasa manusia siap tampil, kode stabil untuk logika
 * app, dan status HTTP-nya. Dirender menjadi amplop error oleh
 * bootstrap/app.php khusus rute api/*.
 *
 * Contoh: throw new GalatApi('Nomor KK sudah dipakai keluarga
 * lain.', 'kk_sudah_dipakai', 409);
 */
class GalatApi extends RuntimeException
{
    /**
     * @param  array<string, list<string>>|null  $errors  per kolom, hanya 422
     */
    public function __construct(
        string $pesan,
        public readonly string $kode,
        public readonly int $status = 422,
        public readonly ?array $errors = null,
    ) {
        parent::__construct($pesan);
    }
}
