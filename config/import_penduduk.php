<?php

return [
    // Batas aman untuk shared hosting cPanel: berkas dan baris dibatasi
    // agar pratinjau serta tiap potongan proses tidak kehabisan memori
    // atau waktu eksekusi.
    'maks_baris' => (int) env('IMPORT_PENDUDUK_MAKS_BARIS', 5000),
    'maks_kb' => (int) env('IMPORT_PENDUDUK_MAKS_KB', 5120),
    'ukuran_potongan' => (int) env('IMPORT_PENDUDUK_UKURAN_POTONGAN', 200),
    // Batas anti zip bomb dan berkas sparse saat membaca streaming.
    'maks_entri_zip' => 200,
    'maks_dekompresi_mb' => 32,
    'maks_kolom' => 64,
    'maks_panjang_sel' => 1000,
    // Berkas unggahan pratinjau kedaluwarsa setelah sekian jam.
    'retensi_jam' => (int) env('IMPORT_PENDUDUK_RETENSI_JAM', 24),
];
