<?php

namespace App\Policies;

use App\Models\User;

/**
 * Izin modul statistik (pola statistik.aksi dari KatalogIzin).
 * Admin lolos semua lewat Gate::before.
 */
class StatistikPolicy
{
    public function lihat(User $user): bool
    {
        return $user->punyaIzin('statistik.lihat');
    }
}
