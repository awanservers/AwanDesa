# Panduan Pemelihara Rilis AwanDesa

Dokumen ini untuk pemelihara yang menerbitkan paket instalasi dan
paket update. Operator desa tidak memerlukan dokumen ini.

## Kunci tanda tangan rilis

Paket update wajib bertanda tangan Ed25519. Instalasi hanya menerima
paket yang ditandatangani kunci privat pasangan kunci publik yang
tertanam saat instalasi dibangun.

1. Buat pasangan kunci **sekali saja**, di mesin pemelihara sendiri,
   dengan tujuan di luar repo:

   ```bash
   php scripts/buat-kunci-rilis.php /path/di/luar/repo/kunci-privat.txt
   ```

2. Cadangkan berkas kunci privat ke password manager. Jangan commit,
   jangan unggah ke hosting, jangan kirim lewat chat/email. Siapa pun
   yang memegangnya dapat membuat paket update yang diterima semua
   instalasi berkunci publik pasangannya.
3. Simpan kunci publik yang dicetak sebagai variable
   `AWANDESA_UPDATE_PUBLIC_KEY` di GitHub Actions dan gunakan saat
   membangun paket instalasi lokal.
4. Simpan isi berkas kunci privat sebagai secret
   `AWANDESA_UPDATE_PRIVATE_KEY` di GitHub Actions (Settings >
   Secrets and variables > Actions > Secrets). Workflow rilis
   memakainya menandatangani paket update otomatis tiap tag versi;
   secret kosong menggagalkan rilis. Cadangan di password manager
   tetap wajib: secret GitHub tidak dapat dibaca kembali.

Kehilangan kunci privat berarti instalasi lama tidak dapat menerima
update manual lagi; pemulihannya memasang ulang dari paket instalasi
baru berkunci baru (data tetap dapat dipulihkan dari backup).
Mengganti kunci dengan sengaja berdampak sama, jadi perlakukan
rotasi kunci sebagai rilis besar yang diumumkan.

## Paket instalasi baru

```bash
npm ci && npm run build
AWANDESA_RELEASE_WAJIB_KUNCI=1 \
AWANDESA_UPDATE_PUBLIC_KEY=<kunci publik base64> \
    bash scripts/build-release.sh <versi x.y.z>
```

Hasil di `dist/AwanDesa-v<versi>.zip` beserta `.sha256`. Naikkan
versi `config/awandesa.php` di repo agar cocok dengan rilis.

## Paket update untuk instalasi terpasang

Rilis resmi dari tag versi sudah menyertakan
`AwanDesa-update-v<versi>.zip` bertanda tangan otomatis (dengan
vendor produksi) sebagai aset GitHub Release, bersama zip
instalasi. Cara manual di bawah hanya untuk paket di luar workflow.

Versi paket harus lebih baru dari versi terpasang di tujuan.

```bash
npm ci && npm run build
php scripts/buat-paket-update.php <versi x.y.z> /path/di/luar/repo/kunci-privat.txt
```

Hasil di `dist/AwanDesa-update-v<versi>.zip` beserta `.sha256`.
Builder menolak menimpa berkas yang sudah ada, menolak kunci privat
di dalam repo, dan menanam versi baru serta kunci publik turunan ke
config di dalam paket agar update berikutnya tetap diterima.

Tambahkan `--dengan-vendor` hanya bila dependensi Composer berubah
(`composer.lock` ikut); paket menjadi jauh lebih besar. Tanpa opsi
itu paket memuat kode aplikasi, config, migrasi/seeder, rute, view,
dan aset `public/build` hasil build saat ini — pastikan working tree
bersih dan build frontend berasal dari commit yang sama dengan kode
yang dikirim.

## Sebelum membagikan paket

1. Pastikan kunci publik yang dicetak builder sama dengan yang
   tertanam di instalasi tujuan.
2. Uji di instalasi percobaan: buat backup pengaman, pasang paket
   lewat menu **Update Aplikasi**, lalu periksa masuk, dashboard,
   penduduk, dan statistik. Katalog izin dan kategori master
   disinkronkan otomatis sesudah migrasi update/restore.
3. Bagikan zip beserta checksum SHA-256-nya lewat kanal resmi.
   Operator tetap wajib membuat backup pengaman segar sebelum
   memasang; aplikasi menolak update tanpa backup pengaman.

## Sesudah rilis

Catat versi, checksum, dan perubahan penting di catatan rilis.
Jangan menerbitkan ulang versi yang sama dengan isi berbeda;
instalasi menolak paket yang versinya tidak lebih baru.
