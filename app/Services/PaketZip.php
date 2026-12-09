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
    public static function bukaTervalidasi(string $path, ?string $kataSandi = null): array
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
        $manifestMentah = $zip->getFromName('manifest.json');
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
                || ! hash_equals(strtolower($checksum), self::checksumEntri($zip, $entri))) {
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
        if ($keluar === false || stream_copy_to_stream($aliran, $keluar) === false) {
            fclose($aliran);
            throw self::galat("Gagal menulis berkas {$entri} ke server.");
        }
        fclose($aliran);
        fclose($keluar);
    }

    public static function galat(string $pesan): ValidationException
    {
        return ValidationException::withMessages(['paket' => $pesan]);
    }

    private static function checksumEntri(ZipArchive $zip, string $entri): string
    {
        $aliran = $zip->getStream($entri);
        if ($aliran === false) {
            return '';
        }
        $konteks = hash_init('sha256');
        hash_update_stream($konteks, $aliran);
        fclose($aliran);

        return hash_final($konteks);
    }
}
