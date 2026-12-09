<?php

namespace App\Http\Controllers;

use App\Models\PengaturanDesa;
use App\Services\StatistikService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Beranda aplikasi. Pemegang izin statistik.lihat melihat dashboard
 * ringkasan desa; pengguna lain melihat beranda biasa tanpa angka
 * statistik apa pun.
 */
class DashboardController extends Controller
{
    public function index(Request $request, StatistikService $statistik): Response
    {
        $user = $request->user();

        if (! $user->can('statistik.lihat')) {
            return Inertia::render('Beranda');
        }

        $desa = PengaturanDesa::query()->first();

        return Inertia::render('Dashboard', [
            'ringkasan' => $statistik->ringkasan(),
            'nama_desa' => $desa?->nama_desa,
            'izin' => [
                'penduduk_tambah' => $user->can('penduduk.tambah'),
                'keluarga_lihat' => $user->can('keluarga.lihat'),
                'penduduk_lihat' => $user->can('penduduk.lihat'),
            ],
        ]);
    }
}
