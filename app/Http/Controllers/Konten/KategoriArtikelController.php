<?php

namespace App\Http\Controllers\Konten;

use App\Http\Controllers\Controller;
use App\Models\KategoriArtikel;
use App\Support\Audit;
use App\Support\PelanggaranUnik;
use App\Support\SlugKonten;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Kategori artikel website publik. Slug dibuat otomatis dari nama
 * dan tidak berubah saat nama diganti, agar tautan saringan kategori
 * di halaman publik tidak putus. Kategori yang dihapus tidak ikut
 * menghapus artikelnya: artikel itu menjadi tanpa kategori
 * (nullOnDelete pada skema).
 */
class KategoriArtikelController extends Controller
{
    public function index(Request $request): Response
    {
        $kategori = KategoriArtikel::query()
            ->withCount('artikel')
            ->orderBy('urutan')->orderBy('nama')
            ->get()
            ->map(fn (KategoriArtikel $k): array => [
                'id' => $k->id,
                'nama' => $k->nama,
                'slug' => $k->slug,
                'urutan' => $k->urutan,
                'jumlah_artikel' => $k->artikel_count,
            ])->all();

        $user = $request->user();

        return Inertia::render('Konten/Kategori', [
            'kategori' => $kategori,
            'izin' => [
                'tambah' => $user->can('konten.tambah'),
                'ubah' => $user->can('konten.ubah'),
                'hapus' => $user->can('konten.hapus'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validasi($request, wajibUrutan: false);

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

        Audit::catat($request->user(), 'kategori_artikel_dibuat', $kategori, [
            'nama' => [null, $kategori->nama],
            'slug' => [null, $kategori->slug],
            'urutan' => [null, $kategori->urutan],
        ]);

        return redirect()->route('konten.kategori.index')
            ->with('status', "Kategori {$kategori->nama} berhasil ditambahkan.");
    }

    public function update(Request $request, KategoriArtikel $kategori): RedirectResponse
    {
        $data = $this->validasi($request, wajibUrutan: true);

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
            Audit::catat(
                $request->user(),
                'kategori_artikel_diubah',
                $kategori,
                $perubahan,
            );
        }

        return redirect()->route('konten.kategori.index')
            ->with('status', "Kategori {$kategori->nama} berhasil diperbarui.");
    }

    public function destroy(Request $request, KategoriArtikel $kategori): RedirectResponse
    {
        $nama = $kategori->nama;
        $potret = [
            'nama' => $kategori->nama,
            'slug' => $kategori->slug,
            'urutan' => $kategori->urutan,
            'jumlah_artikel' => $kategori->artikel()->count(),
        ];
        // Artikel di kategori ini menjadi tanpa kategori, tidak
        // ikut terhapus.
        $kategori->delete();
        Audit::catat(
            $request->user(),
            'kategori_artikel_dihapus',
            $kategori,
            array_map(fn ($nilai): array => [$nilai, null], $potret),
        );

        return redirect()->route('konten.kategori.index')
            ->with('status', "Kategori {$nama} berhasil dihapus.");
    }

    /** @return array{nama: string, urutan: int|null} */
    private function validasi(Request $request, bool $wajibUrutan): array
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
}
