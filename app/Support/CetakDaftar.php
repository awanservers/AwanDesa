<?php

namespace App\Support;

use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\PerangkatDesa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Halaman cetak daftar bersama (Penduduk, Keluarga, Perangkat
 * Desa, Pengaduan): kop desa, kertas terang, pilihan A4/F4 di
 * halaman React Cetak/Daftar. Kolom dan baris disiapkan
 * controller masing-masing dari filter daftar yang sama, tanpa
 * nomor identitas utuh (NIK/KK tersamar, HP pengadu tidak ikut).
 */
class CetakDaftar
{
    /**
     * @param  array{judul: string, kembali_href: string, kembali_label: string,
     *               orientasi: string, saring: list<string>,
     *               kolom: list<array{kunci: string, label: string, rata?: string}>,
     *               baris: list<array<string, string|int|null>>,
     *               keterangan_jumlah: string}  $data
     */
    public static function halaman(array $data): Response
    {
        $pengaturan = PengaturanDesa::current();

        return Inertia::render('Cetak/Daftar', [
            ...$data,
            'kop' => self::kop($pengaturan),
            'tanggal_label' => RenderSurat::formatTanggalIndonesia(
                WaktuSurat::sekarang(),
            ),
            'penandatangan' => [
                // Kepala masa lewat tidak dipakai; fallback manual
                // nama pengaturan berbeda tetap dihormati.
                'nama' => PerangkatDesa::namaKepalaDesaSah(
                    $pengaturan->nama_kepala_desa,
                ),
                'jabatan' => 'Kepala Desa',
            ],
        ]);
    }

    /** Catat audit cetak; kata cari digit panjang tidak disimpan utuh. */
    public static function audit(
        Request $request,
        string $aksi,
        int $jumlahBaris,
        array $filter,
    ): void {
        foreach ($filter as $kunci => $nilai) {
            if (is_string($nilai)) {
                $filter[$kunci] = preg_replace_callback(
                    '/\d{6,}/',
                    fn (array $cocok): string => strlen($cocok[0]) === 16
                        ? (Penduduk::samarkan($cocok[0]) ?? '***') : '***',
                    $nilai,
                );
            }
        }
        Audit::catat($request->user(), $aksi, $request->user(), [
            'jumlah_baris' => [null, $jumlahBaris],
            'filter' => [null, $filter],
        ]);
    }

    /** @return array<string, ?string> */
    private static function kop(PengaturanDesa $pengaturan): array
    {
        return [
            'nama_desa' => $pengaturan->nama_desa,
            'kecamatan' => $pengaturan->kecamatan,
            'kabupaten' => $pengaturan->kabupaten,
            'provinsi' => $pengaturan->provinsi,
            'alamat' => $pengaturan->alamat,
            'telepon' => $pengaturan->telepon,
            'email' => $pengaturan->email,
            'website' => $pengaturan->website,
            'kode_pos' => $pengaturan->kode_pos,
            'logo_url' => self::logoUrl($pengaturan->logo_path),
        ];
    }

    /** URL logo kop hanya untuk berkas logo yang dikenal bentuknya. */
    private static function logoUrl(mixed $path): ?string
    {
        if (! is_string($path)
            || preg_match(
                '#^(?:logo/[A-Za-z0-9._-]+|surat/logo/[a-f0-9]{64})'
                .'\.(?:png|jpg|jpeg|webp)$#',
                trim($path),
            ) !== 1) {
            return null;
        }

        return Storage::disk('public')->url(trim($path));
    }
}
