<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\StatistikService;
use App\Support\IzinApi;
use App\Support\NotifikasiPanel;
use App\Support\ResponsApi;
use App\Support\RingkasanBeranda;
use App\Support\WaktuSurat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Beranda dan notifikasi aplikasi Android (kontrak §5.1):
 * ringkasan modul yang sama persis dengan panel web lewat
 * RingkasanBeranda, hanya modul berizin lihat (modul lain
 * null), ringkasan statistik hanya bila statistik.lihat.
 * Notifikasi isi lonceng panel yang relevan untuk app —
 * pengaduan baru dan aset terlambat kembali sesuai izin,
 * tanpa "update tersedia" dan tanpa push.
 */
class BerandaController extends Controller
{
    public function beranda(Request $request, StatistikService $statistik): JsonResponse
    {
        $user = $request->user();

        return ResponsApi::sukses([
            'modul' => RingkasanBeranda::modul($user),
            'statistik' => IzinApi::punya($user, 'statistik.lihat')
                ? $statistik->ringkasan()
                : null,
            'waktu_server' => WaktuSurat::sekarang()->toIso8601String(),
        ]);
    }

    public function notifikasi(Request $request): JsonResponse
    {
        return ResponsApi::sukses(
            NotifikasiPanel::untuk($request->user(), sertakanUpdate: false),
        );
    }
}
