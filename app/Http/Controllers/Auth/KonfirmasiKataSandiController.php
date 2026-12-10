<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\AlamatPanelLama;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Konfirmasi kata sandi sebelum aksi sensitif (unduh backup,
 * restore, update). Middleware password.confirm mengarahkan ke sini
 * dan kembali ke tujuan semula setelah kata sandi benar.
 */
class KonfirmasiKataSandiController extends Controller
{
    public function create(Request $request): Response
    {
        // Ingat halaman asal (backup/update) agar setelah konfirmasi
        // admin kembali ke formulirnya, bukan beranda.
        // Tujuan eksplisit dari halaman update/backup (daftar putih)
        // lebih pasti daripada referer, yang bisa hilang di sebagian
        // peramban/proksi.
        $asal = match ((string) $request->query('tujuan')) {
            'update' => '/admin/pengaturan/update',
            'backup' => '/admin/pengaturan/backup',
            default => parse_url((string) $request->headers->get('referer'), PHP_URL_PATH),
        };
        // Alamat lama dinormalisasi; panel kini di bawah /admin.
        $asal = AlamatPanelLama::padanan((string) $asal) ?? $asal;
        if (in_array($asal, ['/admin/pengaturan/backup', '/admin/pengaturan/update'], true)) {
            $request->session()->put('konfirmasi_tujuan', $asal);
        }

        return Inertia::render('Auth/KonfirmasiKataSandi');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'password' => ['required', 'string'],
        ], [
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        if (! Hash::check($data['password'], $request->user()->password)) {
            throw ValidationException::withMessages([
                'password' => 'Kata sandi salah.',
            ]);
        }

        $request->session()->put('auth.password_confirmed_at', time());

        // Tujuan semula bisa berupa POST (restore/update); mengulang
        // POST itu sebagai GET menghasilkan 405. Arahkan ke halaman
        // GET-nya agar admin mengulang aksi dari formulir.
        $tujuan = (string) ($request->session()->pull('konfirmasi_tujuan')
            ?? $request->session()->pull('url.intended', '/admin'));
        $path = parse_url($tujuan, PHP_URL_PATH) ?: '/admin';
        $peta = [
            '/admin/pengaturan/backup/restore' => '/admin/pengaturan/backup',
            '/admin/pengaturan/update' => '/admin/pengaturan/update',
            // Sesi dari sebelum panel pindah ke /admin.
            '/pengaturan/backup/restore' => '/admin/pengaturan/backup',
            '/pengaturan/update' => '/admin/pengaturan/update',
        ];

        // Alamat panel lama lain dinormalisasi ke padanan /admin-nya;
        // tujuan tersimpan http dinaikkan ke https mengikuti APP_URL.
        return redirect(AlamatPanelLama::skemaSesuaiAppUrl(
            $peta[$path] ?? AlamatPanelLama::padanan($path) ?? $tujuan
        ));
    }
}
