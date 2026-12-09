<?php

namespace App\Http\Controllers\Publik;

use App\Http\Controllers\Controller;
use App\Models\PengaturanDesa;
use App\Support\FotoKonten;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Dasar halaman publik website desa (fase 3): identitas desa untuk
 * header/footer layout bersama. Hanya field identitas dan kontak
 * kantor desa yang diteruskan ke view; data warga tidak pernah
 * lewat jalur ini.
 */
abstract class KontrolerPublik extends Controller
{
    /**
     * Data layout publik: pengaturan desa (boleh null sebelum
     * terpasang), URL logo, dan kunci halaman aktif untuk
     * aria-current pada navigasi.
     *
     * @return array<string, mixed>
     */
    protected function dataLayout(string $halamanAktif): array
    {
        // Hanya field identitas/kontak publik yang dimuat; kolom
        // internal (pola nomor surat, kode desa, versi terpasang)
        // tidak pernah sampai ke view publik.
        $desa = PengaturanDesa::query()->first([
            'nama_desa', 'kecamatan', 'kabupaten', 'provinsi',
            'alamat', 'telepon', 'email', 'kode_pos', 'jam_layanan',
            'logo_path', 'nama_kepala_desa', 'sambutan_kepala_desa',
            'foto_sampul_beranda_path',
        ]);

        return [
            'desa' => $desa,
            'logo_url' => FotoKonten::url($desa?->logo_path),
            'halaman_aktif' => $halamanAktif,
        ];
    }

    /**
     * Halaman pagination di luar jangkauan (mis. ?page=99 padahal
     * hanya ada satu halaman) dialihkan ke halaman terakhir,
     * bukan ditampilkan sebagai daftar kosong yang mengaku belum
     * ada isi. Query lain (kategori) dipertahankan paginator.
     *
     * @param  LengthAwarePaginator<int, mixed>  $paginator
     */
    protected function pastikanHalamanDalamJangkauan(
        LengthAwarePaginator $paginator,
    ): void {
        if ($paginator->currentPage() > $paginator->lastPage()) {
            throw new HttpResponseException(
                redirect($paginator->url($paginator->lastPage()))
            );
        }
    }
}
