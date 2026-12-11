<?php

namespace App\Http\Controllers\Publik;

use App\Http\Controllers\Controller;
use App\Models\PengaturanDesa;
use App\Models\PerangkatDesa;
use App\Support\FotoKonten;
use App\Support\SeoPublik;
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
     * terpasang), URL logo, kunci halaman aktif untuk
     * aria-current pada navigasi, breadcrumb halaman dalam
     * (kosong di beranda), dan blok JSON-LD SEO. BreadcrumbList
     * dibangun dari jejak breadcrumb yang sama dengan tampilan;
     * blok tambahan (Article, WebSite) diteruskan controller.
     *
     * @param  list<array{nama: string, url: string}>  $remahTambahan
     * @param  list<array<string, mixed>>  $jsonLdTambahan
     * @return array<string, mixed>
     */
    protected function dataLayout(
        string $halamanAktif,
        array $remahTambahan = [],
        array $jsonLdTambahan = [],
    ): array {
        // Hanya field identitas/kontak publik yang dimuat; kolom
        // internal (pola nomor surat, kode desa, versi terpasang)
        // tidak pernah sampai ke view publik.
        $desa = PengaturanDesa::query()->first([
            'nama_desa', 'kecamatan', 'kabupaten', 'provinsi',
            'alamat', 'telepon', 'email', 'kode_pos', 'jam_layanan',
            'logo_path', 'nama_kepala_desa', 'sambutan_kepala_desa',
            'foto_sampul_beranda_path',
        ]);

        // Kepala desa yang masa jabatannya sudah lewat tidak
        // tampil publik: sambutan dan atribusinya disembunyikan
        // di Beranda dan Profil sampai masa jabatannya
        // diperpanjang atau datanya dinonaktifkan. Isi pengaturan
        // tidak dihapus, hanya salinan untuk view yang dikosongkan.
        $sambutanDisembunyikan = $desa !== null
            && PerangkatDesa::kepalaDesaMasaLewat() !== null;
        if ($sambutanDisembunyikan) {
            $desa = clone $desa;
            $desa->nama_kepala_desa = null;
            $desa->sambutan_kepala_desa = null;
        }

        $remah = SeoPublik::remah($halamanAktif, $remahTambahan);
        $jsonLd = array_values(array_filter([
            SeoPublik::breadcrumbList($remah),
            ...$jsonLdTambahan,
        ]));

        return [
            'desa' => $desa,
            'sambutan_kepala_disembunyikan' => $sambutanDisembunyikan,
            'logo_url' => FotoKonten::url($desa?->logo_path),
            'halaman_aktif' => $halamanAktif,
            'remah_roti' => $remah,
            'json_ld' => $jsonLd,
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
