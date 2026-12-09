<?php

namespace App\Policies;

use App\Models\User;

/**
 * Izin modul perangkat (pola perangkat.aksi dari KatalogIzin).
 * Admin lolos semua lewat Gate::before.
 */
class PerangkatPolicy
{
    public function lihat(User $user): bool
    {
        return $user->punyaIzin('perangkat.lihat');
    }

    public function tambah(User $user): bool
    {
        return $user->punyaIzin('perangkat.tambah');
    }

    public function ubah(User $user): bool
    {
        return $user->punyaIzin('perangkat.ubah');
    }

    public function hapus(User $user): bool
    {
        return $user->punyaIzin('perangkat.hapus');
    }

    public function ekspor(User $user): bool
    {
        return $user->punyaIzin('perangkat.ekspor');
    }

    public function import(User $user): bool
    {
        return $user->punyaIzin('perangkat.import');
    }
}
