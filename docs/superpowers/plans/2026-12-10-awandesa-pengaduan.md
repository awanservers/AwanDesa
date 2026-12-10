# Rencana v0.4.0 — Captcha Turnstile + Pengaduan Warga
Spec: docs/superpowers/specs/2026-12-10-awandesa-pengaduan-design.md
Base: 644be7c, branch feat/v0.4.0-pengaduan, commit lokal saja.
Antislop DURING. Bahasa UI Indonesia. Target shared hosting PHP 8.2+.

## Task 1: Turnstile opsional (pengaturan, installer, login)
Kolom turnstile site/secret di pengaturan desa (migrasi aman diulang),
form Pengaturan Desa (secret tidak tampil utuh, kosongkan untuk matikan),
installer kolom opsional, service verifikasi siteverify (HTTP client
Laravel, fake di tes), widget di login bila aktif, login menolak token
gagal/hilang, jalan normal bila kosong. Tes: aktif sukses/gagal/hilang,
nonaktif tanpa captcha, secret tidak bocor ke frontend.

## Task 2: Skema pengaduan dan izin
Migrasi tabel pengaduan (nama, hp ternormalisasi, kategori, isi, foto
privat nullable, status baru/diproses/selesai, catatan internal, waktu),
model, katalog izin modul pengaduan + paket peran operator, sinkronisasi
izin saat update/restore. Tes skema/izin.

## Task 3: Form publik pengaduan
Rute GET/POST /pengaduan, validasi nama/HP Indonesia/kategori/isi, foto
opsional aman privat EXIF hilang, throttle IP+HP, Turnstile bila aktif,
menu publik desktop + lembar Lainnya HP, breadcrumb, sukses jelas tanpa
bocor data. Tes: kirim valid, HP salah ditolak, spam dibatasi, captcha,
foto privat tidak terakses publik, tidak ada data pengadu di publik.

## Task 4: Panel pengaduan
Menu Pengaduan berizin + badge baru, daftar filter status/kategori/cari,
detail + hubungi balik tel/wa + foto berizin, ubah status + catatan,
audit log. Navigasi bawah HP lembar Lainnya ikut bila sesuai izin.
Tes izin, status, audit, badge.

## Task 5: Backup, update, panduan, versi 0.4.0, screenshot
Foto pengaduan ikut backup/restore dan aman update, uji update dari
v0.3.8, panduan operator pengaduan + Turnstile, versi 0.4.0, suite penuh
+ typecheck + build, screenshot form pengaduan publik dan panel pengaduan
ke ~/workspace/awandesa/qa-v040/.
