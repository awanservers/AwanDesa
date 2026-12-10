<?php

namespace App\Policies;

use App\Models\User;

/**
 * Izin modul kategori master (pola kategori.aksi dari
 * KatalogIzin). Terpisah dari pengaturan agar Operator Website
 * tidak ikut membuka data master penduduk. Admin lolos semua
 * lewat Gate::before.
 */
class KategoriPolicy
{
    public function lihat(User $user): bool
    {
        return $user->punyaIzin('kategori.lihat');
    }

    public function ubah(User $user): bool
    {
        return $user->punyaIzin('kategori.ubah');
    }
}
