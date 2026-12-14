<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * Validasi paket zip (backup/update) sebelum isinya disentuh:
 * nama entri aman (tanpa zip slip), jumlah dan ukuran total dibatasi
 * (tanpa zip bomb), manifest.json ada, dan checksum SHA-256 setiap
 * entri cocok dengan manifest. Semua kegagalan menjadi galat validasi
 * pada kolom "paket" agar tampil di form unggah.
 */
class PaketZip
{
    /**
     * @return array{zip: ZipArchive, manifest: array<string, mixed>}
     */
    public static function bukaTervalidasi(string $path, ?string $kataSandi = null, bool $wajibTerenkripsi = false): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw self::galat('Paket tidak dapat dibuka. Pastikan berkasnya zip yang utuh.');
        }
        if ($kataSandi !== null && $kataSandi !== '') {
            $zip->setPassword($kataSandi);
        }

        $maksEntri = max(1, (int) config('awandesa.backup_maks_entri', 10000));
        $maksTotal = (int) config('awandesa.backup_maks_total_byte', 1073741824);
        if ($zip->numFiles === 0 || $zip->numFiles > $maksEntri) {
            $zip->close();
            throw self::galat('Jumlah berkas dalam paket tidak wajar.');
        }

        $total = 0;
        $namaEntri = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $nama = (string) $stat['name'];
            if (! self::namaAman($nama)) {
                $zip->close();
                throw self::galat("Paket memuat path tidak aman: {$nama}");
            }
            if (isset($namaEntri[$nama])) {
                $zip->close();
                throw self::galat("Paket memuat entri ganda: {$nama}");
            }
            $namaEntri[$nama] = true;
            // Paket backup wajib terenkripsi kata sandi; entri
            // plaintext berarti paket dibuat/diubah tanpa kata
            // sandi itu, checksum manifest saja bukan autentikasi.
            if ($wajibTerenkripsi && (int) ($stat['encryption_method'] ?? 0) === 0) {
                $zip->close();
                throw self::galat('Paket backup tidak terenkripsi. Hanya paket backup resmi berkatasandi yang dapat dipulihkan.');
            }
            $total += (int) $stat['size'];
            // Rasio kompresi ekstrem menandakan zip bomb.
            if ($stat['size'] > 1048576 && $stat['comp_size'] > 0
                && $stat['size'] / $stat['comp_size'] > 100) {
                $zip->close();
                throw self::galat('Paket ditolak: rasio kompresi tidak wajar (diduga zip bomb).');
            }
        }
        if ($total > $maksTotal) {
            $zip->close();
            throw self::galat('Ukuran isi paket melebihi batas '.round($maksTotal / 1048576).' MB.');
        }

        $statManifest = $zip->statName('manifest.json');
        if ($statManifest === false || $statManifest['size'] > 5242880) {
            $zip->close();
            throw self::galat('Manifest paket tidak ada atau terlalu besar.');
        }
        // Baca manifest streaming berbatas byte aktual: ukuran di
        // header zip bisa bohong, getFromName memuat semuanya.
        $manifestMentah = self::bacaEntriBerbatas($zip, 'manifest.json', 5242880);
        $manifest = is_string($manifestMentah) ? json_decode($manifestMentah, true) : null;
        if (! is_array($manifest) || ! is_array($manifest['berkas'] ?? null)) {
            $zip->close();
            throw self::galat('Manifest paket tidak terbaca. Kata sandi mungkin salah atau paket rusak.');
        }

        // Entri zip harus persis manifest + berkas yang didaftarkan.
        $terdaftar = array_keys($manifest['berkas']);
        sort($terdaftar);
        $seharusnya = [...$terdaftar, 'manifest.json'];
        sort($seharusnya);
        $aktual = array_keys($namaEntri);
        sort($aktual);
        if ($aktual !== $seharusnya) {
            $zip->close();
            throw self::galat('Isi paket tidak cocok dengan manifest.');
        }

        foreach ($manifest['berkas'] as $entri => $checksum) {
            if (! is_string($entri) || ! self::namaAman($entri)
                || ! is_string($checksum)
                || ! hash_equals(strtolower($checksum), self::checksumEntri($zip, $entri, $maksTotal))) {
                $zip->close();
                throw self::galat("Checksum berkas {$entri} tidak cocok. Paket rusak atau diubah.");
            }
        }

        return ['zip' => $zip, 'manifest' => $manifest];
    }

    /** Nama entri aman: relatif, tanpa "..", backslash, atau drive. */
    public static function namaAman(string $nama): bool
    {
        if ($nama === '' || str_contains($nama, '\\') || str_contains($nama, "\0")
            || str_starts_with($nama, '/') || preg_match('/^[A-Za-z]:/', $nama) === 1) {
            return false;
        }
        foreach (explode('/', $nama) as $bagian) {
            if ($bagian === '' || $bagian === '..' || $bagian === '.') {
                return false;
            }
        }

        return true;
    }

    /** Ekstrak satu entri ke path tujuan secara streaming. */
    public static function ekstrakEntri(ZipArchive $zip, string $entri, string $tujuan): void
    {
        $aliran = $zip->getStream($entri);
        if ($aliran === false) {
            throw self::galat("Berkas {$entri} tidak dapat dibaca. Kata sandi mungkin salah.");
        }
        $dir = dirname($tujuan);
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $keluar = fopen($tujuan, 'wb');
        if ($keluar === false) {
            fclose($aliran);
            throw self::galat("Gagal menulis berkas {$entri} ke server.");
        }
        // Hitung byte aktual: ukuran header bisa bohong, tanpa
        // batas ini zip bomb mengisi disk staging.
        $maksTotal = (int) config('awandesa.backup_maks_total_byte', 1073741824);
        $tertulis = 0;
        while (! feof($aliran)) {
            $potongan = fread($aliran, 1048576);
            if ($potongan === false) {
                break;
            }
            $tertulis += strlen($potongan);
            if ($tertulis > $maksTotal) {
                fclose($aliran);
                fclose($keluar);
                unlink($tujuan);
                throw self::galat('Ukuran isi paket melebihi batas '.round($maksTotal / 1048576).' MB.');
            }
            if (fwrite($keluar, $potongan) === false) {
                fclose($aliran);
                fclose($keluar);
                throw self::galat("Gagal menulis berkas {$entri} ke server.");
            }
        }
        fclose($aliran);
        fclose($keluar);
    }

    public static function galat(string $pesan): ValidationException
    {
        return ValidationException::withMessages(['paket' => $pesan]);
    }

    private static function checksumEntri(ZipArchive $zip, string $entri, int $maksByte): string
    {
        $aliran = $zip->getStream($entri);
        if ($aliran === false) {
            return '';
        }
        $konteks = hash_init('sha256');
        $terbaca = 0;
        while (! feof($aliran)) {
            $potongan = fread($aliran, 1048576);
            if ($potongan === false) {
                break;
            }
            $terbaca += strlen($potongan);
            if ($terbaca > $maksByte) {
                fclose($aliran);
                throw self::galat('Ukuran isi paket melebihi batas '.round($maksByte / 1048576).' MB.');
            }
            hash_update($konteks, $potongan);
        }
        fclose($aliran);

        return hash_final($konteks);
    }

    /** Baca entri utuh dengan batas byte aktual; null bila gagal/lewat. */
    private static function bacaEntriBerbatas(ZipArchive $zip, string $entri, int $maksByte): ?string
    {
        $aliran = $zip->getStream($entri);
        if ($aliran === false) {
            return null;
        }
        $isi = '';
        while (! feof($aliran)) {
            $potongan = fread($aliran, 1048576);
            if ($potongan === false) {
                fclose($aliran);

                return null;
            }
            $isi .= $potongan;
            if (strlen($isi) > $maksByte) {
                fclose($aliran);

                return null;
            }
        }
        fclose($aliran);

        return $isi;
    }
}
