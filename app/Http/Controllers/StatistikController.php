<?php

namespace App\Http\Controllers;

use App\Services\StatistikService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Halaman statistik penduduk. Izin statistik.lihat dicek pada rute;
 * status penduduk terkini; tanggal acuan hanya menentukan kelompok umur dan bulan peristiwa.
 */
class StatistikController extends Controller
{
    public function index(Request $request, StatistikService $statistik): Response
    {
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

        return Inertia::render('Statistik/Index', [
            'ringkasan' => $statistik->ringkasan($acuan),
        ]);
    }
}
