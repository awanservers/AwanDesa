<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit;
use App\Support\SesiAkun;
use App\Support\TokenBerkas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pemulihan admin terkunci tanpa bergantung email server.
 *
 * Rute hanya aktif bila berkas token ada di storage/app/pemulihan-admin.txt
 * (dibuat manual lewat File Manager panel hosting (cPanel/DirectAdmin/aaPanel), berisi token acak minimal 32
 * karakter). Token dibandingkan dengan hash_equals, berkas dihapus setelah
 * berhasil dipakai (sekali pakai), dan pemulihan tercatat di audit log.
 * Tanpa berkas, rute menjawab 404 seolah tidak ada.
 */
class PemulihanAdminController extends Controller
{
    public function create(): Response
    {
        $this->pastikanAktif();

        return Inertia::render('Auth/PemulihanAdmin');
    }

    public function store(Request $request): RedirectResponse
    {
        $tokenBerkas = $this->pastikanAktif();

        $validated = $request->validate([
            'username' => ['required', 'string'],
            'token' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::min(10)],
        ], [
            'username.required' => 'Username admin wajib diisi.',
            'token.required' => 'Token pemulihan wajib diisi.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak sama.',
        ]);

        if (! hash_equals($tokenBerkas, trim($validated['token']))) {
            throw ValidationException::withMessages([
                'token' => 'Token pemulihan tidak cocok.',
            ]);
        }

        $admin = User::where('username', $validated['username'])
            ->with('roles')
            ->first();

        if ($admin === null || ! $admin->isAdmin()) {
            throw ValidationException::withMessages([
                'username' => 'Akun admin dengan username itu tidak ditemukan.',
            ]);
        }

        // Klaim berkas token secara atomik (rename) lalu musnahkan
        // sebelum kata sandi diganti. Bila token tidak dapat
        // dimusnahkan, pemulihan digagalkan dan sandi tidak berubah,
        // agar token yang sama tidak pernah dapat dipakai dua kali.
        $this->klaimDanMusnahkanToken();

        $admin->update([
            'password' => Hash::make($validated['password']),
            'aktif' => true,
        ]);

        // Sesi dan cookie "ingat saya" lama admin dicabut seluruhnya.
        SesiAkun::cabut($admin);

        Audit::catat($admin, 'pemulihan_admin', $admin, [
            'username' => [$admin->username, $admin->username],
            'password' => ['[lama]', '[diubah lewat pemulihan]'],
        ]);

        return redirect()->route('login')
            ->with('status', 'Kata sandi admin berhasil diganti. Silakan masuk.');
    }

    /**
     * Kembalikan token dari berkas, atau 404 bila pemulihan tidak aktif.
     */
    private function pastikanAktif(): string
    {
        $token = TokenBerkas::baca((string) config('awandesa.pemulihan_path'));

        abort_if($token === null, 404);

        return $token;
    }

    private function klaimDanMusnahkanToken(): void
    {
        $path = (string) config('awandesa.pemulihan_path');

        if (! TokenBerkas::klaimDanMusnahkan($path)) {
            throw ValidationException::withMessages([
                'token' => is_file($path)
                    ? 'Berkas token tidak dapat dimusnahkan; periksa izin berkas di server.'
                    : 'Token pemulihan sudah dipakai atau tidak tersedia.',
            ]);
        }
    }
}
