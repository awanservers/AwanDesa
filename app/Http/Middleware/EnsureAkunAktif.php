<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Akun yang dinonaktifkan (atau dihapus) saat masih login ditolak pada
 * permintaan berikutnya: sesi diinvalidasi dan cookie "ingat saya"
 * dibuang, termasuk bila autentikasi datang dari cookie remember lama.
 */
class EnsureAkunAktif
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null) {
            $aktif = User::query()
                ->whereKey($user->getKey())
                ->value('aktif');

            if (! $aktif) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')
                    ->withCookie(Cookie::forget(Auth::guard()->getRecallerName()))
                    ->with('status', 'Akun Anda tidak aktif. Hubungi admin desa.');
            }
        }

        return $next($request);
    }
}
