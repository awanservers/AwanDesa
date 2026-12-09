<?php

namespace App\Policies;

use App\Models\User;

/**
 * Izin modul surat (pola surat.aksi dari KatalogIzin).
 * Admin lolos semua lewat Gate::before.
 */
class SuratPolicy
{
    public function lihat(User $user): bool
    {
        return $user->punyaIzin('surat.lihat');
    }

    public function tambah(User $user): bool
    {
        return $user->punyaIzin('surat.tambah');
    }

    public function ubah(User $user): bool
    {
        return $user->punyaIzin('surat.ubah');
    }

    public function hapus(User $user): bool
    {
        return $user->punyaIzin('surat.hapus');
    }

    public function ekspor(User $user): bool
    {
        return $user->punyaIzin('surat.ekspor');
    }
}
