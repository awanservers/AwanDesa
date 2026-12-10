<?php

namespace App\Http\Controllers;

use App\Services\TurnstileService;
use App\Support\Installer;
use App\Support\InstallerGagalException;
use App\Support\ServerCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Installer web sekali jalan untuk panel hosting
 * (cPanel/DirectAdmin/aaPanel).
 *
 * Seluruh installer dilindungi token pemasangan sekali pakai dari
 * berkas storage/app/token-pemasangan.txt (dibuat manual lewat File
 * Manager): tanpa token yang cocok, GET/POST/tes-database menolak.
 * Satu halaman Blade mandiri (tanpa aset build) berisi langkah periksa
 * server, database, identitas desa, dan akun admin pertama; halaman
 * selesai ditampilkan setelah pemasangan berhasil. Setelah terpasang,
 * semua rute installer menjawab 403 permanen.
 */
class InstallerController extends Controller
{
    public function __construct(
        private Installer $installer,
        private ServerCheck $serverCheck,
        private TurnstileService $turnstile,
    ) {}

    public function index(Request $request): View|Response
    {
        $this->pastikanBelumTerkunci();

        if (! $this->tokenSesiValid($request)) {
            // Gerbang token: menolak (403) sambil menjelaskan cara
            // membuat berkas token lewat File Manager.
            return response()->view('installer.token', [], 403);
        }

        // Panel awal mengikuti kelompok kesalahan validasi pertama.
        $errors = session('errors');
        $panelAwal = 1;
        if ($errors !== null) {
            $panelAwal = match (true) {
                $errors->hasAny(['db_host', 'db_port', 'db_nama', 'db_username', 'db_password', 'app_url']) => 2,
                $errors->hasAny(['nama_desa', 'kecamatan', 'kabupaten', 'provinsi', 'kode_wilayah', 'alamat', 'telepon', 'email_desa', 'website', 'nama_kepala_desa', 'turnstile_site_key', 'turnstile_secret_key']) => 3,
                $errors->hasAny(['admin_nama', 'admin_username', 'admin_password']) => 4,
                default => 1,
            };
        }

        return view('installer.index', [
            'pemeriksaan' => $this->serverCheck->periksa(),
            'kritisLulus' => $this->serverCheck->semuaKritisLulus(),
            'koneksi' => $this->installer->koneksi(),
            'panelAwal' => $panelAwal,
            'appUrlAwal' => old('app_url', $request->root()),
        ]);
    }

    public function token(Request $request): RedirectResponse
    {
        $this->pastikanBelumTerkunci();

        $validated = $request->validate([
            'token' => ['required', 'string'],
        ], [
            'token.required' => 'Token pemasangan wajib diisi.',
        ]);

        if (! $this->installer->tokenCocok($validated['token'])) {
            // Redirect relatif: skema/host tidak diambil dari
            // permintaan/referer, jadi di belakang tunnel HTTPS
            // browser tidak diarahkan turun ke alamat http.
            // away() memakai path apa adanya; redirect() biasa
            // akan mengabsolutkannya memakai skema/host permintaan.
            return redirect()->away(route('installer', [], false))
                ->withErrors([
                    'token' => 'Token pemasangan tidak cocok, atau berkas '
                        .'storage/app/token-pemasangan.txt belum dibuat/berisi '
                        .'token acak minimal 32 karakter. Periksa kembali berkas '
                        .'itu lewat File Manager, lalu coba lagi.',
                ]);
        }

        $request->session()->put(
            'installer_token_hash',
            $this->installer->hashTokenBerkas()
        );
        $request->session()->regenerate();

        return redirect()->away(route('installer', [], false));
    }

    public function tesDatabase(Request $request): JsonResponse
    {
        $this->pastikanBelumTerkunci();
        $this->pastikanTokenValid($request);

        $validated = $this->validasiDatabase($request);
        $hasil = $this->installer->tesKoneksi($validated);

        return response()->json($hasil, $hasil['ok'] ? 200 : 422);
    }

    public function store(Request $request): View|RedirectResponse
    {
        $this->pastikanBelumTerkunci();
        $this->pastikanTokenValid($request);

        $validated = array_merge(
            $this->validasiDatabase($request),
            $this->validasiDesaDanAdmin($request),
        );

        if (! $this->serverCheck->semuaKritisLulus()) {
            return back()->withInput($this->inputAman($request))->withErrors([
                'installer' => 'Syarat server belum terpenuhi: '
                    .implode(', ', $this->serverCheck->kritisGagal())
                    .'. Perbaiki item bertanda Gagal pada langkah Periksa server, lalu coba lagi.',
            ]);
        }

        // Pasangan kunci Turnstile diperiksa ke Cloudflare sebelum
        // disimpan (token dummy siteverify): secret salah ketik
        // ditolak agar admin tidak terkunci captcha sejak pemasangan
        // pertama. Bila Cloudflare tidak terjangkau, pemasangan
        // lanjut tanpa captcha (kunci belum terperiksa tidak
        // diaktifkan) dan halaman selesai memberi peringatan.
        $peringatanCaptcha = null;
        $secretTurnstile = trim((string) ($validated['turnstile_secret_key'] ?? ''));
        if ($secretTurnstile !== '') {
            $hasil = $this->turnstile->periksaSecretKunci($secretTurnstile);
            if ($hasil === TurnstileService::KUNCI_TIDAK_VALID) {
                return back()->withInput($this->inputAman($request))->withErrors([
                    'turnstile_secret_key' => 'Secret key Turnstile tidak valid menurut Cloudflare. Periksa kembali secret key dari dashboard Cloudflare Turnstile (jangan tertukar dengan site key), lalu coba lagi. Kosongkan kedua kunci untuk memasang tanpa captcha.',
                ]);
            }
            if ($hasil === TurnstileService::KUNCI_TIDAK_TERJANGKAU) {
                $validated['turnstile_site_key'] = null;
                $validated['turnstile_secret_key'] = null;
                $peringatanCaptcha = 'Captcha Turnstile tidak diaktifkan karena server tidak dapat menghubungi Cloudflare untuk memeriksa kuncinya. Pemasangan tetap selesai tanpa captcha; isi site key dan secret key nanti di menu Pengaturan Desa setelah masuk.';
            }
        }

        try {
            $this->installer->pasang($validated, $validated['app_url']);
        } catch (InstallerGagalException $e) {
            return back()->withInput($this->inputAman($request))->withErrors([
                'installer' => $e->getMessage(),
            ]);
        }

        return view('installer.selesai', [
            'username' => $validated['admin_username'],
            'namaDesa' => $validated['nama_desa'],
            'peringatanCaptcha' => $peringatanCaptcha,
        ]);
    }

    private function pastikanBelumTerkunci(): void
    {
        abort_if(
            $this->installer->terkunci(),
            403,
            'AwanDesa sudah terpasang; installer terkunci permanen.'
        );
    }

    private function tokenSesiValid(Request $request): bool
    {
        return $this->installer->sesiTokenValid(
            $request->session()->get('installer_token_hash')
        );
    }

    private function pastikanTokenValid(Request $request): void
    {
        abort_unless(
            $this->tokenSesiValid($request),
            403,
            'Token pemasangan wajib diisi dan cocok dengan berkas '
                .'storage/app/token-pemasangan.txt.'
        );
    }

    /**
     * @return array{db_host: ?string, db_port: ?int, db_nama: string, db_username: ?string, db_password: ?string}
     */
    private function validasiDatabase(Request $request): array
    {
        $mysql = $this->installer->koneksi() === 'mysql';

        $validated = $request->validate([
            // Regex host/nama mencegah injeksi ke DSN PDO.
            'db_host' => [
                $mysql ? 'required' : 'nullable', 'string', 'max:255',
                'regex:/^[A-Za-z0-9._-]+$/',
            ],
            'db_port' => [
                $mysql ? 'required' : 'nullable', 'integer', 'min:1', 'max:65535',
            ],
            'db_nama' => $mysql
                ? ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_$-]+$/']
                : ['required', 'string', 'max:500', 'regex:/^[^\r\n]+$/'],
            'db_username' => [
                $mysql ? 'required' : 'nullable', 'string', 'max:64',
                'regex:/^[^\r\n]+$/',
            ],
            'db_password' => ['nullable', 'string', 'max:255', 'regex:/^[^\r\n]*$/'],
        ], [
            'db_host.required' => 'Host database wajib diisi (biasanya localhost).',
            'db_host.regex' => 'Host database hanya boleh berisi huruf, angka, titik, garis bawah, dan tanda hubung.',
            'db_port.required' => 'Port database wajib diisi (biasanya 3306).',
            'db_port.integer' => 'Port database harus berupa angka.',
            'db_nama.required' => 'Nama database wajib diisi.',
            'db_nama.regex' => 'Nama database hanya boleh berisi huruf, angka, garis bawah, tanda dolar, dan tanda hubung.',
            'db_username.required' => 'Username database wajib diisi.',
        ]);

        return [
            'db_host' => $validated['db_host'] ?? null,
            'db_port' => isset($validated['db_port']) ? (int) $validated['db_port'] : null,
            'db_nama' => $validated['db_nama'],
            'db_username' => $validated['db_username'] ?? null,
            'db_password' => $validated['db_password'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validasiDesaDanAdmin(Request $request): array
    {
        return $request->validate([
            // APP_URL dikonfirmasi operator, bukan dipercaya dari
            // header Host yang dapat dipalsukan.
            'app_url' => [
                'required', 'string', 'max:255',
                'regex:#^https?://[A-Za-z0-9.-]+(?::\d+)?(?:/[A-Za-z0-9._~/-]*)?$#',
            ],
            'nama_desa' => ['required', 'string', 'max:100'],
            'kecamatan' => ['required', 'string', 'max:100'],
            'kabupaten' => ['required', 'string', 'max:100'],
            'provinsi' => ['required', 'string', 'max:100'],
            'kode_wilayah' => ['nullable', 'string', 'max:20'],
            'alamat' => ['nullable', 'string', 'max:255'],
            'telepon' => ['nullable', 'string', 'max:30'],
            'email_desa' => ['nullable', 'email', 'max:100'],
            'website' => ['nullable', 'url', 'max:255'],
            'nama_kepala_desa' => ['nullable', 'string', 'max:100'],
            // Captcha Turnstile opsional berpasangan: kosongkan
            // keduanya untuk memasang tanpa captcha; dapat diisi
            // kapan saja nanti di Pengaturan Desa.
            'turnstile_site_key' => [
                'nullable', 'string', 'max:255',
                'required_with:turnstile_secret_key',
            ],
            'turnstile_secret_key' => [
                'nullable', 'string', 'max:255',
                'required_with:turnstile_site_key',
            ],
            'admin_nama' => ['required', 'string', 'max:100'],
            // Regex username sama dengan pengelolaan akun (Task 4).
            'admin_username' => [
                'required', 'string', 'max:50',
                'regex:/^[a-z0-9._-]+$/',
            ],
            'admin_password' => ['required', 'string', 'confirmed', Password::min(10)],
        ], [
            'app_url.required' => 'Alamat aplikasi wajib diisi.',
            'app_url.regex' => 'Alamat aplikasi harus berupa URL http/https yang valid, misalnya https://desa.example.id.',
            'nama_desa.required' => 'Nama desa wajib diisi.',
            'kecamatan.required' => 'Kecamatan wajib diisi.',
            'kabupaten.required' => 'Kabupaten wajib diisi.',
            'provinsi.required' => 'Provinsi wajib diisi.',
            'email_desa.email' => 'Format email desa tidak valid.',
            'website.url' => 'Format website desa tidak valid (awali dengan https://).',
            'turnstile_site_key.required_with' => 'Site key Turnstile wajib diisi bila secret key diisi. Kosongkan keduanya untuk tanpa captcha.',
            'turnstile_secret_key.required_with' => 'Secret key Turnstile wajib diisi bila site key diisi. Kosongkan keduanya untuk tanpa captcha.',
            'admin_nama.required' => 'Nama admin wajib diisi.',
            'admin_username.required' => 'Username admin wajib diisi.',
            'admin_username.regex' => 'Username hanya boleh huruf kecil, angka, titik, garis bawah, dan tanda hubung.',
            'admin_password.required' => 'Kata sandi admin wajib diisi.',
            'admin_password.confirmed' => 'Konfirmasi kata sandi admin tidak sama.',
        ]);
    }

    /**
     * Input lama yang aman ditampilkan kembali: tanpa kata sandi apa pun.
     *
     * @return array<string, mixed>
     */
    private function inputAman(Request $request): array
    {
        return $request->except([
            'db_password',
            'turnstile_secret_key',
            'admin_password',
            'admin_password_confirmation',
        ]);
    }
}
