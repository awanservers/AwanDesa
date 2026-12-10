<?php

namespace App\Http\Controllers;

use App\Models\PengaturanDesa;
use App\Models\User;
use App\Services\StatistikService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Beranda aplikasi. Pemegang izin statistik.lihat melihat dashboard
 * ringkasan desa; pengguna lain melihat beranda biasa tanpa angka
 * statistik apa pun. Keduanya mendapat tombol aksi cepat sesuai
 * izinnya. Arsip surat diakses dari menu Layanan Surat.
 */
class DashboardController extends Controller
{
    public function index(Request $request, StatistikService $statistik): Response
    {
        $user = $request->user();
        $bersama = ['izin' => $this->izin($user)];

        if (! $user->can('statistik.lihat')) {
            return Inertia::render('Beranda', $bersama);
        }

        $desa = PengaturanDesa::query()->first();

        return Inertia::render('Dashboard', [
            ...$bersama,
            'ringkasan' => $statistik->ringkasan(),
            'nama_desa' => $desa?->nama_desa,
        ]);
    }

    /** @return array<string, bool> */
    private function izin(User $user): array
    {
        return [
            'penduduk_tambah' => $user->can('penduduk.tambah'),
            'keluarga_lihat' => $user->can('keluarga.lihat'),
            'penduduk_lihat' => $user->can('penduduk.lihat'),
            'surat_tambah' => $user->can('surat.tambah'),
            'surat_lihat' => $user->can('surat.lihat'),
        ];
    }
}
