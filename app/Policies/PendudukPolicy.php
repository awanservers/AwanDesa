<?php

namespace App\Policies;

use App\Models\User;

/**
 * Izin modul penduduk (pola penduduk.aksi dari KatalogIzin).
 * Admin lolos semua lewat Gate::before.
 */
class PendudukPolicy
{
    public function lihat(User $user): bool
    {
        return $user->punyaIzin('penduduk.lihat');
    }

    public function tambah(User $user): bool
    {
        return $user->punyaIzin('penduduk.tambah');
    }

    public function ubah(User $user): bool
    {
        return $user->punyaIzin('penduduk.ubah');
    }

    public function hapus(User $user): bool
    {
        return $user->punyaIzin('penduduk.hapus');
    }

    public function ekspor(User $user): bool
    {
        return $user->punyaIzin('penduduk.ekspor');
    }

    public function import(User $user): bool
    {
        return $user->punyaIzin('penduduk.import');
    }
}
