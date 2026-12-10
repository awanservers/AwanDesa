# Desain v0.4.0 — Captcha Turnstile Opsional + Pengaduan Warga

Keputusan pengguna: APBDes, bantuan, surat online dicoret (tidak dibangun).
Pengaduan warga dan inventaris yang masuk akal; pengaduan dulu.

## Captcha Cloudflare Turnstile (opsional)
- Kolom site key + secret key di installer (boleh kosong) dan Pengaturan Desa
  (bisa diisi/dikosongkan kapan saja). Secret tidak pernah tampil kembali utuh
  di UI/publik; tersimpan terenkripsi bila pola app mendukung, minimal tidak
  dikirim ke frontend.
- Bila keduanya terisi: halaman login dan form pengaduan menampilkan widget
  Turnstile, server memverifikasi token ke Cloudflare siteverify sebelum
  memproses. Token hilang/gagal = ditolak dengan pesan Indonesia jelas.
- Bila kosong: login dan pengaduan jalan seperti sekarang. Batas percobaan
  login dan batas kirim pengaduan tetap berlaku di kedua keadaan.
- Kegagalan jaringan ke Cloudflare: gagal tertutup untuk login/pengaduan
  dengan pesan coba lagi (keamanan), tidak diam-diam melewati captcha.

## Pengaduan warga
- Form publik /pengaduan: nama wajib, nomor HP wajib (validasi format
  Indonesia wajar, normalisasi +62/08), kategori sederhana (Infrastruktur,
  Kebersihan, Keamanan, Pelayanan, Lainnya), judul/isi pengaduan wajib,
  foto lampiran opsional aman (validasi gambar, encode ulang, EXIF hilang,
  simpan privat tidak bisa ditebak/diakses publik).
- Tidak tampil publik. Data pengadu hanya di panel berizin.
- Anti spam: throttle per IP + per nomor HP, honeypot bila masuk akal,
  captcha bila aktif. Pesan sukses tidak membocorkan data lain.
- Panel menu Pengaduan sesuai izin modul pengaduan (lihat/ubah), daftar
  filter status/kategori/cari, detail berisi nama/HP (tautan tel/wa untuk
  hubungi balik), foto lampiran lewat rute berizin, ubah status
  baru -> diproses -> selesai (dan kembali bila perlu), catatan tindak
  lanjut internal opsional, audit log perubahan status.
- Badge jumlah pengaduan baru di menu panel bila masuk akal.
- Menu publik Pengaduan di navigasi desktop dan lembar Lainnya HP,
  tanpa tautan admin. Breadcrumb + SEO dasar halaman form.
- Backup ikut: tabel dan foto lampiran privat masuk backup/restore,
  aman dari update. Uji update dari v0.3.8 (migrasi MySQL aman).
- Antislop DURING: tanpa garis aksen kiri, tanpa blok kosong raksasa,
  form ringkas jelas di HP dan desktop, panel dark blue konsisten.
