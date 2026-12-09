<?php

namespace App\Http\Controllers\Publik;

use Illuminate\View\View;

/**
 * Kontak publik (fase 3 task 7): alamat, telepon, email, dan jam
 * layanan kantor desa — masing-masing hanya tampil bila operator
 * mengisinya. Tautan peta adalah pencarian alamat Google Maps
 * biasa (tanpa kunci API), hanya bila ada alamat/wilayah untuk
 * dicari.
 */
class KontakController extends KontrolerPublik
{
    public function __invoke(): View
    {
        $layout = $this->dataLayout('kontak');
        $desa = $layout['desa'];

        $wilayah = collect([
            $desa?->kecamatan ? 'Kecamatan '.$desa->kecamatan : null,
            $desa?->kabupaten,
            $desa?->provinsi,
        ])->filter()->implode(', ');

        $alamatLengkap = collect([
            $desa?->alamat,
            $wilayah !== '' ? $wilayah : null,
            $desa?->kode_pos,
        ])->filter()->implode(', ');

        $pencarianPeta = collect([
            $desa?->nama_desa ? 'Kantor Desa '.$desa->nama_desa : null,
            $alamatLengkap !== '' ? $alamatLengkap : null,
        ])->filter()->implode(', ');

        return view('publik.kontak', [
            ...$layout,
            'alamat_lengkap' => $alamatLengkap !== '' ? $alamatLengkap : null,
            'telepon' => $desa?->telepon,
            'telepon_tautan' => $desa?->telepon
                ? preg_replace('/[^0-9+]/', '', $desa->telepon)
                : null,
            'email' => $desa?->email,
            'jam_layanan' => $desa?->jam_layanan,
            // Tanpa alamat/wilayah, pencarian peta hanya menebak
            // nama desa; lebih jujur tidak menampilkannya.
            'tautan_peta' => $alamatLengkap !== ''
                ? 'https://www.google.com/maps/search/?api=1&query='
                    .urlencode($pencarianPeta)
                : null,
        ]);
    }
}
