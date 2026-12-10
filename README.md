# AwanDesa

Sistem Informasi Desa untuk satu desa per instalasi: aplikasi web
Laravel 12 + Inertia + React + TypeScript + Tailwind CSS
(shadcn/ui), dirancang dapat dipasang terpisah di desa lain dan
berjalan di shared hosting cPanel/DirectAdmin, aaPanel, maupun VPS, tanpa
Node, Composer, Redis, atau queue worker di server desa.

Alamat utama domain adalah website publik desa. Panel operator ada
di `/admin` setelah masuk lewat `/login`; tautan masuk panel tidak
ditampilkan di website publik.

## Fitur

- **Kependudukan**: data penduduk dan keluarga, wilayah
  dusun/RW/RT, peristiwa penduduk (lahir, meninggal, pindah
  datang/keluar), import Excel dengan template resmi dan laporan
  baris gagal, statistik agregat, perangkat desa, foto penduduk
  privat, peran dan izin per operator.
- **Layanan surat**: delapan jenis surat baku yang dapat diubah dan
  ditambah, buat surat dari data penduduk atau isian manual,
  pratinjau, penomoran otomatis anti-dobel, cetak A4/F4 dari
  browser (PDF lewat dialog cetak), arsip dengan pembatalan
  beralasan, dan halaman verifikasi publik dari QR tanpa data
  pribadi warga. Surat dilayani operator di kantor desa.
- **Website publik**: beranda dengan sambutan dan foto sampul,
  profil dan perangkat desa, artikel berkategori, galeri foto,
  agenda, pengumuman, statistik gabungan (tanpa data per warga),
  kontak dan jam layanan, breadcrumb dan data terstruktur SEO,
  navigasi bawah ala aplikasi di HP. Konten dikelola operator
  lewat menu Konten.
- **Pengaduan warga**: form publik dengan nama dan nomor HP wajib,
  kategori, dan foto lampiran opsional. Pengaduan tidak tampil
  publik; petugas berizin menindaklanjuti dari panel dengan status
  baru/diproses/selesai, catatan internal, hubungi balik
  telepon/WhatsApp, dan hapus pengaduan spam. Dilindungi batas
  kirim per IP, per nomor HP, dan agregat se-situs, honeypot, dan
  captcha bila diaktifkan.
- **Captcha Cloudflare Turnstile opsional**: site key dan secret
  key boleh diisi di installer atau menu Pengaturan Desa, boleh
  juga dikosongkan. Bila terisi, halaman login dan form pengaduan
  memakai captcha yang diverifikasi server; secret diperiksa dulu
  sebelum disimpan agar kunci salah tidak mengunci admin.
- **Inventaris aset desa**: catatan aset panel saja dengan
  kategori golongan aset tetap resmi (Tanah, Peralatan dan
  Mesin, Gedung dan Bangunan, Jalan/Irigasi dan Jaringan, Aset
  Tetap Lainnya, Konstruksi dalam Pengerjaan) dan pencatatan
  satuan (satu data satu barang, untuk elektronik, kendaraan,
  dan mesin bernomor seri) atau massal (barang semerk tanpa
  nomor seri seperti kursi/meja), kode unik, jumlah dan satuan,
  kondisi, lokasi, penanggung jawab, tahun
  dan sumber perolehan, nilai perolehan, dan foto privat.
  Ringkasan jumlah dan nilai per kategori/kondisi, cari dan
  saring, ekspor CSV hasil saring, cetak laporan berkop desa,
  penghapusan beralasan yang catatannya tetap tersimpan untuk
  audit. Inventaris dan nilai aset tidak tampil di website
  publik; akses lewat peran Operator Inventaris.
- **Log aktivitas**: catatan tindakan pengguna panel (waktu,
  pengguna, tindakan, modul, data yang diubah) di menu Pengaturan
  khusus administrator, dapat dicari dan disaring per pengguna,
  modul, dan rentang tanggal. Nilai sensitif disamarkan, dan
  catatan tidak dapat diubah atau dihapus dari panel.
- **Backup, restore, dan update**: backup terenkripsi kata sandi
  dari panel, restore, dan update memakai paket bertanda tangan
  dari rilis resmi; paket tanpa tanda tangan sah ditolak.

## Unduh rilis

Paket siap pasang dan paket update ada di halaman rilis:
<https://github.com/awanservers/AwanDesa/releases>

- `AwanDesa-vX.Y.Z.zip` untuk pemasangan baru.
- `AwanDesa-update-vX.Y.Z.zip` untuk update instalasi yang sudah
  berjalan, diunggah lewat menu **Update Aplikasi** di panel.

## Syarat server

- PHP 8.2 atau lebih baru, dengan ekstensi pdo_mysql, mbstring,
  xml, curl, zip, gd, intl, bcmath, fileinfo, tokenizer, openssl,
  ctype, dom, json, dan sodium.
- Database MySQL atau MariaDB kosong.
- Domain atau subdomain dengan HTTPS aktif.
- Batas unggahan PHP disarankan minimal 16 MB dan memori PHP
  minimal 256 MB.
- Folder `storage/` dan `bootstrap/cache/` dapat ditulis PHP.
  Jangan memakai izin 777.

## Cara pasang

Ringkasan; langkah rinci ada di
[`docs/panduan-instalasi.md`](docs/panduan-instalasi.md).

1. Buat database MySQL/MariaDB kosong beserta penggunanya di panel
   hosting.
2. Unggah `AwanDesa-vX.Y.Z.zip` ke folder domain (misalnya
   `public_html`), ekstrak, lalu hapus berkas zip dan berkas lama
   bawaan hosting. Pastikan `.htaccess` ikut terekstrak (tampilkan
   berkas tersembunyi di File Manager).
3. Bila panel mengizinkan, arahkan document root ke folder
   `public`. Bila tidak, `.htaccess` di akar mengarahkan permintaan
   ke `public` dan menolak akses berkas sensitif. Periksa
   `https://domain-desa.example/.env` harus menjawab 403 atau 404.
4. Buat berkas `storage/app/token-pemasangan.txt` berisi teks acak
   minimal 32 karakter lewat File Manager. Token ini membuktikan
   akses ke hosting dan terhapus otomatis setelah pemasangan.
5. Buka `https://domain-desa.example/install` dan ikuti installer:
   token, periksa server, database, identitas desa, akun admin
   pertama (kata sandi minimal 10 karakter), dan captcha Turnstile
   opsional. Installer membuat `.env`, menjalankan migrasi dan
   data awal, lalu mengunci diri; `/install` sesudah itu menjawab
   403 dan memang harus begitu. Jangan mengedit `.env` manual.
6. Masuk lewat `/login`, lengkapi Pengaturan Desa dan wilayah,
   import data penduduk, lalu buat backup pertama dan simpan di
   luar server sebelum data asli dimasukkan.

## Cara update

1. Unduh `AwanDesa-update-vX.Y.Z.zip` dari halaman rilis di atas.
2. Masuk panel sebagai admin, buka menu **Update Aplikasi**, dan
   konfirmasi kata sandi bila diminta (diminta di awal, sebelum
   unggahan dimulai).
3. Buat backup pengaman dari halaman yang sama, unggah paket
   update, pilih backup pengaman, lalu pasang update. Migrasi
   database berjalan otomatis; berkas lama kembali otomatis bila
   update gagal di tengah.
4. Muat ulang panel dan periksa nomor versi di bagian bawah menu
   samping.

Jangan menimpa folder aplikasi secara manual untuk update; pakai
paket update bertanda tangan agar migrasi dan pemeriksaan paket
berjalan benar.

## Menjalankan secara lokal (pengembangan)

Butuh PHP 8.2+ dan Node 24.

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
npm ci
npm run build
php artisan serve
```

Untuk pengembangan frontend dengan hot-reload, jalankan
`npm run dev` di terminal lain.

## Tes dan build

```bash
php artisan test
npm run typecheck
npm run build
```

## Dokumentasi

- [`docs/panduan-instalasi.md`](docs/panduan-instalasi.md) —
  pemasangan di cPanel/DirectAdmin/aaPanel (termasuk Nginx +
Cloudflare Tunnel) dan pemecahan masalah.
- [`docs/panduan-operator.md`](docs/panduan-operator.md) —
  pemakaian panel: kependudukan, surat, konten publik, pengaduan,
  inventaris aset desa, backup, dan update.
