# Kontrak API Android AwanDesa

Status: **disetujui user** (2026-12-11, termasuk revisi scope
app vs web pada hari yang sama). Dasar: webapp AwanDesa v0.8.4
(`routes/web.php`, `app/Support/KatalogIzin.php`). Dokumen ini kontrak
antara webapp (Laravel 12, PHP 8.2, shared hosting cPanel) dan aplikasi
Android Flutter untuk perangkat desa. Belum ada kode API; Sanctum belum
terpasang dan `bootstrap/app.php` belum mendaftarkan rute `api` — itu
pekerjaan tahap fondasi (§10).

## Scope final: pembagian app dan web

Prinsipnya: **app untuk operasional harian, web untuk sistem dan
master data** yang jarang diubah tapi berisiko kalau salah.

| Kelompok | Menu | Di app |
|---|---|---|
| Kelola penuh | Penduduk, Keluarga, Layanan Surat, Konten, Pengaduan, Inventaris | Tambah/ubah/hapus sesuai izin, seperti panel, dengan batas di bawah |
| Info saja (read-only) | Beranda, Perangkat Desa, Statistik | Hanya ditampilkan; tidak ada tambah/ubah/hapus |
| Profil | Akun sendiri | Ganti kata sandi sendiri, tema, cabut token HP sendiri, keluar |
| Web saja penuh | Backup & Restore, Log Aktivitas, Update Aplikasi, Akun Pengguna, Kategori Master | Menu tidak ada di app dan **tidak ada endpoint API-nya**; hanya lewat panel web |
| Ubahnya web saja | Wilayah, jenis & template surat, Pengaturan Desa, import Excel penduduk massal | App membaca/memakai datanya; mengubahnya lewat panel web |

Batas di dalam menu kelola penuh:

- Penduduk: CRUD satuan, cetak, ekspor. Import Excel massal tidak
  ada di app.
- Layanan Surat: buat, pratinjau, cetak, arsip, batal. Jenis dan
  template surat hanya dibaca/dipakai; mengeditnya di web.
- Perangkat Desa: daftar/detail info saja, tanpa tambah/ubah/hapus
  dan tanpa unggah foto. Datanya tetap dipakai sebagai pilihan
  penandatangan surat.
- Kategori Master: app hanya menerima pilihan kategori aktif lewat
  endpoint pilihan formulir bersama (§6), tanpa endpoint kelola.
- Pengaturan Desa: app hanya menerima identitas desa untuk tampilan
  dan login (§2.1).

Keputusan user lain yang sudah dikunci:

1. App Flutter, tampilan modern ala Mobile JKN/app bank, untuk
   perangkat desa (bukan warga).
2. API di path `/api/v1` pada domain desa masing-masing. Tanpa domain
   `api.` khusus dan tanpa server pusat: satu app untuk semua desa
   yang memasang AwanDesa.
3. Token Sanctum per HP, bisa dicabut dari panel; izin mengikuti
   katalog izin yang ada (`KatalogIzin`).
4. Aksi sensitif yang masih ada di app wajib konfirmasi kata sandi
   (§2.3).
5. Login pertama: scan QR dari panel (QR hanya alamat desa, bukan
   kredensial) + ketik alamat sebagai cadangan. App menampilkan
   identitas desa (nama + logo) sebelum meminta kata sandi. Kode desa
   dicoret karena butuh server pusat.
6. Distribusi sideload APK dulu, Play Store menyusul. APK wajib
   ditandatangani kunci rilis resmi sejak v1 (bukan debug key), kunci
   disimpan user sebagai cadangan.

## 1. Prinsip

- **Setara panel untuk scope app, bukan meniru bug panel.** Setiap
  endpoint memetakan aksi panel yang sudah ada beserta izinnya.
  Aturan benar v0.8.4 menjadi invarian API (§8) dengan tes terima,
  bukan diserahkan ke app.
- **Satu sumber kebenaran.** Validasi, izin, penomoran surat, dan
  aturan data tetap di server (model/service yang sama dengan panel).
  App tidak menghitung nomor surat, tidak menentukan kelayakan
  penandatangan, tidak menyamarkan NIK sendiri.
- **Izin dicek per permintaan di server** dari akun pemilik token saat
  itu juga. Token tidak membekukan daftar izin: perubahan peran/izin
  atau penonaktifan akun di panel web berlaku pada permintaan
  berikutnya.
- **Bahasa manusia.** Pesan error dan label dalam Bahasa Indonesia
  yang sama dengan panel; app menampilkan apa adanya.
- **Ringan untuk shared hosting.** Tanpa websocket, tanpa antrean
  latar yang mengasumsikan worker jalan terus.
- Endpoint yang belum ada di panel ditandai **(baru)**. Selain yang
  ditandai itu, tidak ada fitur karangan di kontrak ini.

## 2. Autentikasi, token, dan konfirmasi kata sandi

### 2.1 Menemukan desa (baru)

| Method | Path | Izin | Catatan |
|---|---|---|---|
| GET | `/api/v1/identitas` | publik | Identitas desa untuk layar login dan tampilan app: nama desa, nama kabupaten/kecamatan seperlunya, URL logo, versi webapp, versi API. Tanpa data penduduk/akun. Ini satu-satunya data Pengaturan Desa yang diterima app. |

- QR "Hubungkan Aplikasi" ditampilkan di panel web (baru) dan hanya
  berisi URL dasar desa, mis. `https://awandesa.biz.id`. Bukan token,
  bukan kata sandi; QR yang bocor tidak memberi akses apa pun.
- App menerima QR atau ketikan alamat, menormalkan ke `https://…`,
  lalu memanggil `GET /api/v1/identitas`. Nama + logo desa tampil
  **sebelum** kolom kata sandi aktif, supaya perangkat tidak
  memasukkan sandi ke alamat palsu. Alamat tanpa `/api/v1/identitas`
  yang valid ditolak dengan pesan jelas.
- Hanya HTTPS yang diterima app. Desa yang masih HTTP murni tidak
  bisa dihubungkan sampai sertifikatnya beres (keputusan terbuka §11).

### 2.2 Login, token, dan profil (baru)

| Method | Path | Izin | Catatan |
|---|---|---|---|
| POST | `/api/v1/auth/login` | publik, throttle login | Body: `username`, `password`, `nama_perangkat`. Balasan: token Sanctum sekali tampil + profil akun + izin efektif + identitas desa. |
| GET | `/api/v1/auth/saya` | login | Profil, peran, izin efektif, identitas desa, tema, status konfirmasi sandi. Dipakai app saat dibuka. |
| POST | `/api/v1/auth/ganti-sandi` | login, throttle login | Ganti kata sandi sendiri; wajib sandi saat ini. Semua token akun dicabut, app login ulang. |
| PATCH | `/api/v1/profil/tema` | login | Preferensi tema terang/gelap akun, sama dengan panel. |
| POST | `/api/v1/auth/keluar` | login | Mencabut token HP ini saja. |
| GET | `/api/v1/auth/token` | login | Daftar token milik akun sendiri (nama perangkat, dibuat, terakhir dipakai). Nilai token tidak pernah ditampilkan lagi. |
| DELETE | `/api/v1/auth/token/{id}` | login | Cabut satu token milik sendiri. Admin mencabut token akun lain lewat panel web (baru). |
| POST | `/api/v1/auth/konfirmasi-sandi` | login, throttle login | Body: `password`. Membuka jendela aksi sensitif untuk token ini. |

Aturan token:

- Satu token per HP per akun; login ulang di HP yang sama menerbitkan
  token baru dan mencabut token lama perangkat itu.
- Token disimpan app di penyimpanan aman Android (Keystore), tidak di
  berkas biasa, tidak ikut backup Android.
- Akun dinonaktifkan atau kata sandinya diganti di panel web (atau
  diganti sendiri lewat app) ⇒ **semua token akun itu dicabut**,
  meniru pencabutan sesi panel yang sudah ada (`SesiAkun::cabut`).
- Panel web mendapat halaman daftar perangkat terhubung per akun
  dengan tombol cabut (baru), supaya HP hilang bisa diputus tanpa
  mengganti sandi. Pencabutan tercatat di log aktivitas panel.
- Izin efektif yang dikembalikan ke app hanya izin modul scope app;
  izin modul web-saja tidak ditawarkan dan tidak ada endpoint-nya.
- Masa berlaku token: usulan kontrak **tanpa kedaluwarsa otomatis**,
  mengandalkan pencabutan + konfirmasi sandi untuk aksi sensitif,
  karena perangkat desa tidak boleh sering-sering login ulang
  (keputusan terbuka §11).

### 2.3 Konfirmasi kata sandi untuk aksi sensitif

Aksi sensitif yang tersisa di app, ditandai 🔒 di §5:

- **Usulan kontrak:** hapus permanen aset inventaris
  (`DELETE /inventaris/{id}`) dan ekspor CSV penduduk
  (`GET /penduduk/ekspor`) wajib konfirmasi kata sandi. Keduanya
  belum tentu diwajibkan panel; ini usulan pengetatan khusus app
  karena HP lebih mudah berpindah tangan, dan user bisa mengubahnya
  sebelum fondasi dibangun.
- Ganti kata sandi sendiri selalu wajib sandi saat ini (§2.2); itu
  bukan jendela konfirmasi, melainkan syarat aksinya sendiri.
- Aksi lain (hapus penduduk/keluarga/konten/pengaduan, batal surat,
  ekspor surat/inventaris) mengikuti izin panel tanpa konfirmasi
  tambahan, kecuali user memutuskan lain.

Mekanisme:

- App memanggil `POST /auth/konfirmasi-sandi` sebelum aksi 🔒.
  Server menolak aksi 🔒 tanpa konfirmasi berlaku dengan status
  `428` dan kode `konfirmasi_sandi_dibutuhkan`; app lalu menampilkan
  layar sandi dan mengulang aksi dari awal.
- Usulan masa berlaku konfirmasi di app **15 menit** (panel 3 jam),
  karena HP lebih mudah berpindah tangan (keputusan terbuka §11).
  Konfirmasi melekat pada token, bukan akun: HP lain tetap harus
  konfirmasi sendiri.
- Sandi salah: `422` pesan "Kata sandi salah", throttle sama seperti
  login. Tidak ada jalan pintas biometrik untuk aksi sensitif di v1;
  sidik jari/wajah hanya boleh membuka app (keputusan terbuka §11).

## 3. Format respons, error, paginasi, filter

Semua respons JSON kecuali unduhan berkas (§7). Amplop tetap:

```json
{ "data": { }, "pesan": "Penduduk berhasil disimpan." }
```

Daftar berpaginasi:

```json
{
  "data": [ ],
  "meta": { "halaman": 1, "per_halaman": 25, "total": 29, "halaman_terakhir": 2 }
}
```

Error:

```json
{
  "pesan": "Nomor KK sudah dipakai keluarga lain.",
  "kode": "kk_sudah_dipakai",
  "errors": { "nomor_kk": ["Nomor KK sudah dipakai keluarga lain."] }
}
```

- `pesan` selalu bahasa manusia siap tampil. `kode` stabil untuk
  logika app (mis. `konfirmasi_sandi_dibutuhkan`, `izin_ditolak`,
  `token_tidak_berlaku`, `versi_app_usang`). `errors` per kolom hanya
  untuk `422`.
- Status: `200/201` berhasil, `401` token tidak ada/tidak berlaku,
  `403` izin kurang, `404` tidak ditemukan (termasuk data di luar
  izin lihat — tidak membocorkan keberadaan), `409` konflik aturan
  (KK dobel, aset massal jadi satuan), `422` validasi, `428`
  konfirmasi sandi dibutuhkan, `429` throttle.
- Paginasi: `?halaman=1&per_halaman=25`, `per_halaman` maks 100.
  Urutan bawaan sama dengan panel; `?urut=` hanya kolom yang
  diizinkan per endpoint.
- Filter memakai nama yang sama dengan panel (mis. `dusun_id`,
  `status`, `jenis`) supaya hasil app dan panel bisa dibandingkan.
  Filter bernilai nomor sensitif (NIK/KK) **tidak** lewat query —
  lihat §4.
- Tanggal/waktu ISO 8601 dengan zona `Asia/Jakarta` eksplisit;
  tanggal murni `YYYY-MM-DD`. Uang integer rupiah, tanpa desimal.
- App mengirim header `X-AwanDesa-App: <versi app>` dan
  `Accept: application/json` di semua permintaan (§9).
- Throttle meniru panel: login, ganti sandi, dan konfirmasi sandi
  ketat; pencarian `throttle:cari`; ekspor terbatas. Balasan `429`
  menyertakan `Retry-After`.

## 4. Data sensitif

- **NIK/KK tersamar di semua daftar, hasil pencarian, autocomplete,
  dan cetak daftar** — memakai penyamaran yang sama dengan panel
  (`Penduduk::samarkan`). Nomor penuh hanya pada detail satu data
  bagi akun berizin lihat modul itu, dan pada formulir ubah bagi akun
  berizin ubah.
- **Pencarian nomor lengkap lewat POST body**, tidak pernah query
  string: `POST /penduduk/cari` dan `POST /keluarga/cari` menerima
  kata kunci (nama atau NIK/KK lengkap) di body. Nomor penuh tidak
  masuk URL, log server, log app, maupun riwayat. Log aktivitas dan
  audit panel mencatat nomor dalam keadaan tersamar, seperti panel.
- Ekspor CSV penduduk/surat/inventaris mengikuti isi panel persis
  (termasuk penyamaran yang berlaku di panel) dan butuh izin ekspor
  modulnya; ekspor tercatat di log aktivitas panel. Ekspor penduduk
  ditambah konfirmasi sandi sebagai usulan (§2.3).
- Foto penduduk/perangkat/pengaduan/inventaris hanya lewat endpoint
  berizin lihat; tidak ada URL publik langsung ke berkas privat.
  Pengecualian yang memang publik di web (logo desa, foto konten,
  foto perangkat di profil publik) tetap publik.
- Secret tidak pernah keluar API: kata sandi akun, secret Turnstile,
  token HP lain, isi `.env`, path absolut server.
- App tidak menyimpan data penduduk di penyimpanan biasa. Cache
  daftar (bila ada) terenkripsi dan terhapus saat keluar/cabut token.
  Mode luring (offline) bukan bagian v1 (keputusan terbuka §11).

## 5. Endpoint per menu

Semua path di bawah `/api/v1`. Kolom izin memakai nama katalog
(`modul.aksi`). 🔒 = wajib konfirmasi sandi (§2.3). Formulir
tambah/ubah di panel (`…/tambah`, `…/{id}/ubah`) tidak menjadi
endpoint: app membangun formulir dari data detail + endpoint pilihan
(§6). Menu web-saja (Backup & Restore, Log Aktivitas, Update
Aplikasi, Akun Pengguna, Kategori Master) **tidak muncul di bagian
ini karena tidak ada endpoint-nya**.

### 5.1 Beranda (info saja)

| Method | Path | Izin | Catatan |
|---|---|---|---|
| GET | `/beranda` | login | Ringkasan modul hanya untuk modul berizin lihat (modul lain `null`, tidak dibocorkan), ringkasan statistik hanya bila `statistik.lihat`, waktu server. Meniru `DashboardController`. |
| GET | `/notifikasi` | login | **(baru)** Isi lonceng panel (`NotifikasiPanel`) yang relevan untuk app: pengaduan baru dan aset terlambat kembali, hanya sesuai izin. Bukan push notification. |

### 5.2 Penduduk (kelola penuh, tanpa import massal)

| Method | Path | Izin | Catatan |
|---|---|---|---|
| GET | `/penduduk` | `penduduk.lihat` | Daftar + filter panel; NIK/KK tersamar. |
| POST | `/penduduk/cari` | `penduduk.lihat` | Kata kunci di body; NIK lengkap ketemu, hasil tersamar (§4). |
| GET | `/penduduk/cetak` | `penduduk.lihat` | PDF daftar sesuai filter, NIK tersamar (§7). |
| GET | `/penduduk/ekspor` | `penduduk.ekspor` 🔒 | CSV sesuai filter. 🔒 usulan kontrak (§2.3). |
| POST | `/penduduk/cari-keluarga` | login, throttle cari | Autocomplete keluarga untuk formulir; KK tersamar. |
| POST | `/penduduk` | `penduduk.tambah` | Multipart bila ada foto. |
| GET | `/penduduk/{id}` | `penduduk.lihat` | Detail; NIK penuh hanya di sini. |
| GET | `/penduduk/{id}/foto` | `penduduk.lihat` | Berkas foto privat. |
| PUT | `/penduduk/{id}` | `penduduk.ubah` | Multipart untuk ganti foto. |
| DELETE | `/penduduk/{id}` | `penduduk.hapus` | Aturan hapus sama dengan panel. |
| GET | `/penduduk/{id}/peristiwa` | `penduduk.lihat` | Riwayat peristiwa penduduk. |
| POST | `/penduduk/{id}/peristiwa` | `penduduk.ubah` | Catat peristiwa (lahir, meninggal, pindah, dst. sesuai panel). |
| POST | `/penduduk/{id}/peristiwa/{peristiwaId}/koreksi` | `penduduk.ubah` | Koreksi peristiwa, tercatat audit panel. |

Import Excel penduduk massal (unggah, template, pekerjaan per
potongan) hanya di panel web; tidak ada endpoint-nya.

### 5.3 Keluarga (kelola penuh)

| Method | Path | Izin | Catatan |
|---|---|---|---|
| GET | `/keluarga` | `keluarga.lihat` | Daftar + filter; KK tersamar. |
| POST | `/keluarga/cari` | `keluarga.lihat` | Kata kunci di body; KK lengkap ketemu, hasil tersamar. |
| GET | `/keluarga/cetak` | `keluarga.lihat` | PDF daftar sesuai filter. |
| POST | `/keluarga/cari-anggota` | login, throttle cari | Autocomplete penduduk calon anggota; NIK tersamar. |
| POST | `/keluarga` | `keluarga.tambah` | KK unik, kepala + wilayah + anggota wajib (§8). |
| GET | `/keluarga/{id}` | `keluarga.lihat` | Detail + anggota; KK penuh hanya di sini. |
| PUT | `/keluarga/{id}` | `keluarga.ubah` | Aturan sama dengan tambah. |
| DELETE | `/keluarga/{id}` | `keluarga.hapus` | Aturan hapus sama dengan panel. |

### 5.4 Perangkat Desa (info saja)

| Method | Path | Izin | Catatan |
|---|---|---|---|
| GET | `/perangkat` | `perangkat.lihat` | Daftar info: nama, jabatan, foto, masa jabatan, status kedaluwarsa. |
| GET | `/perangkat/{id}` | `perangkat.lihat` | **(baru)** Detail info satu perangkat; panel memuatnya di daftar. |
| GET | `/perangkat/{id}/foto` | `perangkat.lihat` | Foto. |

Tidak ada tambah/ubah/hapus dan tidak ada unggah foto perangkat di
app; CRUD perangkat hanya di panel web. Perangkat kedaluwarsa
ditandai jelas di respons dan tidak pernah ditawarkan sebagai
penandatangan surat (§8).

### 5.5 Layanan Surat (kelola penuh, jenis/template baca saja)

| Method | Path | Izin | Catatan |
|---|---|---|---|
| GET | `/surat` | `surat.lihat` | Arsip + filter panel. |
| GET | `/surat/ekspor` | `surat.ekspor` | CSV arsip sesuai filter. |
| GET | `/surat/{id}` | `surat.lihat` | Detail arsip (snapshot isi surat). |
| POST | `/surat/{id}/batal` | `surat.ubah` | Batal beralasan; nomor tidak dipakai ulang. |
| GET | `/surat/formulir` | `surat.tambah` | **(baru nama)** Data halaman buat surat panel: jenis aktif + definisi field-nya (dibaca/dipakai saja), penandatangan yang layak (belum kedaluwarsa), pola nomor. |
| POST | `/surat/cari-penduduk` | `surat.tambah` + `penduduk.lihat` | Autocomplete; NIK tersamar. |
| POST | `/surat/pratinjau` | `surat.tambah` | Render redaksi tanpa menyimpan; semua field template muncul (§8). |
| POST | `/surat` | `surat.tambah` | Terbitkan; nomor ditentukan server melewati arsip dobel lama (§8). |
| GET | `/surat/{id}/cetak` | `surat.lihat` | PDF A4/F4 satu halaman sesuai panel (§7). |

Mengelola jenis dan template surat (tambah, ubah redaksi/field,
aktifkan/nonaktifkan, hapus) hanya di panel web; tidak ada
endpoint-nya. Verifikasi publik QR surat (`/verifikasi/{kode}`) tetap
halaman web publik tanpa NIK; app tidak perlu endpoint sendiri.

### 5.6 Konten (kelola penuh)

Izin `konten.lihat/tambah/ubah/hapus` untuk semua submodul. Unggahan
gambar sampul/foto lewat multipart pada POST/PUT.

| Method | Path | Catatan |
|---|---|---|
| GET/POST | `/konten/artikel` | Daftar + buat (termasuk kategori, status terbit). |
| PUT/DELETE | `/konten/artikel/{id}` | Ubah/hapus. |
| GET/POST | `/konten/kategori` | Kategori artikel. |
| PUT/DELETE | `/konten/kategori/{id}` | |
| GET/POST | `/konten/galeri` | Galeri foto. |
| PUT/DELETE | `/konten/galeri/{id}` | |
| GET/POST | `/konten/agenda` | Agenda. |
| PUT/DELETE | `/konten/agenda/{id}` | |
| GET/POST | `/konten/pengumuman` | Pengumuman. |
| PUT/DELETE | `/konten/pengumuman/{id}` | |
| GET/POST | `/konten/sambutan` | Sambutan kepala desa (GET `konten.lihat`, POST `konten.ubah`). |

Detail satu artikel/galeri/agenda/pengumuman untuk formulir ubah:
`GET /konten/{submodul}/{id}` **(baru)**, izin `konten.lihat`; panel
memuatnya di halaman ubah.

Baris dan detail artikel menyertakan `penulis` (field tambahan,
aman diabaikan app lama): `{"nama": "...", "jabatan": "..."|null}`
snapshot akun pembuat + jabatan perangkat tertaut saat dibuat,
atau `null` pada artikel lama. Mengubah artikel tidak mengganti
penulisnya.

### 5.7 Pengaduan (kelola penuh)

| Method | Path | Izin | Catatan |
|---|---|---|---|
| GET | `/pengaduan` | `pengaduan.lihat` | Daftar + filter status. Data pengadu sensitif. |
| GET | `/pengaduan/cetak` | `pengaduan.lihat` | PDF daftar sesuai filter. |
| GET | `/pengaduan/{id}` | `pengaduan.lihat` | Detail termasuk foto terlampir (tanpa data lokasi). |
| GET | `/pengaduan/{id}/foto` | `pengaduan.lihat` | Foto privat. |
| PUT | `/pengaduan/{id}` | `pengaduan.ubah` | Status + catatan tindak lanjut. |
| DELETE | `/pengaduan/{id}` | `pengaduan.hapus` | Hapus spam beserta fotonya, tercatat audit panel. |

Pengaduan masuk tetap dari form publik web; app tidak membuat
pengaduan atas nama warga.

### 5.8 Inventaris (kelola penuh)

| Method | Path | Izin | Catatan |
|---|---|---|---|
| GET | `/inventaris` | `inventaris.lihat` | Daftar + filter; satuan vs massal, status dipinjam/dihapuskan. |
| GET | `/inventaris/ekspor` | `inventaris.ekspor` | CSV sesuai filter. |
| GET | `/inventaris/cetak` | `inventaris.lihat` | PDF daftar. |
| GET | `/inventaris/label` | `inventaris.lihat` | PDF label QR semua aset terfilter. |
| GET | `/inventaris/{id}/label` | `inventaris.lihat` | PDF label QR satu aset/kelompok massal. |
| GET | `/inventaris/kode/{kode}` | `inventaris.lihat` | **(baru)** Hasil scan QR label di app membuka detail aset. |
| POST | `/inventaris` | `inventaris.tambah` | Multipart bila ada foto. |
| GET | `/inventaris/{id}` | `inventaris.lihat` | Detail + riwayat peminjaman. |
| PUT | `/inventaris/{id}` | `inventaris.ubah` | Massal jumlah >1 tidak bisa jadi satuan (§8). |
| POST | `/inventaris/{id}/hapuskan` | `inventaris.ubah` | Dihapuskan beralasan. |
| POST | `/inventaris/{id}/pulihkan` | `inventaris.ubah` | Pulihkan aset dihapuskan. |
| POST | `/inventaris/{id}/pinjamkan` | `inventaris.ubah` | Pinjam; pinjam dobel ditolak. |
| POST | `/inventaris/{id}/peminjaman/{peminjamanId}/kembalikan` | `inventaris.ubah` | Kembali + riwayat tercatat. |
| GET | `/inventaris/{id}/foto` | `inventaris.lihat` | Foto. |
| DELETE | `/inventaris/{id}` | `inventaris.hapus` 🔒 | Hapus permanen, tercatat audit panel. 🔒 usulan kontrak (§2.3). |

Nilai aset hanya untuk akun berizin inventaris, tidak pernah publik,
dan tidak dibesarkan/ditebalkan di app (aturan tampilan panel).

### 5.9 Statistik (info saja)

| Method | Path | Izin | Catatan |
|---|---|---|---|
| GET | `/statistik` | `statistik.lihat` | Seluruh agregat halaman Statistik panel dalam satu respons terstruktur (per dusun, umur, jenis kelamin, dst. sesuai panel). App menggambar grafiknya sendiri; grafik Beranda cukup batang mendatar cyan per dusun. |

### 5.10 Wilayah (baca saja)

| Method | Path | Izin | Catatan |
|---|---|---|---|
| GET | `/wilayah` | login | Pohon dusun → RW → RT sekaligus untuk filter dan pemilih formulir. Nomor tampil ternormalisasi (`1` sama dengan `001`, §8). |

Menambah/mengubah/menghapus dusun, RW, dan RT hanya di panel web;
tidak ada endpoint-nya.

## 6. Pilihan formulir bersama

App tidak mengarang daftar pilihan. Sumbernya:

| Method | Path | Izin | Catatan |
|---|---|---|---|
| GET | `/pilihan/kategori` | login | **(baru)** Pilihan kategori master yang aktif, terkelompok, untuk dropdown formulir penduduk. Hanya nilai pilihan; mengelola Kategori Master tetap web saja. |
| GET | `/wilayah` | login | Pohon wilayah (§5.10). |
| GET | `/konten/kategori` | `konten.lihat` | Kategori artikel (§5.6). |
| GET | `/surat/formulir` | `surat.tambah` | Jenis surat aktif + definisi field + penandatangan layak (§5.5). |

Nilai yang dinonaktifkan di panel web tidak ditawarkan untuk data
baru, tetapi tetap tampil pada data lama yang memakainya, sama dengan
panel.

## 7. Berkas unduh dan unggah

- Unduhan (PDF cetak, CSV ekspor, label QR) dibalas sebagai berkas
  dengan `Content-Disposition` nama berkas yang sama dengan panel.
  App menyimpannya lewat pemilih lokasi/bagikan Android; tidak ada
  unduhan diam-diam ke folder publik.
- PDF cetak dihasilkan server persis seperti panel (kop, kertas
  A4/F4 surat satu halaman, daftar sesuai filter). App tidak
  menyusun ulang dokumen resmi.
- Unggahan multipart hanya foto: penduduk, inventaris, dan konten.
  Batas ukuran dan tipe mengikuti validasi panel; penolakan `422`
  menyebut batasnya dalam bahasa manusia.
- Foto yang diunggah dari kamera HP diperkecil app sebelum kirim
  (sisi terpanjang dan kualitas disepakati saat bangun modul), server
  tetap memvalidasi dan memproses seperti unggahan panel, termasuk
  membuang data lokasi foto pengaduan.

## 8. Invarian v0.8.4 dan tes terima

Setiap invarian wajib punya tes API otomatis sebelum modulnya
dinyatakan selesai. Tes memakai aturan yang sudah benar di panel,
bukan meniru bug lama.

| # | Invarian | Tes terima API |
|---|---|---|
| 1 | Cari NIK/KK lengkap jalan tanpa nomor penuh di URL/log | `POST /penduduk/cari` dan `POST /keluarga/cari` dengan nomor lengkap menemukan data; hasil tersamar; tidak ada nomor penuh di URL permintaan maupun log aktivitas/audit panel. |
| 2 | Keluarga: KK unik, kepala + wilayah + anggota wajib | POST/PUT keluarga tanpa kepala, tanpa wilayah, tanpa anggota, atau KK dobel ditolak `409/422` dengan pesan jelas; tidak ada keluarga setengah jadi tersimpan. |
| 3 | Surat: semua field template muncul di redaksi | Pratinjau dan terbit untuk tiap jenis (Domisili, SKTM termasuk penghasilan per bulan, Usaha, Kelahiran, Kematian, Pindah termasuk jumlah pengikut, Belum Menikah, Umum) memuat setiap field terisi tepat di redaksinya. |
| 4 | Nomor surat dobel lama tidak diubah; penomoran melewati arsip dobel | Arsip dobel lama (mis. 470/001 ×3) tetap apa adanya sesudah API dipakai; surat baru mendapat nomor sesudah nomor terbesar arsip, tidak menabrak dan tidak memakai ulang nomor batal. |
| 5 | Perangkat kedaluwarsa tidak publik, tidak bisa penandatangan | `GET /surat/formulir` tidak menawarkan perangkat kedaluwarsa; POST surat dengan penandatangan kedaluwarsa ditolak; daftar info perangkat menandai kedaluwarsa. |
| 6 | Inventaris massal jumlah >1 tidak bisa jadi satuan | PUT aset massal jumlah >1 menjadi satuan ditolak `409`; satuan menjadi massal dan perubahan jumlah sah mengikuti panel. |
| 7 | Aset dihapuskan bisa pulihkan; hapus permanen tercatat audit | Hapuskan → pulihkan mengembalikan aset; DELETE permanen menulis baris audit panel. Pinjam dobel ditolak, kembali tercatat riwayatnya. |
| 8 | Wilayah `1` sama dengan `001` | `GET /wilayah` tidak menampilkan RT/RW `1` dan `001` sebagai dua wilayah berbeda di induk yang sama; filter dan formulir memperlakukan keduanya sama. (Pembuatan wilayah dobel ditolak di panel web.) |
| 9 | Izin dan token | Akun tanpa izin modul mendapat `403` dan menu tidak ditawarkan app; token dicabut/nonaktif/ganti sandi ⇒ permintaan berikutnya `401`; aksi 🔒 tanpa konfirmasi ⇒ `428`, sesudah konfirmasi berlaku 15 menit untuk token itu saja. |

Aturan panel web yang tetap berlaku tetapi **bukan bagian API**
(tidak ada endpoint dan tidak ada tes API-nya): backup pengaman
>24 jam tidak bisa dipilih untuk update aplikasi webapp, log
aktivitas bisa dicari kata yang tampil, dan admin aktif terakhir
terlindungi. Ketiganya tetap dijaga tes panel yang sudah ada.

## 9. Versi dan kompatibilitas app lama

- Versi API di path (`/api/v1`). Perubahan yang mematahkan app lama
  naik ke `/api/v2`; `/api/v1` tetap dilayani selama masa transisi
  yang diumumkan di catatan rilis webapp. Menambah field respons
  bukan perubahan mematahkan; menghapus/mengganti arti field adalah.
- `GET /identitas` dan balasan login menyertakan versi webapp dan
  versi API minimum app. App yang terlalu tua untuk server mendapat
  `426` kode `versi_app_usang` dengan pesan mengarahkan unduh APK
  terbaru; server yang terlalu tua untuk app ditangani app dengan
  pesan "webapp desa perlu diperbarui", bukan error mentah.
- Karena distribusi sideload, app memeriksa versi APK terbaru dari
  rilis resmi saat dibuka (gagal cek = diam, tidak mengganggu) dan
  menawarkan unduhan; pemasangan tetap manual oleh perangkat.
  Pindah ke Play Store kelak tidak mengubah kontrak API.
- APK ditandatangani kunci rilis resmi sejak v1; `applicationId`
  tetap selamanya. Ganti kunci/`applicationId` berarti app baru di
  mata Android dan Play Store.

## 10. Urutan pembangunan bertahap

Rilis v1 hanya sesudah semua menu scope app beres; pembangunan dan
pengujian bertahap per modul, tiap tahap lolos tes terima §8 yang
relevan sebelum lanjut:

1. **Fondasi:** pasang Sanctum, rute `routes/api.php` `/api/v1`,
   amplop respons/error, `identitas`, login/token/profil/konfirmasi
   sandi, QR hubungkan aplikasi + daftar/cabut token di panel web,
   beranda, notifikasi, tema. Tes invarian 9.
2. **Kependudukan:** pilihan kategori, wilayah baca saja, penduduk
   (+foto, peristiwa, cetak, ekspor), keluarga, perangkat info,
   statistik. Tes invarian 1, 2, 5 (sebagian), 8.
3. **Layanan:** surat (+formulir jenis baca saja, pratinjau, cetak),
   pengaduan, inventaris (+label/scan QR, pinjam/kembali). Tes
   invarian 3–7.
4. **Konten:** artikel, kategori artikel, galeri, agenda,
   pengumuman, sambutan.
5. **Rilis v1:** APK bertanda tangan kunci rilis lewat GitHub
   Releases, panduan pasang untuk perangkat desa, QA semua menu
   scope app di HP fisik mengikuti pola QA panel (satu per satu,
   laporan per menu).

API dibangun di repo webapp ini dan ikut rilis zip update
bertanda tangan seperti fitur lain; desa yang belum update webapp
belum bisa dihubungkan app (pesan §9).

## 11. Keputusan terbuka

Belum diputuskan user; kontrak memakai usulan bertanda di atas
sampai user mengubahnya:

1. Masa berlaku token: usulan tanpa kedaluwarsa otomatis, andalkan
   pencabutan (§2.2).
2. Masa berlaku konfirmasi sandi di app: usulan 15 menit, dan daftar
   aksi 🔒-nya (hapus permanen inventaris + ekspor penduduk) juga
   usulan (§2.3).
3. Biometrik hanya membuka app, tidak menggantikan konfirmasi sandi
   aksi sensitif (§2.3).
4. Desa ber-HTTP murni tidak bisa dihubungkan sampai HTTPS beres
   (§2.1).
5. Mode luring (offline) bukan bagian v1 (§4); semua menu butuh
   koneksi ke domain desa.
6. Push notification (FCM) bukan bagian v1; notifikasi app membaca
   `GET /notifikasi` saat dibuka (§5.1). Push butuh layanan pusat
   Google dan keputusan tersendiri.
