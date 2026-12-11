<?php

namespace App\Support;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;

/**
 * QR PNG data URI digambar GD dari matriks bacon-qr-code
 * (tanpa layanan luar, tanpa imagick yang tidak selalu ada di
 * shared hosting). Koreksi galat M dan zona tenang 1 modul
 * sama seperti QR browser panel. Dipakai PDF surat dan label
 * inventaris API Android.
 */
class KodeQr
{
    public static function dataUri(string $isi): ?string
    {
        if (! function_exists('imagecreatetruecolor')) {
            return null;
        }
        $matriks = Encoder::encode($isi, ErrorCorrectionLevel::M())
            ->getMatrix();
        $modul = $matriks->getWidth();
        $skala = 8;
        $tenang = $skala;
        $ukuran = $modul * $skala + $tenang * 2;
        $gambar = imagecreatetruecolor($ukuran, $ukuran);
        $putih = imagecolorallocate($gambar, 255, 255, 255);
        $hitam = imagecolorallocate($gambar, 0, 0, 0);
        imagefill($gambar, 0, 0, $putih);
        for ($y = 0; $y < $modul; $y++) {
            for ($x = 0; $x < $modul; $x++) {
                if ($matriks->get($x, $y) === 1) {
                    imagefilledrectangle(
                        $gambar,
                        $tenang + $x * $skala,
                        $tenang + $y * $skala,
                        $tenang + ($x + 1) * $skala - 1,
                        $tenang + ($y + 1) * $skala - 1,
                        $hitam,
                    );
                }
            }
        }
        ob_start();
        imagepng($gambar);
        $png = (string) ob_get_clean();
        imagedestroy($gambar);

        return 'data:image/png;base64,'.base64_encode($png);
    }
}
