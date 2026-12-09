# Desain AwanDesa Fase 2: Layanan Surat Operator

Tanggal: 2026-12-09
Status: menunggu persetujuan pengguna
Dasar: `2026-12-09-sid-desa-design.md` bagian Fase 2, dipersempit atas
keputusan pengguna 2026-12-09.

## 1. Keputusan pengguna

- Fase 2 hanya surat yang dibuat operator/admin di kantor desa.
  Permohonan online warga ditunda ke fase 3 bersama website publik dan
  akun/PIN warga.
- Penandatangan dapat kepala desa, atau a.n. Kepala Desa oleh
  Sekretaris Desa, atau Plt. Kepala Desa; pilihan per surat dari
  perangkat desa aktif, nama dan jabatan ikut snapshot.
- Surat boleh untuk orang yang belum tercatat sebagai penduduk dengan
  isian manual (nama, NIK bila ada, tempat/tanggal lahir, alamat);
  arsip menandai sumber manual.
- Tanggal surat dikunci tanggal terbit hari ini, tidak dapat dipilih
  atau dimundurkan.
- Hasil surat dicetak dari browser (tampilan kertas A4) dan operator
  dapat menyimpan PDF dari dialog cetak yang sama. PDF tidak dibuat di
  server, demi ringan di shared hosting.
- Dua bug fase 1 diperbaiki di awal fase 2:
  1. Pesan validasi tampil mentah (`validation.min.string`) pada
     installer; semua pesan validasi berbahasa Indonesia.
  2. Halaman depan sebelum terpasang error `MissingAppKeyException`;
     harus mengarahkan ke `/install` atau menampilkan pesan ramah.

## 2. Tujuan

Operator dapat menerbitkan surat keterangan/pengantar desa dari data
penduduk fase 1 dalam hitungan klik: pilih jenis surat, pilih warga,
isi keperluan, nomor terbit otomatis, cetak, dan surat tercatat di
arsip layanan. Kop surat konsisten dari identitas desa fase 1.

Keberhasilan terukur: surat domisili untuk penduduk dummy dapat
diterbitkan dan dicetak A4 rapi di instalasi awandesa.biz.id, nomor
berurutan tanpa duplikat walau dua operator bersamaan, arsip dapat
dicari, dan QR pada surat membuka halaman verifikasi publik yang
menampilkan keaslian tanpa membocorkan NIK penuh.

## 3. Bukan tujuan

- Permohonan online warga, akun warga, PIN layanan mandiri (fase 3).
- Tanda tangan elektronik tersertifikasi; tanda tangan basah dan
  stempel fisik tetap dipakai. QR hanya verifikasi keaslian terbitan.
- PDF dibuat server, editor dokumen kaya (Word-like), lampiran berkas
  pada surat.
- Surat keputusan/peraturan desa (naskah pengaturan), hanya surat
  keterangan dan pengantar layanan.

## 4. Pendekatan yang dipertimbangkan

1. **Template teks dengan placeholder (dipilih).** Redaksi surat
   disimpan sebagai teks dengan penanda seperti `{{nama}}`, `{{nik}}`,
   `{{keperluan}}`. Desa dapat mengubah redaksi tanpa kode. Render
   HTML cetak di browser. Ringan, aman dari injeksi (placeholder
   diganti nilai ter-escape), mudah diuji.
2. Template HTML bebas per desa. Fleksibel tetapi rawan rusak dan
   XSS tersimpan; operator desa bukan penulis HTML. Ditolak.
3. Jenis surat terprogram satu per satu di kode. Paling rapi per
   jenis, tetapi desa tidak dapat menyesuaikan redaksi dan menambah
   jenis butuh rilis baru. Ditolak sebagai satu-satunya jalan; katalog
   awal tetap disediakan aplikasi sebagai template teks.

## 5. Katalog jenis surat awal

Disediakan aplikasi (seeder), redaksi dan pola nomor dapat diubah
admin, jenis dapat dinonaktifkan, admin dapat menambah jenis baru
dengan template teks yang sama:

1. Surat Keterangan Domisili
2. Surat Keterangan Tidak Mampu (SKTM)
3. Surat Keterangan Usaha
4. Surat Keterangan Kelahiran
5. Surat Keterangan Kematian
6. Surat Pengantar Pindah (SKPWNI sederhana)
7. Surat Keterangan Belum Menikah
8. Surat Keterangan Umum (bebas, keperluan diisi operator)

Setiap jenis punya: nama, kode klasifikasi surat (mis. 470, 474, 503
mengikuti pola umum kode surat desa, dapat diubah), template redaksi,
daftar isian tambahan khusus jenis itu (mis. nama usaha untuk surat
usaha; nama bayi dan tanggal lahir untuk kelahiran), dan status aktif.

Isian tambahan didefinisikan sebagai daftar field sederhana
(label, wajib/tidak) pada jenis surat, bukan skema bebas.

## 6. Alur pembuatan surat

1. Menu Layanan Surat: daftar arsip + tombol Buat Surat.
2. Pilih jenis surat aktif.
3. Pilih penduduk (pencarian nama; NIK hanya pencarian persis 16 digit
   seperti fase 1, tidak ada oracle substring). Surat untuk penduduk
   nonaktif (meninggal/pindah) ditolak kecuali jenis kematian/pindah
   yang memang untuk itu; aturan per jenis dinyatakan eksplisit.
4. Isi keperluan dan field tambahan jenis itu. Pratinjau surat utuh
   (kop, isi, blok tanda tangan) tampil sebelum terbit.
5. Terbitkan: nomor surat diambil atomik, isi final disimpan sebagai
   snapshot (teks hasil render + data kunci), masuk arsip dan audit
   log. Setelah terbit isi tidak dapat diubah; pembatalan surat
   tercatat dengan alasan dan nomor tidak dipakai ulang.
6. Cetak: halaman cetak A4 terang selalu (terlepas tema), kop garis
   ganda tebal-tipis, logo kiri, hierarki kabupaten/kecamatan/desa,
   alamat + telepon + email + kode pos (kolom kode pos ditambah ke
   pengaturan desa), judul surat, nomor, isi, tempat-tanggal, blok
   tanda tangan kepala desa (nama dari perangkat desa aktif; bila
   kosong dari pengaturan desa), QR verifikasi kecil di kaki surat.

Draf pembuatan surat tersimpan otomatis di browser seperti form
penting fase 1.

## 7. Penomoran

- Pola bawaan: `{kode}/{nomor_urut}/{kode_desa}/{bulan_romawi}/{tahun}`
  contoh `470/001/Ds-Psm/XII/2026`. Pola dapat diubah admin dengan
  penanda yang sama; kode desa singkat adalah pengaturan baru dengan
  nilai awal diturunkan dari nama desa.
- Nomor urut per jenis surat, reset tiap tahun kalender.
- Pengambilan nomor atomik dalam transaksi dengan kunci baris
  penghitung per (jenis, tahun); baris penghitung dibuat lebih dulu
  dalam transaksi yang sama agar kunci MySQL benar-benar mengunci
  (lockForUpdate pada baris yang belum ada tidak mengunci apa pun); dua operator bersamaan tidak boleh
  mendapat nomor sama. Kegagalan di tengah tidak membakar nomor
  kecuali surat benar-benar terbit.
- Nomor surat yang dibatalkan tidak dipakai ulang.

## 8. Arsip layanan

- Daftar surat terbit: nomor, jenis, nama warga, tanggal terbit,
  operator penerbit, status (terbit/dibatalkan).
- Pencarian nomor dan nama; filter jenis, status, rentang tanggal.
- Detail surat menampilkan snapshot isi persis seperti saat terbit,
  walau data penduduk atau template berubah sesudahnya.
- Cetak ulang dari arsip memakai snapshot, ditandai sebagai cetakan
  dari arsip pada layar (bukan pada kertas).
- Ekspor daftar arsip ke CSV dengan izin khusus, mengikuti pola
  ekspor penduduk fase 1 (audit, anti formula injection).

## 9. Verifikasi QR

- Setiap surat terbit punya kode verifikasi acak tak tertebak
  (minimal 128 bit) yang dicetak sebagai QR dan teks pendek.
- Halaman publik `/verifikasi/{kode}` tanpa login menampilkan:
  nama desa, jenis surat, nomor, tanggal terbit, nama warga
  (tanpa NIK, tanpa alamat lengkap), status terbit/dibatalkan.
- Kode salah menampilkan pesan tidak ditemukan yang sama untuk semua
  kegagalan; rate limit longgar berbasis IP, halaman `noindex`, nama warga ditampilkan sebagian tersamar bila surat bersumber manual.
- QR dibuat di browser dari kode (library JS kecil yang dibundel),
  bukan layanan luar, agar tetap jalan offline dari internet publik
  dan tidak membocorkan kode ke pihak ketiga.

## 10. Izin dan audit

Memakai izin surat yang sudah disiapkan katalog fase 1:
`surat.lihat`, `surat.tambah` (buat/terbitkan), `surat.ubah`
(batalkan dan kelola jenis), `surat.ekspor`; paket peran
operator-surat yang sudah ada menjadi aktif. Tidak ada migrasi izin. Semua terbit/batal/ubah jenis/ekspor masuk audit
log tanpa NIK penuh di catatan.

## 11. Model data

- `jenis_surat`: nama, kode klasifikasi, template redaksi, definisi
  field tambahan (JSON terbatas), aktif, urutan tampil, penanda baku
  + tombstone mengikuti pola kategori master fase 1 agar jenis baku
  yang dihapus tidak hidup lagi saat update/restore.
- `surat`: jenis, penduduk, nomor lengkap, nomor urut, tahun,
  keperluan, isian tambahan (JSON), snapshot isi final termasuk kop dan penandatangan, kode
  verifikasi unik, status, alasan batal, penerbit, waktu terbit/batal.
- `penghitung_nomor_surat`: per (jenis, tahun), nilai terakhir.
- Pengaturan desa bertambah: kode pos, kode desa singkat untuk pola
  nomor, pola nomor surat.

Migrasi aditif saja; update dari v0.1.0 lewat paket update bertanda
tangan yang sudah ada, jenis baku disinkronkan saat update dan restore lewat mekanisme
`sinkronkan()` bertombstone seperti kategori master (jalur update
fase 1 tidak menjalankan db:seed), tanpa menimpa perubahan desa.

## 12. Keamanan dan privasi

- Placeholder template hanya dari daftar putih; nilai diganti dengan
  escape HTML; template tidak pernah dieksekusi sebagai kode.
- Snapshot surat adalah arsip: tidak diubah, pembatalan beralasan.
- Halaman verifikasi publik tidak menampilkan NIK, KK, alamat
  lengkap, atau tanggal lahir.
- Pencarian penduduk untuk surat mengikuti aturan anti-oracle fase 1.
- Cetak dan verifikasi tidak memerlukan sesi untuk QR, tetapi cetak
  ulang arsip memerlukan izin `surat.lihat`.

## 13. Pengujian

- Unit: render placeholder (termasuk nilai berisi HTML), pola nomor,
  bulan romawi, reset tahun, field tambahan wajib.
- Feature: terbit surat tiap jenis baku, tolak penduduk nonaktif
  sesuai aturan jenis, nomor unik pada penerbitan bersamaan
  (simulasi transaksi), batal tidak memakai ulang nomor, snapshot
  tidak berubah setelah penduduk/template diubah, verifikasi publik
  benar/salah/dibatalkan, izin per aksi termasuk endpoint langsung,
  ekspor CSV aman.
- Regresi dua bug awal fase: pesan validasi installer berbahasa
  Indonesia; halaman depan sebelum terpasang mengarah ke installer.
- Uji paket update dari v0.1.0: migrasi + seeder jenis berjalan,
  data lama utuh, surat dapat diterbitkan sesudah update.

## 14. Urutan bangun usulan

1. Perbaikan dua bug fase 1 + kolom kode pos/kode desa singkat.
2. Skema jenis surat, surat, penghitung nomor + seeder katalog.
3. Render template + pola nomor (logika inti, TDD).
4. UI jenis surat (kelola) dan pembuatan surat + pratinjau.
5. Halaman cetak A4 + kop garis ganda + QR.
6. Arsip, detail snapshot, batal, ekspor.
7. Halaman verifikasi publik.
8. Izin, audit, panduan operator diperbarui, rilis v0.2.0.

## 15. Pertanyaan terbuka

- Kode klasifikasi dan pola nomor bawaan mengikuti kebiasaan umum;
  desa pertama dapat mengubahnya. Tidak menghalangi pembangunan.
- Apakah surat pengantar RT/RW diperlukan sebagai prasyarat tercatat?
  Usulan: tidak di fase ini; operator mencatat keperluan bebas.
