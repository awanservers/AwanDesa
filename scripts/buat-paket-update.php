<?php

/*
 * Bangun paket update AwanDesa bertanda tangan Ed25519 untuk menu
 * Update Aplikasi di instalasi terpasang.
 *
 * Pakai (dari akar repo, sesudah npm run build):
 *   php scripts/buat-paket-update.php <versi x.y.z> /path/di/luar/repo/kunci-privat.txt [--dengan-vendor] [--keluar=/path/paket.zip]
 *
 * Kunci privat dibuat sekali dengan scripts/buat-kunci-rilis.php dan
 * tidak pernah masuk repo/paket. Kunci publik turunannya ditanam ke
 * salinan config/awandesa.php di dalam paket (beserta versi baru),
 * agar instalasi tetap menerima paket berikutnya dari kunci yang
 * sama. Isi paket daftar putih sesuai yang diizinkan UpdateService;
 * --dengan-vendor ikutkan vendor/ + composer.lock bila dependensi
 * berubah. Hasil bawaan dist/AwanDesa-update-v<versi>.zip + .sha256.
 */

$akar = realpath(dirname(__DIR__));
if ($akar === false) {
    fwrite(STDERR, "Folder repo tidak ditemukan.\n");
    exit(1);
}

$argumen = array_slice($argv, 1);
$denganVendor = in_array('--dengan-vendor', $argumen, true);
$keluar = null;
$posisi = [];
foreach ($argumen as $satu) {
    if ($satu === '--dengan-vendor') {
        continue;
    }
    if (str_starts_with($satu, '--keluar=')) {
        $keluar = substr($satu, strlen('--keluar='));

        continue;
    }
    $posisi[] = $satu;
}
[$versi, $pathKunci] = [$posisi[0] ?? '', $posisi[1] ?? ''];
if (preg_match('/^\d+\.\d+\.\d+$/', $versi) !== 1 || $pathKunci === '') {
    fwrite(STDERR, "Pakai: php scripts/buat-paket-update.php <versi x.y.z> /path/di/luar/repo/kunci-privat.txt [--dengan-vendor] [--keluar=/path/paket.zip]\n");
    exit(1);
}
if (! extension_loaded('sodium') || ! class_exists('ZipArchive')) {
    fwrite(STDERR, "Ekstensi sodium dan zip wajib tersedia.\n");
    exit(1);
}
if (! is_file("{$akar}/public/build/manifest.json")) {
    fwrite(STDERR, "Aset frontend belum ter-build: jalankan 'npm ci && npm run build' dulu.\n");
    exit(1);
}

// Kunci privat: di luar repo, bukan tautan simbolik, isi base64
// secretkey Ed25519 64 byte (format scripts/buat-kunci-rilis.php).
if (is_link($pathKunci) || ! is_file($pathKunci)) {
    fwrite(STDERR, "Berkas kunci privat tidak ditemukan atau berupa tautan simbolik: {$pathKunci}\n");
    exit(1);
}
$pathKunciNyata = realpath($pathKunci);
if ($pathKunciNyata === false
    || $pathKunciNyata === $akar
    || str_starts_with($pathKunciNyata, $akar.'/')) {
    fwrite(STDERR, "Ditolak: kunci privat tidak boleh berada di dalam repo.\n");
    exit(1);
}
$kunciPrivat = base64_decode(trim((string) file_get_contents($pathKunciNyata)), true);
if ($kunciPrivat === false || strlen($kunciPrivat) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
    fwrite(STDERR, "Kunci privat tidak sah: harus base64 secretkey Ed25519 64 byte.\n");
    exit(1);
}
$kunciPublik = base64_encode(sodium_crypto_sign_publickey_from_secretkey($kunciPrivat));

// Daftar putih isi paket: [sumber relatif, tujuan relatif].
$folder = [
    'app', 'config', 'database/migrations', 'database/seeders', 'lang',
    'public/build', 'resources/views', 'resources/favicon', 'routes',
];
if ($denganVendor) {
    $folder[] = 'vendor';
}
$berkasTunggal = [
    'bootstrap/app.php', 'bootstrap/providers.php',
    'artisan', 'composer.json',
    // Favicon statis berwarna menimpa berkas putih lama di server;
    // tanpa ini /favicon.ico lama tidak pernah terganti update.
    'public/favicon.ico', 'public/favicon-512.png',
    'public/favicon-32x32.png', 'public/favicon-16x16.png',
    'public/apple-touch-icon.png',
];
if ($denganVendor) {
    $berkasTunggal[] = 'composer.lock';
}

/** @var array<string, string> tujuan => isi */
$isi = [];
$tambah = function (string $tujuan, string $pathSumber) use (&$isi): void {
    $nama = basename($tujuan);
    if (str_starts_with($nama, '.env') || preg_match('/\.(key|pem)$/i', $nama) === 1
        || $nama === 'hot' || $nama === '.DS_Store') {
        return;
    }
    $isi[$tujuan] = (string) file_get_contents($pathSumber);
};
foreach ($folder as $dir) {
    $penuh = "{$akar}/{$dir}";
    if (! is_dir($penuh)) {
        fwrite(STDERR, "Folder wajib tidak ada: {$dir}\n");
        exit(1);
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($penuh, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $berkas) {
        if ($berkas->isLink()) {
            fwrite(STDERR, "Ditolak: tautan simbolik di dalam paket: {$berkas->getPathname()}\n");
            exit(1);
        }
        if (! $berkas->isFile()) {
            continue;
        }
        $relatif = str_replace('\\', '/', substr($berkas->getPathname(), strlen($akar) + 1));
        if (str_contains($relatif, '/bootstrap/cache/')) {
            continue;
        }
        $tambah($relatif, $berkas->getPathname());
    }
}
foreach ($berkasTunggal as $relatif) {
    if (! is_file("{$akar}/{$relatif}")) {
        fwrite(STDERR, "Berkas wajib tidak ada: {$relatif}\n");
        exit(1);
    }
    $tambah($relatif, "{$akar}/{$relatif}");
}
if ($isi === []) {
    fwrite(STDERR, "Paket update kosong.\n");
    exit(1);
}

// Tanam versi baru + kunci publik turunan ke config salinan paket,
// agar config terpasang tidak kehilangan kunci sesudah update.
$config = $isi['config/awandesa.php'] ?? null;
if ($config === null) {
    fwrite(STDERR, "config/awandesa.php tidak ditemukan.\n");
    exit(1);
}
$config = preg_replace(
    "/('versi' => env\('AWANDESA_VERSI', ')[0-9.]+('\))/",
    "'versi' => env('AWANDESA_VERSI', '{$versi}')",
    $config, 1, $nVersi
);
$config = preg_replace(
    "/'update_public_key' => env\('AWANDESA_UPDATE_PUBLIC_KEY'(?:, '[^']*')?\),/",
    "'update_public_key' => env('AWANDESA_UPDATE_PUBLIC_KEY', '{$kunciPublik}'),",
    (string) $config, 1, $nKunci
);
if ($nVersi !== 1 || $nKunci !== 1) {
    fwrite(STDERR, "Baris versi/kunci publik tidak ditemukan di config/awandesa.php.\n");
    exit(1);
}
$isi['config/awandesa.php'] = (string) $config;

ksort($isi);
$checksums = [];
foreach ($isi as $path => $konten) {
    $checksums[$path] = hash('sha256', $konten);
}
// Muatan kanonis harus sama persis dengan
// UpdateService::muatanTandaTangan().
$muatan = json_encode(
    ['jenis' => 'update', 'versi' => $versi, 'berkas' => $checksums],
    JSON_UNESCAPED_SLASHES
);
$tandaTangan = sodium_crypto_sign_detached((string) $muatan, $kunciPrivat);
sodium_memzero($kunciPrivat);
$manifest = json_encode([
    'jenis' => 'update',
    'versi' => $versi,
    'berkas' => $checksums,
    'tanda_tangan' => base64_encode($tandaTangan),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

$keluar ??= "{$akar}/dist/AwanDesa-update-v{$versi}.zip";
if (! str_ends_with($keluar, '.zip')) {
    fwrite(STDERR, "Path keluar harus berakhiran .zip: {$keluar}\n");
    exit(1);
}
$dirKeluar = dirname($keluar);
if (! is_dir($dirKeluar) && ! mkdir($dirKeluar, 0777, true)) {
    fwrite(STDERR, "Folder tujuan tidak dapat dibuat: {$dirKeluar}\n");
    exit(1);
}
if (file_exists($keluar)) {
    fwrite(STDERR, "Ditolak: berkas tujuan sudah ada, tidak ditimpa: {$keluar}\n");
    exit(1);
}

$zip = new ZipArchive;
if ($zip->open($keluar, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
    fwrite(STDERR, "Paket tidak dapat dibuat: {$keluar}\n");
    exit(1);
}
$epoch = (int) (getenv('SOURCE_DATE_EPOCH') ?: 1767225600);
foreach ($isi as $path => $konten) {
    $zip->addFromString($path, $konten);
    $zip->setMtimeName($path, $epoch);
}
$zip->addFromString('manifest.json', (string) $manifest);
$zip->setMtimeName('manifest.json', $epoch);
if (! $zip->close()) {
    @unlink($keluar);
    fwrite(STDERR, "Paket gagal ditulis: {$keluar}\n");
    exit(1);
}
file_put_contents(
    $keluar.'.sha256',
    hash_file('sha256', $keluar).'  '.basename($keluar)."\n"
);

echo "Paket update: {$keluar}\n";
echo 'Checksum:     '.hash_file('sha256', $keluar)."\n";
echo "Kunci publik: {$kunciPublik}\n";
echo "Pastikan kunci publik sama dengan yang tertanam di instalasi tujuan, lalu uji paket di instalasi percobaan sebelum dibagikan.\n";
