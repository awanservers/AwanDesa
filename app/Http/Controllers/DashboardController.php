<?php

namespace App\Http\Controllers;

use App\Models\PengaturanDesa;
use App\Models\User;
use App\Services\StatistikService;
use App\Support\RingkasanBeranda;
use App\Support\WaktuSurat;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Beranda aplikasi. Pemegang izin statistik.lihat melihat dashboard
 * ringkasan desa; pengguna lain melihat beranda biasa. Keduanya
 * mendapat ringkasan modul sesuai izinnya (pengaduan, inventaris)
 * dan tombol aksi cepat sesuai izinnya, jadi tiap operator
 * langsung melihat angka pekerjaannya, bukan pesan generik.
 * Tanggal dan jam beranda berjalan dalam Asia/Jakarta. Arsip surat diakses
 * dari menu Layanan Surat.
 */
class DashboardController extends Controller
{
    public function index(Request $request, StatistikService $statistik): Response
    {
        $user = $request->user();
        $bersama = [
            'izin' => $this->izin($user),
            'modul' => RingkasanBeranda::modul($user),
            'waktu_server' => WaktuSurat::sekarang()->toIso8601String(),
        ];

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
            'pengaduan_lihat' => $user->can('pengaduan.lihat'),
            'inventaris_lihat' => $user->can('inventaris.lihat'),
        ];
    }
}
