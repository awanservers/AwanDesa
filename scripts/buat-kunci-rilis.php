<?php

/*
 * Buat pasangan kunci Ed25519 untuk menandatangani paket update
 * AwanDesa. Jalankan SEKALI oleh pemelihara rilis, di mesinnya
 * sendiri:
 *
 *   php scripts/buat-kunci-rilis.php /path/di/luar/repo/kunci-privat.txt
 *
 * Kunci privat ditulis ke path tersebut (izin 0600) dan tidak
 * pernah dicetak atau dimasukkan ke repo/paket. Simpan salinannya
 * di password manager; siapa pun yang memegangnya dapat membuat
 * paket update yang diterima semua instalasi. Kunci publik dicetak
 * untuk ditanam saat build:
 *
 *   AWANDESA_UPDATE_PUBLIC_KEY=<kunci publik> bash scripts/build-release.sh
 *
 * dan disimpan sebagai variable AWANDESA_UPDATE_PUBLIC_KEY di
 * GitHub Actions agar workflow rilis menanamnya otomatis.
 */

$pathPrivat = $argv[1] ?? '';
if ($pathPrivat === '') {
    fwrite(STDERR, "Pakai: php scripts/buat-kunci-rilis.php /path/di/luar/repo/kunci-privat.txt\n");
    exit(1);
}
if (! extension_loaded('sodium')) {
    fwrite(STDERR, "Ekstensi sodium tidak tersedia.\n");
    exit(1);
}

// Bandingkan path nyata kedua sisi: repo atau folder tujuan yang
// berupa tautan simbolik tidak boleh menyamarkan lokasi sebenarnya.
$repo = realpath(dirname(__DIR__));
if ($repo === false) {
    fwrite(STDERR, "Folder repo tidak ditemukan.\n");
    exit(1);
}
$dirTujuan = realpath(dirname($pathPrivat));
if ($dirTujuan === false || ! is_dir($dirTujuan)) {
    fwrite(STDERR, 'Folder tujuan tidak ada: '.dirname($pathPrivat)."\n");
    exit(1);
}
if ($dirTujuan === $repo || str_starts_with($dirTujuan.'/', $repo.'/')) {
    fwrite(STDERR, "Ditolak: kunci privat tidak boleh disimpan di dalam repo.\n");
    exit(1);
}
// Berkas akhir berupa tautan simbolik ditolak walau menunjuk keluar
// repo: tujuannya bisa diganti dan izinnya mengikuti berkas tujuan.
if (is_link($pathPrivat)) {
    fwrite(STDERR, "Ditolak: path kunci privat adalah tautan simbolik: {$pathPrivat}\n");
    exit(1);
}
if (file_exists($pathPrivat)) {
    fwrite(STDERR, "Ditolak: berkas sudah ada, tidak ditimpa: {$pathPrivat}\n");
    exit(1);
}
// Tulis ke nama akhir di folder nyata, bukan lewat komponen tautan.
$pathAkhir = $dirTujuan.'/'.basename($pathPrivat);

$pasangan = sodium_crypto_sign_keypair();
$privat = sodium_crypto_sign_secretkey($pasangan);
$publik = sodium_crypto_sign_publickey($pasangan);

// umask 077 sebelum berkas lahir agar tidak ada jendela izin longgar;
// mode 'x' gagal bila berkas muncul di antara pemeriksaan dan tulis.
$umaskLama = umask(0077);
$pegangan = @fopen($pathAkhir, 'x');
if ($pegangan === false) {
    umask($umaskLama);
    fwrite(STDERR, "Ditolak: berkas sudah ada atau tidak dapat dibuat: {$pathPrivat}\n");
    exit(1);
}
$tertulis = fwrite($pegangan, base64_encode($privat)."\n");
$tertutup = fclose($pegangan);
umask($umaskLama);
if ($tertulis === false || ! $tertutup) {
    @unlink($pathAkhir);
    fwrite(STDERR, "Gagal menulis kunci privat.\n");
    exit(1);
}
chmod($pathAkhir, 0600);
sodium_memzero($privat);
sodium_memzero($pasangan);

echo "Kunci privat tersimpan di {$pathPrivat} (izin 0600). Cadangkan ke password manager, jangan commit.\n";
echo 'Kunci publik (tanam saat build): '.base64_encode($publik)."\n";
