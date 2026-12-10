<?php

namespace App\Http\Controllers\Publik;

use App\Models\Pengaduan;
use App\Services\TurnstileService;
use App\Support\FotoPenduduk;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * Form pengaduan warga publik (v0.4.0 task 3): warga mengirim
 * tanpa login; pengaduan tidak tampil publik dan data pengadu
 * (nama, HP) hanya untuk panel berizin pengaduan. Anti spam
 * berlapis: throttle per IP + per nomor HP (rute), honeypot, dan
 * captcha Turnstile bila admin mengaktifkannya. Foto lampiran
 * opsional disimpan privat dengan encode ulang (EXIF hilang)
 * lewat jalur yang sama dengan foto penduduk.
 */
class PengaduanController extends KontrolerPublik
{
    /** Direktori foto lampiran di disk privat. */
    public const DIREKTORI_FOTO = 'pengaduan/foto';

    private const PESAN_SUKSES = 'Pengaduan Anda sudah terkirim. '
        .'Petugas desa akan menindaklanjutinya dan dapat menghubungi '
        .'Anda melalui nomor HP yang dicantumkan. Terima kasih.';

    public function index(TurnstileService $turnstile): View
    {
        return view('publik.pengaduan', [
            ...$this->dataLayout('pengaduan'),
            'kategori' => Pengaduan::KATEGORI,
            'turnstile_site_key' => $turnstile->siteKey(),
        ]);
    }

    public function store(
        Request $request,
        TurnstileService $turnstile,
    ): RedirectResponse {
        // Honeypot: kolom tersembunyi yang hanya diisi bot.
        // Jawab seolah sukses agar bot tidak belajar, tanpa
        // menyimpan apa pun dan tanpa membakar verifikasi captcha.
        $jebakan = $request->input('alamat_web');
        // Array/objek di kolom honeypot juga tanda bot: manusia
        // tidak pernah mengisi kolom tersembunyi ini.
        if ($jebakan !== null
            && (! is_string($jebakan) || trim($jebakan) !== '')) {
            return redirect()->route('publik.pengaduan')
                ->with('sukses', self::PESAN_SUKSES);
        }

        $tervalidasi = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'hp' => [
                'required', 'string', 'max:20',
                function (string $atribut, mixed $nilai, Closure $gagal): void {
                    if (Pengaduan::normalisasiHp(is_string($nilai) ? $nilai : null) === null) {
                        $gagal('Nomor HP tidak valid. Gunakan nomor HP '
                            .'Indonesia, contoh 0812-3456-7890.');
                    }
                },
            ],
            'kategori' => [
                'required', 'string',
                Rule::in(array_keys(Pengaduan::KATEGORI)),
            ],
            'judul' => ['required', 'string', 'max:200'],
            'isi' => ['required', 'string', 'max:5000'],
            // Pola unggah foto konten: raster umum saja (SVG
            // ditolak), maksimal 5 MB dan sisi 6000 piksel; total
            // piksel dibatasi lagi saat encode ulang.
            'foto' => [
                'nullable', 'file', 'image',
                'mimes:jpg,jpeg,png,webp', 'max:5120',
                'dimensions:max_width=6000,max_height=6000',
            ],
        ], [
            'nama.required' => 'Nama lengkap wajib diisi.',
            'nama.max' => 'Nama lengkap maksimal 100 karakter.',
            'hp.required' => 'Nomor HP wajib diisi.',
            'hp.max' => 'Nomor HP maksimal 20 karakter.',
            'kategori.required' => 'Kategori wajib dipilih.',
            'kategori.in' => 'Kategori tidak dikenal. Pilih salah satu kategori yang tersedia.',
            'judul.required' => 'Judul pengaduan wajib diisi.',
            'judul.max' => 'Judul pengaduan maksimal 200 karakter.',
            'isi.required' => 'Isi pengaduan wajib diisi.',
            'isi.max' => 'Isi pengaduan maksimal 5000 karakter.',
            'foto.image' => 'Foto lampiran harus berupa gambar.',
            'foto.mimes' => 'Foto lampiran harus berformat JPG, PNG, atau WebP.',
            'foto.max' => 'Foto lampiran maksimal 5 MB.',
            'foto.dimensions' => 'Dimensi foto lampiran maksimal 6000x6000 piksel.',
        ]);

        // Captcha dicek sesudah validasi dasar (isian salah tidak
        // membakar token sekali pakai) dan sebelum berkas disentuh.
        // Nonaktif berarti periksa() lulus tanpa jaringan.
        $token = $request->input('cf-turnstile-response');
        $galatCaptcha = $turnstile->periksa(
            is_string($token) ? $token : null,
            $request->ip(),
            'pengaduan',
            $request->getHost(),
        );
        if ($galatCaptcha !== null) {
            throw ValidationException::withMessages([
                'cf-turnstile-response' => $galatCaptcha,
            ]);
        }

        $fotoPath = null;
        if ($request->hasFile('foto')) {
            $fotoPath = FotoPenduduk::simpan(
                $request->file('foto'),
                self::DIREKTORI_FOTO,
                'privat',
                'foto',
            );
        }

        try {
            Pengaduan::create([
                'nama' => trim($tervalidasi['nama']),
                'hp' => Pengaduan::normalisasiHp($tervalidasi['hp']),
                'kategori' => $tervalidasi['kategori'],
                'judul' => trim($tervalidasi['judul']),
                'isi' => trim($tervalidasi['isi']),
                'foto_path' => $fotoPath,
                'status' => Pengaduan::STATUS_BARU,
            ]);
        } catch (Throwable $e) {
            // Jangan tinggalkan foto yatim di disk privat.
            FotoPenduduk::hapus($fotoPath);
            Log::warning('Pengaduan gagal disimpan.', [
                'kelas' => $e::class,
            ]);

            throw ValidationException::withMessages([
                'pengaduan' => 'Pengaduan gagal terkirim karena gangguan '
                    .'sistem. Coba lagi sebentar lagi.',
            ]);
        }

        // Sukses tidak menggemakan data pengadu sama sekali.
        return redirect()->route('publik.pengaduan')
            ->with('sukses', self::PESAN_SUKSES);
    }
}
