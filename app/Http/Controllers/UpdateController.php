<?php

namespace App\Http\Controllers;

use App\Services\BackupService;
use App\Services\UpdateService;
use App\Support\KonfirmasiKataSandi;
use App\Support\VersiApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Update manual khusus admin dari paket zip. Paket divalidasi lebih
 * dulu (checksum, versi, tanda tangan), lalu backup pengaman segar
 * diwajibkan sebelum berkas dipasang dan migrasi dijalankan.
 */
class UpdateController extends Controller
{
    public function index(Request $request, BackupService $backup): Response
    {
        return Inertia::render('Pengaturan/Update', [
            'versi_terpasang' => VersiApp::terpasang(),
            'daftar_pengaman' => array_values(array_filter(
                $backup->daftar(),
                fn (array $meta): bool => $meta['jenis'] === 'pengaman'
            )),
            'kunci_belum_ditanam' => empty(config('awandesa.update_public_key')),
            // Konfirmasi sandi diminta sebelum unggahan dimulai agar
            // paket tidak terunggah penuh lalu hilang di pengalihan.
            'konfirmasi_sandi_berlaku_sampai' => KonfirmasiKataSandi::berlakuSampai($request),
        ]);
    }

    public function store(Request $request, UpdateService $service): RedirectResponse
    {
        $data = $request->validate([
            'paket' => ['required', 'file', 'max:524288'],
            'backup_pengaman' => ['nullable', 'string'],
        ], [
            'paket.max' => 'Paket update maksimal 512 MB.',
        ]);
        // Validasi paket dulu agar paket rusak ditolak dengan galat
        // paket, sebelum syarat backup pengaman diperiksa.
        $tervalidasi = $service->validasiPaket($data['paket']->getRealPath());
        $versi = $service->terapkan(
            $data['paket']->getRealPath(),
            $data['backup_pengaman'] ?? null,
            $request->user(),
            $tervalidasi,
        );

        // Redirect eksplisit, bukan back(): URL sesi http lama di
        // belakang tunnel diblokir browser walau update berhasil.
        return redirect()->route('pengaturan.update.index')
            ->with('status', "Update ke versi {$versi} selesai.");
    }
}
