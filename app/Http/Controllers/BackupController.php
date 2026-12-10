<?php

namespace App\Http\Controllers;

use App\Models\PengaturanDesa;
use App\Services\BackupService;
use App\Support\Audit;
use App\Support\KonfirmasiKataSandi;
use App\Support\VersiApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Backup dan restore khusus admin. Backup berjalan per potongan
 * request berantai dari UI (tanpa queue worker di shared hosting).
 */
class BackupController extends Controller
{
    public function index(Request $request, BackupService $service): Response
    {
        return Inertia::render('Pengaturan/Backup', [
            'daftar' => $service->daftar(),
            'pekerjaan' => $service->pekerjaanAktif($request->user()),
            'retensi' => (int) config('awandesa.backup_retensi', 5),
            'versi_terpasang' => VersiApp::terpasang(),
            // Restore mengunggah paket dan unduh backup sensitif:
            // konfirmasi sandi diminta sebelum aksi dimulai.
            'konfirmasi_sandi_berlaku_sampai' => KonfirmasiKataSandi::berlakuSampai($request),
        ]);
    }

    public function store(Request $request, BackupService $service): RedirectResponse
    {
        $data = $request->validate([
            'kata_sandi' => ['required', 'string', 'min:10', 'confirmed'],
            'jenis' => ['required', Rule::in(['manual', 'pengaman'])],
        ], [
            'kata_sandi.min' => 'Kata sandi backup minimal 10 karakter.',
            'kata_sandi.confirmed' => 'Konfirmasi kata sandi backup tidak sama.',
        ]);
        // Kata sandi tidak disimpan di server; UI mengirimnya lagi pada
        // tiap potongan dan hanya dipakai mengenkripsi hasil akhir.
        $service->mulai($data['jenis'], $request->user(), $data['kata_sandi']);

        return back()->with('status', 'Backup dimulai. Jangan tutup halaman sampai selesai.');
    }

    public function potongan(Request $request, string $pekerjaan, BackupService $service): RedirectResponse
    {
        $data = $request->validate([
            'kata_sandi' => ['required', 'string', 'min:10'],
        ]);
        $hasil = $service->potongan($pekerjaan, $data['kata_sandi'], $request->user());

        return back()->with('status', $hasil['selesai']
            ? "Backup selesai: {$hasil['nama']}. Unduh dan simpan di luar hosting."
            : "Backup berjalan {$hasil['persen']}%.");
    }

    public function batalkan(Request $request, string $pekerjaan, BackupService $service): RedirectResponse
    {
        $service->batalkan($pekerjaan, $request->user());

        return back()->with('status', 'Backup dibatalkan.');
    }

    public function unduh(Request $request, string $nama, BackupService $service): BinaryFileResponse
    {
        $path = $service->pathUnduh($nama);
        abort_if($path === null, 404);
        Audit::catat($request->user(), 'backup.unduh', PengaturanDesa::current(), [
            'berkas' => [null, $nama],
        ]);

        return response()->download($path, $nama);
    }

    public function restore(Request $request, BackupService $service): RedirectResponse
    {
        $data = $request->validate([
            'paket' => ['required', 'file', 'max:524288'],
            'kata_sandi' => ['required', 'string'],
            'konfirmasi' => ['required', Rule::in(['PULIHKAN'])],
            'backup_pengaman' => ['nullable', 'string'],
        ], [
            'konfirmasi.in' => 'Ketik PULIHKAN untuk mengonfirmasi restore.',
            'paket.max' => 'Paket backup maksimal 512 MB.',
        ]);
        $service->restore(
            $data['paket']->getRealPath(),
            $data['kata_sandi'],
            $data['backup_pengaman'] ?? null,
            $request->user(),
        );

        // Semua sesi dicabut service; sesi ini pun diakhiri karena
        // akun/kata sandi dapat berubah oleh restore.
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login')->with(
            'status', 'Restore selesai. Masuk kembali untuk memeriksa data desa.'
        );
    }
}
