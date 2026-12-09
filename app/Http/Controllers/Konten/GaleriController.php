<?php

namespace App\Http\Controllers\Konten;

use App\Http\Controllers\Controller;
use App\Models\Galeri;
use App\Support\Audit;
use App\Support\FotoKonten;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Galeri foto kegiatan website publik di menu Konten panel. Foto
 * wajib saat menambah dan di-encode ulang (EXIF hilang, nama acak)
 * di folder publik khusus konten; saat mengubah, foto baru boleh
 * menggantikan yang lama, tetapi foto tidak dapat dikosongkan.
 * Izin dicek per aksi di rute (konten.lihat/tambah/ubah/hapus).
 */
class GaleriController extends Controller
{
    use KontenBersama;

    private const DIREKTORI_FOTO = 'konten/galeri';

    public function index(Request $request): Response
    {
        $galeri = Galeri::query()
            ->orderBy('urutan')->orderBy('id')
            ->get()
            ->map(fn (Galeri $g): array => [
                'id' => $g->id,
                'foto_url' => FotoKonten::url($g->foto_path),
                'keterangan' => $g->keterangan,
                'urutan' => $g->urutan,
            ])->all();

        return Inertia::render('Konten/Galeri/Index', [
            'galeri' => $galeri,
            'izin' => $this->izinKonten($request),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Konten/Galeri/Form', [
            'galeri' => null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validasi($request, wajibFoto: true, wajibUrutan: false);
        $foto = FotoKonten::simpan(
            $request->file('foto'),
            self::DIREKTORI_FOTO,
            'foto',
        );

        try {
            $galeri = Galeri::create([
                'foto_path' => $foto,
                'keterangan' => $data['keterangan'],
                'urutan' => $data['urutan']
                    ?? ((int) Galeri::query()->max('urutan') + 1),
            ]);
        } catch (Throwable $e) {
            FotoKonten::hapus($foto);
            throw $e;
        }

        Audit::catat($request->user(), 'galeri_dibuat', $galeri, [
            'foto_path' => [null, $galeri->foto_path],
            'keterangan' => [null, $galeri->keterangan],
            'urutan' => [null, $galeri->urutan],
        ]);

        return redirect()->route('konten.galeri.index')
            ->with('status', 'Foto galeri berhasil ditambahkan.');
    }

    public function edit(Request $request, Galeri $galeri): Response
    {
        return Inertia::render('Konten/Galeri/Form', [
            'galeri' => [
                'id' => $galeri->id,
                'foto_url' => FotoKonten::url($galeri->foto_path),
                'keterangan' => $galeri->keterangan,
                'urutan' => $galeri->urutan,
            ],
        ]);
    }

    public function update(Request $request, Galeri $galeri): RedirectResponse
    {
        $data = $this->validasi($request, wajibFoto: false, wajibUrutan: true);
        $fotoBaru = $request->hasFile('foto')
            ? FotoKonten::simpan($request->file('foto'), self::DIREKTORI_FOTO, 'foto')
            : null;
        $fotoLama = $galeri->foto_path;

        if ($fotoBaru !== null) {
            $data['foto_path'] = $fotoBaru;
        }

        $sebelum = $this->potretAudit($galeri);
        try {
            $galeri->update($data);
        } catch (Throwable $e) {
            FotoKonten::hapus($fotoBaru);
            throw $e;
        }

        // Berkas lama dibersihkan hanya setelah data baru tersimpan.
        if ($fotoBaru !== null && $fotoBaru !== $fotoLama) {
            FotoKonten::hapus($fotoLama);
        }

        $perubahan = [];
        foreach ($this->potretAudit($galeri->fresh()) as $kolom => $nilai) {
            if ($sebelum[$kolom] !== $nilai) {
                $perubahan[$kolom] = [$sebelum[$kolom], $nilai];
            }
        }
        if ($perubahan !== []) {
            Audit::catat($request->user(), 'galeri_diubah', $galeri, $perubahan);
        }

        return redirect()->route('konten.galeri.index')
            ->with('status', 'Foto galeri berhasil diperbarui.');
    }

    public function destroy(Request $request, Galeri $galeri): RedirectResponse
    {
        $foto = $galeri->foto_path;
        $potret = $this->potretAudit($galeri);
        $galeri->delete();
        FotoKonten::hapus($foto);
        Audit::catat($request->user(), 'galeri_dihapus', $galeri, array_map(
            fn ($nilai): array => [$nilai, null],
            $potret,
        ));

        return redirect()->route('konten.galeri.index')
            ->with('status', 'Foto galeri berhasil dihapus.');
    }

    /** @return array{keterangan: string|null, urutan: int|null} */
    private function validasi(Request $request, bool $wajibFoto, bool $wajibUrutan): array
    {
        $data = $request->validate([
            'foto' => $this->aturanFoto($wajibFoto),
            'keterangan' => ['nullable', 'string', 'max:255'],
            'urutan' => [
                $wajibUrutan ? 'required' : 'nullable',
                'integer', 'min:0', 'max:9999',
            ],
        ], [
            ...$this->pesanFoto('foto', 'Foto galeri'),
            'keterangan.max' => 'Keterangan maksimal 255 karakter.',
            'urutan.required' => 'Urutan tampil wajib diisi.',
            'urutan.integer' => 'Urutan tampil harus berupa angka.',
        ]);

        return [
            'keterangan' => $this->teksOpsional($data['keterangan'] ?? null),
            'urutan' => isset($data['urutan']) ? (int) $data['urutan'] : null,
        ];
    }

    /** @return array<string, mixed> */
    private function potretAudit(Galeri $galeri): array
    {
        return [
            'foto_path' => $galeri->foto_path,
            'keterangan' => $galeri->keterangan,
            'urutan' => $galeri->urutan,
        ];
    }
}
