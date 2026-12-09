<?php

namespace App\Http\Controllers\Konten;

use App\Http\Controllers\Controller;
use App\Models\Artikel;
use App\Models\KategoriArtikel;
use App\Support\Audit;
use App\Support\FotoKonten;
use App\Support\PelanggaranUnik;
use App\Support\SlugKonten;
use App\Support\WaktuKonten;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Artikel website publik di menu Konten panel. Izin dicek per aksi
 * di rute (konten.lihat/tambah/ubah/hapus; admin lolos semua).
 * Slug dibuat otomatis dari judul dan tidak berubah saat judul
 * diganti, agar tautan publik yang sudah tersebar tidak putus.
 * Kategori boleh kosong: artikel tanpa kategori tetap tampil di
 * daftar publik, hanya tidak masuk saringan kategori. Tanggal
 * terbit isian formulir adalah jam dinding Jakarta, disimpan UTC
 * (WaktuKonten).
 */
class ArtikelController extends Controller
{
    private const DIREKTORI_FOTO = 'konten/artikel';

    public function index(Request $request): Response
    {
        $artikel = Artikel::query()
            ->with('kategori:id,nama')
            ->orderByDesc('diterbitkan_pada')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Artikel $a): array => [
                'id' => $a->id,
                'judul' => $a->judul,
                'slug' => $a->slug,
                'status' => $a->status,
                'terbit_publik' => $a->terbitPublik(),
                'kategori' => $a->kategori === null ? null : [
                    'id' => $a->kategori->id,
                    'nama' => $a->kategori->nama,
                ],
                'foto_sampul_url' => FotoKonten::url($a->foto_sampul_path),
                'diterbitkan_pada' => WaktuKonten::tampil(
                    $a->diterbitkan_pada,
                ),
            ])->all();

        return Inertia::render('Konten/Artikel/Index', [
            'artikel' => $artikel,
            'izin' => $this->izin($request),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Konten/Artikel/Form', [
            'artikel' => null,
            'kategori' => $this->opsiKategori(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validasi($request);
        $foto = $this->simpanFoto($request);

        try {
            $artikel = $this->buatDenganSlugUnik($data, $foto);
        } catch (Throwable $e) {
            FotoKonten::hapus($foto);
            throw $e;
        }

        Audit::catat($request->user(), 'artikel_dibuat', $artikel, [
            'judul' => [null, $artikel->judul],
            'slug' => [null, $artikel->slug],
            'kategori_artikel_id' => [null, $artikel->kategori_artikel_id],
            'status' => [null, $artikel->status],
            'diterbitkan_pada' => [null, $this->teksWaktu($artikel->diterbitkan_pada)],
            'foto_sampul_path' => [null, $artikel->foto_sampul_path],
            'isi' => [null, $this->ringkasIsi($artikel->isi)],
        ]);

        return redirect()->route('konten.artikel.index')->with(
            'status',
            $this->pesanSimpan($artikel, baru: true),
        );
    }

    public function edit(Request $request, Artikel $artikel): Response
    {
        return Inertia::render('Konten/Artikel/Form', [
            'artikel' => [
                'id' => $artikel->id,
                'judul' => $artikel->judul,
                'slug' => $artikel->slug,
                'kategori_artikel_id' => $artikel->kategori_artikel_id,
                'ringkasan' => $artikel->ringkasan,
                'isi' => $artikel->isi,
                'status' => $artikel->status,
                'diterbitkan_pada' => WaktuKonten::keFormulir(
                    $artikel->diterbitkan_pada,
                ),
                'foto_sampul_url' => FotoKonten::url($artikel->foto_sampul_path),
            ],
            'kategori' => $this->opsiKategori(),
        ]);
    }

    public function update(Request $request, Artikel $artikel): RedirectResponse
    {
        $data = $this->validasi($request);
        $fotoBaru = $this->simpanFoto($request);
        $fotoLama = $artikel->foto_sampul_path;

        if ($fotoBaru !== null) {
            $data['foto_sampul_path'] = $fotoBaru;
        } elseif ($request->boolean('hapus_foto_sampul')) {
            $data['foto_sampul_path'] = null;
        }

        $sebelum = $this->potretAudit($artikel);
        try {
            // Slug sengaja tidak disentuh: tautan publik tetap hidup
            // walau judul diganti.
            $artikel->update($data);
        } catch (Throwable $e) {
            FotoKonten::hapus($fotoBaru);
            throw $e;
        }

        // Berkas lama dibersihkan hanya setelah data baru tersimpan.
        if (array_key_exists('foto_sampul_path', $data)
            && $data['foto_sampul_path'] !== $fotoLama) {
            FotoKonten::hapus($fotoLama);
        }

        $perubahan = [];
        foreach ($this->potretAudit($artikel->fresh()) as $kolom => $nilai) {
            if ($sebelum[$kolom] !== $nilai) {
                $perubahan[$kolom] = [$sebelum[$kolom], $nilai];
            }
        }
        if ($perubahan !== []) {
            Audit::catat($request->user(), 'artikel_diubah', $artikel, $perubahan);
        }

        return redirect()->route('konten.artikel.index')
            ->with('status', $this->pesanSimpan($artikel, baru: false));
    }

    public function destroy(Request $request, Artikel $artikel): RedirectResponse
    {
        $judul = $artikel->judul;
        $foto = $artikel->foto_sampul_path;
        $potret = $this->potretAudit($artikel);
        $artikel->delete();
        FotoKonten::hapus($foto);
        Audit::catat($request->user(), 'artikel_dihapus', $artikel, array_map(
            fn ($nilai): array => [$nilai, null],
            $potret,
        ));

        return redirect()->route('konten.artikel.index')
            ->with('status', "Artikel {$judul} berhasil dihapus.");
    }

    /**
     * Buat artikel dengan slug unik. Pemeriksaan slug dan insert
     * tidak atomik, jadi bentrok balapan (dua operator menyimpan
     * judul sama bersamaan) dicoba ulang dengan akhiran berikutnya,
     * bukan dijawab galat server.
     *
     * @param  array<string, mixed>  $data
     */
    private function buatDenganSlugUnik(array $data, ?string $foto): Artikel
    {
        for ($percobaan = 0; ; $percobaan++) {
            try {
                return Artikel::create([
                    ...$data,
                    'slug' => SlugKonten::unik($data['judul'], Artikel::class, null, 220),
                    'foto_sampul_path' => $foto,
                ]);
            } catch (QueryException $e) {
                if (! PelanggaranUnik::adalah($e) || $percobaan >= 4) {
                    throw $e;
                }
            }
        }
    }

    /**
     * Pesan flash sesudah simpan, jujur soal keterlihatan publik:
     * status terbit dengan tanggal mendatang adalah terjadwal dan
     * belum tampil, jadi tidak boleh dilaporkan "berhasil
     * diterbitkan" seolah sudah dapat dibaca warga.
     */
    private function pesanSimpan(Artikel $artikel, bool $baru): string
    {
        if ($artikel->status === Artikel::STATUS_TERBIT
            && ! $artikel->terbitPublik()) {
            $jadwal = WaktuKonten::tampil($artikel->diterbitkan_pada);

            return $baru
                ? "Artikel {$artikel->judul} dijadwalkan terbit pada {$jadwal}; belum tampil di website publik sampai waktunya."
                : "Artikel {$artikel->judul} berhasil diperbarui; dijadwalkan terbit pada {$jadwal} dan belum tampil di website publik sampai waktunya.";
        }

        if (! $baru) {
            return "Artikel {$artikel->judul} berhasil diperbarui.";
        }

        return $artikel->status === Artikel::STATUS_TERBIT
            ? "Artikel {$artikel->judul} berhasil diterbitkan."
            : "Artikel {$artikel->judul} disimpan sebagai draf.";
    }

    /**
     * Validasi dan normalisasi isian artikel (tanpa foto; foto
     * diproses terpisah setelah validasi berkasnya lolos di sini).
     *
     * @return array<string, mixed>
     */
    private function validasi(Request $request): array
    {
        $data = $request->validate([
            'judul' => ['required', 'string', 'max:200'],
            // Kategori boleh kosong.
            'kategori_artikel_id' => [
                'nullable', 'integer', 'exists:kategori_artikel,id',
            ],
            'ringkasan' => ['nullable', 'string', 'max:500'],
            'isi' => ['required', 'string', 'max:100000'],
            'status' => [
                'required',
                Rule::in([Artikel::STATUS_DRAF, Artikel::STATUS_TERBIT]),
            ],
            'diterbitkan_pada' => WaktuKonten::aturanFormulir(false),
            // Foto sampul tampil publik: hanya gambar raster umum
            // (SVG ditolak karena dapat memuat skrip), maksimal 5 MB
            // dan sisi 6000 piksel; total piksel juga dibatasi di
            // jalur encode ulang bersama (FotoPenduduk) agar decode
            // GD tidak menghabiskan memori hosting bersama.
            'foto_sampul' => [
                'nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp',
                'max:5120', 'dimensions:max_width=6000,max_height=6000',
            ],
            'hapus_foto_sampul' => ['nullable', 'boolean'],
        ], [
            'judul.required' => 'Judul artikel wajib diisi.',
            'judul.max' => 'Judul artikel maksimal 200 karakter.',
            'kategori_artikel_id.exists' => 'Kategori yang dipilih tidak ditemukan. Muat ulang halaman lalu coba lagi.',
            'ringkasan.max' => 'Ringkasan maksimal 500 karakter.',
            'isi.required' => 'Isi artikel wajib diisi.',
            'isi.max' => 'Isi artikel terlalu panjang.',
            'status.required' => 'Status artikel wajib dipilih.',
            'status.in' => 'Status artikel harus draf atau terbit.',
            'diterbitkan_pada.date_format' => 'Tanggal terbit tidak valid.',
            'foto_sampul.image' => 'Foto sampul harus berupa gambar.',
            'foto_sampul.mimes' => 'Foto sampul harus berformat JPG, PNG, atau WebP.',
            'foto_sampul.max' => 'Foto sampul maksimal 5 MB.',
            'foto_sampul.dimensions' => 'Dimensi foto sampul maksimal 6000x6000 piksel.',
        ]);

        $judul = trim($data['judul']);
        if ($judul === '' || Str::slug($judul) === '') {
            throw ValidationException::withMessages([
                'judul' => 'Judul artikel wajib berisi huruf atau angka.',
            ]);
        }
        $isi = trim($data['isi']);
        if ($isi === '') {
            throw ValidationException::withMessages([
                'isi' => 'Isi artikel wajib diisi.',
            ]);
        }
        $ringkasan = isset($data['ringkasan']) ? trim($data['ringkasan']) : null;

        $diterbitkan = WaktuKonten::dariFormulir(
            $data['diterbitkan_pada'] ?? null,
        );
        // Terbit tanpa tanggal berarti terbit sekarang (instan UTC,
        // sama dengan kolomnya); tanggal mendatang berarti
        // terjadwal dan belum tampil publik.
        if ($data['status'] === Artikel::STATUS_TERBIT && $diterbitkan === null) {
            $diterbitkan = now('UTC');
        }

        return [
            'judul' => $judul,
            'kategori_artikel_id' => $data['kategori_artikel_id'] ?? null,
            'ringkasan' => $ringkasan === '' ? null : $ringkasan,
            'isi' => $isi,
            'status' => $data['status'],
            'diterbitkan_pada' => $diterbitkan,
        ];
    }

    private function simpanFoto(Request $request): ?string
    {
        if (! $request->hasFile('foto_sampul')) {
            return null;
        }

        return FotoKonten::simpan(
            $request->file('foto_sampul'),
            self::DIREKTORI_FOTO,
            'foto_sampul',
        );
    }

    /** @return list<array{id: int, nama: string}> */
    private function opsiKategori(): array
    {
        return KategoriArtikel::query()
            ->orderBy('urutan')->orderBy('nama')
            ->get(['id', 'nama'])
            ->map(fn (KategoriArtikel $k): array => [
                'id' => $k->id, 'nama' => $k->nama,
            ])->all();
    }

    /** @return array{tambah: bool, ubah: bool, hapus: bool} */
    private function izin(Request $request): array
    {
        $user = $request->user();

        return [
            'tambah' => $user->can('konten.tambah'),
            'ubah' => $user->can('konten.ubah'),
            'hapus' => $user->can('konten.hapus'),
        ];
    }

    /**
     * Potret kolom untuk audit. Isi artikel tidak disalin utuh ke
     * audit log (bisa sangat panjang); cukup ringkasannya sebagai
     * bukti isi berubah.
     *
     * @return array<string, mixed>
     */
    private function potretAudit(Artikel $artikel): array
    {
        return [
            'judul' => $artikel->judul,
            'slug' => $artikel->slug,
            'kategori_artikel_id' => $artikel->kategori_artikel_id,
            'ringkasan' => $artikel->ringkasan,
            'status' => $artikel->status,
            'diterbitkan_pada' => $this->teksWaktu($artikel->diterbitkan_pada),
            'foto_sampul_path' => $artikel->foto_sampul_path,
            'isi' => $this->ringkasIsi($artikel->isi),
        ];
    }

    private function ringkasIsi(string $isi): string
    {
        // Panjang saja buta terhadap ubahan seukuran: sertakan
        // sidik hash isi agar perubahan apa pun terlihat di audit
        // tanpa menyalin isi utuh.
        return mb_strlen($isi).' karakter (sha256: '
            .substr(hash('sha256', $isi), 0, 16).')';
    }

    private function teksWaktu(mixed $waktu): ?string
    {
        return WaktuKonten::teksAudit($waktu);
    }
}
