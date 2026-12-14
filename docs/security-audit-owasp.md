# Audit Keamanan OWASP Top 10 — AwanDesa

Tanggal: 14 Desember 2026. Versi diaudit: v0.9.2 (Laravel 12, PHP 8.2/8.3,
target shared hosting cPanel). Metode: audit kode statis menyeluruh
dipetakan ke OWASP Top 10 2021 (A01–A10), empat area paralel
(akses+auth, injeksi+unggahan, kripto+backup/update,
konfigurasi+dependensi), tiap temuan diverifikasi ulang ke kode.
Audit sebelumnya (10 Desember 2026) hanya fokus form pengaduan dan
panel; audit ini mencakup publik, panel RBAC, API `/api/v1` Sanctum,
installer, backup/restore/update, unggahan/import/ekspor, surat dan
verifikasi QR, pengaduan/Turnstile, label QR inventaris, header,
SSRF, rate limit, logging, dan dependensi.

**Hasil ringkas: tidak ditemukan temuan kritis atau tinggi.**
Temuan terberat kelas sedang. Enam perbaikan sedang/rendah yang
terbukti dan aman langsung diterapkan beserta tes regresi
(`tests/Feature/KeamananOwaspTest.php`, merah sebelum perbaikan,
hijau sesudahnya). Sisanya dicatat sebagai risiko sisa di bawah.

## Tabel A01–A10

| Kategori | Hasil | Catatan utama |
|---|---|---|
| A01 Broken Access Control | Lolos, 3 rendah | RBAC panel/API per rute konsisten; sisa: nilai aset di cetak tanpa izin ekspor, oracle KK di autocomplete, pilihan kategori/wilayah API tanpa izin modul |
| A02 Cryptographic Failures | Lolos, sedang dicatat | Turnstile secret terenkripsi, bcrypt cost 12, `.env` 0600; sisa: KDF WinZip AES lemah, NIK/KK plaintext at-rest (tradeoff pencarian persis), staging backup plaintext |
| A03 Injection | Lolos, 1 sedang-rendah diperbaiki | SQL ber-binding, escape-dulu XSS, template surat daftar-putih; formula CSV lewat pemisah `;` diperbaiki |
| A04 Insecure Design | Lolos, sedang dicatat | Token Sanctum tanpa kedaluwarsa (keputusan kontrak belum final), lockout agregat login, step-up sandi web tidak konsisten |
| A05 Security Misconfiguration | Lolos, rendah dicatat | Header keamanan ada, CSP hanya frame-ancestors, CORS wildcard bawaan (API Bearer, tanpa cookie), cookie Secure bisa tertinggal false |
| A06 Vulnerable Components | Tidak terverifikasi lokal | `composer audit` dan `npm audit` terblokir jaringan di lingkungan audit (403); gate Trivy ada di `main` GitHub (terbukti jalan di CI rilis v0.9.2), tidak ada di pohon branch lokal yang basisnya mendahului merge Trivy — jangan timpa `ci.yml` saat merge |
| A07 Auth Failures | Lolos, sedang dicatat | Sesi regenerasi, akun nonaktif dicabut, rate limit berlapis; sisa: Turnstile login bisa dilewati lewat API, sandi min 10 tanpa cek bocor, timing enumerasi username API |
| A08 Software/Data Integrity | Lolos, 2 sedang diperbaiki | Update Ed25519 wajib + anti-downgrade; restore kini menolak paket plaintext, zip bomb header-bohong tertahan batas byte aktual |
| A09 Logging/Monitoring | Lolos, sedang dicatat | Audit log append-only luas; peristiwa autentikasi (login/token/ganti sandi sendiri) belum tercatat, log berkas tanpa rotasi |
| A10 SSRF | Lolos | Hanya dua fetch keluar ber-URL tetap (Turnstile, cek update GitHub) dengan timeout; tidak ada fetch URL dari masukan pengguna; Dompdf remote nonaktif |

## Perbaikan yang diterapkan audit ini

1. **Restore menolak paket backup plaintext** (A08, sedang).
   Sebelumnya `BackupService::restore()` tidak memeriksa enkripsi
   entri; checksum manifest di dalam paket yang sama bukan
   autentikasi, jadi paket kiriman tanpa kata sandi bisa dipulihkan
   admin yang tertipu dan mengambil alih akun. Kini
   `PaketZip::bukaTervalidasi(..., wajibTerenkripsi: true)` menolak
   entri `encryption_method === 0`.
2. **Batas zip bomb memakai byte aktual** (A08, sedang). Ukuran di
   header zip bisa bohong (terbukti empiris: header mengaku 100
   byte, stream mengeluarkan 5 MB). Checksum, ekstraksi, dan baca
   manifest kini streaming dengan hitungan byte aktual dan abort
   melewati batas; berkas parsial dihapus.
3. **Kata sandi backup dan token tidak di-flash ke sesi** (A02,
   sedang-rendah). `dontFlash` kini memuat `kata_sandi`,
   `kata_sandi_confirmation`, `token`, `password*`,
   `password_baru*`, `password_saat_ini`; sebelumnya galat validasi
   menyimpan kata sandi backup plaintext di tabel `sessions`.
4. **Formula injection CSV lewat pemisah `;`** (A03, sedang-rendah).
   `amanCsv()` di ekspor penduduk/surat/inventaris kini juga
   menetralkan segmen sesudah `;`/tab yang diawali `= + - @ | %`,
   karena Excel locale Indonesia memakai `;` sebagai pemisah kolom.
5. **`remember_token` dirotasi sesudah restore** (A07, rendah-sedang).
   Cookie "ingat saya" dari masa backup tidak hidup lagi; sesi dan
   token HP memang sudah dicabut sebelumnya.
6. **Path foto hanya ekstensi gambar** (A03/A05, info-hardening).
   `PathFoto::sah()` menolak `.html/.svg/.php` sehingga path rusak
   di DB tidak disajikan seasal sebagai konten aktif.

Bukti tes: `KeamananOwaspTest` 5 tes (merah 4 gagal + 1 error
sebelum perbaikan, hijau sesudah), `PathFotoTest` hijau,
`BackupTest` 62 tes/2009 assertion hijau,
`InventarisEksporCetakTest` + `KeamananV041Test` 25 tes hijau,
`ApiPendudukCetakEksporTest` 2 tes hijau, Pint 8 berkas PASS.

## Risiko sisa (belum diperbaiki, perlu keputusan/kerja lanjutan)

Sedang:
- **Token Sanctum tanpa kedaluwarsa**, jumlah perangkat tak terbatas
  (`config/sanctum.php` expiration null). Token HP bocor berlaku
  permanen sampai dicabut manual/ganti sandi. Keputusan masa token
  memang masih terbuka di kontrak API §11.
- **Lockout login agregat**: 60 permintaan/jam per username dari IP
  mana pun mengunci login admin sah (trade-off anti brute-force
  multi-IP yang disadari). Pemulihan admin dan installer pola sama.
- **Turnstile login web bisa dilewati lewat API** bila diaktifkan:
  login API kredensial sama tanpa captcha, hanya rate limit.
- **Step-up kata sandi web tidak konsisten**: ekspor penduduk web,
  hapus permanen inventaris web, dan mutasi akun (buat admin/reset
  sandi) tanpa konfirmasi sandi, padahal padanan API wajib; jendela
  konfirmasi panel 3 jam vs API 15 menit.
- **Peristiwa autentikasi tidak tercatat** di Log Aktivitas: login
  berhasil/gagal, token dibuat/dicabut sendiri, ganti sandi sendiri.
- **Staging/rollback backup plaintext** data warga di disk selama
  proses, izin berkas bawaan umask, sapuan kedaluwarsa oportunistik.
- **KDF enkripsi backup lemah**: WinZip AES PBKDF2-HMAC-SHA1 1.000
  iterasi + sandi min 10; zip bocor rentan brute-force offline.
- **Dependensi belum terverifikasi CVE** di lingkungan audit
  (jaringan audit terblokir); mengandalkan gate Trivy CI di GitHub.

Rendah terpenting: CSP hanya `frame-ancestors` (tanpa
default-src/object-src), CORS wildcard bawaan framework (dampak
terbatas, API Bearer tanpa cookie), tidak ada rate limit global
API/publik, sandi min 10 tanpa cek sandi bocor, timing enumerasi
username di login API, nilai aset massal di cetak berizin lihat
saja, oracle KK di autocomplete penduduk, pilihan kategori/wilayah
API untuk token tanpa izin, logo disimpan mentah bila GD absen,
cek update GitHub tidak ter-cache saat gagal (latensi panel),
meta backup pengaman tak terautentikasi, tanpa lock global
restore/update dan maintenance mode, log exception bisa memuat
bindings SQL sensitif, log berkas tanpa rotasi, penyamaran audit
pusat belum mencakup NIK/KK/HP/email, zip instalasi tidak
bertanda tangan (hanya sha256 kanal sama), secret Turnstile bisa
mengunci login sesudah restore ke `APP_KEY` berbeda.

## Area yang terbukti aman

RBAC panel dan API per rute (izin dibaca segar tiap permintaan,
modul web-saja tanpa endpoint API), akun nonaktif dicabut sesi dan
tokennya, installer/pemulihan token berkas sekali pakai fail-closed,
QR verifikasi surat 128-bit tanpa data sensitif, label QR inventaris
tanpa nilai dan wajib login, SQL ber-binding dan LIKE ter-escape,
XSS escape-dulu di artikel/pengumuman/surat/pengaduan, unggahan foto
re-encode GD tanpa EXIF ke disk privat, import Excel anti zip-bomb
dan XXE non-network, restore anti zip-slip dengan whitelist
ekstensi dan tanpa eksekusi SQL dari paket, update Ed25519 wajib
dengan allowlist path dan anti-downgrade, token HP tidak ikut
backup, secret Turnstile terenkripsi dan fail-closed, header
keamanan + HSTS di HTTPS, cookie HttpOnly/SameSite=Lax, rate limit
berlapis login/pengaduan/verifikasi/ekspor, error API generik,
tidak ada secret di repo/riwayat git, action CI/rilis dipin SHA.

Catatan jujur: audit ini statis berbasis kode + tes regresi, bukan
penetration test terhadap situs live. Situs live tidak diubah.
