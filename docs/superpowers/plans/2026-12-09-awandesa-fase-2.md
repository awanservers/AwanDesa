# AwanDesa Fase 2 Layanan Surat Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Operator desa menerbitkan surat keterangan/pengantar dari data penduduk fase 1 (atau isian manual) dengan nomor otomatis anti-dobel, cetak A4/F4 dari browser, arsip snapshot, dan QR verifikasi publik tanpa NIK.

**Architecture:** Modul surat di atas monolith fase 1: template teks placeholder daftar-putih dirender server menjadi snapshot HTML ter-escape yang dibekukan saat terbit; penomoran lewat baris penghitung terkunci dalam transaksi; jenis surat baku disinkronkan bertombstone seperti kategori master agar selamat dari update/restore; halaman verifikasi publik Blade ringan, QR dibuat di browser.

**Tech Stack:** PHP 8.2+, Laravel 12, Inertia + React + TypeScript, Tailwind, MySQL 8/MariaDB 10.6+ (tes SQLite in-memory), library QR JS kecil dibundel Vite (tanpa layanan luar).

**Spec:** `docs/superpowers/specs/2026-12-09-awandesa-fase-2-surat-design.md`

## Global Constraints

- Target shared hosting cPanel/DirectAdmin: PHP 8.2+, tanpa Node/Composer/Redis/worker di server desa; PDF tidak dibuat server.
- Bahasa antarmuka dan semua pesan validasi Bahasa Indonesia; tidak ada kunci terjemahan mentah tampil ke pengguna.
- Antislop mode DURING: keadaan kosong/memuat/galat di setiap layar data, kontras WCAG AA kedua tema, HP tanpa gulir horizontal, target sentuh ≥44px, semua tombol berfungsi.
- Izin memakai katalog fase 1: `surat.lihat`, `surat.tambah`, `surat.ubah`, `surat.ekspor`; tidak ada migrasi izin; paket operator-surat menjadi aktif.
- Tanggal surat terkunci tanggal terbit; nomor dibatalkan tidak dipakai ulang; snapshot surat tidak pernah diubah.
- NIK tidak tampil di halaman verifikasi, audit log, dan ekspor; pencarian NIK hanya persis 16 digit (anti-oracle fase 1).
- Template tidak pernah dieksekusi sebagai kode; placeholder daftar-putih, nilai ter-escape.
- Migrasi aditif saja; update dari v0.1.0 lewat paket bertanda tangan; jalur update tidak menjalankan `db:seed`.
- TDD untuk logika inti; tes izin folder/DB dijalankan juga sebagai pengguna non-root bila menyentuh izin berkas.

## Review Focus

- Dua operator menerbitkan surat jenis sama bersamaan: nomor tidak boleh dobel, termasuk saat baris penghitung (jenis, tahun) belum ada di MySQL.
- Data penduduk, template, logo, atau kepala desa berubah sesudah terbit: cetak ulang arsip harus persis snapshot asli.
- QR/halaman verifikasi dibuka orang asing: tidak boleh membocorkan NIK, KK, alamat lengkap, tanggal lahir; kode salah tidak membedakan sebab gagal.
- Template atau isian berisi HTML/script/placeholder asing: tampil sebagai teks ter-escape, tidak dieksekusi, placeholder tak dikenal ditolak saat simpan jenis.
- Update dari v0.1.0 dan restore backup lama: migrasi + sinkronisasi jenis baku jalan, data lama utuh, jenis baku yang pernah dihapus tidak hidup lagi, surat bisa diterbitkan sesudahnya.

---

### Task 1: Perbaikan dua bug fase 1 dan kolom pengaturan surat

**Files:**
- Create: `lang/id/validation.php` (atau lengkapi yang ada), migrasi `database/migrations/2026_12_09_190000_tambah_kode_pos_dan_kode_desa_singkat.php`
- Modify: `app/Http/Middleware/InstallerBootstrap.php`, `app/Models/PengaturanDesa.php`, `app/Http/Controllers/PengaturanDesaController.php`, `resources/js/Pages/Pengaturan/` (form pengaturan)
- Test: `tests/Feature/InstallerTest.php`, `tests/Feature/PengaturanDesaTest.php`

**Interfaces:**
- Consumes: pola `InstallerBootstrap` fase 1 (hanya rute `install*`).
- Produces: `pengaturan_desa.kode_pos` (nullable string), `kode_desa_singkat` (nullable string, nilai awal diturunkan dari nama desa saat pertama disimpan), `pola_nomor_surat` (string, bawaan `{kode}/{nomor_urut}/{kode_desa}/{bulan_romawi}/{tahun}`); GET `/` sebelum terpasang redirect ke `/install`.

- [ ] **Step 1: Tulis tes gagal** — validasi installer kata sandi <10 menghasilkan pesan Indonesia (bukan `validation.min.string`); GET `/` tanpa `.env`/APP_KEY terpasang redirect `/install`, bukan 500; pengaturan menyimpan kode pos dan kode desa singkat.
- [ ] **Step 2: Jalankan, pastikan gagal** — Run: `php artisan test --filter='InstallerTest|PengaturanDesaTest'` Expected: FAIL pada tiga asersi baru.
- [ ] **Step 3: Implementasi** — berkas bahasa validasi Indonesia untuk aturan yang dipakai installer dan form surat nanti; `InstallerBootstrap` atau middleware awal mendeteksi belum terpasang (penanda fase 1) lalu redirect rute non-install ke `/install`; migrasi aditif tiga kolom + field form pengaturan (antislop: label dan bantuan Indonesia).
- [ ] **Step 4: Jalankan tes** — Expected: PASS, suite penuh tetap hijau.
- [ ] **Step 5: Commit** — `fix: pesan validasi Indonesia, redirect pra-install, kolom pengaturan surat`

### Task 2: Skema jenis surat, surat, penghitung nomor, dan katalog baku

**Files:**
- Create: migrasi `2026_12_09_200000_create_surat_tables.php` (jenis_surat, surat, penghitung_nomor_surat, jenis_surat_baku_terhapus), `app/Models/JenisSurat.php`, `app/Models/Surat.php`, `app/Support/KatalogJenisSurat.php`
- Modify: `app/Services/UpdateService.php`, `app/Services/BackupService.php` (panggil sinkronisasi; whitelist backup mencakup tabel baru)
- Test: `tests/Feature/JenisSuratKatalogTest.php`

**Interfaces:**
- Consumes: pola `KategoriReferensi::sinkronkan()` + tombstone fase 1.
- Produces: `KatalogJenisSurat::sinkronkan(): void` idempoten, menghormati tombstone dan perubahan desa; 8 jenis baku (domisili 470, SKTM 470, usaha 503, kelahiran 474, kematian 474, pengantar pindah 475, belum menikah 470, umum 470) masing-masing dengan `kunci_baku`, template redaksi placeholder, `field_tambahan` JSON `[{kunci,label,tipe:wajib teks|tanggal|angka,wajib:bool}]`, `izinkan_nonaktif` bool (true hanya kematian/pindah); tabel `surat` dengan `penduduk_id` nullable + `sumber_manual` bool + isian manual JSON, `nomor_lengkap` unik, `kode_verifikasi` unik, `snapshot` JSON, `status`, `alasan_batal`, `penerbit_id`, `penandatangan` JSON; `penghitung_nomor_surat` unik (jenis_surat_id, tahun).

- [ ] **Step 1: Tulis tes gagal** — sinkronkan dua kali tidak menggandakan; jenis baku dihapus lalu sinkronkan tidak hidup lagi; redaksi yang diubah admin tidak ditimpa sinkronkan; restore/update memanggil sinkronkan (tes lewat `UpdateService`/`BackupService`).
- [ ] **Step 2: Jalankan, pastikan gagal** — Run: `php artisan test --filter=JenisSuratKatalogTest` Expected: FAIL tabel/kelas belum ada.
- [ ] **Step 3: Implementasi** — migrasi aditif, model dengan cast JSON, katalog 8 jenis dengan redaksi Indonesia baku dan placeholder daftar-putih Task 3, `sinkronkan()` meniru kategori master, kaitkan ke update/restore, seeder installer memanggil sinkronkan yang sama.
- [ ] **Step 4: Jalankan tes** — Expected: PASS.
- [ ] **Step 5: Commit** — `feat: skema surat dan katalog jenis baku bertombstone`

### Task 3: Render template placeholder dan pola nomor (logika inti)

**Files:**
- Create: `app/Support/RenderSurat.php`, `app/Support/PolaNomorSurat.php`
- Test: `tests/Unit/RenderSuratTest.php`, `tests/Unit/PolaNomorSuratTest.php`

**Interfaces:**
- Consumes: daftar placeholder dari katalog Task 2.
- Produces: `RenderSurat::daftarPlaceholder(): array` (nama, nik, tempat_lahir, tanggal_lahir, umur, jenis_kelamin, agama, pekerjaan, status_perkawinan, alamat, dusun, rw, rt, keperluan, nama_desa, kecamatan, kabupaten, tanggal_surat, nomor_surat, nama_kepala_desa + kunci field tambahan berawalan `isian_`); `RenderSurat::render(string $template, array $nilai): string` HTML ter-escape, paragraf dari baris kosong; `RenderSurat::placeholderTakDikenal(string $template, array $fieldTambahan): array`; `PolaNomorSurat::format(string $pola, array $konteks): string` dengan nomor urut padding 3 digit dan bulan romawi; `PolaNomorSurat::validasi(string $pola): ?string` menolak pola tanpa `{nomor_urut}` atau penanda asing.

- [ ] **Step 1: Tulis tes gagal** — nilai berisi `<script>` ter-escape; placeholder asing terdeteksi; tanggal Indonesia dan umur benar; pola contoh menghasilkan `470/001/Ds-Psm/XII/2026`; pola tanpa nomor urut ditolak.
- [ ] **Step 2: Jalankan, pastikan gagal** — Run: `php artisan test --filter='RenderSuratTest|PolaNomorSuratTest'` Expected: FAIL kelas belum ada.
- [ ] **Step 3: Implementasi** kedua kelas murni tanpa akses DB.
- [ ] **Step 4: Jalankan tes** — Expected: PASS.
- [ ] **Step 5: Commit** — `feat: render template surat dan pola nomor`

### Task 4: Penerbitan surat atomik dan aturan penduduk

**Files:**
- Create: `app/Services/SuratService.php`
- Modify: `app/Support/KatalogIzin.php` (hapus `belum_aktif` modul surat)
- Test: `tests/Feature/SuratServiceTest.php`

**Interfaces:**
- Consumes: model Task 2, `RenderSurat`/`PolaNomorSurat` Task 3, `Audit` fase 1.
- Produces: `SuratService::terbitkan(array $data, User $penerbit): Surat` dalam satu transaksi: buat baris penghitung bila belum ada (`insertOrIgnore`) lalu `lockForUpdate`, naikkan urut, format nomor, bekukan snapshot (kop, isi render, penandatangan, data warga), kode verifikasi `random_bytes(16)` hex; `SuratService::batalkan(Surat $surat, string $alasan, User $aktor): void`; penolakan penduduk nonaktif kecuali `izinkan_nonaktif`; sumber manual tanpa penduduk; penandatangan kepala/a.n. sekdes/plt dari perangkat aktif atau pengaturan.

- [ ] **Step 1: Tulis tes gagal** — terbit dua surat nomor berurutan; simulasi bersamaan (dua transaksi bersarang/urut paksa) tidak dobel dan kegagalan validasi tidak membakar nomor; penduduk meninggal ditolak untuk domisili, diterima untuk kematian; manual tanpa penduduk terbit bertanda manual; batal tidak memakai ulang nomor; audit tanpa NIK penuh.
- [ ] **Step 2: Jalankan, pastikan gagal** — Run: `php artisan test --filter=SuratServiceTest` Expected: FAIL service belum ada.
- [ ] **Step 3: Implementasi** service + aktifkan izin surat di katalog.
- [ ] **Step 4: Jalankan tes** — Expected: PASS.
- [ ] **Step 5: Commit** — `feat: penerbitan surat atomik dan pembatalan`

### Task 5: Kelola jenis surat (UI admin)

**Files:**
- Create: `app/Http/Controllers/JenisSuratController.php`, `resources/js/Pages/Surat/Jenis/Index.tsx`, `resources/js/Pages/Surat/Jenis/Form.tsx`
- Modify: `routes/web.php`, sidebar layout (menu Layanan Surat)
- Test: `tests/Feature/JenisSuratControllerTest.php`

**Interfaces:**
- Consumes: `KatalogJenisSurat`, validasi placeholder Task 3, izin `surat.ubah` untuk kelola.
- Produces: rute `surat.jenis.*` (index, store, update, destroy, aktif/nonaktif); hapus jenis baku mencatat tombstone; jenis yang sudah dipakai surat tidak dapat dihapus keras, hanya dinonaktifkan.

- [ ] **Step 1: Tulis tes gagal** — operator tanpa `surat.ubah` ditolak endpoint langsung; template placeholder asing ditolak dengan pesan Indonesia; hapus jenis baku bertombstone; jenis terpakai hanya nonaktif.
- [ ] **Step 2: Jalankan, pastikan gagal** — Run: `php artisan test --filter=JenisSuratControllerTest` Expected: FAIL rute belum ada.
- [ ] **Step 3: Implementasi** controller + UI antislop DURING (daftar kosong/memuat/galat, editor redaksi teks dengan daftar placeholder yang bisa diklik sisip, field tambahan sederhana).
- [ ] **Step 4: Jalankan tes + typecheck/build** — Run: `php artisan test --filter=JenisSuratControllerTest && npm run build` Expected: PASS.
- [ ] **Step 5: Commit** — `feat: kelola jenis surat`

### Task 6: Buat surat dan pratinjau (UI operator)

**Files:**
- Create: `app/Http/Controllers/SuratController.php` (create/store/pratinjau), `resources/js/Pages/Surat/Buat.tsx`, komponen pratinjau kop `resources/js/Components/KopSurat.tsx`
- Modify: `routes/web.php`
- Test: `tests/Feature/SuratControllerTest.php`

**Interfaces:**
- Consumes: `SuratService::terbitkan`, pencarian penduduk anti-oracle fase 1 (nama sebagian, NIK persis 16 digit, maks 20), perangkat desa aktif untuk penandatangan.
- Produces: rute `surat.buat`, `surat.pratinjau` (POST, render tanpa menyimpan/nomor), `surat.store`; draf form tersimpan otomatis di browser dengan masa simpan terbatas dan dibersihkan setelah terbit; pilihan sumber tercatat/manual; pilihan penandatangan kepala/a.n./plt.

- [ ] **Step 1: Tulis tes gagal** — pratinjau tidak membakar nomor; store tanpa `surat.tambah` ditolak; field tambahan wajib kosong ditolak; pencarian NIK sebagian tidak mengembalikan hasil; tanggal surat selalu hari ini walau request mengirim tanggal lain.
- [ ] **Step 2: Jalankan, pastikan gagal** — Run: `php artisan test --filter=SuratControllerTest` Expected: FAIL.
- [ ] **Step 3: Implementasi** controller + UI langkah pilih jenis → warga/manual → isian → pratinjau kop garis ganda → terbitkan; antislop DURING.
- [ ] **Step 4: Jalankan tes + build** — Expected: PASS.
- [ ] **Step 5: Commit** — `feat: buat surat dengan pratinjau`

### Task 7: Halaman cetak A4/F4 dan QR di browser

**Files:**
- Create: `resources/js/Pages/Surat/Cetak.tsx`, komponen QR bundel (library JS kecil, mis. `qrcode` npm, dikunci di lockfile)
- Modify: `app/Http/Controllers/SuratController.php` (cetak dari snapshot), `routes/web.php`
- Test: `tests/Feature/SuratCetakTest.php`

**Interfaces:**
- Consumes: snapshot Task 4, izin `surat.lihat`.
- Produces: rute `surat.cetak` menampilkan snapshot persis (kop beku termasuk logo, isi, penandatangan, QR + teks kode pendek); pilihan kertas A4/F4 mengubah `@page`; selalu terang; petunjuk mematikan header/footer browser pada layar, tidak ikut kertas.

- [ ] **Step 1: Tulis tes gagal** — ubah nama penduduk/template/logo sesudah terbit, cetak tetap snapshot lama; tanpa izin ditolak; kode verifikasi tampil, NIK penuh hanya di badan surat sesuai template, tidak di QR.
- [ ] **Step 2: Jalankan, pastikan gagal** — Run: `php artisan test --filter=SuratCetakTest` Expected: FAIL.
- [ ] **Step 3: Implementasi** halaman cetak + QR lokal dari URL verifikasi.
- [ ] **Step 4: Jalankan tes + build** — Expected: PASS.
- [ ] **Step 5: Commit** — `feat: cetak surat A4/F4 dengan QR verifikasi`

### Task 8: Arsip layanan, detail, batal, dan ekspor CSV

**Files:**
- Modify: `app/Http/Controllers/SuratController.php` (index/show/batal/ekspor), `routes/web.php`
- Create: `resources/js/Pages/Surat/Index.tsx`, `resources/js/Pages/Surat/Detail.tsx`
- Test: `tests/Feature/SuratArsipTest.php`

**Interfaces:**
- Consumes: pola ekspor CSV penduduk fase 1 (`amanCsv`, audit, izin khusus), `SuratService::batalkan`.
- Produces: rute `surat.index` (cari nomor/nama, filter jenis/status/tanggal), `surat.show`, `surat.batal` (`surat.ubah`, alasan wajib), `surat.ekspor` (`surat.ekspor`, CSV tanpa NIK, anti formula injection); cetak ulang dari arsip bertanda di layar.

- [ ] **Step 1: Tulis tes gagal** — filter dan pencarian benar; batal tanpa alasan/izin ditolak; ekspor endpoint langsung tanpa izin ditolak, sel diawali `=`/`+`/`-`/`@` diamankan, tanpa NIK; detail snapshot utuh.
- [ ] **Step 2: Jalankan, pastikan gagal** — Run: `php artisan test --filter=SuratArsipTest` Expected: FAIL.
- [ ] **Step 3: Implementasi** controller + UI arsip antislop DURING.
- [ ] **Step 4: Jalankan tes + build** — Expected: PASS.
- [ ] **Step 5: Commit** — `feat: arsip layanan surat dan ekspor`

### Task 9: Halaman verifikasi publik

**Files:**
- Create: `app/Http/Controllers/VerifikasiSuratController.php`, `resources/views/verifikasi-surat.blade.php`
- Modify: `routes/web.php` (publik, throttle longgar, `noindex`)
- Test: `tests/Feature/VerifikasiSuratTest.php`

**Interfaces:**
- Consumes: `kode_verifikasi` Task 4.
- Produces: GET `/verifikasi/{kode}` tanpa login: nama desa, jenis, nomor, tanggal terbit, nama warga (tersamar sebagian untuk sumber manual), status terbit/dibatalkan; kode salah format apa pun menjawab pesan tidak ditemukan yang sama; tidak ada NIK/KK/alamat/tanggal lahir di respons.

- [ ] **Step 1: Tulis tes gagal** — kode benar menampilkan status; dibatalkan tampil dibatalkan; kode salah dan kode format rusak respons identik; asersi negatif NIK/alamat tidak muncul; header `X-Robots-Tag: noindex`.
- [ ] **Step 2: Jalankan, pastikan gagal** — Run: `php artisan test --filter=VerifikasiSuratTest` Expected: FAIL.
- [ ] **Step 3: Implementasi** Blade ringan terang, rate limit longgar berbasis IP.
- [ ] **Step 4: Jalankan tes** — Expected: PASS.
- [ ] **Step 5: Commit** — `feat: verifikasi keaslian surat publik`

### Task 10: Uji update dari v0.1.0, panduan, dan rilis v0.2.0

**Files:**
- Modify: `docs/panduan-operator.md`, `docs/panduan-instalasi.md` bila perlu, versi aplikasi
- Test: `tests/Feature/UpdateFase2Test.php`, suite penuh

**Interfaces:**
- Consumes: paket update bertanda tangan fase 1, `KatalogJenisSurat::sinkronkan`.
- Produces: bukti update dari skema v0.1.0 (fixture DB lama) ke fase 2: data penduduk/pengaturan utuh, 8 jenis baku muncul, jenis baku terhapus tidak hidup lagi, surat domisili terbit dan terverifikasi; panduan operator bab layanan surat; tag rilis disiapkan (push/tag hanya atas persetujuan pengguna, merge sekali jalan anti-spam CI).

- [ ] **Step 1: Tulis tes gagal** — fixture skema v0.1.0 + jalankan migrasi/sinkronisasi jalur update, asersi di atas.
- [ ] **Step 2: Jalankan, pastikan gagal** bila ada celah update/restore.
- [ ] **Step 3: Perbaiki celah, perbarui panduan, naikkan versi ke 0.2.0.**
- [ ] **Step 4: Verifikasi penuh** — Run: `php artisan test && npm run build` Expected: PASS semua; catat jumlah tes.
- [ ] **Step 5: Commit** — `feat: rilis fase 2 layanan surat v0.2.0`
