# Panduan Operator AwanDesa

Panduan tugas harian fase 1: data penduduk, keluarga, wilayah,
perangkat desa, statistik, import Excel, backup, dan update.
Menu yang tampil mengikuti izin akun Anda; bila menu tidak ada,
akun Anda memang tidak diberi akses ke menu tersebut.

Nomor versi aplikasi terlihat di bagian bawah menu samping.
Sebutkan nomor ini bila meminta bantuan.

## Masuk dan keluar

- Masuk memakai username dan kata sandi dari admin. Jangan
  memakai akun bersama; tiap operator punya akun sendiri agar
  riwayat perubahan tercatat atas nama yang benar.
- Selalu klik **Keluar** setelah selesai, terutama di komputer
  bersama kantor desa.
- Tema terang/gelap diganti lewat tombol tema di bilah atas dan
  tersimpan pada akun Anda.

## Wilayah: dusun, RW, RT

Urutan pengisian awal yang disarankan: wilayah dulu, baru
penduduk, agar pilihan dusun/RW/RT sudah tersedia pada form
penduduk.

1. Buka menu **Wilayah**.
2. Tambah dusun, lalu RW di dalam dusun, lalu RT di dalam RW.
3. Wilayah yang sudah dipakai data penduduk tidak dapat dihapus;
   pindahkan dulu penduduknya bila memang harus dihapus.

## Penduduk

- **Tambah**: menu **Penduduk**, tombol tambah. NIK dan nomor KK
  harus angka sesuai KTP/KK. Foto boleh diunggah; foto disimpan
  privat dan hanya tampil untuk pengguna berizin lihat penduduk.
- **Ubah**: buka detail penduduk, lalu ubah. Perubahan identitas
  penting sebaiknya berdasarkan dokumen resmi warga.
- **Cari**: kotak pencarian menerima nama, NIK, atau nomor KK.
- **Ekspor**: tombol ekspor mengunduh data penduduk ke Excel.
  Berkas ekspor berisi data pribadi warga: simpan hanya di
  komputer kantor dan jangan kirim lewat grup chat umum.
- **Hapus**: hanya peran tertentu yang dapat menghapus. Untuk
  warga yang meninggal atau pindah, jangan dihapus; catat
  peristiwanya (bagian berikutnya) agar riwayat tetap ada.

## Peristiwa penduduk

Status aktif warga hanya berubah lewat peristiwa, bukan diubah
langsung pada form penduduk.

1. Buka detail penduduk, bagian **Peristiwa**.
2. Catat peristiwa lahir, meninggal, pindah keluar, atau pindah
   datang beserta tanggal dan keterangannya.
3. Salah catat dapat dikoreksi dari riwayat peristiwa yang sama.
   Koreksi tercatat, bukan menghapus jejak.

Warga yang sudah tidak aktif tidak muncul pada pilihan kepala
keluarga dan perangkat desa.

## Keluarga

- Menu **Keluarga** mengelompokkan penduduk berdasarkan nomor KK.
- Satu keluarga punya satu kepala keluarga dari anggota aktifnya.
- Anggota ditambah dari penduduk yang sudah terdaftar. Bila orang
  belum ada di data penduduk, daftarkan dulu di menu Penduduk.
- Kepala keluarga yang meninggal atau pindah harus diganti dulu
  sebelum peristiwanya dicatat, agar keluarga tidak kehilangan
  kepala.

## Import Excel penduduk

Cara tercepat mengisi data awal dari berkas Excel desa.

1. Menu **Penduduk**, lalu **Import**, unduh **template resmi**.
   Selalu mulai dari template ini; jangan mengubah nama kolomnya.
2. Isi data mengikuti contoh dan keterangan pada template.
   Data wilayah (dusun/RW/RT) yang disebut di berkas harus sudah
   dibuat di menu Wilayah, atau sesuaikan dengan petunjuk pada
   halaman import.
3. Unggah berkas, periksa pratinjau dan daftar galat per baris.
   Perbaiki baris yang galat di Excel, lalu unggah ulang. Data
   belum masuk sebelum Anda menjalankan import dari pratinjau.
4. Jalankan import dan tunggu sampai selesai. Jangan menutup
   halaman selama proses berjalan.
5. Periksa hasilnya di menu Penduduk dan Statistik. Bila hasil
   jauh dari perkiraan, berhenti dan hubungi admin sebelum
   import ulang agar data tidak ganda.

## Perangkat desa

- Menu **Perangkat Desa** mencatat jabatan, nama pejabat, dan
  masa tugas. Pejabat dapat ditautkan ke data penduduk.
- Hanya ada satu kepala desa aktif pada satu waktu. Mengganti
  kepala desa berarti mengakhiri masa tugas lama lalu menambah
  yang baru, bukan menimpa catatan lama.
- Foto perangkat disimpan privat sama seperti foto penduduk.

## Statistik dan Beranda

Beranda menampilkan ringkasan desa bagi pengguna berizin
statistik. Menu **Statistik** menampilkan rincian kependudukan
(misalnya menurut dusun, jenis kelamin, dan kelompok umur) dari
data aktif saat ini. Angka berubah mengikuti data; bila angka
terlihat janggal, periksa dulu peristiwa dan status aktif warga
yang bersangkutan.

## Pengaturan desa

Menu **Pengaturan Desa** berisi identitas desa: nama, kecamatan,
kabupaten/kota, provinsi, kode wilayah, alamat, telepon, email,
website, nama kepala desa, dan logo. Logo berformat PNG, JPG,
atau WebP. Simpan setelah mengubah; draf isian yang belum
tersimpan tidak menimpa data server yang lebih baru.

## Kategori master

Menu **Kategori Master** (izin pengaturan) berisi pilihan kategori
data penduduk per jenis: agama, pendidikan, pekerjaan, status
perkawinan, hubungan keluarga, golongan darah, disabilitas, dan
status domisili. Tambah atau ubah nama/urutan sesuai kebutuhan desa.
Kategori yang sudah dipakai penduduk tidak dapat dihapus permanen;
**nonaktifkan** saja agar tidak lagi ditawarkan pada formulir dan
import, sementara data lama dan statistik tetap utuh. Kategori
nonaktif dapat diaktifkan kembali.

## Akun pengguna (admin)

Menu **Akun Pengguna** hanya untuk admin.

- Buat akun per operator dengan peran secukupnya:
  **Operator Kependudukan** untuk data penduduk/keluarga/import,
  peran lain sesuai tugasnya. Izin hapus data kependudukan,
  backup, dan update sengaja tidak termasuk paket operator.
- Nonaktifkan atau reset kata sandi akun operator yang berhenti
  bertugas pada hari yang sama.
- Aksi sensitif (unduh backup, restore, update) meminta
  konfirmasi kata sandi ulang. Ini normal, bukan galat.

## Backup dan restore (admin)

- Menu **Backup & Restore**: buat backup dengan kata sandi
  backup, tunggu proses per potongan selesai, lalu unduh
  berkasnya dan simpan di luar server (misalnya hard disk kantor
  dan penyimpanan awan desa). Backup tanpa kata sandinya tidak
  dapat dibuka kembali.
- Buat backup sebelum import besar, sebelum update aplikasi, dan
  berkala (misalnya tiap pekan).
- Restore menimpa data saat ini dengan isi backup. Hanya lakukan
  bila memang perlu, setelah membuat backup kondisi terbaru,
  dan pastikan tidak ada operator lain yang sedang bekerja.
  Paket dari versi aplikasi yang lebih baru ditolak.

## Update aplikasi (admin)

1. Buat dan unduh backup terbaru lebih dulu.
2. Menu **Update Aplikasi**, unggah paket update resmi dari
   pemelihara rilis. Paket wajib bertanda tangan sah dan
   versinya harus lebih baru; paket lain ditolak.
3. Ikuti proses sampai selesai, jangan menutup halaman.
4. Setelah selesai, periksa nomor versi di menu samping berubah
   dan halaman utama tampil normal.

Jangan mengekstrak zip rilis menimpa folder aplikasi yang sedang
berjalan sebagai cara update; gunakan menu update agar data dan
konfigurasi tidak tertimpa.

## Lupa kata sandi

- Operator: minta admin mereset kata sandi lewat menu Akun
  Pengguna.
- Admin satu-satunya lupa kata sandi: pemulihan memakai berkas
  token sekali pakai. Buat berkas `storage/app/pemulihan-admin.txt`
  lewat File Manager hosting, isi teks acak minimal 32 karakter,
  lalu buka `https://domain-desa.example/pemulihan-admin` dan
  ikuti petunjuknya. Berkas token terhapus otomatis setelah
  pemulihan berhasil. Tanpa berkas itu halaman pemulihan tidak
  aktif (404), dan memang harus begitu.

## Keamanan data warga

- Data penduduk adalah data pribadi. Batasi ekspor, jangan
  memotret layar berisi NIK untuk dibagikan, dan kunci komputer
  saat meninggalkan meja.
- Kata sandi tidak pernah diminta lewat chat atau telepon oleh
  siapa pun, termasuk yang mengaku pemelihara aplikasi.
- Bila menemukan akun tidak dikenal atau data berubah tanpa
  sebab jelas, segera beri tahu admin dan buat backup kondisi
  saat itu juga sebelum mengubah apa pun.
