<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Perluas pengecualian storage/.htaccess ke foto konten publik
 * untuk instalasi lama (gelombang final fase 3).
 *
 * Paket rilis menulis storage/.htaccess yang menolak semua akses
 * web ke storage kecuali URL logo, agar mode document-root-akar
 * tetap melayani logo lewat rewrite ke public/. Foto konten
 * website publik (konten/artikel|galeri|beranda/<uuid>.jpg)
 * belum termasuk pengecualian itu, jadi di mode akar fotonya
 * dijawab 403 sebelum rewrite sempat jalan. Paket update tidak
 * membawa storage/.htaccess (path di luar daftar izinkan
 * UpdateService), tetapi database/migrations/ masuk paket dan
 * update menjalankan migrate, jadi penulisan ulang dilakukan
 * di sini. Isi baru harus sama persis dengan yang ditulis
 * scripts/build-release.sh untuk instalasi segar.
 *
 * Best-effort dan hati-hati: hanya menulis ulang bila isi
 * sekarang persis isi kanonis lama yang dikenal (akhir baris
 * CRLF dianggap sama). Kustomisasi admin tidak pernah ditimpa,
 * berkas yang tidak ada tidak dibuat (instalasi segar sudah
 * menerimanya dari zip rilis; lingkungan pengembangan memang
 * tidak punya berkas ini), dan kegagalan tulis tidak
 * menggagalkan migrasi/update — foto yang masih 403 di mode
 * akar tidak sebanding dengan update yang batal dan
 * ter-rollback.
 */
return new class extends Migration
{
    /** Isi kanonis lama: pengecualian hanya untuk logo. */
    private const LAMA = <<<'HTACCESS'
        SetHandler none
        <IfModule mod_authz_core.c>
            <If "%{REQUEST_URI} =~ m#(?i)(^|/)storage/logo/[A-Za-z0-9]+\.(png|jpg|webp)$#">
                Require all granted
            </If>
            <Else>
                Require all denied
            </Else>
        </IfModule>
        <IfModule !mod_authz_core.c>
            Order deny,allow
            Deny from all
        </IfModule>
        HTACCESS."\n";

    /** Isi kanonis baru: logo + foto konten, sisanya tetap ditolak. */
    private const BARU = <<<'HTACCESS'
        SetHandler none
        <IfModule mod_authz_core.c>
            <If "%{REQUEST_URI} =~ m#(?i)(^|/)storage/(logo/[A-Za-z0-9]+|konten/(artikel|galeri|beranda)/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})\.(jpg|png|webp)$#">
                Require all granted
            </If>
            <Else>
                Require all denied
            </Else>
        </IfModule>
        <IfModule !mod_authz_core.c>
            Order deny,allow
            Deny from all
        </IfModule>
        HTACCESS."\n";

    public function up(): void
    {
        try {
            $tujuan = base_path('storage/.htaccess');
            if (! is_file($tujuan)) {
                return;
            }

            $sekarang = @file_get_contents($tujuan);
            if ($sekarang === false) {
                return;
            }

            // Hanya isi kanonis lama yang dikenal yang ditulis
            // ulang; isi baru (idempoten) dan kustomisasi admin
            // dibiarkan apa adanya.
            $ternormalisasi = str_replace("\r\n", "\n", $sekarang);
            if ($ternormalisasi !== self::LAMA) {
                return;
            }

            @file_put_contents($tujuan, self::BARU);
        } catch (Throwable) {
            // Best-effort: lihat catatan kelas di atas.
        }
    }

    public function down(): void
    {
        // Satu arah: mengembalikan pengecualian logo-saja akan
        // membuat foto konten 403 lagi di mode document-root-akar.
    }
};
