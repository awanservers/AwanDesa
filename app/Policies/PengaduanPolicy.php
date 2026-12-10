<?php

namespace App\Policies;

use App\Models\User;

/**
 * Izin modul pengaduan (pola pengaduan.aksi dari KatalogIzin).
 * Admin lolos semua lewat Gate::before.
 */
class PengaduanPolicy
{
    public function lihat(User $user): bool
    {
        return $user->punyaIzin('pengaduan.lihat');
    }

    public function ubah(User $user): bool
    {
        return $user->punyaIzin('pengaduan.ubah');
    }

    public function hapus(User $user): bool
    {
        return $user->punyaIzin('pengaduan.hapus');
    }
}
