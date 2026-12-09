<?php

namespace App\Policies;

use App\Models\User;

/**
 * Izin modul update (pola update.aksi dari KatalogIzin).
 * Admin lolos semua lewat Gate::before.
 */
class UpdatePolicy
{
    public function lihat(User $user): bool
    {
        return $user->punyaIzin('update.lihat');
    }

    public function jalankan(User $user): bool
    {
        return $user->punyaIzin('update.jalankan');
    }
}
