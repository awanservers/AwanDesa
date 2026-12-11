<?php

namespace App\Services;

use App\Models\Galeri;
use App\Models\User;
use App\Support\Audit;
use App\Support\FotoKonten;
use Illuminate\Http\Request;
use Throwable;

/**
 * Logika galeri foto website publik yang dipakai bersama panel
 * web dan API Android (kontrak §5.6): daftar urut tampil, detail
 * formulir, validasi, foto, hapus beserta berkas, dan audit hanya
 * ada di sini agar kedua jalur tidak menyimpang. Izin per aksi
 * tetap dicek pemanggil (rute panel can:..., rute API
 * izin.api:...).
 *
 * Foto wajib saat menambah dan di-encode ulang (EXIF hilang, nama
 * acak) di folder publik khusus konten; saat mengubah, foto baru
 * boleh menggantikan yang lama, tetapi foto tidak dapat
 * dikosongkan. Urutan kosong saat menambah berarti tampil
 * terakhir.
 */
class KontenGaleriService
{
    private const DIREKTORI_FOTO = 'konten/galeri';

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

    /** @return list<array<string, mixed>> */
    public function daftarGaleri(): array
    {
        return Galeri::query()
            ->orderBy('urutan')->orderBy('id')
            ->get()
            ->map(fn (Galeri $g): array => $this->barisGaleri($g))
            ->all();
    }

    /** @return array<string, mixed> */
    public function barisGaleri(Galeri $galeri): array
    {
        return [
            'id' => $galeri->id,
            'foto_url' => FotoKonten::url($galeri->foto_path),
            'keterangan' => $galeri->keterangan,
            'urutan' => $galeri->urutan,
        ];
    }

    /** @return array{galeri: Galeri, pesan: string} */
    public function buatGaleri(User $user, Request $request): array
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

        Audit::catat($user, 'galeri_dibuat', $galeri, [
            'foto_path' => [null, $galeri->foto_path],
            'keterangan' => [null, $galeri->keterangan],
            'urutan' => [null, $galeri->urutan],
        ]);

        return [
            'galeri' => $galeri,
            'pesan' => 'Foto galeri berhasil ditambahkan.',
        ];
    }

    /** @return array{galeri: Galeri, pesan: string} */
    public function perbaruiGaleri(User $user, Request $request, Galeri $galeri): array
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
            Audit::catat($user, 'galeri_diubah', $galeri, $perubahan);
        }

        return [
            'galeri' => $galeri,
            'pesan' => 'Foto galeri berhasil diperbarui.',
        ];
    }

    /** Hapus foto galeri beserta berkasnya; mengembalikan pesan. */
    public function hapusGaleri(User $user, Galeri $galeri): string
    {
        $foto = $galeri->foto_path;
        $potret = $this->potretAudit($galeri);
        $galeri->delete();
        FotoKonten::hapus($foto);
        Audit::catat($user, 'galeri_dihapus', $galeri, array_map(
            fn ($nilai): array => [$nilai, null],
            $potret,
        ));

        return 'Foto galeri berhasil dihapus.';
    }

    /** @return array{keterangan: string|null, urutan: int|null} */
    private function validasi(Request $request, bool $wajibFoto, bool $wajibUrutan): array
    {
        $data = $request->validate([
            // Foto tampil publik: hanya gambar raster umum (SVG
            // ditolak karena dapat memuat skrip), maksimal 5 MB
            // dan sisi 6000 piksel; total piksel juga dibatasi di
            // jalur encode ulang bersama (FotoPenduduk) agar decode
            // GD tidak menghabiskan memori hosting bersama.
            'foto' => [
                $wajibFoto ? 'required' : 'nullable',
                'file', 'image', 'mimes:jpg,jpeg,png,webp',
                'max:5120', 'dimensions:max_width=6000,max_height=6000',
            ],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'urutan' => [
                $wajibUrutan ? 'required' : 'nullable',
                'integer', 'min:0', 'max:9999',
            ],
        ], [
            'foto.required' => 'Foto galeri wajib dipilih.',
            'foto.image' => 'Foto galeri harus berupa gambar.',
            'foto.mimes' => 'Foto galeri harus berformat JPG, PNG, atau WebP.',
            'foto.max' => 'Foto galeri maksimal 5 MB.',
            'foto.dimensions' => 'Dimensi Foto galeri maksimal 6000x6000 piksel.',
            'keterangan.max' => 'Keterangan maksimal 255 karakter.',
            'urutan.required' => 'Urutan tampil wajib diisi.',
            'urutan.integer' => 'Urutan tampil harus berupa angka.',
        ]);

        $keterangan = isset($data['keterangan'])
            ? trim($data['keterangan']) : null;

        return [
            'keterangan' => $keterangan === '' ? null : $keterangan,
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
