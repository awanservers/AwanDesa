# Desain AwanDesa Fase 3 Bagian Pertama: Website Publik Desa

Tanggal: 2026-12-09
Status: disetujui pengguna 2026-12-09
Dasar: desain fase 1 (website publik Blade) dan keputusan pengguna
2026-12-09 malam.

## 1. Keputusan pengguna

- Website publik di alamat utama (`/`), panel admin pindah ke
  `/admin`. Login sama. Tautan panel lama dialihkan sebisa mungkin.
- Tampilan publik terang bersih dengan aksen warna identitas desa.
  Panel tetap deep navy light/dark seperti sekarang.
- Fase 3 dipecah: bagian pertama website publik. APBDes, bantuan,
  pengaduan, permohonan surat online, dan inventaris menyusul.

## 2. Tujuan

Warga dan tamu membuka alamat desa dan langsung melihat wajah desa:
nama dan logo, sambutan kepala desa, statistik ringkas, artikel
terbaru, agenda, pengumuman, dan galeri. Operator mengelola semua
konten itu dari menu Konten di panel tanpa menyentuh berkas.

Keberhasilan terukur: beranda publik tampil tanpa login di HP dan
desktop, artikel terbit tampil dan draf tidak, panel tetap bekerja
penuh di `/admin`, dan tidak ada data pribadi warga yang bocor ke
halaman publik.

## 3. Bukan tujuan

- APBDes/transparansi anggaran, program bantuan, pengaduan warga,
  permohonan surat online dan akun warga, inventaris aset.
- Komentar artikel, langganan email, multi-bahasa.
- Editor HTML bebas; isi artikel teks dengan paragraf dan penekanan
  sederhana yang aman dari XSS tersimpan.

## 4. Halaman publik (Blade, ringan, SEO)

- `/` beranda: identitas desa, foto sampul, sambutan kepala desa,
  statistik ringkas gabungan, artikel terbaru, agenda terdekat,
  pengumuman aktif, galeri pilihan.
- `/profil` profil desa dan perangkat desa aktif (nama, jabatan,
  foto bila ada; tanpa NIK/telepon pribadi).
- `/artikel` daftar berkategori + `/artikel/{slug}` detail.
- `/galeri` foto kegiatan.
- `/agenda` agenda mendatang dan lampau.
- `/pengumuman` pengumuman aktif.
- `/statistik` angka gabungan penduduk (total, per dusun, jenis
  kelamin, kelompok umur); tidak ada baris per warga.
- `/kontak` alamat, telepon, email, jam layanan, tautan peta dari
  alamat (tanpa kunci API).
- SEO: title/description per halaman, Open Graph, canonical,
  sitemap.xml, robots mengizinkan publik dan melarang /admin.
- Antislop DURING: terang bersih, satu aksen warna desa, dial
  ENERGY 1 / RHYTHM 2 / MOTION 1, tanpa gradien generik, tanpa
  kartu seragam tanpa hierarki, keadaan kosong jujur di tiap bagian.

## 5. Menu Konten di panel

- Artikel: judul, slug otomatis, kategori, ringkasan, isi, foto
  sampul, status draf/terbit, tanggal terbit.
- Kategori artikel: nama, slug.
- Galeri: foto, keterangan, urutan tampil.
- Agenda: judul, waktu mulai/selesai, lokasi, keterangan.
- Pengumuman: judul, isi, masa tampil (mulai/berakhir).
- Sambutan kepala desa dan foto sampul beranda di pengaturan konten.
- Izin baru modul `konten` (lihat/tambah/ubah/hapus) di katalog izin,
  paket peran operator konten; admin tetap penuh. Izin baru harus
  tersinkron saat update dari v0.2.4 (seeder tidak jalan saat update,
  pakai mekanisme sinkronisasi yang ada).

## 6. Keamanan dan privasi

- Draf dan pengumuman kedaluwarsa tidak tampil publik, termasuk
  lewat URL langsung dan sitemap.
- Foto unggahan: validasi tipe/ukuran, disimpan dengan nama acak,
  di-encode ulang sehingga EXIF (termasuk lokasi) hilang, disajikan
  dari folder publik khusus konten. Foto penduduk tetap privat.
- Isi artikel di-escape; penekanan sederhana dirender dari penanda
  aman, bukan HTML mentah dari operator.
- Statistik publik hanya agregat; tidak ada NIK, KK, nama warga,
  alamat per warga, atau tanggal lahir di halaman publik mana pun.
- Rute panel lama (mis. `/penduduk`, `/surat`) mengalihkan ke
  padanannya di `/admin/...` agar bookmark operator tidak putus;
  `/login` dan `/verifikasi/{kode}` tetap di tempatnya.

## 7. Data

Tabel baru: `kategori_artikel`, `artikel`, `galeri`, `agenda`,
`pengumuman`. Kolom sambutan dan foto sampul pada pengaturan desa
atau tabel pengaturan konten. Migrasi aman MySQL/MariaDB: jangan
melepas index penopang FK (pelajaran v0.2.2), semua FK punya index
sendiri. Backup/restore mencakup tabel dan foto konten.

## 8. Uji

- Tes rute: publik tanpa login, panel di /admin butuh login,
  redirect rute lama, draf 404 publik.
- Tes privasi: halaman publik tidak memuat NIK/nama warga dummy.
- Tes unggah: berkas bukan gambar ditolak, EXIF hilang.
- Uji update dari v0.2.4 termasuk migrasi di MariaDB bila tersedia.
- Suite penuh, typecheck, build bersih. Versi naik 0.3.0.
