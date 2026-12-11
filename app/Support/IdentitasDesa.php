<?php

namespace App\Support;

use App\Models\PengaturanDesa;

/**
 * Identitas desa untuk aplikasi Android (kontrak §2.1):
 * satu-satunya data Pengaturan Desa yang diterima app, dipakai
 * layar login, balasan login, dan profil. Tanpa data
 * penduduk/akun dan tanpa secret.
 */
class IdentitasDesa
{
    /** @return array<string, mixed> */
    public static function data(): array
    {
        // Sengaja query biasa, bukan PengaturanDesa::current():
        // endpoint publik tidak boleh membuat baris pengaturan
        // sebagai efek samping sebelum desa terpasang.
        $desa = PengaturanDesa::query()->first();

        return [
            'nama_desa' => $desa?->nama_desa,
            'kecamatan' => $desa?->kecamatan,
            'kabupaten' => $desa?->kabupaten,
            'provinsi' => $desa?->provinsi,
            'logo_url' => FotoKonten::url($desa?->logo_path),
            'versi_webapp' => VersiApp::terpasang(),
            'versi_api' => (string) config('awandesa.api_versi', 'v1'),
            'versi_app_minimum' => (string) config('awandesa.api_versi_app_minimum', '0.1.0'),
        ];
    }
}
