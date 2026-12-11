<?php

namespace App\Http\Middleware;

use App\Models\Pengaduan;
use App\Support\NotifikasiPanel;
use App\Support\VersiApp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $user?->loadMissing(['roles.permissions', 'permissions']);

        return [
            ...parent::share($request),
            'auth' => [
                // Hanya kolom aman untuk menu/tampilan; kata sandi dan
                // token tidak pernah dibagikan ke frontend.
                'user' => $user === null ? null : [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'tema' => $user->tema ?? 'light',
                    'peran' => $user->peran(),
                    'izin' => $user->izinEfektif(),
                ],
            ],
            'flash' => [
                'status' => $request->session()->get('status'),
            ],
            // Badge menu Pengaduan: jumlah pengaduan baru, hanya
            // untuk pemegang pengaduan.lihat (admin termasuk).
            // Null berarti menu/badge tidak tampil dan hitungannya
            // tidak dibocorkan. Tabel dicek dulu agar halaman panel
            // tidak error sesudah update berkas sebelum migrasi
            // pengaduan berjalan.
            'pengaduan_baru' => $user !== null
                && $user->punyaIzin('pengaduan.lihat')
                && Schema::hasTable('pengaduan')
                    ? Pengaduan::baru()->count()
                    : null,
            // Nomor versi tampil di panel agar operator dan admin
            // tahu persis rilis yang berjalan saat meminta bantuan.
            'versi_app' => VersiApp::terpasang(),
            // Lonceng notifikasi bar atas: pengaduan baru, aset
            // terlambat, update tersedia; sesuai izin pengguna.
            'notifikasi' => NotifikasiPanel::untuk($user),
        ];
    }
}
