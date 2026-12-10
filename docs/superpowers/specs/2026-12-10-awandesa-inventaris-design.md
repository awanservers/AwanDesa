# Desain v0.5.0 — Inventaris Aset Desa

Keputusan pengguna: inventaris panel saja, tidak tampil publik sama sekali,
nilai aset tidak diiklankan ke warga. Tidak ada rute publik, tidak masuk
sitemap, tidak ada tautan dari website publik.

## Data aset
- Kode aset unik (wajib, unik case-insensitive bila pola DB mendukung),
  nama wajib, kategori: tanah, bangunan, kendaraan, peralatan, lainnya.
- Jumlah (bilangan positif) dan satuan (mis. unit, bidang, set).
- Kondisi: baik, rusak ringan, rusak berat.
- Lokasi, penanggung jawab, tahun perolehan, sumber perolehan,
  nilai perolehan (rupiah, bilangan bulat >= 0), keterangan.
- Foto opsional privat: validasi gambar raster, encode ulang, EXIF hilang,
  disimpan disk privat, hanya dibuka lewat rute berizin.
- Status: aktif atau dihapuskan (dihapus dari daftar aktif dengan alasan
  dan tanggal penghapusan; catatan tetap ada untuk audit). Hapus permanen
  hanya bila memang perlu dan berizin hapus, tercatat audit.

## Panel
- Menu Inventaris di panel sesuai izin; di HP masuk lembar Lainnya
  navigasi bawah. Peran baru operator-inventaris, tidak otomatis
  diberikan ke peran lama (pola operator-pengaduan).
- Daftar: cari nama/kode, saring kategori, kondisi, lokasi, status;
  urut terbaru/kode/nama; paginasi.
- Ringkasan: jumlah aset dan total nilai per kategori dan per kondisi
  (aset aktif saja), tampil ringkas di atas daftar.
- Tambah/ubah/hapus(kan) berizin modul inventaris lihat/tambah/ubah/hapus.
- Ekspor CSV hasil saring, aman formula injection (pola ekspor surat).
- Cetak laporan rapi terang (pola cetak surat): kop desa, tabel aset
  aktif, total nilai, ruang tanda tangan.
- Audit log semua perubahan; nilai sensitif disamarkan di log aktivitas
  bila pola audit mendukung.

## Keamanan dan data
- Semua rute auth + izin; foto anti-traversal pola PathFoto.
- Backup ikut: tabel inventaris dan foto privat masuk backup/restore.
- Uji update dari v0.4.2 (migrasi MySQL aman, idempoten).
- Antislop DURING: panel dark blue konsisten, tanpa garis aksen kiri,
  tanpa blok kosong raksasa, tabel pas di HP dan desktop.
