<?php

namespace App\Policies;

use App\Models\User;

/**
 * Izin modul akun (pola akun.aksi dari KatalogIzin).
 * Admin lolos semua lewat Gate::before.
 */
class AkunPolicy
{
    public function lihat(User $user): bool
    {
        return $user->punyaIzin('akun.lihat');
    }

    public function tambah(User $user): bool
    {
        return $user->punyaIzin('akun.tambah');
    }

    public function ubah(User $user): bool
    {
        return $user->punyaIzin('akun.ubah');
    }

    public function hapus(User $user): bool
    {
        return $user->punyaIzin('akun.hapus');
    }
}
