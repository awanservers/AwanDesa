<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Foto penduduk disimpan di disk privat dan selalu di-encode ulang
 * dengan GD sebelum disimpan, sehingga metadata EXIF (termasuk lokasi
 * GPS) tidak ikut tersimpan. Bila gambar tidak dapat diproses, unggahan
 * ditolak daripada menyimpan berkas aslinya.
 */
class FotoPenduduk
{
    private const MAKS_SISI = 1200;

    /**
     * Batas total piksel sebelum decode GD. Foto HP wajar (12 MP)
     * lolos; berkas kecil berdimensi raksasa (decompression bomb)
     * ditolak dari kepala berkasnya sebelum GD mengalokasikan
     * memori sebesar dimensinya di hosting bersama.
     */
    private const MAKS_PIKSEL = 20_000_000;

    private const DIREKTORI = 'penduduk/foto';

    /**
     * Proses dan simpan foto; mengembalikan path di disk tujuan.
     * Direktori dapat diganti modul lain (mis. foto perangkat desa)
     * dengan perlakuan privat dan strip EXIF yang sama. Foto konten
     * publik memakai disk public lewat FotoKonten, tetap dengan
     * encode ulang yang sama; foto penduduk tidak pernah ke sana.
     */
    public static function simpan(
        UploadedFile $berkas,
        string $direktori = self::DIREKTORI,
        string $disk = 'privat',
        string $kolomKesalahan = 'foto',
        int $maksSisi = self::MAKS_SISI,
    ): string {
        $isi = self::encodeUlang(
            (string) file_get_contents($berkas->getRealPath()),
            $berkas->getMimeType(),
            $berkas->getRealPath(),
            $kolomKesalahan,
            $maksSisi,
        );
        $ekstensi = match ($berkas->getMimeType()) {
            'image/png' => 'png',
            'image/webp' => function_exists('imagewebp') ? 'webp' : 'jpg',
            default => 'jpg',
        };
        $path = $direktori.'/'.Str::uuid().'.'.$ekstensi;
        // Disk dikonfigurasi throw=false, jadi kegagalan tulis
        // (mis. folder tidak dapat ditulis) hanya tampak sebagai
        // put=false. Tanpa cek ini pemanggil menyimpan path yang
        // berkasnya tidak ada dan melaporkan sukses palsu.
        try {
            $tersimpan = Storage::disk($disk)->put($path, $isi);
        } catch (Throwable) {
            $tersimpan = false;
        }
        if ($tersimpan !== true) {
            throw ValidationException::withMessages([
                $kolomKesalahan => 'Foto gagal disimpan. Coba lagi; bila berulang, hubungi admin.',
            ]);
        }

        return $path;
    }

    /**
     * Sapuan proaktif foto lama: semua berkas di direktori foto disk
     * publik di-encode ulang (EXIF dibuang) ke disk privat lalu berkas
     * publiknya dihapus; berkas privat yang masih memuat EXIF juga
     * di-encode ulang di tempat. Idempoten: sapuan berikutnya tidak
     * menemukan apa pun untuk dipindah.
     *
     * @return array{dipindah: int, gagal: list<string>}
     */
    public static function sapuanPublik(): array
    {
        $dipindah = 0;
        $gagal = [];

        foreach (Storage::disk('public')->allFiles(self::DIREKTORI) as $path) {
            try {
                if (self::pindahDariPublik($path)) {
                    $dipindah++;
                }
            } catch (Throwable) {
                $gagal[] = $path;
            }
        }

        foreach (Storage::disk('privat')->allFiles(self::DIREKTORI) as $path) {
            try {
                $isi = Storage::disk('privat')->get($path);
                if ($isi !== null && self::memuatExif($isi)) {
                    $tersimpan = Storage::disk('privat')->put(
                        $path,
                        self::encodeUlang($isi, self::mimeDariPath($path)),
                    );
                    if ($tersimpan !== true) {
                        throw new RuntimeException('Gagal menulis foto privat.');
                    }
                    $dipindah++;
                }
            } catch (Throwable) {
                $gagal[] = $path;
            }
        }

        return ['dipindah' => $dipindah, 'gagal' => $gagal];
    }

    /**
     * Pindahkan satu foto dari disk publik ke privat dengan encode
     * ulang; berkas publik hanya dihapus setelah privat tersimpan.
     */
    public static function pindahDariPublik(string $path): bool
    {
        if (! Storage::disk('public')->exists($path)) {
            return false;
        }
        $isi = Storage::disk('public')->get($path);
        if ($isi === null) {
            return false;
        }
        $tersimpan = Storage::disk('privat')->put(
            $path,
            self::encodeUlang($isi, self::mimeDariPath($path)),
        );
        if ($tersimpan !== true) {
            // Berkas publik jangan dihapus: itu satu-satunya salinan.
            return false;
        }
        Storage::disk('public')->delete($path);

        return true;
    }

    /**
     * Pastikan berkas ada di disk privat. Foto lama yang sempat
     * tersimpan di disk publik dipindahkan dan di-strip EXIF-nya.
     */
    public static function pastikanPrivat(string $path): bool
    {
        if (Storage::disk('privat')->exists($path)) {
            return true;
        }

        return self::pindahDariPublik($path);
    }

    /**
     * Hapus foto privat (penduduk/perangkat/pengaduan/inventaris)
     * dari kedua
     * disk. Path di luar direktori itu — termasuk traversal seperti
     * perangkat/foto/../../penduduk/foto/... dari data rusak atau
     * hasil import — tidak pernah dihapus lewat jalur ini.
     */
    public static function hapus(?string $path): void
    {
        if (! PathFoto::sah($path, [
            'penduduk/foto/', 'perangkat/foto/', 'pengaduan/foto/',
            'inventaris/foto/',
        ])) {
            return;
        }
        Storage::disk('privat')->delete($path);
        Storage::disk('public')->delete($path);
    }

    private static function memuatExif(string $isi): bool
    {
        return str_contains($isi, "Exif\0\0")
            || str_contains($isi, 'eXIf')
            || str_contains($isi, 'EXIF');
    }

    private static function mimeDariPath(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };
    }

    private static function encodeUlang(
        string $mentah,
        ?string $mime,
        ?string $pathUntukExif = null,
        string $kolomKesalahan = 'foto',
        int $maksSisi = self::MAKS_SISI,
    ): string {
        // Baca dimensi dari kepala berkas sebelum decode: SVG dan
        // berkas bukan gambar tidak terbaca di sini, dan dimensi
        // raksasa ditolak sebelum GD mengalokasikan memori.
        $ukuran = @getimagesizefromstring($mentah);
        if ($ukuran === false) {
            throw ValidationException::withMessages([
                $kolomKesalahan => 'Foto tidak dapat diproses. Gunakan gambar JPG, PNG, atau WebP yang valid.',
            ]);
        }
        if ($ukuran[0] * $ukuran[1] > self::MAKS_PIKSEL) {
            throw ValidationException::withMessages([
                $kolomKesalahan => 'Foto terlalu besar: dimensinya melebihi '
                    .intdiv(self::MAKS_PIKSEL, 1_000_000)
                    .' megapiksel. Perkecil foto lalu unggah lagi.',
            ]);
        }

        $gambar = @imagecreatefromstring($mentah);
        if ($gambar === false) {
            throw ValidationException::withMessages([
                $kolomKesalahan => 'Foto tidak dapat diproses. Gunakan gambar JPG, PNG, atau WebP yang valid.',
            ]);
        }

        // Terapkan orientasi EXIF (termasuk flip) sebelum metadata
        // dibuang.
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $sumber = $pathUntukExif;
            if ($sumber === null) {
                $sumber = tempnam(sys_get_temp_dir(), 'exif');
                file_put_contents($sumber, $mentah);
            }
            $exif = @exif_read_data($sumber);
            if ($pathUntukExif === null) {
                @unlink($sumber);
            }
            $orientasi = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
            $gambar = self::terapkanOrientasi($gambar, $orientasi);
        }

        $lebar = imagesx($gambar);
        $tinggi = imagesy($gambar);
        $skala = min(1, $maksSisi / max($lebar, $tinggi));
        if ($skala < 1) {
            $kecil = imagescale(
                $gambar,
                max(1, (int) round($lebar * $skala)),
                max(1, (int) round($tinggi * $skala)),
            );
            if ($kecil !== false) {
                imagedestroy($gambar);
                $gambar = $kecil;
            }
        }

        // Pertahankan transparansi PNG/WebP.
        if ($mime === 'image/png' || $mime === 'image/webp') {
            imagealphablending($gambar, false);
            imagesavealpha($gambar, true);
        }

        ob_start();
        $berhasil = match ($mime) {
            'image/png' => imagepng($gambar),
            'image/webp' => function_exists('imagewebp')
                ? imagewebp($gambar, null, 85) : imagejpeg($gambar, null, 85),
            default => imagejpeg($gambar, null, 85),
        };
        $isi = ob_get_clean();
        imagedestroy($gambar);

        if (! $berhasil || $isi === false || $isi === '') {
            throw ValidationException::withMessages([
                $kolomKesalahan => 'Foto tidak dapat diproses. Gunakan gambar JPG, PNG, atau WebP yang valid.',
            ]);
        }

        return $isi;
    }

    private static function terapkanOrientasi(\GdImage $gambar, int $orientasi): \GdImage
    {
        $putar = fn (\GdImage $g, int $sudut): \GdImage => imagerotate($g, $sudut, 0) ?: $g;
        $balik = function (\GdImage $g, int $mode): \GdImage {
            imageflip($g, $mode);

            return $g;
        };

        return match ($orientasi) {
            2 => $balik($gambar, IMG_FLIP_HORIZONTAL),
            3 => $putar($gambar, 180),
            4 => $balik($gambar, IMG_FLIP_VERTICAL),
            5 => $balik($putar($gambar, 90), IMG_FLIP_HORIZONTAL),
            6 => $putar($gambar, -90),
            7 => $balik($putar($gambar, -90), IMG_FLIP_HORIZONTAL),
            8 => $putar($gambar, 90),
            default => $gambar,
        };
    }
}
