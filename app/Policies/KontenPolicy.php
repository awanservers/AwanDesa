<?php

namespace App\Policies;

use App\Models\User;

/**
 * Izin modul konten (pola konten.aksi dari KatalogIzin).
 * Admin lolos semua lewat Gate::before.
 */
class KontenPolicy
{
    public function lihat(User $user): bool
    {
        return $user->punyaIzin('konten.lihat');
    }

    public function tambah(User $user): bool
    {
        return $user->punyaIzin('konten.tambah');
    }

    public function ubah(User $user): bool
    {
        return $user->punyaIzin('konten.ubah');
    }

    public function hapus(User $user): bool
    {
        return $user->punyaIzin('konten.hapus');
    }
}
