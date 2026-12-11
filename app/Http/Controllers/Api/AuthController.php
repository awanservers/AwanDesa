<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TokenApi;
use App\Models\User;
use App\Support\GalatApi;
use App\Support\IdentitasDesa;
use App\Support\IzinApi;
use App\Support\KatalogIzin;
use App\Support\KonfirmasiSandiApi;
use App\Support\ResponsApi;
use App\Support\SesiAkun;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Autentikasi aplikasi Android (kontrak §2.2–2.3): login
 * username + kata sandi menerbitkan token Sanctum per HP,
 * izin dicek per permintaan dari akun (bukan abilities
 * token), dan aksi sensitif dibuka lewat konfirmasi sandi
 * yang melekat pada token.
 */
class AuthController extends Controller
{
    /**
     * Login memakai username seperti panel. Akun nonaktif
     * ditolak dengan pesan yang sama agar tidak membocorkan
     * status akun. Login ulang di perangkat yang sama
     * mencabut token lama perangkat itu (satu token per HP
     * per akun). Percobaan dibatasi throttle:login pada rute.
     */
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
            'nama_perangkat' => ['required', 'string', 'max:100'],
        ], [
            'username.required' => 'Username wajib diisi.',
            'password.required' => 'Kata sandi wajib diisi.',
            'nama_perangkat.required' => 'Nama perangkat wajib diisi.',
        ]);

        $user = User::query()
            ->where('username', $validated['username'])
            ->first();

        if ($user === null
            || ! $user->aktif
            || ! Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'username' => 'Username atau kata sandi salah, atau akun tidak aktif.',
            ]);
        }

        $namaPerangkat = trim($validated['nama_perangkat']);

        // Token lama perangkat yang sama dicabut; perbandingan
        // nama tidak peka huruf besar/kecil di semua database.
        $user->tokens()
            ->get()
            ->filter(fn (TokenApi $token): bool => Str::lower($token->name) === Str::lower($namaPerangkat))
            ->each(fn (TokenApi $token) => $token->delete());

        // Abilities hanya penanda; izin sebenarnya dicek per
        // permintaan dari akun lewat IzinApi.
        $token = $user->createToken($namaPerangkat, ['api']);

        return ResponsApi::sukses([
            // Token asli hanya tampil sekali di balasan ini.
            'token' => $token->plainTextToken,
            'profil' => $this->profil($user),
            'izin' => IzinApi::izinEfektif($user),
            'identitas' => IdentitasDesa::data(),
        ], 'Berhasil masuk.');
    }

    /** Profil, izin efektif scope app, identitas, status konfirmasi. */
    public function saya(Request $request): JsonResponse
    {
        $user = $request->user();
        $berlakuSampai = KonfirmasiSandiApi::berlakuSampai($request);

        return ResponsApi::sukses([
            'profil' => $this->profil($user),
            'izin' => IzinApi::izinEfektif($user),
            'identitas' => IdentitasDesa::data(),
            'konfirmasi_sandi_sampai' => $berlakuSampai === null
                ? null
                : $this->waktu($berlakuSampai),
        ]);
    }

    /** Cabut token HP ini saja; perangkat lain tetap masuk. */
    public function keluar(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return ResponsApi::sukses([], 'Berhasil keluar.');
    }

    /** Daftar token milik akun sendiri; nilai token tidak tampil lagi. */
    public function token(Request $request): JsonResponse
    {
        $tokenIni = $request->user()->currentAccessToken()?->getKey();

        $daftar = $request->user()->tokens()
            ->orderByDesc('last_used_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (TokenApi $token): array => [
                'id' => $token->id,
                'nama_perangkat' => $token->name,
                'dibuat_pada' => $this->waktu($token->created_at),
                'terakhir_dipakai_pada' => $token->last_used_at === null
                    ? null
                    : $this->waktu($token->last_used_at),
                'perangkat_ini' => $token->getKey() === $tokenIni,
            ])
            ->all();

        return ResponsApi::sukses($daftar);
    }

    /**
     * Cabut satu token milik sendiri. Token akun lain dijawab
     * 404 agar keberadaannya tidak bocor (kontrak §3).
     */
    public function cabutToken(Request $request, int $id): JsonResponse
    {
        $token = $request->user()->tokens()->whereKey($id)->first();

        if ($token === null) {
            throw new GalatApi('Data tidak ditemukan.', 'tidak_ditemukan', 404);
        }

        $token->delete();

        return ResponsApi::sukses([], 'Perangkat berhasil diputus.');
    }

    /**
     * Ganti kata sandi sendiri; wajib sandi saat ini. Semua
     * token akun dicabut (termasuk HP ini) dan sesi panel ikut
     * dicabut lewat SesiAkun, app login ulang dengan sandi baru.
     */
    public function gantiSandi(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'password_saat_ini' => ['required', 'string'],
            'password_baru' => ['required', 'string', 'confirmed', Password::min(10)],
        ], [
            'password_saat_ini.required' => 'Kata sandi saat ini wajib diisi.',
            'password_baru.required' => 'Kata sandi baru wajib diisi.',
            'password_baru.confirmed' => 'Konfirmasi kata sandi baru tidak sama.',
        ]);

        $user = $request->user();

        if (! Hash::check($validated['password_saat_ini'], $user->password)) {
            throw ValidationException::withMessages([
                'password_saat_ini' => 'Kata sandi saat ini salah.',
            ]);
        }

        $user->forceFill([
            'password' => Hash::make($validated['password_baru']),
        ])->save();

        SesiAkun::cabut($user);

        return ResponsApi::sukses(
            [],
            'Kata sandi berhasil diganti. Silakan masuk lagi.',
        );
    }

    /**
     * Buka jendela aksi sensitif 🔒 untuk token ini (kontrak
     * §2.3). Sandi salah 422 "Kata sandi salah"; percobaan
     * dibatasi throttle:login pada rute.
     */
    public function konfirmasiSandi(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string'],
        ], [
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        if (! Hash::check($validated['password'], $request->user()->password)) {
            throw ValidationException::withMessages([
                'password' => 'Kata sandi salah.',
            ]);
        }

        $sampai = KonfirmasiSandiApi::buka($request);

        return ResponsApi::sukses([
            'konfirmasi_sandi_sampai' => $this->waktu($sampai),
        ], 'Kata sandi terkonfirmasi.');
    }

    /** @return array<string, mixed> */
    private function profil(User $user): array
    {
        $user->loadMissing('roles');
        $peran = $user->peran();

        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'peran' => $peran,
            'peran_label' => $peran === null
                ? null
                : KatalogIzin::labelPeran($peran),
            'tema' => $user->tema,
        ];
    }

    /** Tanggal/waktu ISO 8601 zona Asia/Jakarta eksplisit (§3). */
    private function waktu(CarbonInterface $waktu): string
    {
        return $waktu->copy()->setTimezone('Asia/Jakarta')->toIso8601String();
    }
}
