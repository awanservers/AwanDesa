<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\TurnstileService;
use App\Support\AlamatPanelLama;
use App\Support\CariNomor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    public function __construct(private TurnstileService $turnstile) {}

    public function create(): Response
    {
        return Inertia::render('Auth/Login', [
            // Site key publik untuk widget; null berarti captcha
            // nonaktif. Secret tidak pernah dikirim ke frontend.
            'turnstile_site_key' => $this->turnstile->siteKey(),
        ]);
    }

    /**
     * Login memakai username (bukan email). Akun nonaktif ditolak.
     * Percobaan dibatasi middleware throttle pada rute.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
            // Token widget Turnstile; wajib hanya bila captcha aktif,
            // dicek service di bawah (nonaktif = diabaikan).
            'cf-turnstile-response' => ['nullable', 'string', 'max:2048'],
        ], [
            'username.required' => 'Username wajib diisi.',
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        // Captcha dicek sebelum kata sandi agar percobaan otomatis
        // tidak menguji kredensial; throttle rute tetap berlaku.
        $galatCaptcha = $this->turnstile->periksa(
            $validated['cf-turnstile-response'] ?? null,
            $request->ip(),
            'login',
            $request->getHost(),
        );
        if ($galatCaptcha !== null) {
            throw ValidationException::withMessages([
                'cf-turnstile-response' => $galatCaptcha,
            ]);
        }

        $berhasil = Auth::attempt([
            'username' => $validated['username'],
            'password' => $validated['password'],
            'aktif' => true,
        ], $request->boolean('remember'));

        if (! $berhasil) {
            throw ValidationException::withMessages([
                'username' => 'Username atau kata sandi salah, atau akun tidak aktif.',
            ]);
        }

        $request->session()->regenerate();
        // Token pencarian nomor dari sesi sebelum login tidak
        // diteruskan ke sesi akun yang baru masuk.
        CariNomor::lupakan($request);

        // Tujuan semula dipertahankan; sesi dari sebelum panel pindah
        // ke /admin bisa menyimpan alamat lama (termasuk akar), yang
        // dinormalisasi ke padanannya. Tanpa tujuan, mendarat di panel.
        $tujuan = $request->session()->pull('url.intended');
        if (is_string($tujuan) && $tujuan !== '') {
            $path = parse_url($tujuan, PHP_URL_PATH) ?: '/';
            $padanan = AlamatPanelLama::padanan($path);
            if ($padanan !== null) {
                $query = parse_url($tujuan, PHP_URL_QUERY);
                $tujuan = $padanan.($query ? '?'.$query : '');
            }

            return redirect(AlamatPanelLama::skemaSesuaiAppUrl($tujuan));
        }

        return redirect()->route('beranda');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
