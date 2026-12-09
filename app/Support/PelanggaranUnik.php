<?php

namespace App\Support;

use Illuminate\Database\QueryException;

/**
 * Kenali pelanggaran unik lintas database tanpa membocorkan nilai yang
 * bertabrakan ke pesan galat atau log. MySQL 1062 (Duplicate entry);
 * SQLite kode diperluas 2067/1555, sedangkan kode dasar 19 juga
 * dipakai foreign key dan NOT NULL sehingga harus dibedakan dari
 * pesannya.
 */
class PelanggaranUnik
{
    public static function adalah(QueryException $e): bool
    {
        $kodeDriver = (int) ($e->errorInfo[1] ?? 0);
        if (in_array($kodeDriver, [1062, 2067, 1555], true)) {
            return true;
        }
        $pesan = strtolower($e->getMessage());

        return str_contains($pesan, 'unique constraint')
            || str_contains($pesan, 'duplicate entry');
    }
}
