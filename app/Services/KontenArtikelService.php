<?php

namespace App\Services;

use App\Models\Artikel;
use App\Models\KategoriArtikel;
use App\Models\PerangkatDesa;
use App\Models\User;
use App\Support\Audit;
use App\Support\FotoKonten;
use App\Support\PelanggaranUnik;
use App\Support\PolaCari;
use App\Support\SlugKonten;
use App\Support\WaktuKonten;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Logika artikel + kategori artikel website publik yang dipakai
 * bersama panel web dan API Android (kontrak §5.6): daftar,
 * detail formulir, validasi, slug, sampul, status draf/terbit,
 * hapus beserta berkas, dan audit hanya ada di sini agar kedua
 * jalur tidak menyimpang. Izin per aksi tetap dicek pemanggil
 * (rute panel can:..., rute API izin.api:...).
 *
 * Slug dibuat otomatis dari judul/nama dan tidak berubah saat
 * judul/nama diganti, agar tautan publik yang sudah tersebar
 * tidak putus. Kategori boleh kosong: artikel tanpa kategori
 * tetap tampil di daftar publik, hanya tidak masuk saringan
 * kategori. Kategori yang dihapus tidak ikut menghapus
 * artikelnya (nullOnDelete pada skema). Tanggal terbit isian
 * formulir adalah jam dinding Jakarta, disimpan UTC
 * (WaktuKonten). Isi artikel teks biasa; render publik
 * meng-escape dulu (IsiArtikel), jadi HTML mentah tidak pernah
 * menjadi markup.
 */
class KontenArtikelService
{
    private const DIREKTORI_FOTO = 'konten/artikel';

    /** @return array{tambah: bool, ubah: bool, hapus: bool} */
    public function izin(Request $request): array
    {
        $user = $request->user();

        return [
            'tambah' => $user->can('konten.tambah'),
            'ubah' => $user->can('konten.ubah'),
            'hapus' => $user->can('konten.hapus'),
        ];
    }

    /**
     * Filter daftar artikel API: kata judul, status, kategori.
     * Panel tidak memakai filter (semua artikel); nilai yang
     * tidak dikenal dibuang menjadi kosong, bukan error.
     *
     * @return array{q: string, status: string, kategori_artikel_id: int|null}
     */
    public function filterArtikel(Request $request): array
    {
        $q = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $status = is_string($request->query('status'))
            ? trim($request->query('status')) : '';
        $kategori = $request->query('kategori_artikel_id');

        return [
            'q' => mb_substr($q, 0, 100),
            'status' => in_array($status, [
                Artikel::STATUS_DRAF, Artikel::STATUS_TERBIT,
            ], true) ? $status : '',
            'kategori_artikel_id' => is_numeric($kategori) && (int) $kategori > 0
                ? (int) $kategori : null,
        ];
    }

    /**
     * Kueri daftar artikel: tanggal terbit terbaru didahulukan,
     * sama urutan panel.
     *
     * @param  array{q: string, status: string, kategori_artikel_id: int|null}  $filter
     * @return Builder<Artikel>
     */
    public function kueriArtikel(array $filter): Builder
    {
        return Artikel::query()
            ->with('kategori:id,nama')
            ->when($filter['q'] !== '', function (Builder $kueri) use ($filter): void {
                $kueri->where(fn (Builder $dalam) => PolaCari::cocok(
                    $dalam, 'judul', $filter['q'],
                ));
            })
            ->when(
                $filter['status'] !== '',
                fn (Builder $kueri) => $kueri->where('status', $filter['status']),
            )
            ->when(
                $filter['kategori_artikel_id'] !== null,
                fn (Builder $kueri) => $kueri->where(
                    'kategori_artikel_id', $filter['kategori_artikel_id'],
                ),
            )
            ->orderByDesc('diterbitkan_pada')
            ->orderByDesc('id');
    }

    /** @return array<string, mixed> */
    public function barisArtikel(Artikel $a): array
    {
        return [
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
            'penulis' => $this->penulis($a),
            'diterbitkan_pada' => WaktuKonten::tampil($a->diterbitkan_pada),
        ];
    }

    /**
     * Detail artikel untuk formulir ubah (panel dan app):
     * diterbitkan_pada bentuk isian formulir Jakarta agar bisa
     * dikirim balik apa adanya.
     *
     * @return array<string, mixed>
     */
    public function detailArtikel(Artikel $artikel): array
    {
        return [
            'id' => $artikel->id,
            'judul' => $artikel->judul,
            'slug' => $artikel->slug,
            'kategori_artikel_id' => $artikel->kategori_artikel_id,
            'ringkasan' => $artikel->ringkasan,
            'isi' => $artikel->isi,
            'status' => $artikel->status,
            'terbit_publik' => $artikel->terbitPublik(),
            'diterbitkan_pada' => WaktuKonten::keFormulir(
                $artikel->diterbitkan_pada,
            ),
            'diterbitkan_pada_tampil' => WaktuKonten::tampil(
                $artikel->diterbitkan_pada,
            ),
            'foto_sampul_url' => FotoKonten::url($artikel->foto_sampul_path),
            'penulis' => $this->penulis($artikel),
        ];
    }

    /**
     * Snapshot penulis untuk panel/API: null pada artikel lama
     * yang dibuat sebelum kolom penulis ada.
     *
     * @return array{nama: string, jabatan: string|null}|null
     */
    private function penulis(Artikel $artikel): ?array
    {
        $nama = trim((string) $artikel->penulis_nama);
        if ($nama === '') {
            return null;
        }

        $jabatan = trim((string) $artikel->penulis_jabatan);

        return ['nama' => $nama, 'jabatan' => $jabatan === '' ? null : $jabatan];
    }

    /** @return list<array{id: int, nama: string}> */
    public function opsiKategori(): array
    {
        return KategoriArtikel::query()
            ->orderBy('urutan')->orderBy('nama')
            ->get(['id', 'nama'])
            ->map(fn (KategoriArtikel $k): array => [
                'id' => $k->id, 'nama' => $k->nama,
            ])->all();
    }

    /** @return array{artikel: Artikel, pesan: string} */
    public function buatArtikel(User $user, Request $request): array
    {
        $data = $this->validasiArtikel($request);
        // Snapshot penulis saat dibuat: nama akun pembuat dan
        // jabatan perangkat yang masih menjabat tertaut akun itu.
        // Ubahan akun lain tidak menggantinya, dan snapshot
        // bertahan walau akun kelak diganti nama atau dihapus.
        $data['penulis_nama'] = mb_substr(trim($user->name), 0, 100) ?: null;
        $jabatan = PerangkatDesa::query()->masihMenjabat()
            ->where('user_id', $user->id)->value('jabatan');
        $data['penulis_jabatan'] = $jabatan === null
            ? null : (mb_substr(trim((string) $jabatan), 0, 100) ?: null);
        $foto = $this->simpanFoto($request);

        try {
            $artikel = $this->buatDenganSlugUnik($data, $foto);
        } catch (Throwable $e) {
            FotoKonten::hapus($foto);
            throw $e;
        }

        Audit::catat($user, 'artikel_dibuat', $artikel, [
            'judul' => [null, $artikel->judul],
            'slug' => [null, $artikel->slug],
            'kategori_artikel_id' => [null, $artikel->kategori_artikel_id],
            'status' => [null, $artikel->status],
            'diterbitkan_pada' => [null, WaktuKonten::teksAudit($artikel->diterbitkan_pada)],
            'foto_sampul_path' => [null, $artikel->foto_sampul_path],
            'penulis_nama' => [null, $artikel->penulis_nama],
            'penulis_jabatan' => [null, $artikel->penulis_jabatan],
            'isi' => [null, $this->ringkasIsi($artikel->isi)],
        ]);

        return [
            'artikel' => $artikel,
            'pesan' => $this->pesanSimpan($artikel, baru: true),
        ];
    }

    /** @return array{artikel: Artikel, pesan: string} */
    public function perbaruiArtikel(User $user, Request $request, Artikel $artikel): array
    {
        $data = $this->validasiArtikel($request);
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
            Audit::catat($user, 'artikel_diubah', $artikel, $perubahan);
        }

        return [
            'artikel' => $artikel,
            'pesan' => $this->pesanSimpan($artikel, baru: false),
        ];
    }

    /** Hapus artikel beserta berkas sampulnya; mengembalikan pesan. */
    public function hapusArtikel(User $user, Artikel $artikel): string
    {
        $judul = $artikel->judul;
        $foto = $artikel->foto_sampul_path;
        $potret = $this->potretAudit($artikel);
        $artikel->delete();
        FotoKonten::hapus($foto);
        Audit::catat($user, 'artikel_dihapus', $artikel, array_map(
            fn ($nilai): array => [$nilai, null],
            $potret,
        ));

        return "Artikel {$judul} berhasil dihapus.";
    }

    /** @return list<array<string, mixed>> */
    public function daftarKategori(): array
    {
        return KategoriArtikel::query()
            ->withCount('artikel')
            ->orderBy('urutan')->orderBy('nama')
            ->get()
            ->map(fn (KategoriArtikel $k): array => $this->barisKategori($k))
            ->all();
    }

    /** @return array<string, mixed> */
    public function barisKategori(KategoriArtikel $k): array
    {
        return [
            'id' => $k->id,
            'nama' => $k->nama,
            'slug' => $k->slug,
            'urutan' => $k->urutan,
            'jumlah_artikel' => (int) ($k->artikel_count
                ?? $k->artikel()->count()),
        ];
    }

    /** @return array{kategori: KategoriArtikel, pesan: string} */
    public function buatKategori(User $user, Request $request): array
    {
        $data = $this->validasiKategori($request, wajibUrutan: false);

        // Bentrok slug balapan dicoba ulang dengan akhiran
        // berikutnya, sama seperti artikel.
        for ($percobaan = 0; ; $percobaan++) {
            try {
                $kategori = KategoriArtikel::create([
                    'nama' => $data['nama'],
                    'slug' => SlugKonten::unik($data['nama'], KategoriArtikel::class, null, 120),
                    'urutan' => $data['urutan'] ?? ((int) KategoriArtikel::query()->max('urutan') + 1),
                ]);
                break;
            } catch (QueryException $e) {
                if (! PelanggaranUnik::adalah($e) || $percobaan >= 4) {
                    throw $e;
                }
            }
        }

        Audit::catat($user, 'kategori_artikel_dibuat', $kategori, [
            'nama' => [null, $kategori->nama],
            'slug' => [null, $kategori->slug],
            'urutan' => [null, $kategori->urutan],
        ]);

        return [
            'kategori' => $kategori,
            'pesan' => "Kategori {$kategori->nama} berhasil ditambahkan.",
        ];
    }

    /** @return array{kategori: KategoriArtikel, pesan: string} */
    public function perbaruiKategori(User $user, Request $request, KategoriArtikel $kategori): array
    {
        $data = $this->validasiKategori($request, wajibUrutan: true);

        $sebelum = ['nama' => $kategori->nama, 'urutan' => $kategori->urutan];
        // Slug sengaja tidak berubah saat nama diganti.
        $kategori->update($data);

        $perubahan = [];
        foreach ($data as $kolom => $nilai) {
            if ($sebelum[$kolom] !== $nilai) {
                $perubahan[$kolom] = [$sebelum[$kolom], $nilai];
            }
        }
        if ($perubahan !== []) {
            Audit::catat($user, 'kategori_artikel_diubah', $kategori, $perubahan);
        }

        return [
            'kategori' => $kategori,
            'pesan' => "Kategori {$kategori->nama} berhasil diperbarui.",
        ];
    }

    /**
     * Hapus kategori; artikelnya menjadi tanpa kategori, tidak
     * ikut terhapus. Mengembalikan pesan.
     */
    public function hapusKategori(User $user, KategoriArtikel $kategori): string
    {
        $nama = $kategori->nama;
        $potret = [
            'nama' => $kategori->nama,
            'slug' => $kategori->slug,
            'urutan' => $kategori->urutan,
            'jumlah_artikel' => $kategori->artikel()->count(),
        ];
        $kategori->delete();
        Audit::catat(
            $user,
            'kategori_artikel_dihapus',
            $kategori,
            array_map(fn ($nilai): array => [$nilai, null], $potret),
        );

        return "Kategori {$nama} berhasil dihapus.";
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
     * Pesan sesudah simpan, jujur soal keterlihatan publik:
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
    private function validasiArtikel(Request $request): array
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

    /** @return array{nama: string, urutan: int|null} */
    private function validasiKategori(Request $request, bool $wajibUrutan): array
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'urutan' => [
                $wajibUrutan ? 'required' : 'nullable',
                'integer', 'min:0', 'max:9999',
            ],
        ], [
            'nama.required' => 'Nama kategori wajib diisi.',
            'nama.max' => 'Nama kategori maksimal 100 karakter.',
            'urutan.required' => 'Urutan wajib diisi.',
            'urutan.integer' => 'Urutan harus berupa angka.',
        ]);

        $nama = trim($data['nama']);
        if ($nama === '' || Str::slug($nama) === '') {
            throw ValidationException::withMessages([
                'nama' => 'Nama kategori wajib berisi huruf atau angka.',
            ]);
        }

        return [
            'nama' => $nama,
            'urutan' => isset($data['urutan']) ? (int) $data['urutan'] : null,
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
            'diterbitkan_pada' => WaktuKonten::teksAudit($artikel->diterbitkan_pada),
            'foto_sampul_path' => $artikel->foto_sampul_path,
            'penulis_nama' => $artikel->penulis_nama,
            'penulis_jabatan' => $artikel->penulis_jabatan,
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
}
