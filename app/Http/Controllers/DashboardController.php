<?php

namespace App\Http\Controllers;

use App\Models\AsetDesa;
use App\Models\PeminjamanAset;
use App\Models\Pengaduan;
use App\Models\PengaturanDesa;
use App\Models\User;
use App\Services\StatistikService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Beranda aplikasi. Pemegang izin statistik.lihat melihat dashboard
 * ringkasan desa; pengguna lain melihat beranda biasa. Keduanya
 * mendapat ringkasan modul sesuai izinnya (pengaduan, inventaris)
 * dan tombol aksi cepat sesuai izinnya, jadi operator Pengaduan
 * dan Inventaris langsung melihat pekerjaannya, bukan pesan
 * generik penduduk/surat (QA akun v0.7.4). Arsip surat diakses
 * dari menu Layanan Surat.
 */
class DashboardController extends Controller
{
    public function index(Request $request, StatistikService $statistik): Response
    {
        $user = $request->user();
        $bersama = ['izin' => $this->izin($user), 'modul' => $this->modul($user)];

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

    /**
     * Ringkasan modul beranda, hanya modul yang izin lihatnya
     * dipegang pengguna; modul lain null dan tidak dibocorkan.
     * Tabel dicek dulu agar beranda tidak error sesudah update
     * berkas sebelum migrasi modul berjalan.
     *
     * @return array{pengaduan: ?array{baru: int, diproses: int, selesai: int}, inventaris: ?array{total_aset: int, total_unit: int, dipinjam: int, terlambat: int}}
     */
    private function modul(User $user): array
    {
        $pengaduan = null;
        if ($user->can('pengaduan.lihat') && Schema::hasTable('pengaduan')) {
            $pengaduan = [
                'baru' => Pengaduan::where('status', Pengaduan::STATUS_BARU)->count(),
                'diproses' => Pengaduan::where('status', Pengaduan::STATUS_DIPROSES)->count(),
                'selesai' => Pengaduan::where('status', Pengaduan::STATUS_SELESAI)->count(),
            ];
        }

        $inventaris = null;
        if ($user->can('inventaris.lihat') && Schema::hasTable('aset_desa')) {
            $aktif = AsetDesa::aktif();
            $inventaris = [
                'total_aset' => (clone $aktif)->count(),
                'total_unit' => (int) (clone $aktif)->sum('jumlah'),
                'dipinjam' => 0,
                'terlambat' => 0,
            ];
            if (Schema::hasTable('peminjaman_aset')) {
                $pinjam = PeminjamanAset::aktif();
                $inventaris['dipinjam'] = (int) (clone $pinjam)->sum('jumlah');
                $inventaris['terlambat'] = (clone $pinjam)
                    ->whereDate('tanggal_rencana_kembali', '<', now('Asia/Jakarta')->toDateString())
                    ->count();
            }
        }

        return ['pengaduan' => $pengaduan, 'inventaris' => $inventaris];
    }
}
