<?php

namespace App\Policies;

use App\Models\User;

/**
 * Izin modul backup (pola backup.aksi dari KatalogIzin).
 * Admin lolos semua lewat Gate::before.
 */
class BackupPolicy
{
    public function lihat(User $user): bool
    {
        return $user->punyaIzin('backup.lihat');
    }

    public function buat(User $user): bool
    {
        return $user->punyaIzin('backup.buat');
    }

    public function unduh(User $user): bool
    {
        return $user->punyaIzin('backup.unduh');
    }

    public function pulihkan(User $user): bool
    {
        return $user->punyaIzin('backup.pulihkan');
    }

    public function hapus(User $user): bool
    {
        return $user->punyaIzin('backup.hapus');
    }
}
