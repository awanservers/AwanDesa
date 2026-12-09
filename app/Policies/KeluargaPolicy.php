<?php

namespace App\Policies;

use App\Models\User;

/**
 * Izin modul keluarga (pola keluarga.aksi dari KatalogIzin).
 * Admin lolos semua lewat Gate::before.
 */
class KeluargaPolicy
{
    public function lihat(User $user): bool
    {
        return $user->punyaIzin('keluarga.lihat');
    }

    public function tambah(User $user): bool
    {
        return $user->punyaIzin('keluarga.tambah');
    }

    public function ubah(User $user): bool
    {
        return $user->punyaIzin('keluarga.ubah');
    }

    public function hapus(User $user): bool
    {
        return $user->punyaIzin('keluarga.hapus');
    }

    public function ekspor(User $user): bool
    {
        return $user->punyaIzin('keluarga.ekspor');
    }

    public function import(User $user): bool
    {
        return $user->punyaIzin('keluarga.import');
    }
}
