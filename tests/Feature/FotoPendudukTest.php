<?php

namespace Tests\Feature;

use App\Support\FotoPenduduk;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Jalur encode ulang bersama foto penduduk/perangkat/konten:
 * batas total piksel sebelum decode GD dan penolakan SVG, agar
 * berkas kecil berdimensi raksasa tidak menghabiskan memori
 * hosting bersama.
 */
class FotoPendudukTest extends TestCase
{
    private function berkasSementara(string $isi, string $nama, string $mime): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'foto');
        file_put_contents($path, $isi);

        return new UploadedFile($path, $nama, $mime, null, true);
    }

    public function test_foto_hp_12_megapiksel_diterima(): void
    {
        Storage::fake('privat');
        // 4000x3000 = 12 megapiksel, ukuran foto HP yang wajar.
        $gambar = imagecreatetruecolor(4000, 3000);
        ob_start();
        imagejpeg($gambar, null, 85);
        $jpeg = (string) ob_get_clean();
        imagedestroy($gambar);

        $path = FotoPenduduk::simpan(
            $this->berkasSementara($jpeg, 'foto-hp.jpg', 'image/jpeg'),
        );

        Storage::disk('privat')->assertExists($path);
        // Hasil encode ulang diperkecil ke sisi terpanjang 1200.
        $ukuran = getimagesizefromstring(
            (string) Storage::disk('privat')->get($path),
        );
        $this->assertSame([1200, 900], [$ukuran[0], $ukuran[1]]);
    }

    public function test_dimensi_berlebih_ditolak_sebelum_decode_tanpa_berkas(): void
    {
        Storage::fake('privat');
        // Kepala PNG mengaku 6000x6000 (36 megapiksel) tanpa data
        // piksel: harus ditolak dari kepalanya saja, sebelum GD
        // mencoba mengalokasikan gambar raksasa.
        $ihdr = pack('NNCCCCC', 6000, 6000, 8, 2, 0, 0, 0);
        $png = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.$ihdr
            .pack('N', crc32('IHDR'.$ihdr));

        try {
            FotoPenduduk::simpan(
                $this->berkasSementara($png, 'raksasa.png', 'image/png'),
            );
            $this->fail('Foto berdimensi berlebih seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString(
                'megapiksel',
                $e->errors()['foto'][0],
            );
        }
        $this->assertSame([], Storage::disk('privat')->allFiles());
    }

    public function test_svg_ditolak_di_jalur_encode_ulang(): void
    {
        Storage::fake('privat');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10">'
            .'<script>alert(1)</script></svg>';

        try {
            FotoPenduduk::simpan(
                $this->berkasSementara($svg, 'foto.svg', 'image/svg+xml'),
            );
            $this->fail('SVG seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('foto', $e->errors());
        }
        $this->assertSame([], Storage::disk('privat')->allFiles());
    }
}
