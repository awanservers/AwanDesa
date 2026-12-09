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
    'versi' => env('AWANDESA_VERSI', '1.0.0'),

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
