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
        abort_unless(in_array($ukuran, [16, 32, 180, 512], true), 404);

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
            $gambar = imagecreatefrompng(public_path('favicon-512.png'));
        }

        $lebar = imagesx($gambar);
        $tinggi = imagesy($gambar);
        $sisi = min($lebar, $tinggi);
        $kanvas = imagecreatetruecolor($ukuran, $ukuran);
        imagealphablending($kanvas, false);
        imagesavealpha($kanvas, true);
        $transparan = imagecolorallocatealpha($kanvas, 0, 0, 0, 127);
        imagefilledrectangle($kanvas, 0, 0, $ukuran, $ukuran, $transparan);
        imagecopyresampled(
            $kanvas, $gambar, 0, 0,
            (int) (($lebar - $sisi) / 2), (int) (($tinggi - $sisi) / 2),
            $ukuran, $ukuran, $sisi, $sisi,
        );

        ob_start();
        imagepng($kanvas);
        $png = (string) ob_get_clean();
        imagedestroy($gambar);
        imagedestroy($kanvas);

        return $png;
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
