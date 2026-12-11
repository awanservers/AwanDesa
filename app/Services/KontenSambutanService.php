<?php

namespace App\Services;

use App\Models\PengaturanDesa;
use App\Models\User;
use App\Support\Audit;
use App\Support\FotoKonten;
use Illuminate\Http\Request;
use Throwable;

/**
 * Sambutan kepala desa dan foto sampul beranda yang dipakai
 * bersama panel web dan API Android (kontrak §5.6). Keduanya
 * tersimpan pada baris tunggal pengaturan desa
 * (sambutan_kepala_desa, foto_sampul_beranda_path), bukan tabel
 * sendiri; menyimpan adalah aksi ubah (konten.ubah), bukan
 * tambah, karena tidak ada baris baru yang dibuat. Foto sampul
 * di-encode ulang seperti foto konten lain sehingga EXIF
 * hilang. Izin per aksi tetap dicek pemanggil (rute panel
 * can:..., rute API izin.api:...).
 */
class KontenSambutanService
{
    private const DIREKTORI_FOTO = 'konten/beranda';

    /** @return array<string, mixed> */
    public function dataSambutan(Request $request): array
    {
        $pengaturan = PengaturanDesa::current();

        return [
            'nama_kepala_desa' => $pengaturan->nama_kepala_desa,
            'sambutan_kepala_desa' => $pengaturan->sambutan_kepala_desa,
            'foto_sampul_url' => FotoKonten::url(
                $pengaturan->foto_sampul_beranda_path,
            ),
            'izin' => [
                'ubah' => $request->user()->can('konten.ubah'),
            ],
        ];
    }

    /** Simpan sambutan + foto sampul; mengembalikan pesan. */
    public function simpanSambutan(User $user, Request $request): string
    {
        $data = $request->validate([
            'sambutan_kepala_desa' => ['nullable', 'string', 'max:5000'],
            // Foto tampil publik: hanya gambar raster umum (SVG
            // ditolak karena dapat memuat skrip), maksimal 5 MB
            // dan sisi 6000 piksel; total piksel juga dibatasi di
            // jalur encode ulang bersama (FotoPenduduk) agar decode
            // GD tidak menghabiskan memori hosting bersama.
            'foto_sampul' => [
                'nullable', 'file', 'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120', 'dimensions:max_width=6000,max_height=6000',
            ],
            'hapus_foto_sampul' => ['nullable', 'boolean'],
        ], [
            'sambutan_kepala_desa.max' => 'Sambutan maksimal 5000 karakter.',
            'foto_sampul.image' => 'Foto sampul beranda harus berupa gambar.',
            'foto_sampul.mimes' => 'Foto sampul beranda harus berformat JPG, PNG, atau WebP.',
            'foto_sampul.max' => 'Foto sampul beranda maksimal 5 MB.',
            'foto_sampul.dimensions' => 'Dimensi Foto sampul beranda maksimal 6000x6000 piksel.',
        ]);

        $pengaturan = PengaturanDesa::current();
        $fotoBaru = $request->hasFile('foto_sampul')
            ? FotoKonten::simpan(
                $request->file('foto_sampul'),
                self::DIREKTORI_FOTO,
                'foto_sampul',
            )
            : null;
        $fotoLama = $pengaturan->foto_sampul_beranda_path;

        $ubahan = [
            'sambutan_kepala_desa' => $this->teksOpsional(
                $data['sambutan_kepala_desa'] ?? null,
            ),
        ];
        if ($fotoBaru !== null) {
            $ubahan['foto_sampul_beranda_path'] = $fotoBaru;
        } elseif ($request->boolean('hapus_foto_sampul')) {
            $ubahan['foto_sampul_beranda_path'] = null;
        }

        $sebelum = $this->potretAudit($pengaturan);
        try {
            $pengaturan->update($ubahan);
        } catch (Throwable $e) {
            FotoKonten::hapus($fotoBaru);
            throw $e;
        }

        // Berkas lama dibersihkan hanya setelah data baru tersimpan.
        if (array_key_exists('foto_sampul_beranda_path', $ubahan)
            && $ubahan['foto_sampul_beranda_path'] !== $fotoLama) {
            FotoKonten::hapus($fotoLama);
        }

        $perubahan = [];
        foreach ($this->potretAudit($pengaturan->fresh()) as $kolom => $nilai) {
            if ($sebelum[$kolom] !== $nilai) {
                $perubahan[$kolom] = [$sebelum[$kolom], $nilai];
            }
        }
        if ($perubahan !== []) {
            Audit::catat($user, 'sambutan_diubah', $pengaturan, $perubahan);
        }

        return 'Sambutan dan foto sampul beranda berhasil disimpan.';
    }

    /**
     * Teks sambutan tidak disalin utuh ke audit log; cukup ringkasan
     * panjang + hash-nya, sama seperti isi artikel.
     *
     * @return array<string, mixed>
     */
    private function potretAudit(PengaturanDesa $pengaturan): array
    {
        return [
            'sambutan_kepala_desa' => $this->ringkasTeks(
                $pengaturan->sambutan_kepala_desa,
            ),
            'foto_sampul_beranda_path' => $pengaturan->foto_sampul_beranda_path,
        ];
    }

    private function ringkasTeks(?string $teks): ?string
    {
        if ($teks === null) {
            return null;
        }

        return mb_strlen($teks).' karakter (sha256: '
            .substr(hash('sha256', $teks), 0, 16).')';
    }

    /** Teks isian form: dipangkas, kosong menjadi null. */
    private function teksOpsional(mixed $nilai): ?string
    {
        $teks = is_string($nilai) ? trim($nilai) : null;

        return $teks === '' ? null : $teks;
    }
}
