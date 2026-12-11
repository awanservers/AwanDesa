<?php

namespace App\Support;

use App\Models\User;

/**
 * Izin API aplikasi Android (kontrak §1, §2.2): dicek per
 * permintaan dari akun pemilik token saat itu juga, mengikuti
 * katalog izin dan gate panel yang sama. Abilities token
 * Sanctum sengaja tidak dipakai agar perubahan peran/izin di
 * panel web berlaku pada permintaan berikutnya tanpa login
 * ulang.
 *
 * Hanya izin modul scope app yang ditawarkan ke app. Modul
 * web-saja (kategori, pengaturan, akun, backup, update) tidak
 * punya endpoint API; wilayah dan perangkat hanya baca info;
 * import Excel penduduk hanya di web.
 */
class IzinApi
{
    /**
     * Modul scope app => aksi yang ditawarkan ke app.
     * null berarti semua aksi katalog modul itu.
     *
     * @var array<string, list<string>|null>
     */
    public const SCOPE = [
        'penduduk' => ['lihat', 'tambah', 'ubah', 'hapus', 'ekspor'],
        'keluarga' => null,
        'wilayah' => ['lihat'],
        'perangkat' => ['lihat'],
        'statistik' => ['lihat'],
        'surat' => null,
        'konten' => null,
        'pengaduan' => null,
        'inventaris' => null,
    ];

    /** Izin ini termasuk scope app? */
    public static function dalamScope(string $izin): bool
    {
        [$modul, $aksi] = array_pad(explode('.', $izin, 2), 2, '');

        if (! array_key_exists($modul, self::SCOPE)) {
            return false;
        }

        $aksiScope = self::SCOPE[$modul]
            ?? array_keys(KatalogIzin::MODUL[$modul]['aksi']);

        return in_array($aksi, $aksiScope, true);
    }

    /**
     * Izin efektif akun untuk app: izin efektif panel yang
     * disaring ke scope app. Relasi peran/izin dimuat ulang agar
     * perubahan di panel web langsung terbaca.
     *
     * @return list<string>
     */
    public static function izinEfektif(User $user): array
    {
        $user->load(['roles.permissions', 'permissions']);

        return array_values(array_filter(
            $user->izinEfektif(),
            fn (string $izin): bool => self::dalamScope($izin),
        ));
    }

    /** Akun memegang izin scope app ini saat ini juga? */
    public static function punya(User $user, string $izin): bool
    {
        return self::dalamScope($izin)
            && in_array($izin, self::izinEfektif($user), true);
    }

    /**
     * Wajibkan izin scope app; ditolak 403 kode izin_ditolak
     * (kontrak §3) bila akun tidak memegangnya.
     */
    public static function wajib(User $user, string $izin): void
    {
        if (! self::punya($user, $izin)) {
            throw new GalatApi(
                'Akun Anda tidak punya izin untuk tindakan ini.',
                'izin_ditolak',
                403,
            );
        }
    }
}
