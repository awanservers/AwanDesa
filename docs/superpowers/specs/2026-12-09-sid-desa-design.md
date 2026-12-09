# Desain Sistem Informasi Desa (Satu Desa, Dapat Dipasang di Desa Lain)

Tanggal: 2026-12-09
Status: draf revisi untuk persetujuan pemilik proyek, belum ada kode yang
dibangun. Dokumen ini menggantikan desain skala kecamatan/kabupaten yang
dibatalkan pemilik proyek pada hari yang sama karena terlalu besar.

## 1. Ringkasan keputusan

- Produk adalah aplikasi Sistem Informasi Desa (SID) untuk satu desa per
  instalasi, dengan fitur mencontoh OpenSID, dibangun bertahap, bukan
  kloning utuh sekaligus.
- Paket aplikasi dapat dipasang terpisah di desa lain seperti OpenSID:
  installer berbasis web, identitas desa sebagai pengaturan, mekanisme
  update, backup dan restore dari panel.
- Target hosting: shared hosting cPanel. Aplikasi juga harus tetap dapat
  berjalan di VPS, tetapi cPanel adalah batas bawah rancangan.
- Stack: Laravel + Inertia + React + TypeScript, Tailwind CSS, komponen
  berbasis shadcn/ui yang disesuaikan identitasnya, MySQL/MariaDB.
  Aset frontend di-build sebelum rilis, sehingga server desa tidak
  membutuhkan Node.js atau Composer.
- UI modern: deep navy dengan aksen cyan-teal, menu light/dark mode,
  default dark, pilihan tema tersimpan per akun.
- Antislop mode DURING untuk proyek ini. Superpowers untuk proses:
  brainstorming, writing-plans, TDD, systematic-debugging,
  verification-before-completion.
- Data awal desa berada di Excel. Internet kantor desa cukup untuk aplikasi
  online penuh, mode offline tidak diperlukan.

Usulan asisten yang belum menjadi keputusan pemilik proyek ditandai
"usulan".

## 2. Tujuan dan bukan tujuan

Tujuan:

1. Perangkat desa mengelola data penduduk, keluarga, wilayah, dan
   perangkat desa dalam satu tempat, lalu memakai data yang sama untuk
   surat dan statistik tanpa input ulang.
2. Warga melihat website publik desanya dan, pada fase berikutnya,
   mengajukan permohonan surat serta pengaduan online.
3. Aplikasi terasa modern dan cepat dipakai setiap hari di komputer kantor
   maupun HP, mode terang maupun gelap.
4. Desa dapat memasang dan memperbarui aplikasi sendiri di cPanel tanpa
   bantuan teknis khusus.

Bukan tujuan:

- Bukan kloning kode OpenSID. Fitur dan alur boleh mencontoh, kode ditulis
  sendiri.
- Bukan platform multi-desa, bukan dashboard kecamatan/kabupaten.
- Bukan pengganti Siskeudes atau sistem kependudukan nasional.
- Tidak ada aplikasi HP native dan mode offline di v1.

Anti-tujuan: UI generik khas template AI, dark mode asal dibalik, scope
membengkak meniru seluruh OpenSID sekaligus, dan data NIK/KK yang terekspos
ke publik atau ke akun yang tidak berhak.

## 3. Pendekatan yang dipertimbangkan

- WordPress headless: ditolak. Inti SID transaksional dan relasional
  (penduduk, KK, surat bernomor, arsip, hak akses), bukan CMS. Headless
  hanya mengganti frontend dan menambah sistem kedua.
- CodeIgniter 4: layak untuk satu desa di cPanel dan ringan, tetapi
  panel admin, autentikasi, dan ekosistem paketnya lebih manual.
- Next.js fullstack dan Go + Next.js: ditolak, hosting Node tidak tersedia
  di shared hosting cPanel dan bebannya tidak sebanding dengan kebutuhan.
- Laravel + Filament: cepat untuk CRUD, tetapi tampilan generik dan
  kustomisasi terbatas, tidak sesuai permintaan UI modern beridentitas.
- Laravel + Inertia + React: dipilih. Antarmuka modern tanpa reload,
  routing, sesi, validasi, dan otorisasi tetap di Laravel, tanpa API
  terpisah untuk panel admin. Harga yang dibayar: design system komponen
  dibangun di awal.

## 4. Arsitektur untuk cPanel

Satu aplikasi Laravel monolith modular, satu database MySQL/MariaDB.
Permukaan aplikasi:

- Panel admin (Inertia + React) untuk admin dan operator desa.
- Website publik desa (Blade) untuk profil, artikel, galeri, agenda,
  statistik publik, dan APBDes publik. Blade ringan dan SEO bagus tanpa
  server Node.
- Layanan mandiri warga (Inertia + React, fase lanjut) dengan NIK dan PIN.

Batasan cPanel yang dirancang sejak awal:

- Tidak ada proses yang berjalan terus-menerus. Antrian memakai database
  dan dijalankan lewat cron cPanel bila tersedia, dengan jalur sinkron
  terbatas untuk pekerjaan kecil. Import Excel besar diproses per potongan
  (chunk) agar tidak menabrak batas waktu dan memori PHP.
- Tidak ada Redis wajib; cache memakai file atau database.
- Berkas unggahan dan arsip PDF disimpan di folder aplikasi dengan akses
  lewat pemeriksaan otorisasi untuk dokumen sensitif.
- Syarat server ditulis jelas di installer: versi PHP dan ekstensi yang
  dibutuhkan, izin folder, dan batas unggahan, diperiksa otomatis sebelum
  instalasi dilanjutkan.

## 5. Installer, update, backup

- Installer web: unggah paket zip, ekstrak di cPanel, buka alamat situs,
  installer memeriksa syarat server, meminta data database, identitas desa
  (nama desa, kecamatan, kabupaten, provinsi, kode wilayah, logo, kepala
  desa), lalu membuat akun admin pertama.
- Update: admin mengunggah paket versi baru dari panel atau mengganti
  berkas lewat cPanel; aplikasi mendeteksi versi baru, membuat backup
  database otomatis, menjalankan migrasi, dan melaporkan hasilnya.
  Update yang gagal harus berhenti dengan pesan jelas, bukan setengah jadi.
- Backup dan restore dari panel: database dan berkas unggahan dalam satu
  paket unduhan, dengan pengingat backup berkala. Restore meminta
  konfirmasi dan membuat backup keadaan saat ini terlebih dahulu.
- Setiap rilis diberi nomor versi yang tampil di panel, agar desa dan
  pendamping tahu versi yang berjalan.

## 6. Peran dan hak akses

- Admin desa: seluruh pengaturan, akun, data, surat, website.
- Operator: izin per modul dan per aksi (lihat, tambah, ubah, hapus,
  ekspor), disediakan sebagai paket peran siap pakai, misalnya operator
  kependudukan dan operator surat.
- Warga: layanan mandiri untuk dirinya sendiri (fase lanjut).
- Publik: hanya website desa dan statistik yang memang dipublikasikan.

Otorisasi ditegakkan di backend untuk setiap aksi, bukan hanya
menyembunyikan menu. Perubahan dan ekspor data penting dicatat di audit
log: siapa, kapan, mengubah apa.

## 7. Modul dan tahapan

### Fase 1: fondasi dan kependudukan

- Installer, pengaturan identitas desa, akun dan peran, audit log, tema
  light/dark per akun.
- Wilayah desa: dusun, RW, RT.
- Data penduduk per jiwa dan keluarga/KK, riwayat peristiwa (lahir,
  meninggal, pindah datang, pindah keluar).
- Perangkat desa dan struktur pemerintahan.
- Import penduduk dari Excel dengan template resmi, pemetaan kolom,
  pratinjau, laporan baris gagal, dan pemrosesan per potongan.
- Statistik kependudukan desa (umur, pendidikan, pekerjaan, agama, status
  perkawinan, dan sejenisnya) dalam tabel dan grafik.
- Halaman profil desa sederhana yang otomatis terisi dari data yang ada
  (usulan, menunggu keputusan pemilik proyek).

### Fase 2: layanan surat

- Jenis surat dan template per desa dengan variabel data penduduk.
- Pembuatan surat: pilih warga, nomor otomatis mengikuti pola desa,
  cetak/PDF, arsip layanan.
- Verifikasi keaslian surat lewat QR code (usulan).
- Permohonan surat online warga masuk antrean desa.
- Katalog jenis surat awal disediakan aplikasi, desa dapat menyesuaikan
  redaksi dan pola nomor; nomor urut reset tiap tahun (usulan).

### Fase 3: publik dan transparansi

- Website publik penuh: artikel, galeri, agenda, pengumuman.
- APBDes anggaran dan realisasi sebagai grafik dan tabel publik.
- Program bantuan dan penerimanya.
- Pengaduan warga dan tindak lanjut.
- Inventaris aset dan dokumen sekretariat.

Fase lanjut, belum dijanjikan: pertanahan, pembangunan, pemetaan, analisis
survei, tanda tangan elektronik, anjungan mandiri.

## 8. Model data inti

- `pengaturan_desa`: identitas dan konfigurasi desa.
- `users`: akun, peran, izin, pilihan tema.
- `dusun`, `rw`, `rt`: wilayah desa.
- `penduduk`: satu baris per jiwa. Field wajib usulan: nama, NIK, jenis
  kelamin, tempat dan tanggal lahir, agama, pendidikan terakhir,
  pekerjaan, status perkawinan, hubungan dalam keluarga, wilayah, status
  domisili. Opsional: golongan darah, disabilitas, kepemilikan KTP/KK,
  nama orang tua, telepon, foto.
- `keluarga`: satu baris per KK, kepala keluarga merujuk penduduk.
  Penduduk boleh belum terhubung KK; satu alamat boleh berisi beberapa KK;
  anggota dapat berdomisili di luar desa dengan penanda; penduduk
  sementara/tamu berstatus domisili tersendiri dan tidak masuk statistik
  penduduk tetap.
- `peristiwa_penduduk`: riwayat perubahan status.
- `perangkat_desa`: jabatan dan masa tugas.
- `jenis_surat`, `template_surat`, `layanan_surat`,
  `permohonan_surat`: modul surat fase 2.
- `audit_log`, `import_jobs`: catatan dan status import.

Satu NIK hanya aktif satu catatan di desa ini; duplikat saat import
dilaporkan untuk diputuskan manual. Penghapusan penduduk memakai soft
delete dengan alasan, karena data kependudukan adalah arsip.

## 9. Desain antarmuka

- Sidebar deep navy, area kerja mengikuti tema. Terang: latar putih
  bersih. Gelap (default): latar deep navy hampir hitam, kartu sedikit
  lebih terang. Aksen cyan-teal hemat untuk elemen aktif dan aksi utama.
- Tipografi Plus Jakarta Sans (usulan).
- Tabel penduduk padat tetapi terbaca, pencarian dan filter selalu
  terlihat, aksi baris tidak disembunyikan berlapis.
- Transisi halus seperlunya, menghormati `prefers-reduced-motion`.
- Form penting menyimpan draf otomatis di browser agar ketikan tidak
  hilang saat koneksi putus sebentar.
- Cetak surat dan PDF selalu terang.

Aturan antislop DURING berlaku sejak konsep pertama: setiap teknik visual
punya tujuan tertulis, tidak ada statistik atau klaim palsu, setiap layar
data punya keadaan kosong/memuat/galat, kontras WCAG AA di kedua tema,
tampilan HP tanpa gulir horizontal dengan target sentuh minimum 44px,
semua tombol berfungsi atau tidak ditampilkan. Design system komponen
dibangun sebelum modul.

## 10. Keamanan dan privasi

- HTTPS wajib, kata sandi ter-hash, pembatasan percobaan login, opsi
  autentikasi dua faktor untuk admin (usulan).
- NIK dan nomor KK tampil tersamar di daftar, utuh hanya di layar yang
  membutuhkan dan tercatat di audit log. Statistik publik tidak pernah
  memuat baris perorangan, dan kategori sangat kecil digabung (usulan
  ambang di bawah 5 orang).
- Dokumen persyaratan dan arsip surat hanya dapat diunduh akun berhak.
- Backup terjadwal dengan uji restore; backup yang belum diuji dianggap
  tidak ada.

## 11. Pengujian

TDD untuk logika inti: import Excel (baris valid masuk, baris rusak
dilaporkan, import ulang tidak menggandakan), statistik sama dengan
hitungan manual, penomoran surat tidak dobel saat dua operator bersamaan,
hak akses per peran, installer dan update pada lingkungan mirip cPanel.
Pemeriksaan UI kedua tema dan ukuran HP sesuai gerbang antislop.
Tidak ada klaim selesai tanpa bukti tes yang dijalankan.

## 12. Migrasi data awal

Data awal berada di Excel. Jalurnya: template resmi dengan contoh dan
aturan isian, import dengan pratinjau dan laporan kesalahan per baris,
pemeriksaan duplikat NIK dengan keputusan manual. Satu contoh berkas Excel
nyata perlu diperiksa sebelum template dikunci, karena format antar-desa
dapat berbeda; contoh dapat disamarkan nama dan NIK-nya.

## 13. Risiko

- Format Excel desa tidak seragam: mitigasi pemetaan kolom dan pratinjau.
- Batas sumber daya cPanel murah: mitigasi pemrosesan per potongan,
  paginasi server, dan syarat minimum yang jelas di installer.
- Operator berganti: mitigasi panduan Bahasa Indonesia di dalam aplikasi
  dan audit log.
- Update gagal di tengah: mitigasi backup otomatis sebelum migrasi dan
  pesan kegagalan yang jelas.

## 14. Pertanyaan terbuka

1. Website publik: profil sederhana di fase 1, atau menunggu fase 3?
2. Terjawab 2026-12-09: nama produk **AwanDesa**, repo GitHub
   `awanservers/AwanDesa`.
3. Contoh berkas Excel penduduk untuk memeriksa format nyata.
4. Desa pertama yang akan memakai, untuk uji gelombang pertama.

## 15. Langkah berikutnya

Setelah dokumen ini disetujui, alur Superpowers berikutnya adalah
writing-plans untuk fase 1, dimulai dari fondasi: installer, pengaturan
desa, akun dan peran, design system dan tema, wilayah, penduduk/KK, dan
import Excel. Tidak ada kode produk sebelum persetujuan dokumen ini.

## 16. Hasil builder-check dan usulan pengisi celah

Reviewer terpisah membaca dokumen ini pada 2026-12-09. Celah yang dapat
diputuskan pembangun diisi usulan berikut, menunggu persetujuan pemilik
proyek:

- Syarat server target: PHP 8.2 atau lebih baru, MySQL 8 atau MariaDB
  10.6 atau lebih baru, memori PHP minimum 256 MB, unggahan minimum
  16 MB. Paket dirancang dapat berjalan dari `public_html` tanpa mengubah
  document root, dengan berkas aplikasi di luar folder publik bila struktur
  hosting memungkinkan dan perlindungan folder bila tidak.
- Cron cPanel tidak dianggap selalu tersedia. Pekerjaan terjadwal memakai
  cron bila ada, dan panel menampilkan peringatan serta tombol jalankan
  manual bila tidak. Import dan backup berjalan per potongan di bawah
  batas waktu eksekusi umum shared hosting.
- Update v1 manual lewat unggah paket zip dari panel, dengan pemeriksaan
  checksum paket, backup otomatis sebelum migrasi, dan update boleh
  melompati beberapa versi selama migrasi berurutan. Pemeriksaan versi
  otomatis dari server rilis adalah fase lanjut.
- Semantik import Excel: menambah penduduk baru dan memperbarui yang
  sudah ada berdasarkan NIK, tidak pernah menghapus atau menonaktifkan
  data yang hilang dari berkas. Dusun/RW/RT dan KK dapat dibuat otomatis
  dari berkas, ditampilkan jelas pada pratinjau sebelum import dijalankan.
- Status penduduk: meninggal dan pindah keluar berhenti dihitung dalam
  statistik penduduk aktif sejak tanggal peristiwa, tetap tercatat dalam
  riwayat keluarga, dan NIK yang nonaktif dapat diaktifkan kembali lewat
  peristiwa pindah datang. Keunikan NIK berlaku terhadap catatan aktif.
- Kategori master mengikuti kategori kependudukan yang umum dipakai
  OpenSID dan administrasi desa, disimpan sebagai daftar yang dapat
  disesuaikan admin, bukan ditanam di kode.
- Login operator memakai username, bukan email atau NIK. Pemulihan admin
  yang terkunci memakai berkas pemulihan sekali pakai yang dibuat lewat
  cPanel File Manager, tanpa bergantung email server.
- Template surat diedit sebagai teks dengan placeholder variabel, kop dan
  logo dari pengaturan desa, kertas A4 atau F4 per jenis surat. Surat
  yang dibatalkan tetap tercatat dan nomornya tidak dipakai ulang.
- PIN layanan mandiri diterbitkan dan direset operator desa, warga wajib
  menggantinya saat pertama masuk, percobaan masuk dibatasi.
- Backup disimpan sebagai paket terenkripsi kata sandi yang ditentukan
  admin, panel mengingatkan unduhan berkala ke luar hosting, retensi di
  server dibatasi agar tidak menghabiskan kuota.
