<?php

namespace App\Policies;

use App\Models\User;

/**
 * Izin modul inventaris aset desa (pola inventaris.aksi dari
 * KatalogIzin). Admin lolos semua lewat Gate::before.
 */
class InventarisPolicy
{
    public function lihat(User $user): bool
    {
        return $user->punyaIzin('inventaris.lihat');
    }

    public function tambah(User $user): bool
    {
        return $user->punyaIzin('inventaris.tambah');
    }

    public function ubah(User $user): bool
    {
        return $user->punyaIzin('inventaris.ubah');
    }

    public function hapus(User $user): bool
    {
        return $user->punyaIzin('inventaris.hapus');
    }

    public function ekspor(User $user): bool
    {
        return $user->punyaIzin('inventaris.ekspor');
    }
}
