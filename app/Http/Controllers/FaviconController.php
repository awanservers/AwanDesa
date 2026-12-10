<?php

namespace App\Http\Controllers;

use App\Models\PengaturanDesa;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * Favicon publik dan panel (v0.7.0): dari logo desa yang
 * diunggah di Pengaturan Desa bila ada, selain itu ikon
 * AwanDesa bawaan di public/favicon-512.png. Ukuran standar
 * 16/32 PNG, apple-touch 180, dan .ico (PNG dalam wadah ICO).
 * Logo diubah ukurannya persegi tengah dengan GD; berkas logo
 * rusak/hilang jatuh ke ikon bawaan, tidak pernah 404.
 */
class FaviconController extends Controller
{
    public function png(Request $request, int $ukuran): Response
    {
        abort_unless(in_array($ukuran, [16, 32, 48, 180, 512], true), 404);

        return response($this->buatPng($ukuran), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    public function ico(): Response
    {
        // Wadah ICO berisi PNG 32px (didukung peramban modern).
        $png = $this->buatPng(32);
        $ico = pack('vvv', 0, 1, 1)
            .chr(32).chr(32).chr(0).chr(0)
            .pack('vv', 1, 32)
            .pack('VV', strlen($png), 22)
            .$png;

        return response($ico, 200, [
            'Content-Type' => 'image/x-icon',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    private function buatPng(int $ukuran): string
    {
        $sumber = $this->berkasSumber();
        $gambar = $sumber !== null
            ? @imagecreatefromstring((string) file_get_contents($sumber))
            : false;
        if ($gambar === false) {
            // Sumber bawaan di resources/ ikut paket update;
            // public/favicon-512.png hanya ada di zip instalasi.
            foreach ([resource_path('favicon/favicon-512.png'),
                public_path('favicon-512.png')] as $cadangan) {
                if (is_file($cadangan)) {
                    $gambar = @imagecreatefrompng($cadangan);
                    if ($gambar !== false) {
                        break;
                    }
                }
            }
        }
        if ($gambar === false) {
            // Tidak pernah 500: kanvas navy polos tetap kelihatan.
            $gambar = imagecreatetruecolor(64, 64);
            imagefill($gambar, 0, 0, imagecolorallocate($gambar, 18, 38, 63));
        }

        // Pangkas tepi putih/transparan logo (logo desa berlatar
        // putih dengan margin lebar jadi putih polos di tab), lalu
        // letakkan di atas latar navy agar kelihatan di tab terang
        // maupun gelap.
        [$x0, $y0, $x1, $y1] = $this->kotakIsi($gambar);
        $lebarIsi = max(1, $x1 - $x0 + 1);
        $tinggiIsi = max(1, $y1 - $y0 + 1);
        $sisi = max($lebarIsi, $tinggiIsi);
        $kanvas = imagecreatetruecolor($ukuran, $ukuran);
        imagealphablending($kanvas, true);
        imagesavealpha($kanvas, true);
        $navy = imagecolorallocate($kanvas, 18, 38, 63);
        imagefilledrectangle($kanvas, 0, 0, $ukuran, $ukuran, $navy);
        $skala = $ukuran / $sisi;
        $lebarTujuan = max(1, (int) round($lebarIsi * $skala));
        $tinggiTujuan = max(1, (int) round($tinggiIsi * $skala));
        imagecopyresampled(
            $kanvas, $gambar,
            (int) (($ukuran - $lebarTujuan) / 2),
            (int) (($ukuran - $tinggiTujuan) / 2),
            $x0, $y0, $lebarTujuan, $tinggiTujuan, $lebarIsi, $tinggiIsi,
        );

        ob_start();
        imagepng($kanvas);
        $png = (string) ob_get_clean();
        imagedestroy($gambar);
        imagedestroy($kanvas);

        return $png;
    }

    /**
     * Kotak isi gambar: piksel yang bukan putih nyaris murni dan
     * bukan transparan. Dicicipi per langkah agar logo besar
     * tidak lambat. Gambar polos putih/transparan utuh dikembalikan
     * apa adanya (latar navy tetap membuatnya kelihatan).
     *
     * @return array{int, int, int, int}
     */
    private function kotakIsi(\GdImage $gambar): array
    {
        $lebar = imagesx($gambar);
        $tinggi = imagesy($gambar);
        $langkah = max(1, intdiv(max($lebar, $tinggi), 256));
        $x0 = $lebar;
        $y0 = $tinggi;
        $x1 = -1;
        $y1 = -1;
        for ($y = 0; $y < $tinggi; $y += $langkah) {
            for ($x = 0; $x < $lebar; $x += $langkah) {
                $warna = imagecolorsforindex($gambar, imagecolorat($gambar, $x, $y));
                $putih = $warna['red'] > 245 && $warna['green'] > 245 && $warna['blue'] > 245;
                if ($warna['alpha'] > 110 || $putih) {
                    continue;
                }
                $x0 = min($x0, $x);
                $y0 = min($y0, $y);
                $x1 = max($x1, $x);
                $y1 = max($y1, $y);
            }
        }
        if ($x1 < 0) {
            return [0, 0, $lebar - 1, $tinggi - 1];
        }

        return [$x0, $y0, min($lebar - 1, $x1 + $langkah), min($tinggi - 1, $y1 + $langkah)];
    }

    /** Path logo desa di disk publik, null bila belum ada/rusak. */
    private function berkasSumber(): ?string
    {
        try {
            $path = PengaturanDesa::current()->logo_path;
        } catch (\Throwable) {
            return null;
        }
        if (! is_string($path) || trim($path) === ''
            || str_contains($path, '..')) {
            return null;
        }
        $disk = Storage::disk('public');
        if (! $disk->exists(trim($path))) {
            return null;
        }

        return $disk->path(trim($path));
    }
}
