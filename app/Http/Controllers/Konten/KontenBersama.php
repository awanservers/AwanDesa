<?php

namespace App\Http\Controllers\Konten;

use App\Support\WaktuKonten;
use Illuminate\Http\Request;

/**
 * Potongan bersama controller menu Konten: izin per aksi untuk
 * tampilan, aturan unggah foto aman, dan potret audit. Aturan foto
 * sama dengan sampul artikel: hanya gambar raster umum (SVG ditolak
 * karena dapat memuat skrip), maksimal 5 MB dan sisi 6000 piksel;
 * total piksel juga dibatasi di jalur encode ulang bersama
 * (FotoPenduduk) agar decode GD tidak menghabiskan memori hosting
 * bersama.
 */
trait KontenBersama
{
    /** @return array{tambah: bool, ubah: bool, hapus: bool} */
    private function izinKonten(Request $request): array
    {
        $user = $request->user();

        return [
            'tambah' => $user->can('konten.tambah'),
            'ubah' => $user->can('konten.ubah'),
            'hapus' => $user->can('konten.hapus'),
        ];
    }

    /**
     * Aturan validasi foto konten; $label dipakai pesan galat,
     * mis. "Foto galeri" atau "Foto sampul beranda".
     *
     * @return list<string>
     */
    private function aturanFoto(bool $wajib): array
    {
        return [
            $wajib ? 'required' : 'nullable',
            'file', 'image', 'mimes:jpg,jpeg,png,webp',
            'max:5120', 'dimensions:max_width=6000,max_height=6000',
        ];
    }

    /** @return array<string, string> */
    private function pesanFoto(string $kolom, string $label): array
    {
        return [
            "{$kolom}.required" => "{$label} wajib dipilih.",
            "{$kolom}.image" => "{$label} harus berupa gambar.",
            "{$kolom}.mimes" => "{$label} harus berformat JPG, PNG, atau WebP.",
            "{$kolom}.max" => "{$label} maksimal 5 MB.",
            "{$kolom}.dimensions" => "Dimensi {$label} maksimal 6000x6000 piksel.",
        ];
    }

    /**
     * Teks panjang tidak disalin utuh ke audit log; cukup panjang dan
     * sidik hash-nya sebagai bukti isi berubah. Panjang saja buta
     * terhadap ubahan seukuran.
     */
    private function ringkasTeks(?string $teks): ?string
    {
        if ($teks === null) {
            return null;
        }

        return mb_strlen($teks).' karakter (sha256: '
            .substr(hash('sha256', $teks), 0, 16).')';
    }

    /** Potret audit waktu konten: jam Jakarta yang diisi admin. */
    private function teksWaktu(mixed $waktu): ?string
    {
        return WaktuKonten::teksAudit($waktu);
    }

    /** Teks isian form: dipangkas, kosong menjadi null. */
    private function teksOpsional(mixed $nilai): ?string
    {
        $teks = is_string($nilai) ? trim($nilai) : null;

        return $teks === '' ? null : $teks;
    }
}
