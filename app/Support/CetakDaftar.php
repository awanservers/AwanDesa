<?php

namespace App\Support;

use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\PerangkatDesa;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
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
        return Inertia::render('Cetak/Daftar', self::props($data));
    }

    /**
     * PDF lembar yang sama untuk API Android (kontrak §7): data,
     * kop, dan penandatangan persis halaman cetak panel, hanya
     * dirender server menjadi berkas unduhan.
     *
     * @param  array<string, mixed>  $data
     */
    public static function pdf(array $data, string $namaBerkas): HttpResponse
    {
        $props = self::props($data);
        $props['logo_data_uri'] = self::logoDataUri(
            PengaturanDesa::current()->logo_path,
        );

        return Pdf::loadView('cetak.daftar', $props)
            ->setPaper('a4', ($data['orientasi'] ?? '') === 'mendatar'
                ? 'landscape' : 'portrait')
            ->download($namaBerkas);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function props(array $data): array
    {
        $pengaturan = PengaturanDesa::current();

        return [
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
        ];
    }

    /** Logo kop tertanam; hanya berkas logo bentuk dikenal. */
    private static function logoDataUri(mixed $path): ?string
    {
        if (self::logoUrl($path) === null) {
            return null;
        }
        $disk = Storage::disk('public');
        $path = trim((string) $path);
        if (! $disk->exists($path)) {
            return null;
        }
        $mime = $disk->mimeType($path);

        return 'data:'.$mime.';base64,'.base64_encode($disk->get($path));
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
