# Rencana v0.5.0 — Inventaris Aset Desa

Branch feat/v0.5.0-inventaris dari cdd35c8. Commit lokal saja.
Antislop DURING. Review tiap task.

## Task 1: Skema, model, izin, peran
- Migrasi tabel aset_desa (kode unik, kategori, jumlah, satuan, kondisi,
  lokasi, penanggung jawab, tahun, sumber, nilai, foto_path, keterangan,
  status aktif/dihapus, alasan + tanggal penghapusan, timestamps, indeks
  kategori/kondisi/lokasi/status).
- Model AsetDesa + factory + label kategori/kondisi/status + normalisasi kode.
- KatalogIzin: modul inventaris lihat/tambah/ubah/hapus; peran
  operator-inventaris paket lihat/tambah/ubah (hapus tetap admin/manual);
  sinkronisasi izin update mengikuti pola pengaduan, peran lama tidak
  otomatis dapat akses.
- Tes skema/izin.

## Task 2: Panel CRUD + foto privat
- Controller + rute panel berizin, policy bila pola ada.
- Halaman daftar (cari, saring kategori/kondisi/lokasi/status, paginasi,
  ringkasan jumlah+nilai per kategori/kondisi aset aktif), form tambah/ubah,
  detail, hapuskan dengan alasan, hapus permanen berizin hapus.
- Foto opsional privat EXIF hilang pola FotoPenduduk/PathFoto, rute foto berizin.
- Menu panel + lembar Lainnya HP sesuai izin. Audit log perubahan.
- Tes panel/izin/foto; screenshot daftar dan form/detail.

## Task 3: Ekspor CSV + cetak laporan
- Ekspor CSV hasil saring aman formula injection, izin lihat/ekspor sesuai katalog
  (tambah aksi ekspor bila perlu dan sesuaikan paket peran).
- Cetak laporan terang kop desa, tabel aset aktif hasil saring, total nilai,
  tanda tangan. Tes ekspor/cetak; screenshot cetak bila bisa.

## Task 4: Backup, update, versi, panduan, bukti akhir
- Backup/restore ikut tabel + foto inventaris; tes backup.
- Uji update dari skema v0.4.2; versi 0.5.0 di semua tempat pola lama.
- Panduan operator + README seperlunya.
- Suite penuh, typecheck, build, Pint berkas tersentuh bersih.
- Screenshot akhir daftar dan detail/form ke ~/workspace/awandesa/qa-v050/.

## Task 5: Perbaikan QA instalasi aaPanel (tambahan pengguna)
- HTTPS di belakang Cloudflare Tunnel: request dari proxy privat
  172.17.0.2, X-Forwarded-Proto https diabaikan trustProxies yang hanya
  IP publik Cloudflare. Akibat APP_URL http, tes koneksi installer gagal
  palsu, login benar terdampar di halaman login.
- Perbaiki aman dengan menilai risiko spoofing forwarded untuk rate limit
  dan log IP di shared hosting. Tes regresi proxy privat +
  X-Forwarded-Proto https: APP_URL https, redirect login https,
  tes koneksi tidak gagal palsu.
- Pesan tes koneksi installer bedakan kredensial vs jaringan.
- Login gagal pesan jelas, tidak diam.
- Teks installer netral panel (cPanel/DirectAdmin/aaPanel), cek ekstensi
  sodium atau hapus syarat sesuai pemakaian kode, panduan instalasi
  tambah bagian aaPanel Nginx urutan QA, layar selesai installer
  tampilkan username admin.
