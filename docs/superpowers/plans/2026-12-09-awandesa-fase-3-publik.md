# Rencana AwanDesa Fase 3 Bagian Pertama: Website Publik Desa

Spec: `docs/superpowers/specs/2026-12-09-awandesa-fase-3-publik-design.md`
Branch: `feat/fase-3-publik` dari 16098a7 (v0.2.4). Commit lokal saja.

## Global Constraints

- Antislop DURING. Publik terang bersih aksen warna desa, dial
  ENERGY 1 / RHYTHM 2 / MOTION 1. Panel tetap deep navy light/dark.
- Antarmuka Bahasa Indonesia. Target shared hosting PHP 8.2+,
  MySQL/MariaDB, tanpa worker/cron/Node di server.
- Publik Blade ringan SEO rapi. Tanpa data pribadi warga di publik.
- Migrasi aman MySQL: FK selalu punya index penopang sendiri,
  jangan drop index penopang FK (pelajaran v0.2.2).
- TDD untuk logika inti, tes regresi tiap perbaikan review.
- Jangan push/merge/tag. Versi naik 0.3.0 hanya di Task 9.

## Task 1: Panel pindah ke /admin

Semua rute panel terproteksi pindah ke awalan `/admin`, nama rute
tetap. `/login`, `/pemulihan-admin`, `/install`, `/verifikasi/{kode}`
tetap. Rute lama panel mengalihkan (301/302) ke padanan `/admin`.
Akar `/` sementara halaman publik sederhana (diganti Task 5) agar
tidak 404 dan tidak membuka panel. Perbarui tautan frontend, redirect
sesudah login/logout, dan tes rute yang ada. Tes: tamu ke /admin
dialihkan login, login mendarat di /admin, rute lama mengalihkan.

## Task 2: Skema konten dan izin konten

Migrasi `kategori_artikel`, `artikel`, `galeri`, `agenda`,
`pengumuman`, kolom sambutan + foto sampul beranda. Model dan relasi.
Modul izin `konten` lihat/tambah/ubah/hapus di KatalogIzin, paket
peran operator konten, sinkronisasi izin saat update dari v0.2.4
tanpa seeder. Tes skema, izin, sinkronisasi.

## Task 3: Admin artikel dan kategori

Menu Konten di sidebar panel (sesuai izin). CRUD kategori artikel dan
artikel: slug unik otomatis, draf/terbit, tanggal terbit, foto sampul
aman (validasi, encode ulang, EXIF hilang, nama acak). Audit log
perubahan konten. Tes CRUD, slug bentrok, izin, unggah bukan gambar.

## Task 4: Admin galeri, agenda, pengumuman, sambutan

CRUD galeri (foto aman, keterangan, urutan), agenda (waktu, lokasi),
pengumuman (masa tampil), sambutan kepala desa dan foto sampul
beranda. Tes CRUD dan validasi waktu/masa tampil.

## Task 5: Layout publik dan beranda

Layout Blade publik terang bersih: header identitas desa, navigasi
(Beranda, Profil, Artikel, Galeri, Agenda, Pengumuman, Statistik,
Kontak), footer kontak. Beranda: sampul, sambutan, statistik ringkas
gabungan, artikel terbaru, agenda terdekat, pengumuman aktif, galeri
pilihan, keadaan kosong jujur. Responsif HP, kontras AA, fokus
keyboard terlihat. Tes beranda tanpa login dan tanpa data pribadi.

## Task 6: Halaman publik profil, artikel, galeri

Profil desa + perangkat aktif tanpa data pribadi. Daftar artikel
berkategori dengan pagination, detail slug (draf 404). Galeri foto.
SEO dasar per halaman. Tes draf tidak tampil, kategori menyaring.

## Task 7: Agenda, pengumuman, statistik, kontak, sitemap

Agenda mendatang/lampau, pengumuman aktif saja, statistik gabungan,
kontak + tautan peta. sitemap.xml hanya URL publik terbit, robots
melarang /admin, Open Graph dan canonical. Tes kedaluwarsa dan
sitemap tidak memuat draf/admin.

## Task 8: Pengerasan publik dan backup konten

Audit kebocoran data pribadi di semua halaman publik, XSS isi
artikel/pengumuman, foto konten di backup/restore dan update,
cache halaman publik yang aman di shared hosting bila perlu.
Tes regresi temuan. Perbaiki yang ditemukan.

## Task 9: Uji update, panduan, versi 0.3.0

Uji update dari v0.2.4 (migrasi + izin konten tersinkron + panel di
/admin + publik di akar), MariaDB bila tersedia. Panduan operator
bagian website publik dan panduan instalasi diperbarui. Versi 0.3.0
di semua tempat versi. Suite penuh + typecheck + build bersih.
