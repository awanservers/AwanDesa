<?php

namespace App\Http\Controllers;

use App\Models\PengaturanDesa;
use App\Services\TurnstileService;
use App\Support\Audit;
use App\Support\PolaNomorSurat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Identitas desa (singleton PengaturanDesa). Lihat dan ubah dicek izin
 * pengaturan.lihat / pengaturan.ubah pada rute; perubahan tercatat
 * di audit log.
 */
class PengaturanDesaController extends Controller
{
    /** Kolom identitas yang boleh diubah lewat form ini. */
    private const KOLOM = [
        'nama_desa', 'kecamatan', 'kabupaten', 'provinsi', 'kode_wilayah',
        'alamat', 'telepon', 'email', 'jam_layanan', 'website', 'nama_kepala_desa',
        'kode_pos', 'kode_desa_singkat', 'pola_nomor_surat',
    ];

    public function index(Request $request): Response
    {
        $pengaturan = PengaturanDesa::current();

        return Inertia::render('Pengaturan/Desa', [
            'pengaturan' => [
                ...$pengaturan->only(self::KOLOM),
                // Captcha Turnstile: site key boleh tampil kembali,
                // secret tidak pernah dikirim utuh ke frontend; cukup
                // penanda sudah terisi atau belum.
                'turnstile_site_key' => $pengaturan->turnstile_site_key,
                'turnstile_secret_terisi' => $pengaturan->turnstileSecretTerisi(),
                'logo_url' => $pengaturan->logo_path === null
                    ? null
                    : Storage::disk('public')->url($pengaturan->logo_path),
                // Versi monotonik untuk draf lokal dan cek simpan basi:
                // draf atau form dari versi lama tidak menimpa data
                // yang sudah berubah di server.
                'versi' => (int) $pengaturan->versi,
            ],
            'dapat_ubah' => $request->user()->can('pengaturan.ubah'),
            'tab' => in_array($request->query('tab'), ['kop', 'keamanan', 'publik'], true)
                ? $request->query('tab')
                : 'identitas',
        ]);
    }

    public function update(Request $request, TurnstileService $turnstile): RedirectResponse
    {
        $validated = $request->validate([
            'nama_desa' => ['required', 'string', 'max:100'],
            'kecamatan' => ['required', 'string', 'max:100'],
            'kabupaten' => ['required', 'string', 'max:100'],
            'provinsi' => ['required', 'string', 'max:100'],
            'kode_wilayah' => ['nullable', 'string', 'max:20'],
            'alamat' => ['nullable', 'string', 'max:255'],
            'telepon' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+() .-]+$/'],
            'email' => ['nullable', 'email', 'max:100'],
            // Teks bebas singkat untuk halaman kontak publik,
            // mis. "Senin-Jumat, 08.00-15.00 WIB".
            'jam_layanan' => ['nullable', 'string', 'max:255'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'nama_kepala_desa' => ['nullable', 'string', 'max:100'],
            'kode_pos' => ['nullable', 'string', 'regex:/^[0-9]{5}$/'],
            // Kode singkat masuk ke nomor surat: tanpa garis miring
            // atau spasi agar pola nomor tidak ambigu.
            'kode_desa_singkat' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9-]+$/'],
            'pola_nomor_surat' => [
                'nullable', 'string', 'max:100',
                // Delegasikan ke validator yang sama dengan
                // SuratService agar pola yang lolos simpan (mis.
                // kurung kurawal tidak seimbang) tidak baru macet
                // saat surat dibuat. Kosong berarti kembali ke
                // pola bawaan, jadi tidak divalidasi di sini.
                function (string $atribut, mixed $nilai, \Closure $gagal): void {
                    if (! is_string($nilai) || trim($nilai) === '') {
                        return;
                    }
                    $kesalahan = PolaNomorSurat::validasi(trim($nilai));
                    if ($kesalahan !== null) {
                        $gagal($kesalahan);
                    }
                },
            ],
            // Logo tampil di kop surat dan website publik: hanya gambar
            // raster umum (SVG ditolak karena dapat memuat skrip),
            // maksimal 2 MB dan 2000x2000 piksel. Nama berkas dibuat
            // server, bukan dari nama unggahan pengguna.
            'logo' => [
                'nullable', 'file', 'image', 'mimes:png,jpg,jpeg,webp',
                'max:2048', 'dimensions:max_width=2000,max_height=2000',
            ],
            'hapus_logo' => ['nullable', 'boolean'],
            // Captcha Turnstile opsional, berpasangan: keduanya terisi
            // berarti aktif, site key dikosongkan berarti mati (secret
            // ikut dibuang). Secret kosong pada form berarti tidak
            // diubah, karena secret tersimpan tidak pernah ditampilkan.
            'turnstile_site_key' => ['nullable', 'string', 'max:255'],
            'turnstile_secret_key' => ['nullable', 'string', 'max:255'],
            // Versi data saat form dibuka; dicek ulang di dalam
            // transaksi terhadap baris terkunci.
            'versi_dasar' => ['required', 'integer', 'min:1'],
        ], [
            'nama_desa.required' => 'Nama desa wajib diisi.',
            'kecamatan.required' => 'Kecamatan wajib diisi.',
            'kabupaten.required' => 'Kabupaten wajib diisi.',
            'provinsi.required' => 'Provinsi wajib diisi.',
            'telepon.regex' => 'Telepon hanya boleh berisi angka, spasi, tanda +, kurung, titik, dan tanda hubung.',
            'email.email' => 'Format email desa tidak valid.',
            'website.url' => 'Format website desa tidak valid (awali dengan https://).',
            'kode_pos.regex' => 'Kode pos harus terdiri dari 5 digit angka.',
            'kode_desa_singkat.regex' => 'Kode desa singkat hanya boleh berisi huruf, angka, dan tanda hubung.',
            'logo.image' => 'Logo harus berupa berkas gambar.',
            'logo.mimes' => 'Logo harus berformat PNG, JPG, atau WebP.',
            'logo.max' => 'Ukuran logo maksimal 2 MB.',
            'logo.dimensions' => 'Dimensi logo maksimal 2000x2000 piksel.',
            'versi_dasar.required' => 'Versi data tidak ditemukan. Muat ulang halaman lalu coba lagi.',
        ]);

        $data = [];
        foreach (self::KOLOM as $kolom) {
            // Kolom yang tidak dikirim tidak disentuh; kolom yang
            // dikirim kosong berarti dikosongkan.
            if (! array_key_exists($kolom, $validated)) {
                continue;
            }
            $nilai = $validated[$kolom];
            $data[$kolom] = is_string($nilai) && trim($nilai) !== '' ? trim($nilai) : null;
        }

        // Kode desa singkat kosong dibuatkan dari nama desa (nilai
        // awal saat pertama disimpan), pola kosong kembali ke bawaan.
        if (array_key_exists('kode_desa_singkat', $data)
            && $data['kode_desa_singkat'] === null) {
            $data['kode_desa_singkat'] = PengaturanDesa::kodeDesaSingkatDariNama(
                (string) ($data['nama_desa'] ?? '')
            );
        }
        if (array_key_exists('pola_nomor_surat', $data)
            && $data['pola_nomor_surat'] === null) {
            $data['pola_nomor_surat'] = PengaturanDesa::POLA_NOMOR_SURAT_BAWAAN;
        }

        $peringatanCaptcha = $this->terapkanTurnstile($request, $validated, $data, $turnstile);

        $pengaturan = PengaturanDesa::current();
        $logoBaru = null;

        /** @var UploadedFile|null $logo */
        $logo = $request->file('logo');
        if ($logo !== null) {
            $logoBaru = $this->simpanLogo($logo);
            $data['logo_path'] = $logoBaru;
        } elseif ($request->boolean('hapus_logo')) {
            $data['logo_path'] = null;
        }

        try {
            // Logo lama diambil dari baris terkunci di dalam transaksi,
            // bukan dari bacaan sebelum transaksi yang bisa basi.
            $logoLama = DB::transaction(
                function () use ($request, $pengaturan, $data, $validated): ?string {
                    $terkunci = PengaturanDesa::query()
                        ->whereKey($pengaturan->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ((int) $terkunci->versi !== (int) $validated['versi_dasar']) {
                        throw ValidationException::withMessages([
                            'pengaturan' => 'Data pengaturan sudah berubah sejak halaman dibuka. Muat ulang halaman, periksa isian terbaru, lalu simpan lagi.',
                        ]);
                    }

                    $perubahan = [];
                    foreach ($data as $kolom => $nilai) {
                        if ($kolom === 'turnstile_secret_key') {
                            // Bandingkan tanpa meledak bila secret lama
                            // tidak terdekripsi; audit hanya penanda
                            // terisi/kosong (Audit juga menyamarkan
                            // kunci bernama secret).
                            if ($terkunci->turnstileSecret() !== $nilai) {
                                $perubahan[$kolom] = [
                                    $terkunci->turnstileSecretTerisi() ? '[terisi]' : '[kosong]',
                                    $nilai === null ? '[kosong]' : '[terisi]',
                                ];
                            }

                            continue;
                        }
                        if ($terkunci->{$kolom} !== $nilai) {
                            $perubahan[$kolom] = [$terkunci->{$kolom}, $nilai];
                        }
                    }

                    if ($perubahan === []) {
                        return null;
                    }

                    $logoLama = $terkunci->logo_path;
                    if (array_key_exists('turnstile_secret_key', $data)
                        && $terkunci->turnstileSecretTerisi()
                        && $terkunci->turnstileSecret() === null) {
                        // Secret lama tidak terdekripsi: cast encrypted
                        // mendekripsi nilai original saat cek dirty dan
                        // akan meledak. Netralkan original-nya; nilai
                        // baru di $data tetap yang disimpan.
                        $atribut = $terkunci->getAttributes();
                        $atribut['turnstile_secret_key'] = null;
                        $terkunci->setRawAttributes($atribut, true);
                    }
                    $terkunci->forceFill([
                        ...$data,
                        'versi' => (int) $terkunci->versi + 1,
                    ])->save();
                    Audit::catat($request->user(), 'pengaturan_desa_diubah', $terkunci, $perubahan);

                    return array_key_exists('logo_path', $data)
                        && $data['logo_path'] !== $logoLama
                        ? $logoLama
                        : null;
                }
            );
        } catch (Throwable $e) {
            // Penyimpanan gagal (termasuk versi basi): jangan tinggalkan
            // berkas logo baru yang yatim.
            if ($logoBaru !== null) {
                $this->hapusBerkasLogo($logoBaru);
            }
            throw $e;
        }

        // Logo lama dibersihkan hanya setelah data baru tersimpan.
        if ($logoLama !== null) {
            $this->hapusBerkasLogo($logoLama);
        }

        $status = 'Pengaturan desa berhasil disimpan.';
        if ($peringatanCaptcha !== null) {
            $status .= ' '.$peringatanCaptcha;
        }

        return redirect()->route('pengaturan.desa.index')
            ->with('status', $status);
    }

    /**
     * Terapkan isian Turnstile ke $data bila kolomnya dikirim.
     * Kolom tidak dikirim = kunci tersimpan tidak disentuh (form lama
     * dan tes identitas tetap aman). Pasangan tidak lengkap ditolak
     * agar captcha tidak diam-diam nonaktif padahal admin mengira
     * aktif.
     *
     * Pasangan yang berubah diperiksa dulu ke Cloudflare sebelum
     * disimpan (token dummy siteverify): secret tidak valid ditolak
     * agar admin tidak terkunci di luar oleh captcha yang tidak akan
     * pernah lolos. Bila Cloudflare tidak terjangkau, perubahan
     * captcha ditahan (kunci lama dipertahankan) tetapi pengaturan
     * lain tetap disimpan; pesan peringatan dikembalikan untuk
     * ditampilkan bersama status simpan. Pasangan tidak berubah dan
     * mematikan captcha tidak butuh jaringan.
     *
     * @param  array<string, mixed>  $validated
     * @param  array<string, mixed>  $data
     * @return string|null peringatan captcha yang ditahan, bila ada
     */
    private function terapkanTurnstile(
        Request $request,
        array $validated,
        array &$data,
        TurnstileService $turnstile,
    ): ?string {
        if (! $request->hasAny(['turnstile_site_key', 'turnstile_secret_key'])) {
            return null;
        }

        $site = isset($validated['turnstile_site_key'])
            && trim((string) $validated['turnstile_site_key']) !== ''
            ? trim((string) $validated['turnstile_site_key'])
            : null;
        $secretBaru = isset($validated['turnstile_secret_key'])
            && trim((string) $validated['turnstile_secret_key']) !== ''
            ? trim((string) $validated['turnstile_secret_key'])
            : null;

        if ($site === null && $secretBaru !== null) {
            throw ValidationException::withMessages([
                'turnstile_site_key' => 'Site key Turnstile wajib diisi bila secret key diisi. Kosongkan keduanya untuk mematikan captcha.',
            ]);
        }

        $tersimpan = PengaturanDesa::current();
        if ($site !== null && $secretBaru === null
            && ! $tersimpan->turnstileSecretTerisi()) {
            throw ValidationException::withMessages([
                'turnstile_secret_key' => 'Secret key Turnstile wajib diisi bila site key diisi.',
            ]);
        }

        if ($site === null) {
            // Mematikan captcha membuang secret tersimpan sekalian;
            // selalu boleh, termasuk saat jaringan bermasalah.
            $data['turnstile_site_key'] = null;
            $data['turnstile_secret_key'] = null;

            return null;
        }

        $siteTersimpan = trim((string) $tersimpan->turnstile_site_key);
        $secretTersimpan = $tersimpan->turnstileSecret();
        $secretEfektif = $secretBaru ?? $secretTersimpan;

        if ($secretEfektif === null) {
            // Secret tersimpan ada tetapi tidak dapat dibaca (APP_KEY
            // berganti). Mengaktifkan/mengubah pasangan tanpa secret
            // baru akan mengunci login; minta isi ulang. Pasangan
            // yang sama persis dibiarkan (sudah keadaan lama).
            if ($site === $siteTersimpan) {
                $data['turnstile_site_key'] = $site;

                return null;
            }
            throw ValidationException::withMessages([
                'turnstile_secret_key' => 'Secret key Turnstile tersimpan tidak dapat dibaca (kunci aplikasi server berubah). Isi ulang secret key dari dashboard Cloudflare Turnstile, lalu simpan lagi.',
            ]);
        }

        $berubah = $site !== $siteTersimpan
            || ($secretBaru !== null && $secretBaru !== $secretTersimpan);
        if ($berubah) {
            $hasil = $turnstile->periksaSecretKunci($secretEfektif);
            if ($hasil === TurnstileService::KUNCI_TIDAK_VALID) {
                throw ValidationException::withMessages([
                    'turnstile_secret_key' => 'Secret key Turnstile tidak valid menurut Cloudflare. Periksa kembali secret key dari dashboard Cloudflare Turnstile (jangan tertukar dengan site key), lalu simpan lagi. Kunci tidak disimpan agar admin tidak terkunci di luar.',
                ]);
            }
            if ($hasil === TurnstileService::KUNCI_TIDAK_TERJANGKAU) {
                // Jangan simpan kunci yang belum terperiksa, tetapi
                // jangan blokir pengaturan lain juga.
                return 'Namun kunci captcha Turnstile tidak diubah karena server tidak dapat menghubungi Cloudflare untuk memeriksanya. Pengaturan lain sudah tersimpan; coba simpan kunci captcha lagi nanti.';
            }
        }

        $data['turnstile_site_key'] = $site;
        if ($secretBaru !== null) {
            $data['turnstile_secret_key'] = $secretBaru;
        }
        // Site terisi + secret form kosong: secret lama dipertahankan
        // (kolom tidak masuk $data).

        return null;
    }

    /**
     * Simpan logo dengan nama acak buatan server. Bila GD tersedia,
     * gambar dikodekan ulang dari pikselnya sehingga metadata dan
     * muatan tambahan di luar gambar tidak ikut tersimpan; bila GD
     * tidak tersedia, berkas tervalidasi disimpan apa adanya.
     */
    private function simpanLogo(UploadedFile $logo): string
    {
        $ekstensi = match ($logo->getMimeType()) {
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            default => throw ValidationException::withMessages([
                'logo' => 'Logo harus berformat PNG, JPG, atau WebP.',
            ]),
        };
        $path = 'logo/'.Str::random(40).'.'.$ekstensi;

        if (extension_loaded('gd')) {
            $isi = $this->kodekanUlang($logo, $ekstensi);
            if ($isi === null || ! Storage::disk('public')->put($path, $isi)) {
                throw ValidationException::withMessages([
                    'logo' => 'Logo gagal diproses. Silakan coba berkas gambar lain.',
                ]);
            }

            return $path;
        }

        $tersimpan = $logo->storeAs('logo', basename($path), 'public');
        if ($tersimpan === false) {
            throw ValidationException::withMessages([
                'logo' => 'Logo gagal disimpan. Silakan coba lagi.',
            ]);
        }

        return $tersimpan;
    }

    private function kodekanUlang(UploadedFile $logo, string $ekstensi): ?string
    {
        $mentah = file_get_contents($logo->getRealPath());
        if ($mentah === false) {
            return null;
        }
        $gambar = @imagecreatefromstring($mentah);
        if ($gambar === false) {
            return null;
        }

        // Pertahankan transparansi PNG/WebP.
        imagealphablending($gambar, false);
        imagesavealpha($gambar, true);

        ob_start();
        $berhasil = match ($ekstensi) {
            'png' => imagepng($gambar),
            'jpg' => imagejpeg($gambar, null, 90),
            'webp' => function_exists('imagewebp') && imagewebp($gambar, null, 90),
            default => false,
        };
        $isi = ob_get_clean();
        imagedestroy($gambar);

        return $berhasil && is_string($isi) && $isi !== '' ? $isi : null;
    }

    /**
     * Hapus berkas logo kita sendiri dan perhatikan hasilnya: kegagalan
     * dicatat di log agar berkas yatim dapat dibersihkan manual, bukan
     * diam-diam diabaikan.
     */
    private function hapusBerkasLogo(string $path): void
    {
        if (! str_starts_with($path, 'logo/') || str_contains($path, '..')) {
            Log::warning('Path logo di luar folder logo tidak dihapus.', [
                'path' => $path,
            ]);

            return;
        }
        // Salinan snapshot surat bernama logo/<hash isi>.<ext> dan
        // dipakai arsip cetak ulang; hanya path spesifik logo
        // pengaturan (nama acak) yang boleh dihapus di sini.
        if (preg_match('#^logo/[a-f0-9]{64}\.(?:png|jpg|webp)$#', $path) === 1) {
            Log::warning('Salinan logo snapshot surat tidak dihapus.', [
                'path' => $path,
            ]);

            return;
        }

        $disk = Storage::disk('public');
        if ($disk->exists($path) && ! $disk->delete($path)) {
            Log::warning('Berkas logo lama gagal dihapus.', ['path' => $path]);
        }
    }
}
