<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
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
        $asal = parse_url((string) $request->headers->get('referer'), PHP_URL_PATH);
        if (in_array($asal, ['/pengaturan/backup', '/pengaturan/update'], true)) {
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
            ?? $request->session()->pull('url.intended', '/'));
        $path = parse_url($tujuan, PHP_URL_PATH) ?: '/';
        $peta = [
            '/pengaturan/backup/restore' => '/pengaturan/backup',
            '/pengaturan/update' => '/pengaturan/update',
        ];

        return redirect($peta[$path] ?? $tujuan);
    }
}
