<?php

namespace App\Support;

use App\Models\Surat;
use App\Services\SuratService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;

/**
 * PDF lembar surat untuk API Android (kontrak §5.5, §7): isi
 * persis halaman Cetak panel (snapshot beku lewat
 * SuratService::dataCetak, kop garis ganda, rata kiri kolom
 * sejajar, tanda DIBATALKAN), hanya dirender server menjadi
 * berkas unduhan A4/F4 satu halaman untuk surat baku. QR
 * verifikasi dibuat lokal di server dari URL /verifikasi/{kode}
 * yang tidak memuat NIK, sama seperti QR browser panel.
 */
class CetakSurat
{
    /** Ukuran F4/folio dalam point: 210 x 330 mm. */
    private const KERTAS_F4 = [0, 0, 595.28, 935.43];

    public static function pdf(
        Surat $surat,
        string $kertas,
        string $namaBerkas,
    ): HttpResponse {
        $props = app(SuratService::class)->dataCetak($surat);
        $snapshot = $surat->snapshot ?? [];
        $props['logo_data_uri'] = self::logoDataUri(
            $snapshot['kop']['logo_path'] ?? null,
        );
        $props['qr_data_uri'] = KodeQr::dataUri($props['url_verifikasi']);

        return Pdf::loadView('cetak.surat', $props)
            ->setPaper($kertas === 'F4' ? self::KERTAS_F4 : 'a4', 'portrait')
            ->download($namaBerkas);
    }

    /**
     * Logo kop snapshot tertanam; hanya berkas logo bentuk
     * dikenal yang sama dengan SuratService::logoUrl.
     */
    private static function logoDataUri(mixed $path): ?string
    {
        if (! is_string($path)
            || preg_match(
                '#^(?:logo/[A-Za-z0-9._-]+|surat/logo/[a-f0-9]{64})'
                .'\.(?:png|jpg|jpeg|webp)$#',
                trim($path),
            ) !== 1) {
            return null;
        }
        $disk = Storage::disk('public');
        $path = trim($path);
        if (! $disk->exists($path)) {
            return null;
        }

        return 'data:'.$disk->mimeType($path).';base64,'
            .base64_encode($disk->get($path));
    }
}
