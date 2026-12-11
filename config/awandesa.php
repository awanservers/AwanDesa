<?php

return [
    /*
     * Berkas token pemulihan admin sekali pakai. Rute /pemulihan-admin
     * hanya aktif bila berkas ini ada dan berisi token acak minimal 32
     * karakter; berkas dibuat manual lewat File Manager cPanel dan
     * dihapus otomatis setelah pemulihan berhasil.
     */
    'pemulihan_path' => env(
        'AWANDESA_PEMULIHAN_PATH',
        storage_path('app/pemulihan-admin.txt')
    ),

    /* Versi aplikasi yang dicatat saat instalasi selesai. */
    'versi' => env('AWANDESA_VERSI', '0.9.1'),

    /*
     * API aplikasi Android (docs/kontrak-api-android.md). Versi API
     * terkunci di path /api/v1; versi_app_minimum adalah APK
     * tertua yang masih dilayani server ini (app lebih tua
     * mendapat 426 versi_app_usang, kontrak §9).
     */
    'api_versi' => 'v1',
    'api_versi_app_minimum' => env('AWANDESA_API_VERSI_APP_MINIMUM', '0.1.0'),

    // Jendela konfirmasi kata sandi aksi sensitif di app
    // (usulan kontrak §2.3: 15 menit, panel 3 jam).
    'api_konfirmasi_sandi_menit' => (int) env('AWANDESA_API_KONFIRMASI_SANDI_MENIT', 15),

    /*
     * Opt-in rentang proxy privat tambahan di luar bawaan sempit
     * (loopback, bridge Docker 172.16.0.0/12, Cloudflare; lihat
     * App\Http\Middleware\ProxyTepercaya). Isi .env hanya bila
     * proxy/tunnel operator memang berada di rentang privat lain,
     * misalnya AWANDESA_PROXY_PRIVAT_TAMBAHAN=192.168.0.0/16.
     * Daftar CIDR dipisah koma; nilai publik/'*'/meluber keluar
     * rentang privat diabaikan middleware.
     */
    'proxy_privat_tambahan' => env('AWANDESA_PROXY_PRIVAT_TAMBAHAN'),

    /*
     * Backup, restore, dan update manual (admin saja). Paket backup
     * terenkripsi kata sandi (AES-256) dan TIDAK memuat .env. Path
     * dapat diinjeksikan agar tes memakai berkas sementara.
     * update_public_key: kunci publik Ed25519 base64 yang ditanam
     * saat rilis. Paket update wajib bertanda tangan valid; selama
     * kunci belum ditanam update ditolak (checksum saja tidak cukup).
     */
    'backup_path' => env('AWANDESA_BACKUP_PATH', storage_path('app/private/backup')),
    'privat_path' => env('AWANDESA_PRIVAT_PATH', storage_path('app/private')),
    'publik_path' => env('AWANDESA_PUBLIK_PATH', storage_path('app/public')),
    'backup_retensi' => (int) env('AWANDESA_BACKUP_RETENSI', 5),
    'backup_baris_per_potongan' => (int) env('AWANDESA_BACKUP_BARIS_PER_POTONGAN', 1000),
    'backup_berkas_per_potongan' => (int) env('AWANDESA_BACKUP_BERKAS_PER_POTONGAN', 20),
    'backup_maks_entri' => (int) env('AWANDESA_BACKUP_MAKS_ENTRI', 10000),
    'backup_maks_total_byte' => (int) env('AWANDESA_BACKUP_MAKS_TOTAL_BYTE', 1073741824),
    'update_base_path' => env('AWANDESA_UPDATE_BASE_PATH', base_path()),
    'update_public_key' => env('AWANDESA_UPDATE_PUBLIC_KEY'),

    // Cek update tersedia untuk lonceng notifikasi admin:
    // rilis resmi terbaru, ter-cache 6 jam, gagal berarti diam.
    'update_cek_url' => env('AWANDESA_UPDATE_CEK_URL',
        'https://api.github.com/repos/awanservers/AwanDesa/releases/latest'),
    'update_cek_paksa' => env('AWANDESA_UPDATE_CEK_PAKSA', false),

    /*
     * Installer web. Path dapat diinjeksikan agar tes memakai berkas
     * sementara dan tidak menyentuh .env pengembangan. Koneksi sqlite
     * hanya untuk tes/lokal; pemasangan di hosting memakai mysql.
     */
    'installer' => [
        'env_path' => env('AWANDESA_INSTALLER_ENV_PATH', base_path('.env')),
        'lock_path' => env(
            'AWANDESA_INSTALLER_LOCK_PATH',
            storage_path('app/terpasang.lock')
        ),
        'config_cache_path' => env(
            'AWANDESA_INSTALLER_CONFIG_CACHE_PATH',
            base_path('bootstrap/cache/config.php')
        ),
        'koneksi' => env('AWANDESA_INSTALLER_KONEKSI', 'mysql'),
        // Token pemasangan sekali pakai dibuat manual lewat File Manager;
        // tanpa berkas ini installer menolak semua permintaan.
        'token_path' => env(
            'AWANDESA_INSTALLER_TOKEN_PATH',
            storage_path('app/token-pemasangan.txt')
        ),
    ],
];
