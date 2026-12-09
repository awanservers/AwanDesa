<?php

namespace App\Support;

use App\Models\Penduduk;
use App\Models\PerangkatDesa;
use App\Models\User;

/**
 * Invariant tautan perangkat dari sisi sebaliknya: perangkat aktif
 * hanya tertaut ke penduduk aktif dan akun aktif. Bila penduduk
 * meninggal, pindah keluar, atau dihapus, atau akun dinonaktifkan,
 * tautan perangkat aktif dilepas dalam transaksi yang sama dan
 * tercatat eksplisit di audit log; catatan jabatan dan riwayat
 * nonaktif tidak berubah.
 */
class TautanPerangkat
{
    /** Lepas tautan penduduk dari perangkat aktif; kembalikan jumlahnya. */
    public static function lepasPenduduk(
        ?User $actor,
        Penduduk $penduduk,
        string $alasan,
    ): int {
        $daftar = PerangkatDesa::query()->aktif()
            ->where('penduduk_id', $penduduk->id)
            ->orderBy('id')->lockForUpdate()->get();

        foreach ($daftar as $perangkat) {
            $perangkat->penduduk_id = null;
            $perangkat->versi = $perangkat->versi + 1;
            $perangkat->save();
            if ($actor !== null) {
                Audit::catat($actor, 'perangkat_diubah', $perangkat, [
                    'penduduk' => [$penduduk->nama, null],
                    'alasan_tautan_dilepas' => [null, $alasan],
                ]);
            }
        }

        return $daftar->count();
    }

    /** Lepas tautan akun dari perangkat aktif; kembalikan jumlahnya. */
    public static function lepasAkun(
        ?User $actor,
        User $akun,
        string $alasan,
    ): int {
        $daftar = PerangkatDesa::query()->aktif()
            ->where('user_id', $akun->id)
            ->orderBy('id')->lockForUpdate()->get();

        foreach ($daftar as $perangkat) {
            $perangkat->user_id = null;
            $perangkat->versi = $perangkat->versi + 1;
            $perangkat->save();
            if ($actor !== null) {
                Audit::catat($actor, 'perangkat_diubah', $perangkat, [
                    'akun' => [$akun->username, null],
                    'alasan_tautan_dilepas' => [null, $alasan],
                ]);
            }
        }

        return $daftar->count();
    }
}
