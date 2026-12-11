<?php

namespace App\Http\Controllers\Pengaturan;

use App\Http\Controllers\Controller;
use App\Models\TokenApi;
use App\Models\User;
use App\Support\Audit;
use App\Support\KatalogIzin;
use App\Support\SesiAkun;
use App\Support\TautanPerangkat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pengelolaan akun pengguna. Hanya admin (middleware admin pada rute);
 * setiap pembuatan dan perubahan tercatat di audit log.
 */
class AkunController extends Controller
{
    public function index(Request $request): Response
    {
        $akun = User::with(['roles.permissions', 'permissions'])
            ->orderBy('name')
            ->get()
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'aktif' => $user->aktif,
                'peran' => $user->peran(),
                'peran_label' => $user->peran() === null
                    ? null
                    : KatalogIzin::labelPeran($user->peran()),
                'izin' => $user->permissions->pluck('name')->values()->all(),
                'izin_efektif' => $user->izinEfektif(),
            ])
            ->all();

        // Tab Aplikasi HP (kontrak API Android §2.1–2.2): QR
        // hubungkan aplikasi hanya berisi URL dasar desa, dan
        // daftar perangkat terhubung semua akun untuk dicabut
        // admin bila HP hilang. Nilai token tidak pernah dikirim.
        $perangkatTerhubung = TokenApi::query()
            ->with('tokenable:id,name,username')
            ->orderByDesc('last_used_at')
            ->orderByDesc('created_at')
            ->get()
            ->filter(fn (TokenApi $token): bool => $token->tokenable instanceof User)
            ->map(fn (TokenApi $token): array => [
                'id' => $token->id,
                'nama_perangkat' => $token->name,
                'akun' => $token->tokenable->name,
                'username' => $token->tokenable->username,
                'dibuat_pada' => $token->created_at
                    ->copy()->setTimezone('Asia/Jakarta')->toIso8601String(),
                'terakhir_dipakai_pada' => $token->last_used_at === null
                    ? null
                    : $token->last_used_at
                        ->copy()->setTimezone('Asia/Jakarta')->toIso8601String(),
            ])
            ->values()
            ->all();

        return Inertia::render('Pengaturan/Akun', [
            'tab' => in_array($request->query('tab'), ['peran', 'aplikasi'], true)
                ? $request->query('tab')
                : 'daftar',
            'url_dasar' => rtrim(url('/'), '/'),
            'perangkat_terhubung' => $perangkatTerhubung,
            'akun' => $akun,
            'katalog' => KatalogIzin::terkelompok(),
            'paket' => KatalogIzin::paket(),
            'peran' => collect(KatalogIzin::PERAN)
                ->map(fn (string $label, string $nama): array => [
                    'nama' => $nama,
                    'label' => $label,
                ])
                ->values()
                ->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validasi($request, null);

        $user = User::create([
            'name' => $validated['name'],
            'username' => $validated['username'],
            'email' => $validated['email'] ?? null,
            'password' => Hash::make($validated['password']),
            'aktif' => $validated['aktif'],
        ]);
        $user->sinkronPeran($validated['peran']);
        $user->sinkronIzin($validated['izin']);

        Audit::catat($request->user(), 'akun_dibuat', $user, [
            'name' => [null, $user->name],
            'username' => [null, $user->username],
            'peran' => [null, $validated['peran']],
            'izin' => [null, $validated['izin']],
            'aktif' => [null, $user->aktif],
        ]);

        return redirect()->route('pengaturan.akun.index')
            ->with('status', "Akun {$user->username} berhasil dibuat.");
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $validated = $this->validasi($request, $user);

        DB::transaction(function () use ($request, $user, $validated): void {
            // Kunci baris semua admin agar pemeriksaan "admin aktif
            // terakhir" atomik terhadap perubahan bersamaan.
            User::query()
                ->whereHas('roles', fn ($query) => $query->where('name', 'admin'))
                ->lockForUpdate()
                ->get();
            $user->newQuery()->whereKey($user->getKey())->lockForUpdate()->first();
            $user->load(['roles.permissions', 'permissions']);

            $this->jagaAdminTerakhir($request, $user, $validated);

            $sebelum = [
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'aktif' => $user->aktif,
                'peran' => $user->peran(),
                'izin' => $user->permissions->pluck('name')->values()->all(),
            ];

            $user->update([
                'name' => $validated['name'],
                'username' => $validated['username'],
                'email' => $validated['email'] ?? null,
                'aktif' => $validated['aktif'],
                ...(! empty($validated['password'])
                    ? ['password' => Hash::make($validated['password'])]
                    : []),
            ]);
            $user->sinkronPeran($validated['peran']);
            $user->sinkronIzin($validated['izin']);

            // Nonaktif atau ganti sandi mencabut sesi dan cookie
            // "ingat saya" lama akun tersebut.
            if (! $validated['aktif'] || ! empty($validated['password'])) {
                SesiAkun::cabut(
                    $user,
                    $request->user()->is($user) ? $request->session()->getId() : null
                );
            }

            $sesudah = [
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'aktif' => $user->aktif,
                'peran' => $validated['peran'],
                'izin' => $validated['izin'],
            ];

            $perubahan = [];
            foreach ($sesudah as $kolom => $nilai) {
                if ($sebelum[$kolom] !== $nilai) {
                    $perubahan[$kolom] = [$sebelum[$kolom], $nilai];
                }
            }
            if (! empty($validated['password'])) {
                $perubahan['password'] = ['[lama]', '[diubah]'];
            }

            if ($perubahan !== []) {
                Audit::catat($request->user(), 'akun_diubah', $user, $perubahan);
            }

            // Akun nonaktif tidak boleh tertaut perangkat aktif;
            // tautannya dilepas dan tercatat di audit.
            if (! $validated['aktif']) {
                TautanPerangkat::lepasAkun(
                    $request->user(),
                    $user,
                    'Akun pengguna dinonaktifkan.',
                );
            }
        });

        return redirect()->route('pengaturan.akun.index')
            ->with('status', "Akun {$user->username} berhasil diperbarui.");
    }

    /**
     * Cabut satu token aplikasi HP milik akun mana pun
     * (kontrak §2.2): HP hilang bisa diputus admin tanpa
     * mengganti sandi akunnya. Tercatat di log aktivitas;
     * nilai token tidak ikut tercatat.
     */
    public function cabutToken(Request $request, int $token): RedirectResponse
    {
        $tokenApi = TokenApi::query()->with('tokenable')->findOrFail($token);
        $pemilik = $tokenApi->tokenable;
        abort_unless($pemilik instanceof User, 404);

        $namaPerangkat = $tokenApi->name;
        $tokenApi->delete();

        Audit::catat($request->user(), 'akun_token_dicabut', $pemilik, [
            'perangkat' => [$namaPerangkat, null],
            'username' => [$pemilik->username, null],
        ]);

        return redirect()
            ->route('pengaturan.akun.index', ['tab' => 'aplikasi'])
            ->with('status', "Perangkat {$namaPerangkat} milik {$pemilik->name} berhasil diputus.");
    }

    /**
     * @return array{name: string, username: string, email: ?string, password: ?string, peran: string, izin: list<string>, aktif: bool}
     */
    private function validasi(Request $request, ?User $user): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'username' => [
                'required', 'string', 'max:50',
                'regex:/^[a-z0-9._-]+$/',
                Rule::unique('users', 'username')->ignore($user?->id),
            ],
            'email' => [
                'nullable', 'email', 'max:100',
                Rule::unique('users', 'email')->ignore($user?->id),
            ],
            'password' => [
                $user === null ? 'required' : 'nullable',
                'string', Password::min(10),
            ],
            'peran' => ['required', Rule::in(KatalogIzin::peran())],
            'izin' => ['present', 'array'],
            'izin.*' => [Rule::in(KatalogIzin::semua())],
            'aktif' => ['required', 'boolean'],
        ], [
            'name.required' => 'Nama tampil wajib diisi.',
            'username.required' => 'Username wajib diisi.',
            'username.regex' => 'Username hanya boleh huruf kecil, angka, titik, garis bawah, dan tanda hubung.',
            'username.unique' => 'Username sudah dipakai akun lain.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah dipakai akun lain.',
            'password.required' => 'Kata sandi wajib diisi untuk akun baru.',
            'peran.required' => 'Peran wajib dipilih.',
            'peran.in' => 'Peran tidak dikenal.',
        ]);

        $validated['izin'] = array_values(array_unique($validated['izin']));

        // Admin memegang semua izin lewat peran; izin langsungnya
        // dikosongkan agar tidak ada sisa yang membingungkan. Izin
        // modul khusus admin (akun/backup/update) tidak pernah
        // diberikan ke operator karena rutenya khusus admin.
        if ($validated['peran'] === 'admin') {
            $validated['izin'] = [];
        } else {
            $validated['izin'] = array_values(array_filter(
                $validated['izin'],
                fn (string $izin): bool => ! KatalogIzin::khususAdmin($izin)
            ));
        }
        $validated['email'] = $validated['email'] ?? null;
        $validated['password'] = $validated['password'] ?? null;

        return $validated;
    }

    /**
     * Admin tidak boleh menonaktifkan atau menurunkan dirinya sendiri,
     * dan desa harus selalu punya minimal satu admin aktif.
     *
     * @param  array{peran: string, aktif: bool}  $validated
     */
    private function jagaAdminTerakhir(Request $request, User $user, array $validated): void
    {
        $kehilanganAdmin = $user->isAdmin()
            && ($validated['peran'] !== 'admin' || ! $validated['aktif']);

        if (! $kehilanganAdmin) {
            return;
        }

        if ($request->user()->is($user)) {
            // Pesan pada kolom yang diubah agar tampil sebaris di
            // form, bukan hilang di kolom lain.
            throw ValidationException::withMessages([
                ! $validated['aktif'] ? 'aktif' : 'peran' => ! $validated['aktif']
                    ? 'Anda tidak dapat menonaktifkan akun Anda sendiri.'
                    : 'Anda tidak dapat menurunkan peran akun Anda sendiri.',
            ]);
        }

        $adminAktifLain = User::where('aktif', true)
            ->whereKeyNot($user->id)
            ->whereHas('roles', fn ($query) => $query->where('name', 'admin'))
            ->exists();

        if (! $adminAktifLain) {
            throw ValidationException::withMessages([
                ! $validated['aktif'] ? 'aktif' : 'peran' => 'Akun ini admin aktif terakhir. Desa harus memiliki minimal satu admin aktif, jadi akun ini tidak dapat dinonaktifkan atau diturunkan perannya.',
            ]);
        }
    }
}
