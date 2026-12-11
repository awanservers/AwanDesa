<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\StatistikService;
use App\Support\ResponsApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Statistik aplikasi Android (kontrak §5.9): seluruh agregat
 * halaman Statistik panel dalam satu respons, dihitung
 * StatistikService yang sama persis dengan panel agar angka
 * app dan web tidak pernah menyimpang. Info saja; izin
 * statistik.lihat dicek middleware izin.api di rute.
 */
class StatistikController extends Controller
{
    public function index(Request $request, StatistikService $statistik): JsonResponse
    {
        // Validasi tanggal acuan sama dengan panel: hanya
        // menentukan kelompok umur dan bulan peristiwa.
        $data = $request->validate([
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:2100-12-31'],
        ], [
            'tanggal.date_format' => 'Tanggal acuan harus berupa tanggal yang valid.',
            'tanggal.after_or_equal' => 'Tanggal acuan terlalu jauh ke masa lalu.',
            'tanggal.before_or_equal' => 'Tanggal acuan terlalu jauh ke masa depan.',
        ]);

        $acuan = isset($data['tanggal'])
            ? Carbon::parse($data['tanggal'])
            : Carbon::now('Asia/Jakarta');

        return ResponsApi::sukses($statistik->ringkasan($acuan));
    }
}
