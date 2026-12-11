# Panduan Operator AwanDesa

Panduan tugas harian: data penduduk, keluarga, wilayah,
perangkat desa, layanan surat, statistik, website publik desa,
pengaduan warga, inventaris aset desa, import Excel, backup, dan
update.
Menu yang tampil mengikuti izin akun Anda; bila menu tidak ada,
akun Anda memang tidak diberi akses ke menu tersebut.

Nomor versi aplikasi terlihat di bagian bawah menu samping.
Sebutkan nomor ini bila meminta bantuan.

## Masuk dan keluar

Alamat aplikasi ada dua:

- **Website publik desa** di alamat utama domain, misalnya
  `https://domain-desa.example/`. Halaman ini terbuka untuk umum
  tanpa login: beranda, profil, artikel, galeri, agenda,
  pengumuman, statistik ringkas, dan kontak.
- **Panel operator** di `https://domain-desa.example/admin`.
  Di sinilah semua pekerjaan data dilakukan setelah masuk.
  Halaman masuk tetap di `https://domain-desa.example/login`.
  Tautan panel lama (misalnya `/penduduk`) otomatis dialihkan ke
  alamat barunya (`/admin/penduduk`), kecuali `/statistik` yang
  sekarang halaman statistik publik; statistik panel ada di menu
  **Statistik** di dalam panel.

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

1. Buka menu **Wilayah**. Menu ini mempunyai tiga tab:
   **Dusun**, **RW**, dan **RT**; tab RW dan RT tetap
   menampilkan dusun/RW induknya.
2. Tambah dusun, lalu RW di dalam dusun, lalu RT di dalam RW.
3. Wilayah yang sudah dipakai data penduduk tidak dapat dihapus;
   pindahkan dulu penduduknya bila memang harus dihapus.

## Penduduk

- **Tambah**: menu **Penduduk**, tombol tambah. NIK dan nomor KK
  harus angka sesuai KTP/KK. Foto boleh diunggah; foto disimpan
  privat dan hanya tampil untuk pengguna berizin lihat penduduk.
- **Ubah**: buka detail penduduk, lalu ubah. Perubahan identitas
  penting sebaiknya berdasarkan dokumen resmi warga.
- **Cari**: kotak pencarian menerima nama (boleh sebagian) atau
  NIK lengkap 16 digit. Nomor lengkap tidak tampil di alamat
  halaman; di atas daftar hanya muncul penanda pencarian nomor
  tersamar, misalnya "Hasil pencarian NIK 320101******0001",
  dengan tombol **Hapus pencarian nomor** untuk kembali ke daftar
  biasa. Pencarian nomor yang sudah kedaluwarsa menampilkan hasil
  kosong dan pesan cari ulang, bukan semua data: ketik ulang
  nomornya. Cara yang sama berlaku untuk nomor KK lengkap di menu
  Keluarga.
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
- Keluarga baru wajib lengkap sebelum dapat disimpan: kepala
  keluarga, wilayah (dusun, dan RW/RT bila dipilih berurutan), dan
  minimal kepala sebagai anggota. Kepala dipilih dari anggota yang
  dicentang. Nomor KK yang sudah dipakai keluarga lain ditolak.
- Keluarga lama dari versi awal yang belum berkepala atau
  berwilayah tetap dapat dibuka, tetapi simpan ubahan ditolak
  sampai dilengkapi lewat **Ubah**; peringatan pada formulir
  menunjukkan yang masih kurang.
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
- Perangkat yang tanggal selesai masa jabatannya sudah lewat
  ditandai **Masa jabatan lewat** di panel. Selama masa lewat, ia
  tidak tampil di Beranda dan Profil publik dan tidak dapat
  menjadi penandatangan surat, termasuk kepala desa pada sambutan
  publik. Status datanya tidak berubah sendiri: perpanjang tanggal
  selesai lewat **Ubah** bila masih bertugas, atau nonaktifkan
  datanya bila sudah berhenti.
- Foto perangkat disimpan privat sama seperti foto penduduk.

## Layanan surat

Menu **Layanan Surat** untuk menerbitkan surat keterangan dan
surat pengantar dari data penduduk. Delapan jenis baku tersedia
sejak aplikasi terpasang atau sesudah update: Surat Keterangan
Domisili, Surat Keterangan Tidak Mampu (SKTM), Surat Keterangan
Usaha, Surat Keterangan Kelahiran, Surat Keterangan Kematian,
Surat Pengantar Pindah, Surat Keterangan Belum Menikah, dan Surat
Keterangan Umum. Menu dan tombol yang tampil mengikuti izin akun:
melihat arsip, membuat surat, mengelola jenis/membatalkan surat,
dan ekspor adalah izin yang berbeda.

### Membuat dan mencetak surat

1. Buka menu **Layanan Surat**, klik **Buat Surat**, pilih jenis
   surat yang aktif.
2. Pilih warga dari data penduduk (cari nama, atau NIK persis 16
   digit). Warga yang sudah meninggal atau pindah hanya dapat
   dilayani jenis surat kematian atau pengantar pindah. Bila orang
   belum tercatat sebagai penduduk, pakai isian manual (nama wajib,
   NIK dan data lain bila ada); surat manual ditandai di arsip.
   Isian manual dengan NIK penduduk yang sudah tercatat aktif
   ditolak: pilih penduduk tercatatnya, jangan isi manual.
3. Isi keperluan, isian tambahan jenis itu (misalnya nama usaha
   untuk surat usaha, nama bayi untuk surat kelahiran), dan
   penandatangan: Kepala Desa, a.n. Kepala Desa oleh Sekretaris
   Desa, atau Plt. Kepala Desa dari perangkat desa aktif.
4. Periksa **Pratinjau** surat utuh (kop, isi, blok tanda tangan),
   lalu terbitkan. Tanggal surat terkunci tanggal hari terbit dan
   tidak dapat dimundurkan. Nomor surat terbit otomatis berurutan
   per kode klasifikasi dan mulai lagi dari awal tiap tahun; pola
   nomornya diatur di menu Pengaturan Desa. Kalimat pembuka surat
   mengikuti penandatangan yang dipilih (Kepala Desa, Sekretaris
   Desa atas nama Kepala Desa, atau Plt. Kepala Desa).
5. Cetak dari halaman cetak: pilih kertas **A4** atau **F4**, lalu
   **Cetak / Simpan PDF**. Menyimpan PDF memakai dialog cetak yang
   sama di browser; tidak ada berkas PDF yang dibuat server.
   Tanda tangan basah dan stempel fisik tetap dipakai seperti
   biasa. Tanggal dan judul halaman di tepi kertas adalah header
   dan footer bawaan dialog cetak browser, bukan isi surat dan
   tidak dapat dimatikan aplikasi: di dialog cetak buka **More
   settings** (Pengaturan lainnya), lalu hilangkan centang
   **Headers and footers** (Header dan footer) sebelum mencetak
   atau menyimpan PDF.

Di kaki surat tercetak kode QR verifikasi. Siapa pun yang memindai
QR membuka halaman publik yang menunjukkan nama desa, jenis surat,
nomor, tanggal terbit, nama warga, dan status terbit/dibatalkan,
tanpa NIK, alamat lengkap, atau tanggal lahir. Nama warga surat
manual tampil tersamar sebagian. Bila ada yang menanyakan keaslian
surat, arahkan ke QR tersebut.

### Arsip surat

- Arsip di menu **Layanan Surat** dapat dicari menurut nomor atau
  nama warga dan disaring menurut jenis, status, dan rentang
  tanggal.
- Detail surat menampilkan isi persis seperti saat terbit,
  walaupun data penduduk atau redaksi jenis berubah sesudahnya.
  Cetak ulang dari arsip memakai isi yang sama.
- Surat yang salah tidak dapat diubah isinya. **Batalkan** surat
  dari detailnya dengan alasan yang jelas, lalu buat surat baru
  bila perlu. Nomor surat yang dibatalkan tidak dipakai ulang,
  dan halaman verifikasi QR-nya menunjukkan status dibatalkan.
- **Ekspor CSV** daftar arsip hanya untuk akun berizin ekspor.
  Berkasnya berisi data layanan warga: simpan hanya di komputer
  kantor.
- Nomor surat lama yang terlanjur dobel dari versi awal aplikasi
  adalah arsip resmi dan tidak diubah atau dinomori ulang oleh
  sistem. Penerbitan berikutnya tetap berurutan unik per kode
  klasifikasi. Bila perlu, desa mencatat penjelasan nomor dobel
  lama itu secara manual di luar aplikasi.

### Mengelola jenis surat (izin ubah)

Tombol **Kelola Jenis Surat** untuk mengubah nama, kode
klasifikasi, redaksi, isian tambahan, dan status aktif jenis
surat, serta menambah jenis baru. Kode klasifikasi harus berupa
angka, misalnya 470 atau 474.1. Redaksi memakai penanda seperti
`{{nama}}`, `{{nik}}`, dan `{{keperluan}}` yang diganti data warga
saat surat dibuat; penanda yang tersedia ditampilkan pada formulir
jenis surat. Jenis yang tidak dipakai sebaiknya **dinonaktifkan**
saja agar tidak ditawarkan saat membuat surat. Jenis baku yang
dihapus permanen tidak akan muncul lagi sesudah update aplikasi,
dan perubahan redaksi desa tidak ditimpa update.

Surat Keterangan Kelahiran dan Surat Keterangan Kematian diisi
lengkap: hari dan tanggal (hari terisi otomatis dari tanggal),
jam, tempat, data bayi atau penyebab kematian, serta data pelapor
(nama, NIK 16 digit, tanggal lahir, pekerjaan, alamat, dan hubungan
dengan yang lahir/meninggal). Penghasilan per bulan pada SKTM dan
jumlah pengikut pada surat pindah ikut tercetak bila diisi. Saat
update, template baku lama yang belum lengkap dilengkapi ke isi
ini: nama, kode, status aktif, urutan, dan field buatan desa tidak
diubah; redaksi buatan desa tidak ditimpa, hanya disisipi penanda
isian baku yang belum ada.

## Cetak daftar

Menu **Penduduk**, **Keluarga**, **Perangkat Desa**, dan
**Pengaduan** mempunyai tombol **Cetak**. Hasilnya mengikuti
filter yang sedang aktif di daftar, berkop desa, dan dapat
dicetak di kertas **A4** atau **F4** (atau disimpan PDF lewat
dialog cetak yang sama). NIK dan nomor KK hanya tercetak
tersamar; daftar pengaduan tidak memuat nomor HP, isi
pengaduan, dan catatan internal.

## Statistik dan Beranda

Beranda menampilkan tanggal dan jam berjalan (WIB), ringkasan
desa bagi pengguna berizin statistik, dan statistik ringkas
tiap modul yang izin lihatnya dipegang akun. Menu **Statistik** menampilkan rincian kependudukan
(misalnya menurut dusun, jenis kelamin, dan kelompok umur) dari
data aktif saat ini. Angka berubah mengikuti data; bila angka
terlihat janggal, periksa dulu peristiwa dan status aktif warga
yang bersangkutan.

## Website publik (menu Konten)

Menu **Konten** di panel mengelola isi website publik desa.
Menu ini tampil untuk akun berizin konten; peran **Operator
Website** sudah berisi izin lihat, tambah, dan ubah konten.
Menghapus konten tetap wilayah admin. Apa pun yang diterbitkan
di sini dapat dilihat siapa pun di internet tanpa login, jadi
periksa isinya sebelum terbit dan jangan memuat data pribadi
warga (NIK, nomor KK, alamat lengkap, foto KTP/KK) pada artikel,
pengumuman, keterangan galeri, maupun foto yang diunggah.

Bagian-bagian menu Konten:

- **Artikel**: berita dan tulisan desa. Isi judul, kategori,
  ringkasan, isi artikel, dan foto sampul bila ada. Status
  **draf** tidak tampil publik; status **terbit** tampil sejak
  tanggal dan jam terbitnya, jadi tanggal mendatang berarti
  artikel terjadwal dan belum tampil sampai waktunya.
- **Kategori**: kategori artikel, dikelola dari tab **Kategori**
  pada menu Konten (bukan dari halaman artikel dan bukan menu
  Kategori Master penduduk). Menghapus kategori tidak menghapus
  artikelnya; artikelnya menjadi tanpa kategori. Menghapus
  kategori tetap wilayah admin.
- **Galeri**: foto kegiatan desa beserta keterangan dan urutan
  tampilnya. Foto yang diunggah di sini memang untuk publik.
- **Agenda**: kegiatan desa dengan waktu mulai, waktu selesai
  bila ada, lokasi, dan keterangan. Agenda yang sudah lewat
  tidak lagi ditonjolkan di beranda publik.
- **Pengumuman**: pemberitahuan untuk warga dengan masa tampil;
  pengumuman yang masa tampilnya berakhir tidak tampil publik.
  Kosongkan batas masa tampil bila pengumuman berlaku tanpa
  batas di sisi itu.
- **Sambutan & Sampul**: sambutan kepala desa dan foto sampul
  yang tampil di beranda publik.

Halaman publik lain terisi otomatis dari data panel dan tidak
perlu diisi tersendiri: **Profil** dari identitas desa dan
perangkat desa aktif, **Statistik** hanya angka gabungan
(jumlah penduduk, keluarga, dusun, dan rincian sejenis, tanpa
nama atau NIK warga), dan **Kontak** dari alamat, telepon,
email, serta jam layanan pada Pengaturan Desa. Setelah
menerbitkan atau mengubah konten, buka alamat publiknya untuk
memastikan tampilannya benar.

## Pengaduan warga (menu Pengaduan)

Warga dapat menyampaikan pengaduan lewat form publik
**Pengaduan** di website desa (menu Pengaduan, alamat
`/pengaduan`) tanpa login: nama, nomor HP, kategori
(Infrastruktur, Kebersihan, Keamanan, Pelayanan, Lainnya),
judul dan isi pengaduan, serta foto lampiran bila ada.
Pengaduan **tidak tampil di website**; nama dan nomor HP
pengadu hanya terlihat di panel oleh akun berizin pengaduan.
Foto lampiran disimpan privat dan hanya dapat dibuka dari
panel. Form dibatasi jumlah kirimannya per alamat internet
dan per nomor HP, dan memakai captcha bila Turnstile aktif
(lihat bagian captcha di bawah), untuk menahan kiriman spam.

Menu **Pengaduan** di panel tampil untuk akun berizin
pengaduan; peran **Operator Pengaduan** sudah berisi izin
lihat dan ubah. Angka pada menu menunjukkan jumlah pengaduan
berstatus **Baru** yang belum ditangani. Di menu ini:

- Daftar pengaduan dapat disaring menurut status, kategori,
  dan kata kunci (nama, judul, isi, atau nomor HP). Pengaduan
  baru tampil lebih dulu.
- Buka satu pengaduan untuk melihat isi lengkap, foto
  lampiran, serta nama dan nomor HP pengadu. Tombol
  **Telepon** dan **WhatsApp** menghubungi pengadu kembali;
  gunakan hanya untuk menindaklanjuti pengaduannya.
- Ubah status **Baru** menjadi **Diproses** saat mulai
  ditangani dan **Selesai** bila tuntas; status dapat
  dikembalikan bila ternyata belum selesai. Isi **catatan
  tindak lanjut** untuk catatan internal perangkat desa;
  catatan ini tidak pernah tampil ke warga atau publik.
- Setiap perubahan status dan catatan tercatat di audit log.

Data pengadu adalah data pribadi: jangan menyalin nama atau
nomor HP pengadu ke grup chat umum, dan jangan memberi peran
Operator Pengaduan kepada akun yang tidak bertugas menangani
pengaduan. Pengaduan tidak dapat dihapus dari panel; yang
sudah tuntas cukup ditandai Selesai agar riwayatnya utuh.
Pengaduan beserta foto lampirannya ikut backup dan restore,
dan aman dari update aplikasi.

## Inventaris aset desa (menu Inventaris)

Menu **Inventaris** mencatat aset milik desa dengan kategori
golongan aset tetap resmi: **Tanah**, **Peralatan dan Mesin**,
**Gedung dan Bangunan**, **Jalan, Irigasi dan Jaringan**,
**Aset Tetap Lainnya**, dan **Konstruksi dalam Pengerjaan**.
Tiap aset juga dipilih pencatatannya: **Satuan** berarti satu
data satu barang dengan kode inventaris sendiri (3 laptop = 3
data; elektronik, kendaraan, dan mesin bernomor seri selalu
satuan), sedangkan **Massal** hanya untuk barang semerk tanpa
nomor seri seperti kursi atau meja, boleh satu data dengan
jumlah banyak, nilai perolehan adalah totalnya dan nilai per
unit ditampilkan di detail. Tanah, Gedung dan Bangunan, Jalan,
Irigasi dan Jaringan, serta Konstruksi dalam Pengerjaan selalu
satuan, jadi jumlahnya harus 1. Pencatatan massal hanya tersedia
pada Peralatan dan Mesin dan Aset Tetap Lainnya. Inventaris **hanya ada di
panel** dan tidak tampil di website publik sama sekali, termasuk
nilai asetnya; jangan menyalin daftar atau nilai aset ke grup
chat umum. Menu ini tampil untuk akun berizin inventaris; peran
**Operator Inventaris** sudah berisi izin lihat, tambah, ubah, dan
ekspor. Di HP menu ini ada di lembar **Lainnya** navigasi bawah.
Menghapus aset secara permanen tetap wilayah admin. Tombol **Label QR** mencetak label tempel berisi QR, kode, nama barang, dan nama desa, per barang dari detail atau banyak sekaligus dari daftar hasil saring; memindai QR membuka detail di panel dan tetap wajib login berizin, nilai aset tidak ada di label. Barang massal satu label kelompok.

- Ringkasan di atas daftar adalah statistik jumlah saja: total
  aset tercatat dan total unit aset aktif, beserta rincian jumlah
  per kategori dan per kondisi (Baik, Rusak ringan, Rusak berat),
  tanpa nominal rupiah. Nilai perolehan tampil di detail aset,
  ekspor CSV, dan cetak laporan.
- Daftar dapat dicari menurut kode atau nama, dan disaring
  menurut kategori, kondisi, lokasi, dan status dalam satu baris
  filter langsung: hasil berubah saat mengetik atau memilih,
  tanpa tombol terapkan, dan tombol **Reset** kecil muncul bila
  filter aktif. Pola filter yang sama berlaku di daftar
  Penduduk, Keluarga, Perangkat, Surat, Pengaduan, dan Log
  Aktivitas. Urutan dapat dipilih: terbaru dicatat, kode aset,
  atau nama aset.
- **Tambah Aset** mengisi kode aset (wajib dan unik, misalnya
  `AST-001`; huruf besar/kecil dianggap sama), nama, kategori,
  pencatatan satuan/massal, jumlah dan satuan (misalnya unit,
  bidang, atau set), kondisi,
  serta bila ada lokasi, penanggung jawab, tahun dan sumber
  perolehan (misalnya APBDes, hibah, atau bantuan kabupaten),
  nilai perolehan dalam rupiah (isi 0 bila tidak diketahui),
  keterangan, dan foto aset. Foto disimpan privat, hanya dapat
  dibuka dari panel, dan data lokasi foto (EXIF) dibuang saat
  diunggah.
- Buka satu aset untuk melihat detail dan fotonya, lalu **Ubah**
  bila ada perubahan, misalnya kondisi atau penanggung jawab.
- Warga yang meminjam aset dicatat dari detail aset lewat
  **Pinjamkan**: nama peminjam, nomor HP bila ada, jumlah,
  tanggal pinjam, tanggal rencana kembali, dan keperluan. Aset
  satuan hanya dapat dipinjam satu unit dan tidak dapat dipinjam
  lagi sebelum kembali; aset massal tidak dapat dipinjam
  melebihi jumlah yang tersedia. Aset yang sedang dipinjam
  berstatus **Dipinjam** di daftar (dapat disaring lewat status
  Dipinjam), ringkasan menampilkan jumlah sedang dipinjam, dan
  yang melewati rencana kembali ditandai **Terlambat**. Saat
  barang kembali, catat lewat **Kembalikan** di riwayat
  peminjaman pada detail aset beserta tanggal dan kondisi saat
  kembali; riwayat pinjamnya tetap tersimpan.
- Aset yang sudah tidak ada atau tidak layak pakai jangan
  dihapus begitu saja: gunakan **Hapuskan Aset** dengan alasan
  dan tanggal penghapusan. Aset itu keluar dari daftar dan
  ringkasan aktif, tetapi catatannya tetap tersimpan untuk
  audit dan dapat dilihat lagi lewat saring status
  **Dihapuskan**. Bila penghapusan itu keliru, buka detail aset
  berstatus Dihapuskan lalu klik **Pulihkan Aset** dan konfirmasi:
  aset kembali ke daftar aktif, sedangkan alasan dan tanggal
  penghapusan lama tetap tercatat di riwayat aktivitas. Aset yang
  sedang dipinjam tidak dapat dihapuskan. **Hapus permanen** hanya
  untuk catatan yang memang keliru, berizin hapus (admin), wajib
  melewati **Hapuskan Aset** beralasan lebih dulu, dan tercatat di
  audit log.
- **Ekspor CSV** mengunduh daftar sesuai saring yang sedang
  aktif, dan **Cetak** mencetak laporan aset aktif
  sesuai saring dengan kop desa, total nilai, dan ruang tanda
  tangan (PDF lewat dialog cetak browser). Keduanya tercatat di
  audit log.

Inventaris beserta foto aset dan riwayat peminjamannya ikut
backup dan restore, dan aman dari update aplikasi.

## Pengaturan desa

Menu **Pengaturan Desa** mempunyai empat tab: **Identitas**,
**Kop Surat**, **Keamanan** (captcha), dan **Publik** (jam
layanan dan website). Isian berpindah tab tidak hilang; titik
kuning pada tab berarti ada draf belum disimpan, titik merah
berarti ada galat yang harus diperbaiki di tab itu. Galat isian
tampil langsung di bawah kolomnya sebelum disimpan, dan bila
galatnya ada di tab lain, peringatan di atas formulir menyebut
tab tersebut: buka tab itu, perbaiki kolom bergalat, lalu simpan.
Isian lain yang sudah diketik tidak hilang karena galat ini. Menu ini
berisi identitas desa: nama, kecamatan,
kabupaten/kota, provinsi, kode wilayah, alamat, kode pos, telepon,
email, jam layanan kantor desa, website, nama kepala desa, dan
logo. Jam layanan teks bebas singkat, misalnya
"Senin-Jumat, 08.00-15.00 WIB", dan tampil pada halaman Kontak
website publik; kosongkan bila tidak ingin ditampilkan. Logo
berformat PNG, JPG, atau WebP. Di menu yang sama diatur kode desa singkat dan
pola nomor surat untuk layanan surat, misalnya pola bawaan
`{kode}/{nomor_urut}/{kode_desa}/{bulan_romawi}/{tahun}` yang
menghasilkan nomor seperti `470/001/Ds-Persemakmura/XII/2026`.
Identitas ini tampil pada kop surat, jadi periksa ejaannya sebelum
surat pertama diterbitkan. Simpan setelah mengubah; draf isian
yang belum tersimpan tidak menimpa data server yang lebih baru.

### Captcha Turnstile (opsional)

Di menu yang sama ada kolom **site key** dan **secret key**
captcha Cloudflare Turnstile. Captcha ini opsional: kosongkan
keduanya bila tidak dipakai, dan halaman login serta form
pengaduan berjalan seperti biasa (batas percobaan login dan
batas kirim pengaduan tetap berlaku). Bila keduanya diisi,
halaman login dan form pengaduan menampilkan kotak captcha
dan kiriman tanpa captcha yang lolos ditolak. Kunci didapat
dari dashboard Cloudflare Turnstile; daftarkan domain desa
sebagai hostname widgetnya. Secret key tidak pernah ditampilkan
kembali di layar sesudah disimpan; untuk menggantinya isi
secret baru, dan untuk mematikan captcha kosongkan kedua
kolom lalu simpan. Bila jaringan ke Cloudflare sedang
bermasalah, login dan pengaduan ditolak sementara dengan pesan
coba lagi; captcha tidak diam-diam dilewati.

Kunci yang baru diisi atau diubah **diperiksa dulu ke
Cloudflare sebelum disimpan**. Bila secret key tidak valid
(misalnya salah ketik atau tertukar dengan site key), simpan
ditolak dengan pesan yang jelas dan kunci lama tidak berubah,
jadi admin tidak terkunci di luar oleh captcha yang tidak akan
pernah lolos. Bila server tidak dapat menghubungi Cloudflare
saat menyimpan, pengaturan lain tetap tersimpan tetapi kunci
captcha tidak diubah dan muncul peringatan; coba simpan kunci
captcha lagi nanti. Mematikan captcha (mengosongkan kedua
kolom) selalu bisa, termasuk saat jaringan bermasalah.

Penting soal pindah server dan restore: secret key tersimpan
**terenkripsi dengan kunci aplikasi (APP_KEY) server ini**.
Backup tidak memuat `.env`, jadi bila backup direstore ke
server lain yang APP_KEY-nya berbeda, secret lama tidak dapat
dibaca dan captcha menolak login maupun pengaduan sampai
secret diisi ulang di Pengaturan Desa. Agar tidak terkunci di
luar: sebelum pindah server atau restore ke server lain,
kosongkan dulu kedua kunci Turnstile (atau samakan APP_KEY
server tujuan dengan server asal), lalu isi kembali secret
key sesudah restore selesai dan admin dapat masuk.

#### Terkunci captcha: pemulihan darurat lewat phpMyAdmin

Bila admin tetap tidak bisa masuk karena captcha (misalnya
kunci terlanjur salah dari versi lama, secret dicabut di
dashboard Cloudflare, atau APP_KEY berubah sesudah restore),
captcha dapat dimatikan langsung dari database hosting:

1. Masuk cPanel/DirectAdmin hosting, buka **phpMyAdmin**, lalu
   pilih database AwanDesa (nama database ada di berkas `.env`
   pada `DB_DATABASE`, dapat dilihat lewat File Manager).
2. Buka tabel **`pengaturan_desa`** (isinya hanya satu baris),
   klik **Edit** pada baris itu.
3. Kosongkan kolom **`turnstile_site_key`** dan
   **`turnstile_secret_key`** (hapus isinya; bila ada pilihan
   NULL, centang NULL), lalu klik **Go**/Simpan.
4. Buka halaman login lagi: kotak captcha sudah hilang dan
   admin dapat masuk seperti biasa. Sesudah masuk, isi kembali
   pasangan kunci yang benar di menu Pengaturan Desa bila
   captcha masih ingin dipakai.

Cara yang sama lewat tab **SQL** phpMyAdmin, jalankan perintah
ini satu kali:

```sql
UPDATE pengaturan_desa
SET turnstile_site_key = NULL, turnstile_secret_key = NULL;
```

Jangan mengubah kolom lain di tabel itu. Bila phpMyAdmin tidak
tersedia, minta penyedia hosting menjalankan perintah SQL di
atas pada database AwanDesa.

## Kategori master

Menu **Kategori Master** (izin pengaturan) mempunyai tab per
kelompok kategori dan berisi pilihan kategori
data penduduk per jenis: agama, pendidikan, pekerjaan, status
perkawinan, hubungan keluarga, golongan darah, disabilitas, dan
status domisili. Tambah atau ubah nama/urutan sesuai kebutuhan desa.
Kategori yang sudah dipakai penduduk tidak dapat dihapus permanen;
**nonaktifkan** saja agar tidak lagi ditawarkan pada formulir dan
import, sementara data lama dan statistik tetap utuh. Kategori
nonaktif dapat diaktifkan kembali.

## Akun pengguna (admin)

Menu **Akun Pengguna** hanya untuk admin, dengan tab
**Daftar Akun**, **Peran & Izin** (ringkasan paket peran
dan katalog izin), dan **Aplikasi HP**.

Tab **Aplikasi HP** menghubungkan aplikasi Android AwanDesa
perangkat desa ke alamat desa ini: pindai QR **Hubungkan
Aplikasi HP** dari aplikasi (QR hanya berisi alamat desa,
bukan kata sandi), atau ketik alamatnya manual. Setiap HP
yang masuk tercatat sebagai perangkat terhubung; bila HP
hilang atau petugas berhenti, tekan **Putus** pada perangkat
itu agar aksesnya langsung berhenti. Menu yang tampil di
aplikasi mengikuti peran dan izin akun yang masuk; backup,
log aktivitas, update, dan pengaturan akun tetap hanya di
panel web.

- Buat akun per operator dengan peran secukupnya:
  **Operator Kependudukan** untuk data penduduk/keluarga/import,
  **Operator Surat** untuk layanan surat, **Operator Website**
  untuk menu Konten website publik, **Operator Pengaduan**
  untuk menangani pengaduan warga, **Operator Inventaris** untuk
  mencatat aset desa, peran lain sesuai tugasnya.
  Data pengadu (nama dan nomor HP) dan nilai aset sensitif, jadi
  peran Operator Pengaduan dan Operator Inventaris hanya untuk
  petugas yang memang bertugas itu; peran lama tidak otomatis
  mendapat akses tersebut.
  Izin hapus data kependudukan, hapus konten, hapus permanen
  aset, backup, dan update sengaja tidak termasuk paket operator.
- Nonaktifkan atau reset kata sandi akun operator yang berhenti
  bertugas pada hari yang sama.
- Aksi sensitif (unduh backup, restore, update) meminta
  konfirmasi kata sandi ulang. Ini normal, bukan galat.

## Backup dan restore (admin)

- Menu **Backup & Restore** mempunyai dua tab: tab **Backup**
  untuk membuat, mengunduh, dan menghapus backup di server, dan
  tab **Restore** untuk memulihkan dari paket backup. Buat backup
  dengan kata sandi
  backup, tunggu proses per potongan selesai, lalu unduh
  berkasnya dan simpan di luar server (misalnya hard disk kantor
  dan penyimpanan awan desa). Backup tanpa kata sandinya tidak
  dapat dibuka kembali.
- Buat backup sebelum import besar, sebelum update aplikasi, dan
  berkala (misalnya tiap pekan).
- Restore dan update wajib memakai **backup pengaman** berumur
  maksimal 24 jam. Buat di tab **Backup** dengan jenis
  **pengaman**, lalu pilih backup itu pada formulir restore atau
  update. Backup pengaman yang sudah lebih dari 24 jam, atau yang
  umurnya tidak diketahui, tampil nonaktif dan tidak dapat
  dipilih: buat backup pengaman baru, jangan memaksakan yang lama.
- Restore menimpa data saat ini dengan isi backup. Hanya lakukan
  bila memang perlu, setelah membuat backup pengaman kondisi
  terbaru, dan pastikan tidak ada operator lain yang sedang
  bekerja. Paket dari versi aplikasi yang lebih baru ditolak.
- Backup memuat seluruh database dan berkas unggahan, termasuk
  pengaduan warga beserta foto lampiran privatnya, inventaris
  aset desa beserta foto aset privatnya, dan konten
  website. Backup tidak memuat `.env` dan tidak memuat sesi
  login HP aplikasi Android; restore juga mencabut semua sesi
  panel dan akses HP yang sedang terhubung, jadi perangkat
  desa masuk ulang sesudahnya. Bila restore dilakukan ke
  server dengan APP_KEY berbeda, secret Turnstile harus diisi
  ulang (lihat bagian captcha Turnstile).

## Update aplikasi (admin)

1. Buat backup pengaman (jenis pengaman, berumur maksimal 24 jam)
   dan unduh backup terbaru lebih dulu.
2. Menu **Update Aplikasi**, unggah paket update resmi dari
   pemelihara rilis. Paket wajib bertanda tangan sah dan
   versinya harus lebih baru; paket lain ditolak.
3. Ikuti proses sampai selesai, jangan menutup halaman.
4. Setelah selesai, periksa nomor versi di menu samping berubah
   dan halaman utama tampil normal. Data penduduk dan pengaturan
   lama tetap utuh; fitur baru dari versi tersebut langsung
   tersedia tanpa pemasangan ulang. Pada update ke versi 0.3.0
   misalnya, alamat utama domain menjadi website publik desa,
   panel operator pindah ke `/admin` (tautan lama dialihkan
   otomatis), dan menu **Konten** muncul untuk akun berizin
   konten; beri peran **Operator Website** kepada operator yang
   mengelola website. Sambutan, foto sampul, dan jam layanan
   mulai kosong dan diisi dari menu Konten serta Pengaturan Desa.
   Pada update ke versi 0.4.0, menu **Pengaduan** muncul untuk
   admin dan form pengaduan warga tampil di website publik;
   beri peran **Operator Pengaduan** kepada petugas yang
   menangani pengaduan (akun peran lama tidak otomatis dapat
   melihat data pengadu). Captcha Turnstile mulai mati dan
   hanya aktif bila admin mengisi site key dan secret key di
   Pengaturan Desa. Pada update ke versi 0.5.0, menu
   **Inventaris** muncul untuk admin dengan daftar aset yang
   masih kosong; beri peran **Operator Inventaris** kepada
   petugas pencatat aset desa (akun peran lama tidak otomatis
   dapat melihat inventaris dan nilai aset). Inventaris tidak
   tampil di website publik. Pada update ke versi 0.8.2, template
   surat baku lama yang belum lengkap dilengkapi otomatis (redaksi
   buatan desa tidak ditimpa), keluarga lama yang belum lengkap
   tetap dapat dibuka untuk dilengkapi, dan nomor surat lama yang
   terlanjur dobel tetap utuh sebagai arsip. Pada update ke versi
   0.8.3, baris penghasilan SKTM dan jumlah pengikut surat pindah
   tampil di redaksi template; keduanya tetap boleh dikosongkan
   dan barisnya tidak tercetak bila kosong. Pada update ke versi
   0.8.4, isi surat cetak rata kiri alami dengan jarak kata normal
   dan kolom label, titik dua, serta nilai yang sejajar. Pada
   update ke versi 0.9.0, API aplikasi Android perangkat desa
   tersedia di alamat desa yang sama dan tab **Aplikasi HP**
   muncul di menu Akun Pengguna; data lama tidak berubah dan
   tidak ada akun yang otomatis terhubung ke HP mana pun.

Jangan mengekstrak zip rilis menimpa folder aplikasi yang sedang
berjalan sebagai cara update; gunakan menu update agar data dan
konfigurasi tidak tertimpa.

## Log Aktivitas (admin)

Menu **Log Aktivitas** menunjukkan siapa melakukan apa di panel,
satu baris bahasa sederhana per kejadian. Catatan ini hanya dapat
dibaca, tidak dapat diubah atau dihapus dari panel. Kotak
pencarian menerima kata dari kalimat yang tampil, misalnya nama
warga, nama aset, atau kata seperti "menghapus" dan "memulihkan",
dan dapat digabung dengan saring pengguna, bagian, dan rentang
tanggal. Bila kata pencarian terlalu banyak, halaman memberi tahu
kata yang tidak dipakai: persempit dengan kata yang paling khas
atau saring tanggalnya. Percobaan update yang gagal tercatat
sebagai gagal beserta alasannya, bukan sebagai berhasil.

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
