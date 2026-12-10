# Panduan Instalasi AwanDesa di cPanel / DirectAdmin

AwanDesa dipasang dari satu berkas zip rilis, misalnya
`AwanDesa-v0.4.2.zip`. Server tidak memerlukan Node, Composer, atau
queue worker. Semua kebutuhan aplikasi sudah ada di dalam zip.

Waktu pemasangan sekitar 15 menit bila database dan domain sudah
siap.

## Syarat hosting

- PHP 8.2 atau lebih baru.
- Ekstensi PHP: pdo_mysql, mbstring, xml, curl, zip, gd, intl,
  bcmath, fileinfo, tokenizer, openssl, ctype, dom, json, sodium.
  Di cPanel ekstensi dipilih lewat menu **Select PHP Version**,
  di DirectAdmin lewat **Select PHP version** pada akun pengguna.
- Database MySQL atau MariaDB kosong.
- Domain atau subdomain dengan HTTPS aktif. Aktifkan sertifikat
  gratis (AutoSSL di cPanel, Let's Encrypt di DirectAdmin) sebelum
  mulai, agar kata sandi tidak terkirim tanpa enkripsi.
- Batas unggahan PHP (`upload_max_filesize` dan `post_max_size`)
  disarankan minimal 16 MB, memori PHP minimal 256 MB. Installer
  memberi peringatan bila lebih kecil.

## Langkah 1: buat database

Di cPanel buka **MySQL Databases**, di DirectAdmin buka
**MySQL Management**:

1. Buat database baru, misalnya `awandesa`. Nama lengkapnya biasanya
   berawalan nama akun, misalnya `desaku_awandesa`. Catat nama
   lengkap ini.
2. Buat pengguna database baru dengan kata sandi acak yang panjang.
   Catat username lengkap dan kata sandinya.
3. Tambahkan pengguna tersebut ke database dengan semua hak akses
   (All Privileges).

Database harus kosong. Jangan memakai database yang sudah berisi
aplikasi lain.

## Langkah 2: unggah dan ekstrak zip

1. Buka **File Manager**, masuk ke folder `public_html` domain yang
   akan dipakai. Untuk subdomain, masuk ke folder document root
   subdomain tersebut.
2. Unggah `AwanDesa-v0.4.2.zip`, lalu ekstrak di folder itu
   (klik kanan, **Extract**). Setelah ekstrak, folder berisi antara
   lain `app`, `public`, `storage`, `vendor`, dan `.htaccess`.
   Hapus berkas zip setelah ekstrak selesai.
3. Bila folder sudah berisi berkas lama (misalnya `index.html`
   bawaan hosting), hapus atau pindahkan berkas lama tersebut agar
   tidak menimpa tampilan AwanDesa.

Pastikan berkas tersembunyi terlihat di File Manager (pengaturan
**Show Hidden Files**), karena `.htaccess` wajib ada. Bila
`.htaccess` hilang setelah ekstrak, unggah ulang berkas itu dari
zip.

## Langkah 3: arahkan document root (cara paling aman)

Satu-satunya folder yang boleh diakses dari web adalah `public`.
Bila panel mengizinkan mengubah document root domain/subdomain,
arahkan ke folder `public` di dalam folder hasil ekstrak, misalnya
`public_html/public`. Di cPanel ini ada pada menu **Domains**
(ikon pensil pada document root), di DirectAdmin pada
**Domain Setup** atau pengaturan subdomain.

Bila document root tidak dapat diubah, biarkan apa adanya. Berkas
`.htaccess` di akar hasil ekstrak mengarahkan semua permintaan ke
`public` dan menolak akses ke berkas sensitif. Cara ini bekerja di
Apache dan LiteSpeed, yang dipakai cPanel dan kebanyakan
DirectAdmin.

Setelah langkah ini, periksa dari browser:

- `https://domain-desa.example/.env` harus menjawab 403 atau 404,
  tidak boleh menampilkan isi berkas. Bila isi berkas tampil,
  berhenti dan hubungi penyedia hosting: mod_rewrite atau
  `.htaccess` tidak aktif di server tersebut.
- `https://domain-desa.example/install` menampilkan halaman
  installer atau permintaan token pemasangan (langkah 5).

## Langkah 4: izin folder

Folder berikut harus dapat ditulis oleh PHP:

- `storage` beserta seluruh isinya
- `bootstrap/cache`

Di kebanyakan shared hosting izin bawaan (folder 755, berkas 644)
sudah cukup karena PHP berjalan sebagai pemilik akun. Jangan
memakai izin 777. Bila installer melaporkan folder tidak dapat
ditulis, ubah izin folder tersebut menjadi 755 lewat File Manager
dan pastikan pemiliknya akun hosting Anda. Installer memeriksa
izin ini satu per satu pada langkah Periksa server.

## Langkah 5: buat token pemasangan

Installer terkunci sampai Anda membuktikan akses ke File Manager.
Ini mencegah orang lain memasang aplikasi lebih dulu pada domain
yang baru diekstrak.

1. Di File Manager, masuk ke folder `storage/app`.
2. Buat berkas baru bernama persis `token-pemasangan.txt`.
3. Isi berkas dengan teks acak minimal 32 karakter dari generator
   kata sandi, bentuknya `<token-acak-anda-minimal-32-karakter>`.
   Jangan memakai tulisan placeholder itu apa adanya, buat acak
   sendiri dan jangan dibagikan.
4. Simpan berkas. Token hanya dipakai sekali: installer menghapus
   berkas ini otomatis setelah pemasangan berhasil.

## Langkah 6: jalankan installer

Buka `https://domain-desa.example/install` dan ikuti lima langkah:

1. **Token**: masukkan isi `token-pemasangan.txt`.
2. **Periksa server**: semua item kritis harus Lulus. Peringatan
   boleh dilanjutkan, tetapi catat untuk diperbaiki.
3. **Database**: isi host (biasanya `localhost`), port `3306`, nama
   database lengkap, username lengkap, dan kata sandi dari langkah
   1. Isi alamat aplikasi dengan domain desa, misalnya
   `https://domain-desa.example`. Gunakan tombol tes koneksi bila
   tersedia sebelum lanjut.
4. **Identitas desa**: nama desa, kecamatan, kabupaten/kota, dan
   provinsi wajib diisi. Sisanya dapat dilengkapi nanti di menu
   Pengaturan Desa.
5. **Akun admin pertama**: nama tampil, username, dan kata sandi
   minimal 10 karakter. Simpan kata sandi ini di tempat aman;
   akun ini memegang seluruh akses.
6. **Captcha Turnstile (opsional)**: site key dan secret key
   Cloudflare Turnstile boleh dikosongkan; login dan form
   pengaduan warga berjalan tanpa captcha. Bila diisi keduanya,
   kotak captcha tampil di halaman login dan form pengaduan.
   Kunci dapat diisi, diganti, atau dikosongkan kapan saja nanti
   di menu Pengaturan Desa, jadi kosongkan saja bila belum punya.
   Kunci yang diisi diperiksa dulu ke Cloudflare sebelum
   pemasangan jalan: secret key yang tidak valid ditolak dengan
   pesan yang jelas (periksa, atau kosongkan kedua kunci), dan
   bila server tidak dapat menghubungi Cloudflare, pemasangan
   tetap selesai tanpa captcha dengan peringatan di halaman
   selesai — isi kuncinya nanti di menu Pengaturan Desa.

Saat tombol pasang ditekan, installer membuat berkas `.env`,
menjalankan migrasi database, mengisi peran dan izin bawaan,
membuat akun admin, menghapus token pemasangan, lalu mengunci
installer permanen. Halaman `/install` sesudah itu menjawab 403
dan memang harus begitu.

## Langkah 7: periksa hasil

Periksa dulu dari browser bahwa berkas sensitif tidak dapat dibaca
web. Pemeriksaan ini wajib diulang setelah pemasangan, karena
`.env` baru dibuat installer dan isinya memuat kata sandi database:

- `https://domain-desa.example/.env`
- `https://domain-desa.example/vendor/autoload.php`
- `https://domain-desa.example/storage/logs/laravel.log`
- `https://domain-desa.example/storage/app/private/`

Keempatnya harus menjawab 403 atau 404, tidak boleh menampilkan isi
berkas atau daftar folder. Bila ada yang menampilkan isi, berhenti:
arahkan document root ke folder `public` (langkah 3) atau minta
penyedia hosting mengaktifkan `.htaccess`, lalu ganti kata sandi
database karena `.env` sempat terbuka. Periksa juga
`https://domain-desa.example/install` menjawab 403 dan berkas
`storage/app/token-pemasangan.txt` sudah terhapus di File Manager.

Alamat utama domain adalah website publik desa yang terbuka
tanpa login, sedangkan panel operator ada di bawah `/admin` dan
halaman masuk di `/login`:

1. Buka `https://domain-desa.example/` dan pastikan beranda
   website publik desa tampil dengan nama desa Anda. Lalu masuk
   lewat `https://domain-desa.example/login` dengan akun admin;
   panel operator di `https://domain-desa.example/admin` harus
   tampil (Beranda/Dashboard), dan nomor versi aplikasi terlihat
   di bagian bawah menu samping, misalnya "AwanDesa versi 0.4.2".
2. Buka menu **Wilayah** dan buat dusun pertama, atau buka
   **Penduduk**, lalu **Import**, unduh template Excel resmi, dan
   coba import data contoh dari template tersebut.
3. Buka **Pengaturan Desa**, lengkapi identitas (termasuk kode pos
   dan kode desa singkat untuk kop dan nomor surat, serta jam
   layanan kantor desa untuk halaman Kontak website publik) dan
   unggah logo bila ada. Logo harus tampil setelah disimpan.
4. Buka menu **Layanan Surat** dan pastikan delapan jenis surat
   baku tampil. Cara membuat, mencetak, dan mengarsipkan surat
   ada pada panduan operator.
5. Buka menu **Konten** dan isi sambutan kepala desa serta foto
   sampul beranda pada bagian **Sambutan & Sampul**, lalu periksa
   tampilannya di alamat publik. Artikel, galeri, agenda, dan
   pengumuman dikelola dari menu yang sama; cara pakainya ada
   pada panduan operator bagian website publik.
6. Buka alamat publik `https://domain-desa.example/pengaduan`
   dan pastikan form pengaduan warga tampil; menu **Pengaduan**
   di panel menampung kirimannya dan tidak tampil publik.
7. Buka **Backup & Restore**, buat backup pertama dengan kata sandi
   backup, unduh berkasnya, dan simpan di luar server. Lakukan ini
   sebelum data warga asli dimasukkan.

## Setelah terpasang

- Buat akun terpisah untuk tiap operator di menu **Akun Pengguna**
  dengan peran secukupnya, misalnya **Operator Website** untuk
  pengelola menu Konten website publik dan **Operator
  Pengaduan** untuk petugas yang menangani pengaduan warga.
  Jangan berbagi akun admin.
- Ingatkan operator bahwa alamat utama domain adalah website
  publik; pekerjaan data dilakukan di panel `/admin` setelah
  masuk lewat `/login`.
- Backup berkala dari menu **Backup & Restore**. Berkas backup
  terenkripsi kata sandi dan tidak memuat `.env`.
- Update aplikasi dilakukan admin lewat menu **Update Aplikasi**
  dengan paket update bertanda tangan dari pemelihara rilis.
  Paket tanpa tanda tangan sah ditolak aplikasi.
- Bila kata sandi admin lupa, lihat bagian pemulihan admin pada
  panduan operator.

## Masalah umum

**Halaman putih atau galat 500.** Periksa versi PHP (minimal 8.2)
dan ekstensi pada langkah Syarat hosting. Lihat berkas
`storage/logs/laravel.log` lewat File Manager untuk pesan galat
terakhir. Jangan mengaktifkan mode debug di server publik.

**Installer menolak token.** Pastikan nama berkas persis
`storage/app/token-pemasangan.txt`, isinya minimal 32 karakter
tanpa spasi di awal/akhir, dan token yang diketik sama persis.
Setelah beberapa kali gagal, installer membatasi percobaan;
tunggu beberapa menit lalu coba lagi.

**Koneksi database gagal.** Nama database dan username di shared
hosting hampir selalu berawalan nama akun. Host biasanya
`localhost`, bukan nama domain. Pastikan pengguna sudah
ditambahkan ke database dengan All Privileges.

**Tampilan tanpa gaya (CSS tidak termuat).** Document root atau
`.htaccess` belum benar. Ulangi langkah 3 dan pastikan folder
`public/build` ada hasil ekstrak.

**Logo tidak tampil.** Tautan `public/storage` mungkin tidak
terpulihkan saat ekstrak. Di File Manager periksa apakah
`public/storage` ada. Bila tidak ada dan panel menyediakan
Terminal, jalankan dari folder aplikasi:
`ln -s ../storage/app/public public/storage`. Bila tidak ada
Terminal, minta bantuan penyedia hosting untuk membuat tautan
tersebut.

**Unggahan Excel atau foto gagal.** Naikkan `upload_max_filesize`
dan `post_max_size` lewat menu PHP panel (cPanel: **MultiPHP INI
Editor**; DirectAdmin: pengaturan PHP akun), lalu coba lagi.
