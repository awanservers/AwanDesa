#!/usr/bin/env bash
# Bangun paket rilis AwanDesa untuk cPanel/DirectAdmin: satu zip
# berisi aplikasi jadi (vendor produksi + aset frontend ter-build)
# yang diekstrak di public_html, tanpa Node/Composer di server.
#
# Pakai:
#   npm run build
#   AWANDESA_UPDATE_PUBLIC_KEY=<kunci publik Ed25519 base64> \
#       bash scripts/build-release.sh [versi]
#
# Versi bawaan diambil dari config/awandesa.php. Kunci publik
# ditanam ke config paket; tanpa kunci, update manual di aplikasi
# terpasang akan ditolak (disengaja). Rilis resmi wajib kunci:
# AWANDESA_RELEASE_WAJIB_KUNCI=1 membuat build gagal tanpa kunci.
# Hasil: dist/AwanDesa-v<versi>.zip dan .sha256 di sebelahnya
# (folder tujuan dapat diganti AWANDESA_RELEASE_OUTPUT_DIR).
# Build reproduksibel: urutan entri, cap waktu (SOURCE_DATE_EPOCH,
# bawaan waktu commit terakhir), dan izin berkas dinormalkan.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

VERSI="${1:-${AWANDESA_RELEASE_VERSION:-}}"
if [ -z "$VERSI" ]; then
    VERSI="$(sed -n "s/.*'versi' => env('AWANDESA_VERSI', '\([0-9.]*\)').*/\1/p" config/awandesa.php | head -n 1)"
fi
if ! printf '%s' "$VERSI" | grep -Eq '^[0-9]+\.[0-9]+\.[0-9]+$'; then
    echo "Versi tidak sah: '${VERSI}' (harus bentuk x.y.z)." >&2
    exit 1
fi

KUNCI="${AWANDESA_UPDATE_PUBLIC_KEY:-}"
if [ -z "$KUNCI" ] && [ "${AWANDESA_RELEASE_WAJIB_KUNCI:-}" = "1" ]; then
    echo "Kunci publik rilis wajib untuk rilis resmi: isi AWANDESA_UPDATE_PUBLIC_KEY (buat pasangan kunci dengan scripts/buat-kunci-rilis.php)." >&2
    exit 1
fi
if [ -n "$KUNCI" ]; then
    if ! KUNCI="$KUNCI" php -r '$k = base64_decode(getenv("KUNCI"), true); exit($k !== false && strlen($k) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES ? 0 : 1);'; then
        echo "Kunci publik tidak sah: harus base64 kunci publik Ed25519 32 byte." >&2
        exit 1
    fi
else
    echo "PERINGATAN: kunci publik belum ditanam; update manual pada instalasi dari paket ini akan ditolak sampai dipasang ulang dari paket berkunci." >&2
fi

if [ ! -f public/build/manifest.json ]; then
    echo "Aset frontend belum ter-build: jalankan 'npm ci && npm run build' dulu." >&2
    exit 1
fi
for alat in composer zip sha256sum php; do
    command -v "$alat" >/dev/null || { echo "Alat '${alat}' tidak ditemukan." >&2; exit 1; }
done

KELUAR="${AWANDESA_RELEASE_OUTPUT_DIR:-$ROOT/dist}"
mkdir -p "$KELUAR"
KELUAR="$(cd "$KELUAR" && pwd)"
ZIP="$KELUAR/AwanDesa-v${VERSI}.zip"

STAGING="$(mktemp -d)"
trap 'rm -rf "$STAGING"' EXIT
PAKET="$STAGING/paket"
mkdir -p "$PAKET"

# Salin hanya yang dibutuhkan saat jalan; daftar putih, bukan
# daftar hitam, agar berkas pengembangan baru tidak bocor ke paket.
for dir in app config lang resources routes; do
    cp -a "$dir" "$PAKET/"
done
mkdir -p "$PAKET/bootstrap" "$PAKET/database" "$PAKET/docs"
cp -a bootstrap/app.php bootstrap/providers.php "$PAKET/bootstrap/"
mkdir -p "$PAKET/bootstrap/cache"
cp -a database/migrations database/seeders "$PAKET/database/"
cp -a docs/panduan-instalasi.md docs/panduan-operator.md "$PAKET/docs/"
cp -a public "$PAKET/"
cp -a artisan composer.json composer.lock .env.example .htaccess "$PAKET/"

# Buang sisa pengembangan dari salinan. Sumber frontend tidak
# dibutuhkan saat jalan: aset ter-build ada di public/build dan
# yang dipakai Laravel hanya resources/views.
rm -f "$PAKET/public/hot"
rm -rf "$PAKET/public/storage" "$PAKET/resources/js" "$PAKET/resources/css"
find "$PAKET" -name '.gitignore' -delete
find "$PAKET" -name '.DS_Store' -delete

# Kerangka storage kosong: data warga, unggahan, log, dan cache
# dari mesin build tidak pernah ikut paket.
mkdir -p \
    "$PAKET/storage/app/private" \
    "$PAKET/storage/app/public" \
    "$PAKET/storage/framework/cache/data" \
    "$PAKET/storage/framework/sessions" \
    "$PAKET/storage/framework/views" \
    "$PAKET/storage/logs"

# Vendor produksi saja, tanpa paket pengembangan (phpunit dan
# kawan-kawan). --no-scripts: package:discover dijalankan Laravel
# sendiri pada permintaan pertama, bootstrap/cache harus dapat
# ditulis di server (diperiksa installer).
composer install --no-dev --optimize-autoloader --no-interaction \
    --no-scripts --prefer-dist --working-dir="$PAKET" --quiet

# Ulangi dump autoload agar urutan path PSR-4 deterministik:
# league/uri dan league/uri-interfaces berbagi prefix League\Uri\,
# dan urutan keduanya pada dump saat install mengikuti urutan
# selesai unduhan paralel sehingga zip antar-build kadang berbeda
# (autoload_psr4.php/autoload_static.php). Dump ulang membaca
# installed.json yang urutannya tetap, jadi hasilnya stabil.
composer dump-autoload --optimize --no-dev --no-interaction \
    --no-scripts --working-dir="$PAKET" --quiet

# composer.lock hanya perlu saat install di atas; server tidak
# menjalankan Composer, jadi tidak ikut paket.
rm -f "$PAKET/composer.lock"

# Tanam versi dan kunci publik ke config paket. Kunci privat tidak
# pernah masuk paket; yang ditanam hanya kunci publik.
VERSI="$VERSI" KUNCI="$KUNCI" php -r '
    $path = $argv[1];
    $isi = file_get_contents($path);
    $isi = preg_replace(
        "/(\x27versi\x27 => env\(\x27AWANDESA_VERSI\x27, \x27)[0-9.]+(\x27\))/",
        "\x27versi\x27 => env(\x27AWANDESA_VERSI\x27, \x27".getenv("VERSI")."\x27)",
        $isi, 1, $nVersi
    );
    if ($nVersi !== 1) { fwrite(STDERR, "Baris versi tidak ditemukan di config.\n"); exit(1); }
    $kunci = getenv("KUNCI");
    if ($kunci !== "") {
        $isi = str_replace(
            "\x27update_public_key\x27 => env(\x27AWANDESA_UPDATE_PUBLIC_KEY\x27),",
            "\x27update_public_key\x27 => env(\x27AWANDESA_UPDATE_PUBLIC_KEY\x27, \x27".$kunci."\x27),",
            $isi, $nKunci
        );
        if ($nKunci !== 1) { fwrite(STDERR, "Baris kunci publik tidak ditemukan di config.\n"); exit(1); }
    }
    file_put_contents($path, $isi);
' "$PAKET/config/awandesa.php"

printf '%s\n' "$VERSI" > "$PAKET/VERSION"

# Pengaman .htaccess per folder sensitif: bila mod_rewrite mati
# atau document root salah arah, folder ini tetap menolak akses
# web langsung. storage/app/public dikecualikan (logo desa) dengan
# eksekusi PHP dimatikan.
for dir in app bootstrap config database lang resources routes vendor; do
    cat > "$PAKET/$dir/.htaccess" <<'HTACCESS'
<IfModule mod_authz_core.c>
    Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
    Order deny,allow
    Deny from all
</IfModule>
HTACCESS
done
# storage menolak semua, kecuali URL gambar publik (logo dan foto
# konten website): bila document root di akar (bukan public),
# pemeriksaan akses Apache berjalan sebelum rewrite ke public/,
# jadi /storage/logo/<acak>.png dan
# /storage/konten/artikel/<uuid>.jpg harus lolos di sini agar
# rewrite dapat melayaninya dari storage/app/public. Polanya
# sempit (logo satu segmen acak; foto konten hanya folder
# artikel/galeri/beranda dengan nama UUID dan ekstensi gambar);
# log, data privat, dan berkas lain tetap 403. Isi berkas ini
# kanonis: migrasi
# 2026_12_10_030000_perluas_htaccess_storage_foto_konten menulis
# ulang isi yang sama persis ke instalasi lama, jadi ubah
# keduanya bersamaan.
cat > "$PAKET/storage/.htaccess" <<'HTACCESS'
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
HTACCESS
cat > "$PAKET/storage/app/public/.htaccess" <<'HTACCESS'
# Berkas unggahan publik (logo, foto konten) boleh dibaca web,
# tidak pernah dijalankan:
# handler dimatikan dan nama berkas berbau skrip ditolak, termasuk
# huruf besar dan ekstensi ganda (logo.php.jpg, logo.PHP, .htaccess).
Options -Indexes -ExecCGI
SetHandler none
RemoveHandler .php .phtml .phar .cgi .pl
RemoveType .php .phtml .phar .cgi .pl
<IfModule mod_php.c>
    php_flag engine off
</IfModule>
<IfModule mod_authz_core.c>
    Require all granted
</IfModule>
<IfModule !mod_authz_core.c>
    Order allow,deny
    Allow from all
</IfModule>
<FilesMatch "(?i)(\.(php[0-9]*|phtml|phar|cgi|pl)(\.|$)|(^|\.)htaccess(\.|$))">
    <IfModule mod_authz_core.c>
        Require all denied
    </IfModule>
    <IfModule !mod_authz_core.c>
        Order deny,allow
        Deny from all
    </IfModule>
</FilesMatch>
HTACCESS

# Logo desa dilayani lewat tautan public/storage; zip menyimpan
# tautan simbolik apa adanya (zip -y) dan File Manager hosting
# Linux memulihkannya saat ekstrak.
ln -s ../storage/app/public "$PAKET/public/storage"

# Pindai staging terakhir sebelum zip: rahasia dan tautan tak
# terduga menggagalkan build, bukan sekadar diperingatkan. Satu-
# satunya .env yang boleh ikut adalah .env.example, satu-satunya
# tautan simbolik adalah public/storage.
TERLARANG="$(
    {
        find "$PAKET" -name '.env*' ! -name '.env.example' -print
        find "$PAKET" \( -iname '*.key' -o -iname '*.pem' \) -print
        find "$PAKET" -type l ! -path "$PAKET/public/storage" -print
    } | LC_ALL=C sort -u
)"
if [ -n "$TERLARANG" ]; then
    echo "Paket memuat berkas terlarang, build dibatalkan:" >&2
    printf '%s\n' "$TERLARANG" | sed "s|^$PAKET/|  |" >&2
    exit 1
fi

# Checksum tiap berkas di dalam paket (tautan simbolik dilewati).
(
    cd "$PAKET"
    find . -type f ! -name 'CHECKSUMS.sha256' -printf '%P\0' \
        | LC_ALL=C sort -z \
        | xargs -0 sha256sum \
        > CHECKSUMS.sha256
)

# Normalkan izin dan cap waktu agar zip identik antar-build.
find "$PAKET" -type d -exec chmod 755 {} +
find "$PAKET" -type f -exec chmod 644 {} +
chmod 755 "$PAKET/artisan"
if [ -d "$PAKET/vendor/bin" ]; then
    find "$PAKET/vendor/bin" -type f -exec chmod 755 {} +
fi
EPOCH="${SOURCE_DATE_EPOCH:-$(git log -1 --format=%ct 2>/dev/null || echo 1767225600)}"
find "$PAKET" -exec touch -h -d "@${EPOCH}" {} +

rm -f "$ZIP" "$ZIP.sha256"
(
    cd "$PAKET"
    TZ=UTC find . -mindepth 1 -printf '%P\n' \
        | LC_ALL=C sort \
        | TZ=UTC zip -X -y -9 -q "$ZIP" -@
)
(
    cd "$KELUAR"
    sha256sum "AwanDesa-v${VERSI}.zip" > "AwanDesa-v${VERSI}.zip.sha256"
)

echo "Paket rilis: $ZIP"
echo "Checksum:    $(cut -d' ' -f1 "$ZIP.sha256")"
