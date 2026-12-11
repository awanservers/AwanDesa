<?php

namespace App\Services;

use App\Models\PengaturanDesa;
use App\Models\User;
use App\Support\Audit;
use App\Support\KatalogIzin;
use App\Support\KatalogJenisSurat;
use App\Support\KategoriReferensi;
use App\Support\VersiApp;
use Closure;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

/**
 * Update manual dari paket zip untuk shared hosting tanpa Composer
 * atau Node di server: paket memuat berkas aplikasi yang sudah jadi
 * (termasuk public/build dan vendor bila berubah), manifest berisi
 * versi dan checksum SHA-256 tiap berkas.
 *
 * Urutan aman: validasi paket (checksum, versi lebih baru, path dalam
 * daftar izinkan, tanda tangan Ed25519 bila kunci publik dikonfigurasi)
 * -> wajib backup pengaman segar -> pasang berkas dengan salinan
 * rollback -> migrasi -> naikkan versi_terpasang. Kegagalan migrasi
 * mengembalikan berkas lama dan menunjuk backup pengaman.
 */
class UpdateService
{
    /** Awalan path yang boleh ditulis paket update. */
    private const AWALAN_DIIZINKAN = [
        'app/', 'bootstrap/', 'config/', 'database/migrations/',
        'database/seeders/', 'lang/', 'public/build/', 'resources/',
        'routes/', 'vendor/',
    ];

    private const BERKAS_DIIZINKAN = [
        'composer.json', 'composer.lock', 'artisan',
        // Favicon statis untuk paket berikutnya; paket v0.7.3 belum
        // membawanya karena UpdateService v0.7.2 belum mengizinkan.
        'public/favicon.ico', 'public/favicon-512.png',
        'public/favicon-32x32.png', 'public/favicon-16x16.png',
        'public/apple-touch-icon.png',
    ];

    /** @param  (Closure(): void)|null  $migrator  pengganti `migrate` untuk tes */
    public function __construct(
        private ?Closure $migrator = null,
        private ?BackupService $backup = null,
    ) {
        $this->backup ??= app(BackupService::class);
    }

    /** Muatan kanonis yang ditandatangani pembuat paket. */
    public static function muatanTandaTangan(string $versi, array $berkas): string
    {
        ksort($berkas);

        return json_encode(
            ['jenis' => 'update', 'versi' => $versi, 'berkas' => $berkas],
            JSON_UNESCAPED_SLASHES
        );
    }

    /**
     * Validasi paket tanpa memasang apa pun.
     *
     * @return array{versi: string, berkas: array<string, string>}
     */
    public function validasiPaket(string $pathPaket): array
    {
        ['zip' => $zip, 'manifest' => $manifest] = PaketZip::bukaTervalidasi($pathPaket);
        $zip->close();

        if (($manifest['jenis'] ?? null) !== 'update') {
            throw PaketZip::galat('Paket ini bukan paket update AwanDesa.');
        }
        $versi = (string) ($manifest['versi'] ?? '');
        if (preg_match('/^\d+\.\d+\.\d+$/', $versi) !== 1) {
            throw PaketZip::galat('Versi pada manifest paket tidak sah.');
        }
        $versiTerpasang = VersiApp::terpasang();
        if (version_compare($versi, $versiTerpasang, '<=')) {
            throw PaketZip::galat(
                "Paket versi {$versi} tidak lebih baru dari versi terpasang {$versiTerpasang}."
            );
        }
        if ($manifest['berkas'] === []) {
            throw PaketZip::galat('Paket update kosong.');
        }
        foreach (array_keys($manifest['berkas']) as $path) {
            if (! $this->pathDiizinkan($path)) {
                throw PaketZip::galat("Paket memuat berkas yang tidak boleh diubah update: {$path}");
            }
        }

        // Tanda tangan wajib: checksum saja tidak membuktikan asal
        // paket. Selama kunci publik rilis belum ditanam, update
        // ditolak seluruhnya.
        $kunciPublik = config('awandesa.update_public_key');
        if (! is_string($kunciPublik) || $kunciPublik === '') {
            throw PaketZip::galat(
                'Kunci publik rilis belum ditanam di aplikasi ini, update manual belum dapat dipakai.'
            );
        }
        $tandaTangan = base64_decode((string) ($manifest['tanda_tangan'] ?? ''), true);
        $kunci = base64_decode($kunciPublik, true);
        $sah = $tandaTangan !== false && $kunci !== false
            && strlen($kunci) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
            && strlen($tandaTangan) === SODIUM_CRYPTO_SIGN_BYTES
            && sodium_crypto_sign_verify_detached(
                $tandaTangan,
                self::muatanTandaTangan($versi, $manifest['berkas']),
                $kunci
            );
        if (! $sah) {
            throw PaketZip::galat('Tanda tangan paket update tidak sah. Paket ditolak.');
        }

        return ['versi' => $versi, 'berkas' => $manifest['berkas']];
    }

    /**
     * Pasang paket setelah backup pengaman dipastikan segar.
     * $paketTervalidasi: hasil validasiPaket() pada berkas yang sama
     * dalam request ini, agar checksum tidak dihitung berulang.
     *
     * @param  array{versi: string, berkas: array<string, string>}|null  $paketTervalidasi
     */
    public function terapkan(string $pathPaket, ?string $namaPengaman, User $pengguna, ?array $paketTervalidasi = null): string
    {
        $paket = $paketTervalidasi ?? $this->validasiPaket($pathPaket);
        $pengaman = $this->backup->pastikanPengamanSegar($namaPengaman);
        $base = rtrim((string) config('awandesa.update_base_path'), '/');
        $kerja = rtrim((string) config('awandesa.backup_path'), '/').'/.update-'.Str::random(12);
        $staging = "{$kerja}/isi";
        $rollback = "{$kerja}/rollback";
        File::ensureDirectoryExists($staging);
        File::ensureDirectoryExists($rollback);

        // Paket besar (vendor) di shared hosting bisa melewati
        // batas waktu bawaan; minta tanpa batas bila diizinkan.
        @set_time_limit(0);
        $diganti = [];
        $baru = [];
        try {
            // Checksum sudah diverifikasi validasiPaket; di sini
            // cukup buka zip untuk ekstraksi.
            $zip = new \ZipArchive;
            if ($zip->open($pathPaket) !== true) {
                throw PaketZip::galat('Paket tidak dapat dibuka.');
            }
            try {
                foreach (array_keys($paket['berkas']) as $path) {
                    PaketZip::ekstrakEntri($zip, $path, "{$staging}/{$path}");
                }
            } finally {
                $zip->close();
            }

            // Vendor dipasang lebih dulu: kode app baru boleh
            // merujuk paket baru (Sanctum/Dompdf) sejak boot
            // pertama, jadi vendor-nya harus sudah ada sebelum
            // app/config/routes diganti.
            $urutan = array_keys($paket['berkas']);
            usort($urutan, fn (string $a, string $b): int => (str_starts_with($a, 'vendor/') ? 0 : 1)
                <=> (str_starts_with($b, 'vendor/') ? 0 : 1));
            foreach ($urutan as $path) {
                $tujuan = "{$base}/{$path}";
                File::ensureDirectoryExists(dirname($tujuan));
                if (is_file($tujuan)) {
                    File::ensureDirectoryExists(dirname("{$rollback}/{$path}"));
                    if (! File::copy($tujuan, "{$rollback}/{$path}")) {
                        throw PaketZip::galat("Gagal mencadangkan berkas lama {$path}.");
                    }
                    $diganti[] = $path;
                } else {
                    $baru[] = $path;
                }
                // Tulis ke berkas sementara lalu rename: berkas tujuan
                // tidak pernah terlihat setengah tertulis.
                $sementara = $tujuan.'.tmp-'.Str::random(8);
                if (! File::copy("{$staging}/{$path}", $sementara)
                    || ! rename($sementara, $tujuan)) {
                    throw PaketZip::galat("Gagal memasang berkas {$path}.");
                }
            }

            // Manifest paket lama tidak memuat provider paket
            // baru (Sanctum/Dompdf) dan Laravel tidak membangun
            // ulang manifest yang sudah ada: hapus + discover
            // ulang dari vendor yang baru terpasang.
            $this->segarkanManifestPaket($base);
            $this->jalankanMigrasi();
        } catch (Throwable $e) {
            $rollbackGagal = [];
            foreach ($diganti as $path) {
                if (! File::copy("{$rollback}/{$path}", "{$base}/{$path}")) {
                    $rollbackGagal[] = $path;
                }
            }
            foreach ($baru as $path) {
                File::delete("{$base}/{$path}");
            }
            if ($rollbackGagal !== []) {
                // Salinan rollback dipertahankan untuk pemulihan manual.
                throw PaketZip::galat(
                    'Update gagal ('.$e->getMessage().') dan pengembalian berkas '
                    .implode(', ', $rollbackGagal)
                    ." gagal; salinan berkas lama dipertahankan di {$rollback}. "
                    ."Data sebelum update tersimpan di backup pengaman {$pengaman}."
                );
            }
            // Berkas lama kembali: manifest dibangun ulang dari
            // vendor lama pada permintaan berikutnya.
            $this->segarkanManifestPaket($base);
            File::deleteDirectory($kerja);
            throw PaketZip::galat(
                'Update gagal dan berkas lama dikembalikan: '.$e->getMessage()
                ." Data sebelum update tersimpan di backup pengaman {$pengaman}; "
                .'pulihkan dari menu Backup & Restore bila data ikut berubah.'
            );
        }

        $pengaturan = PengaturanDesa::current();
        $versiLama = $pengaturan->versi_terpasang;
        $pengaturan->update(['versi_terpasang' => $paket['versi']]);
        File::deleteDirectory($kerja);
        foreach (['config:clear', 'route:clear', 'view:clear'] as $perintah) {
            try {
                Artisan::call($perintah);
            } catch (Throwable) {
                // Cache gagal dibersihkan tidak menggagalkan update.
            }
        }
        Audit::catat($pengguna, 'update.terpasang', $pengaturan, [
            'versi_terpasang' => [$versiLama, $paket['versi']],
            'backup_pengaman' => [null, $pengaman],
        ]);

        return $paket['versi'];
    }

    private function segarkanManifestPaket(string $base): void
    {
        foreach (['packages.php', 'services.php'] as $nama) {
            File::delete("{$base}/bootstrap/cache/{$nama}");
        }
        try {
            Artisan::call('package:discover');
        } catch (Throwable) {
            // Manifest absen dibangun ulang Laravel sendiri pada
            // permintaan berikutnya; jangan gagalkan update.
        }
    }

    private function pathDiizinkan(string $path): bool
    {
        if (in_array($path, self::BERKAS_DIIZINKAN, true)) {
            return true;
        }
        if (str_starts_with($path, 'bootstrap/cache/')) {
            return false;
        }
        foreach (self::AWALAN_DIIZINKAN as $awalan) {
            if (str_starts_with($path, $awalan)) {
                return true;
            }
        }

        return false;
    }

    private function jalankanMigrasi(): void
    {
        if ($this->migrator !== null) {
            ($this->migrator)();
        } else {
            Artisan::call('migrate', ['--force' => true]);
        }
        // Katalog izin, kategori master, dan jenis surat baku versi
        // aplikasi ini harus tersedia sesudah migrasi, tanpa menunggu
        // seeder manual. Paksa: database baru saja diganti/dimigrasi
        // di permintaan yang sama. Kegagalan di sini menggagalkan
        // update/restore sehingga jalur rollback pemanggil yang
        // menanganinya.
        KatalogIzin::sinkronkan(paksa: true);
        KategoriReferensi::sinkronkan();
        KatalogJenisSurat::sinkronkan();
    }
}
