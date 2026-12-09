<?php

namespace App\Policies;

use App\Models\User;

/**
 * Izin modul pengaturan (pola pengaturan.aksi dari KatalogIzin).
 * Admin lolos semua lewat Gate::before.
 */
class PengaturanPolicy
{
    public function lihat(User $user): bool
    {
        return $user->punyaIzin('pengaturan.lihat');
    }

    public function ubah(User $user): bool
    {
        return $user->punyaIzin('pengaturan.ubah');
    }
}
