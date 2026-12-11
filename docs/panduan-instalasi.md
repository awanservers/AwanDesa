# Panduan Instalasi AwanDesa di cPanel / DirectAdmin / aaPanel

AwanDesa dipasang dari satu berkas zip rilis, misalnya
`AwanDesa-v0.9.1.zip`. Server tidak memerlukan Node, Composer, atau
queue worker. Semua kebutuhan aplikasi sudah ada di dalam zip.

Waktu pemasangan sekitar 15 menit bila database dan domain sudah
siap.

## Syarat hosting

- PHP 8.2 atau lebih baru.
- Ekstensi PHP: pdo_mysql, mbstring, xml, curl, zip, gd, intl,
  bcmath, fileinfo, tokenizer, openssl, ctype, dom, json, sodium,
  iconv.
  Ekstensi sodium wajib ada: tanda tangan paket update diverifikasi
  dengannya. Di cPanel ekstensi dipilih lewat menu **Select PHP
  Version**, di DirectAdmin lewat **Select PHP version** pada akun
  pengguna, di aaPanel lewat **App Store > PHP > Install
  extensions**.
- Database MySQL atau MariaDB kosong.
- Domain atau subdomain dengan HTTPS aktif. Aktifkan sertifikat
  gratis (AutoSSL di cPanel, Let's Encrypt di DirectAdmin/aaPanel)
  sebelum mulai, agar kata sandi tidak terkirim tanpa enkripsi.
  Di belakang Cloudflare Tunnel, HTTPS diakhiri Cloudflare dan
  diteruskan ke server lokal; aplikasi mengenali skema aslinya dari
  loopback/bridge Docker tunnel (lihat bagian aaPanel).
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
2. Unggah `AwanDesa-v0.9.1.zip`, lalu ekstrak di folder itu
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

## Alternatif: aaPanel (Nginx) + Cloudflare Tunnel

Bagian ini menggantikan langkah 1-6 untuk VPS aaPanel dengan
Nginx, termasuk bila domain diteruskan lewat Cloudflare Tunnel.
Ikuti urutan di bagian ini, lalu lanjutkan ke Langkah 7: periksa
hasil di bawahnya.

1. **Website**: di aaPanel buka **Website > Add site**, isi domain
   (misalnya `domain-situs.example`), pilih PHP 8.2 atau lebih baru,
   dan buat database MariaDB beserta penggunanya sekalian (atau buat
   terpisah di menu **Databases**). Catat nama database, username,
   dan kata sandinya; beri pengguna itu hak penuh atas databasenya.
2. **Ekstrak zip** ke folder situs (misalnya
   `/www/wwwroot/domain-situs.example`) lewat **Files** (File Manager
   aaPanel): unggah `AwanDesa-v0.9.1.zip`, ekstrak, hapus zipnya.
   Pastikan ekstensi PHP pada Syarat hosting aktif, termasuk
   **sodium** (**App Store > PHP > Install extensions**). Periksa
   pemilik hasil ekstrak di **Files**: folder 755/berkas 644 dan
   pemiliknya pengguna `www` (pengguna yang menjalankan PHP/Nginx
   aaPanel). Bila hasil ekstrak milik `root`, ubah pemiliknya
   menjadi `www` lewat menu izin/pemilik di **Files** aaPanel;
   terutama `storage` beserta isinya dan `bootstrap/cache` harus
   dapat ditulis `www`, kalau tidak installer gagal menulis
   `.env`, sesi, dan cache. Jangan memakai izin 777.
3. **Running directory**: pada pengaturan situs aaPanel, arahkan
   direktori jalan (running directory) ke folder `public` hasil
   ekstrak, yaitu `/public`. Hanya folder itu yang boleh diakses
   web.
4. **Rewrite**: pada pengaturan situs bagian **URL rewrite**, pilih
   aturan **laravel5** agar semua permintaan diteruskan ke
   `public/index.php`. Tanpa ini halaman selain beranda menjawab
   404.
5. **Cloudflare Tunnel**: buat public hostname untuk domain situs
   dengan layanan tujuan HTTP ke Nginx lokal. Bila `cloudflared`
   berjalan di kontainer Docker, tujuannya alamat gateway host dari
   kontainer, misalnya `http://172.17.0.1:80`; bila `cloudflared`
   berjalan langsung di host, pakai `http://127.0.0.1:80`. HTTPS
   diakhiri Cloudflare; aplikasi mempercayai header
   `X-Forwarded-For`/`X-Forwarded-Proto` hanya dari loopback,
   bridge Docker `172.16.0.0/12`, dan rentang Cloudflare, jadi
   alamat aplikasi terbaca `https://` sebagaimana mestinya.
   Header `X-Forwarded-Host`/`X-Forwarded-Port` tidak dipercaya.
   Jangan membuka port asal (origin) ke publik atau jaringan lain
   melewati tunnel: kepercayaan itu melekat pada alamat pengirim
   lokal, jadi siapa pun yang dapat mengirim langsung ke origin
   dari loopback/bridge yang sama dapat memalsukan header
   forwarded.
6. **Token pemasangan**: buat `storage/app/token-pemasangan.txt`
   berisi token acak minimal 32 karakter lewat File Manager aaPanel
   (langkah 5 di atas).
7. **Installer**: buka `https://domain-situs.example/install`,
   masukkan token, lalu ikuti langkahnya. Alamat aplikasi yang
   terisi awal harus sudah `https://domain-situs.example`; tombol
   **Tes koneksi** harus menjawab hasil pemeriksaan database
   (berhasil, akses ditolak, atau server tidak dapat dihubungi),
   bukan gagal jaringan. Layar selesai menampilkan username admin
   yang baru dibuat; catat sebelum menutupnya.
8. **Verifikasi**: sesudah pemasangan, periksa dari browser:
   `https://domain-situs.example/install` menjawab **403**
   (installer terkunci), `https://domain-situs.example/.env`
   menjawab **403 atau 404** dan tidak menampilkan isi berkas,
   halaman publik tampil di alamat utama, dan login di `/login`
   masuk ke panel `/admin` tanpa terdampar di halaman login.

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
   di bagian bawah menu samping, misalnya "AwanDesa versi 0.9.1".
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
7. Buka menu **Inventaris** di panel dan pastikan daftar aset
   desa tampil (masih kosong pada pemasangan baru). Inventaris
   hanya ada di panel dan tidak tampil di website publik.
8. Buka **Backup & Restore**, buat backup pertama dengan kata sandi
   backup, unduh berkasnya, dan simpan di luar server. Lakukan ini
   sebelum data warga asli dimasukkan.

## Setelah terpasang

- Buat akun terpisah untuk tiap operator di menu **Akun Pengguna**
  dengan peran secukupnya, misalnya **Operator Website** untuk
  pengelola menu Konten website publik, **Operator
  Pengaduan** untuk petugas yang menangani pengaduan warga, dan
  **Operator Inventaris** untuk petugas pencatat aset desa.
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

**Koneksi database gagal.** Pesan tes koneksi membedakan dua hal:
"akses ditolak" berarti server database terjangkau tetapi nama
database/username/kata sandi salah atau pengguna belum diberi hak
All Privileges; "tidak dapat dihubungi" berarti host/port salah
atau layanan MySQL/MariaDB tidak berjalan. Nama database dan
username di shared hosting hampir selalu berawalan nama akun. Host
biasanya `localhost`, bukan nama domain.

**Alamat aplikasi terbaca http padahal domain https (tunnel/proxy).**
Pastikan permintaan sampai ke aplikasi lewat loopback, bridge
Docker `172.16.0.0/12`, atau Cloudflare (misalnya `cloudflared`
di Docker mengarah ke gateway host), bukan proxy publik atau
rentang privat lain yang header forwarded-nya sengaja tidak
dipercaya aplikasi demi mencegah pemalsuan IP. Bila proxy/tunnel
memang berada di rentang privat lain (misalnya LAN
`192.168.0.0/16`), aktifkan secara sadar sesudah pemasangan
dengan menambahkan baris
`AWANDESA_PROXY_PRIVAT_TAMBAHAN=192.168.0.0/16` ke `.env` lewat
File Manager (CIDR privat dipisah koma bila lebih dari satu;
jangan isi `*` atau rentang publik, nilai seperti itu diabaikan).
Isi alamat aplikasi di installer dengan alamat `https://` resmi
domain; sesudah terpasang aplikasi memaksa skema URL mengikuti
APP_URL.

**Instalasi lama di belakang tunnel: APP_URL masih http dan cookie
sesi belum Secure.** Instalasi yang dipasang sebelum pengenalan
HTTPS tunnel diperbaiki (atau alamat di installer terlanjur diisi
`http://`) dapat tersimpan di `.env` sebagai
`APP_URL=http://domain-situs.example` dan
`SESSION_SECURE_COOKIE=false`, padahal domain publiknya
`https://` lewat Cloudflare Tunnel. Akibatnya tautan dan redirect
aplikasi dapat terbaca `http://` dan cookie sesi tidak bertanda
Secure. Update aplikasi tidak mengubah `.env` lama, jadi koreksi
ini perlu dilakukan sekali secara manual. Hanya lakukan bila
domain resmi memang dibuka lewat `https://` (tunnel/Cloudflare);
untuk akses lokal `http://` tanpa TLS jangan diubah, karena
cookie Secure tidak terkirim lewat http dan login tidak akan
bertahan. Langkah aman mengedit `.env`:

1. Unduh/salin `.env` (di folder aplikasi, sejajar `artisan`,
   bukan di `public`) lewat File Manager panel dan simpan
   salinannya di luar server sebagai cadangan. Isinya memuat kata
   sandi database dan `APP_KEY`; jangan kirim isinya ke chat/grup
   dan jangan tinggalkan salinan cadangan di folder situs.
2. Buka `.env` dengan editor File Manager panel, lalu ubah hanya
   dua baris ini (tambahkan baris kedua bila belum ada; pastikan
   masing-masing hanya ada satu baris, tanpa spasi di sekitar `=`
   dan tanpa tanda kutip):

   ```dotenv
   APP_URL=https://domain-situs.example
   SESSION_SECURE_COOKIE=true
   ```

   Ganti `domain-situs.example` dengan domain resmi situs, tanpa
   `/admin` dan tanpa garis miring di akhir. Baris lain, terutama
   `APP_KEY` dan `DB_*`, jangan diubah.
3. Simpan berkasnya. Bila ada berkas `bootstrap/cache/config.php`,
   hapus berkas itu lewat File Manager agar konfigurasi lama yang
   tersimpan di cache tidak menimpa `.env` baru; aplikasi membaca
   `.env` baru pada permintaan berikutnya.
4. Keluar dari panel lalu masuk lagi lewat
   `https://domain-situs.example/login` (sesi lama mungkin perlu
   login ulang). Pastikan masuk ke `/admin` tanpa diarahkan ke
   alamat `http://`, dan `https://domain-situs.example/.env`
   tetap menjawab 403 atau 404. Sesudah itu selalu buka panel
   lewat domain `https://` resmi, bukan alamat asal http lokal.
   Bila login malah berputar, kembalikan `.env` dari salinan
   cadangan dan periksa kembali hostname tunnel-nya.

**Backup pengaman macet 0% di belakang tunnel (versi 0.4.2
sampai 0.5.1).** Pada versi itu rantai potongan backup menjawab
redirect ke URL sesi yang dapat berupa `http://` lama; browser
memblokirnya dan backup pengaman berhenti di 0%, sehingga update
lewat menu resmi ikut terkunci. Perbaikan permanen ada di versi
0.5.2 (endpoint potongan menjawab JSON, tidak lagi redirect).
Jalan keluar sementara hanya untuk memasang update ke 0.5.2:
tambahkan penanda HTTPS pada vhost Nginx situs ini saja di
aaPanel (**Website > situs > Conf**, di dalam blok `location`
PHP/FastCGI yang sudah ada), lalu muat ulang Nginx:

```nginx
fastcgi_param HTTPS on;
```

Sesudah itu buat backup pengaman dan pasang paket update 0.5.2
lewat menu resmi. Begitu 0.5.2 terpasang, **hapus lagi baris
penanda itu** dan muat ulang Nginx; versi 0.5.2 tidak
membutuhkannya. Jangan pasang penanda ini di semua vhost dan
jangan biarkan terpasang permanen: penanda itu memaksa aplikasi
membaca semua permintaan vhost tersebut sebagai HTTPS, yang hanya
benar selama vhost memang hanya dijangkau lewat tunnel HTTPS.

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
