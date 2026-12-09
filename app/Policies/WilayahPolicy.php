<?php

namespace App\Policies;

use App\Models\User;

/**
 * Izin modul wilayah (pola wilayah.aksi dari KatalogIzin).
 * Admin lolos semua lewat Gate::before.
 */
class WilayahPolicy
{
    public function lihat(User $user): bool
    {
        return $user->punyaIzin('wilayah.lihat');
    }

    public function tambah(User $user): bool
    {
        return $user->punyaIzin('wilayah.tambah');
    }

    public function ubah(User $user): bool
    {
        return $user->punyaIzin('wilayah.ubah');
    }

    public function hapus(User $user): bool
    {
        return $user->punyaIzin('wilayah.hapus');
    }

    public function ekspor(User $user): bool
    {
        return $user->punyaIzin('wilayah.ekspor');
    }

    public function import(User $user): bool
    {
        return $user->punyaIzin('wilayah.import');
    }
}
