<?php

namespace App\Http\Controllers;

use App\Models\PengaturanDesa;
use App\Services\BackupService;
use App\Services\UpdateService;
use App\Support\Audit;
use App\Support\KonfirmasiKataSandi;
use App\Support\VersiApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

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
        try {
            // Validasi request pun di dalam try: percobaan update
            // yang gagal validasi request (mis. paket tidak dikirim)
            // ikut tercatat sebagai update.gagal.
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
        } catch (Throwable $e) {
            // Percobaan yang gagal tercatat sebagai gagal di log
            // aktivitas, beda dari update.terpasang yang berhasil.
            // Kegagalan mencatat tidak menutupi galat aslinya.
            try {
                // Pesan validasi aman ditampilkan; pesan exception
                // lain tidak disimpan mentah karena bisa memuat path
                // server atau SQL. Jenis kegagalannya saja dicatat.
                $perubahan = $e instanceof ValidationException
                    ? [
                        'hasil' => [null, 'gagal'],
                        'alasan' => [null, mb_substr(
                            (string) collect($e->errors())->flatten()->first(),
                            0, 300)],
                    ]
                    : [
                        'hasil' => [null, 'gagal'],
                        'alasan' => [null, 'Gagal memasang update aplikasi. '
                            .'Periksa log server untuk rincian teknisnya.'],
                        'jenis_kegagalan' => [null, class_basename($e)],
                    ];
                Audit::catat($request->user(), 'update.gagal',
                    PengaturanDesa::current(), $perubahan);
            } catch (Throwable) {
            }
            throw $e;
        }

        // Redirect eksplisit, bukan back(): URL sesi http lama di
        // belakang tunnel diblokir browser walau update berhasil.
        return redirect()->route('pengaturan.update.index')
            ->with('status', "Update ke versi {$versi} selesai.");
    }
}
