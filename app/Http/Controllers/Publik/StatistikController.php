<?php

namespace App\Http\Controllers\Publik;

use App\Models\Dusun;
use App\Models\Keluarga;
use App\Models\Penduduk;
use App\Models\Rt;
use App\Models\Rw;
use App\Services\StatistikService;
use App\Support\WaktuSurat;
use Illuminate\View\View;

/**
 * Statistik publik (fase 3 task 7): angka gabungan penduduk aktif
 * saja — total, per dusun, jenis kelamin, kelompok umur. Semua
 * dari agregasi StatistikService (GROUP BY); baris penduduk tidak
 * pernah dimuat, jadi tidak ada nama/NIK/tanggal lahir warga yang
 * bisa bocor ke halaman ini. Kategori sensitif panel (agama,
 * pekerjaan, dst) sengaja tidak diteruskan.
 */
class StatistikController extends KontrolerPublik
{
    public function __invoke(StatistikService $statistik): View
    {
        // Kelompok umur dihitung per tanggal Jakarta hari ini.
        $acuan = WaktuSurat::keJakarta(now())->startOfDay();
        $total = Penduduk::aktif()->count();

        $perDusun = $statistik->perKategori('wilayah', $acuan);
        // Penduduk aktif tanpa dusun tidak boleh lenyap dari total.
        $sisa = $total - array_sum(array_column($perDusun, 'jumlah'));
        if ($sisa > 0) {
            $perDusun[] = [
                'id' => 'belum-terisi',
                'label' => 'Belum terisi dusun',
                'jumlah' => $sisa,
                'persen' => $total > 0 ? round($sisa * 100 / $total, 1) : 0.0,
            ];
        }

        return view('publik.statistik', [
            ...$this->dataLayout('statistik'),
            'total_penduduk' => $total,
            'total_keluarga' => Keluarga::query()->count(),
            'jumlah_dusun' => Dusun::query()->count(),
            'jumlah_rw' => Rw::query()->count(),
            'jumlah_rt' => Rt::query()->count(),
            'per_dusun' => $perDusun,
            'per_jenis_kelamin' => $statistik->perKategori('jenis_kelamin', $acuan),
            'per_umur' => $statistik->perKategori('umur', $acuan),
        ]);
    }
}
