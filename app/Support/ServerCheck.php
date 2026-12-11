<?php

namespace App\Support;

/**
 * Pemeriksaan syarat server untuk installer panel hosting
 * (cPanel/DirectAdmin/aaPanel).
 *
 * Setiap item menghasilkan status lulus/peringatan/gagal, nilai saat ini,
 * syaratnya, dan cara memperbaikinya dalam Bahasa Indonesia. Item kritis
 * (PHP, ekstensi, izin folder, .env) memblokir instalasi; batas unggahan
 * dan memori hanya peringatan agar hosting murah tetap dapat memasang,
 * tetapi operator tahu batasnya sejak awal.
 *
 * Nilai server dapat diinjeksikan lewat konstruktor agar dapat diuji
 * tanpa mengubah konfigurasi PHP mesin tes.
 */
class ServerCheck
{
    /** @var list<string> */
    public const EKSTENSI_WAJIB = [
        'pdo_mysql', 'mbstring', 'xml', 'curl', 'zip',
        'gd', 'intl', 'bcmath', 'fileinfo', 'tokenizer',
        'openssl', 'ctype', 'dom', 'json',
        // iconv: bacon-qr-code (QR surat/label) dan parser CSS
        // dompdf memanggilnya tanpa penjaga.
        'iconv',
        // sodium wajib: verifikasi tanda tangan paket update
        // (UpdateService) fatal tanpa ekstensi ini.
        'sodium',
    ];

    public const PHP_MINIMUM = '8.2.0';

    public const UNGGAH_MINIMUM_MB = 16;

    public const MEMORI_MINIMUM_MB = 256;

    /**
     * @param  array<string, bool>|null  $ekstensi  nama ekstensi => terpasang
     * @param  array<string, string>|null  $ini  nilai php.ini yang diperiksa
     * @param  array<string, string>|null  $folder  kunci: storage, storage_app,
     *                                              framework_cache, framework_sessions,
     *                                              framework_views, bootstrap_cache
     */
    public function __construct(
        private ?string $versiPhp = null,
        private ?array $ekstensi = null,
        private ?array $ini = null,
        private ?array $folder = null,
        private ?string $envPath = null,
    ) {
        $this->versiPhp ??= PHP_VERSION;
        $this->ekstensi ??= array_combine(
            self::EKSTENSI_WAJIB,
            array_map(
                fn (string $nama): bool => extension_loaded($nama),
                self::EKSTENSI_WAJIB
            )
        );
        $this->ini ??= [
            'upload_max_filesize' => (string) ini_get('upload_max_filesize'),
            'post_max_size' => (string) ini_get('post_max_size'),
            'memory_limit' => (string) ini_get('memory_limit'),
        ];
        $storage = $this->folder['storage'] ?? storage_path();
        $this->folder = array_merge([
            'storage' => $storage,
            'storage_app' => $storage.'/app',
            'framework_cache' => $storage.'/framework/cache',
            'framework_sessions' => $storage.'/framework/sessions',
            'framework_views' => $storage.'/framework/views',
            'bootstrap_cache' => base_path('bootstrap/cache'),
        ], $this->folder ?? []);
        $this->envPath ??= (string) config(
            'awandesa.installer.env_path',
            base_path('.env')
        );
    }

    /**
     * @return list<array{nama: string, status: string, nilai: string, syarat: string, cara: string, kritis: bool}>
     */
    public function periksa(): array
    {
        $item = [];

        $phpLulus = version_compare($this->versiPhp, self::PHP_MINIMUM, '>=');
        $item[] = $this->item(
            'PHP',
            $phpLulus ? 'lulus' : 'gagal',
            $this->versiPhp,
            'PHP '.self::PHP_MINIMUM.' atau lebih baru',
            'Di panel hosting pilih PHP 8.2 atau lebih baru untuk domain ini '
                .'(cPanel: Select PHP Version/MultiPHP Manager; DirectAdmin: '
                .'Select PHP version; aaPanel: pengaturan PHP situs), '
                .'lalu muat ulang halaman ini.',
            kritis: true,
        );

        foreach (self::EKSTENSI_WAJIB as $nama) {
            $terpasang = $this->ekstensi[$nama] ?? false;
            $item[] = $this->item(
                "Ekstensi {$nama}",
                $terpasang ? 'lulus' : 'gagal',
                $terpasang ? 'terpasang' : 'tidak ada',
                "Ekstensi {$nama} aktif",
                'Di panel hosting aktifkan ekstensi ini '
                    .'(cPanel: Select PHP Version > Extensions; DirectAdmin: '
                    .'Select PHP version; aaPanel: App Store > PHP > '
                    .'Install extensions), lalu muat ulang halaman ini. '
                    .'Bila menu itu tidak ada, minta penyedia hosting mengaktifkannya.',
                kritis: true,
            );
        }

        foreach ([
            'storage' => 'Folder storage',
            'storage_app' => 'Folder storage/app',
            'framework_cache' => 'Folder storage/framework/cache',
            'framework_sessions' => 'Folder storage/framework/sessions',
            'framework_views' => 'Folder storage/framework/views',
            'bootstrap_cache' => 'Folder bootstrap/cache',
        ] as $kunci => $nama) {
            $item[] = $this->itemFolder(
                $nama,
                $this->folder[$kunci],
                "{$nama}/ dapat ditulis server",
            );
        }

        $envDapatDitulis = $this->envDapatDitulis();
        $item[] = $this->item(
            'Berkas .env',
            $envDapatDitulis ? 'lulus' : 'gagal',
            $envDapatDitulis ? 'dapat ditulis' : 'tidak dapat ditulis',
            'Berkas .env dapat dibuat/ditulis installer',
            'Lewat File Manager panel hosting pastikan folder aplikasi dapat ditulis '
                .'(izin 755) dan berkas .env bila sudah ada dapat ditulis pemiliknya. '
                .'Setelah instalasi selesai berkas .env berizin 600; jangan memberi izin 777.',
            kritis: true,
        );

        $item[] = $this->itemUkuran(
            'upload_max_filesize',
            $this->ini['upload_max_filesize'] ?? '',
            self::UNGGAH_MINIMUM_MB,
            'Di pengaturan PHP panel hosting (cPanel: MultiPHP INI Editor; '
                .'DirectAdmin/aaPanel: pengaturan PHP situs) naikkan '
                .'upload_max_filesize dan post_max_size menjadi minimal 16M, '
                .'lalu muat ulang halaman ini.',
        );
        $item[] = $this->itemUkuran(
            'post_max_size',
            $this->ini['post_max_size'] ?? '',
            self::UNGGAH_MINIMUM_MB,
            'Di pengaturan PHP panel hosting naikkan post_max_size '
                .'menjadi minimal 16M (sama atau lebih besar dari upload_max_filesize).',
        );
        $item[] = $this->itemUkuran(
            'memory_limit',
            $this->ini['memory_limit'] ?? '',
            self::MEMORI_MINIMUM_MB,
            'Di pengaturan PHP panel hosting naikkan memory_limit '
                .'menjadi minimal 256M. Bila hosting membatasinya lebih rendah, '
                .'instalasi tetap dapat dilanjutkan tetapi impor data besar bisa gagal.',
        );

        return $item;
    }

    public function semuaKritisLulus(): bool
    {
        foreach ($this->periksa() as $item) {
            if ($item['kritis'] && $item['status'] === 'gagal') {
                return false;
            }
        }

        return true;
    }

    /**
     * Nama item kritis yang gagal, untuk pesan kesalahan ringkas.
     *
     * @return list<string>
     */
    public function kritisGagal(): array
    {
        return array_values(array_map(
            fn (array $item): string => $item['nama'],
            array_filter(
                $this->periksa(),
                fn (array $item): bool => $item['kritis'] && $item['status'] === 'gagal'
            )
        ));
    }

    /**
     * @return array{nama: string, status: string, nilai: string, syarat: string, cara: string, kritis: bool}
     */
    private function item(
        string $nama,
        string $status,
        string $nilai,
        string $syarat,
        string $cara,
        bool $kritis,
    ): array {
        return [
            'nama' => $nama,
            'status' => $status,
            'nilai' => $nilai,
            'syarat' => $syarat,
            'cara' => $cara,
            'kritis' => $kritis,
        ];
    }

    /**
     * @return array{nama: string, status: string, nilai: string, syarat: string, cara: string, kritis: bool}
     */
    private function itemFolder(string $nama, string $path, string $syarat): array
    {
        $dapatDitulis = $this->folderDapatDitulis($path);

        return $this->item(
            $nama,
            $dapatDitulis ? 'lulus' : 'gagal',
            $dapatDitulis ? 'dapat ditulis' : 'tidak dapat ditulis',
            $syarat,
            'Lewat File Manager panel hosting ubah izin folder tersebut menjadi 755 '
                .'(atau 775 bila server memintanya). Jangan memberi izin 777.',
            kritis: true,
        );
    }

    /**
     * @return array{nama: string, status: string, nilai: string, syarat: string, cara: string, kritis: bool}
     */
    private function itemUkuran(
        string $nama,
        string $nilai,
        int $minimumMb,
        string $cara,
    ): array {
        $byte = self::keByte($nilai);
        // -1 (memory_limit) dan 0 (post_max_size) berarti tanpa batas.
        $tanpaBatas = $byte < 0 || ($nama === 'post_max_size' && $byte === 0);
        $lulus = $tanpaBatas || $byte >= $minimumMb * 1024 * 1024;

        return $this->item(
            $nama,
            $lulus ? 'lulus' : 'peringatan',
            $tanpaBatas ? "{$nilai} (tanpa batas)" : $nilai,
            "Minimal {$minimumMb}M",
            $cara,
            kritis: false,
        );
    }

    private function folderDapatDitulis(string $path): bool
    {
        if (! is_dir($path) || ! is_writable($path) || ! $this->bitTulisPemilik($path)) {
            return false;
        }

        // is_writable saja tidak cukup di sebagian hosting (ACL/owner);
        // buktikan dengan berkas probe lalu hapus.
        $probe = $path.'/.awandesa-probe-'.bin2hex(random_bytes(4));
        if (@file_put_contents($probe, 'ok') === false) {
            return false;
        }
        @unlink($probe);

        return true;
    }

    private function envDapatDitulis(): bool
    {
        // Penulisan atomik memakai berkas sementara + rename, jadi
        // folder dan berkas .env (bila sudah ada) sama-sama wajib
        // dapat ditulis.
        $dir = dirname($this->envPath);
        if (! is_dir($dir) || ! is_writable($dir) || ! $this->bitTulisPemilik($dir)) {
            return false;
        }

        return ! is_file($this->envPath)
            || (is_writable($this->envPath) && $this->bitTulisPemilik($this->envPath));
    }

    /**
     * Bit tulis pemilik pada izin berkas/folder. is_writable saja dapat
     * berbohong untuk proses root; folder 555 tetap harus gagal.
     */
    private function bitTulisPemilik(string $path): bool
    {
        $izin = @fileperms($path);

        return $izin !== false && ($izin & 0200) !== 0;
    }

    /** Ubah nilai php.ini seperti 16M/1G/512K/-1 menjadi byte. */
    public static function keByte(string $nilai): int
    {
        $nilai = trim($nilai);
        if ($nilai === '') {
            return 0;
        }
        if ($nilai === '-1') {
            return -1;
        }

        $angka = (float) $nilai;
        $satuan = strtoupper(substr($nilai, -1));

        return (int) match ($satuan) {
            'G' => $angka * 1024 * 1024 * 1024,
            'M' => $angka * 1024 * 1024,
            'K' => $angka * 1024,
            default => $angka,
        };
    }
}
