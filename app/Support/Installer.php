<?php

namespace App\Support;

use App\Models\PengaturanDesa;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use PDO;
use PDOException;
use Throwable;

/**
 * Mesin pemasangan AwanDesa untuk shared hosting/VPS berpanel
 * (cPanel/DirectAdmin/aaPanel).
 *
 * Seluruh installer dilindungi token pemasangan sekali pakai dari
 * berkas storage/app/token-pemasangan.txt yang dibuat manual lewat
 * File Manager; tanpa token yang cocok semua endpoint menolak, dan
 * berkas token dimusnahkan setelah pemasangan berhasil.
 *
 * Urutan pemasangan dirancang agar kegagalan di tengah dapat diulang
 * tanpa meninggalkan admin setengah jadi:
 * 1. preflight database tujuan lewat PDO (tidak menulis apa pun;
 *    database yang sudah berisi akun/identitas ditolak),
 * 2. tulis .env secara atomik (kunci khusus lain dipertahankan),
 * 3. migrasi + seeder peran/izin (idempoten, aman diulang),
 * 4. satu transaksi: identitas desa + tanda terpasang + akun admin,
 * 5. berkas kunci storage/app/terpasang.lock ditulis dan diverifikasi,
 *    lalu berkas token dimusnahkan.
 *
 * Installer terkunci permanen bila salah satu benar: berkas kunci ada,
 * pengaturan desa sudah bertanda terpasang_at, atau database sudah
 * berisi akun apa pun (database bukan database segar).
 *
 * Path .env, path berkas kunci, dan jenis koneksi dapat diinjeksikan
 * lewat config awandesa.installer agar tes memakai berkas sementara
 * dan SQLite tanpa menyentuh .env pengembangan. Produksi memakai MySQL.
 */
class Installer
{
    public function envPath(): string
    {
        return (string) config('awandesa.installer.env_path', base_path('.env'));
    }

    public function lockPath(): string
    {
        return (string) config(
            'awandesa.installer.lock_path',
            storage_path('app/terpasang.lock')
        );
    }

    public function koneksi(): string
    {
        return config('awandesa.installer.koneksi') === 'sqlite'
            ? 'sqlite'
            : 'mysql';
    }

    public function tokenPath(): string
    {
        return (string) config(
            'awandesa.installer.token_path',
            storage_path('app/token-pemasangan.txt')
        );
    }

    /** Apakah token yang dimasukkan cocok dengan berkas token. */
    public function tokenCocok(string $token): bool
    {
        return TokenBerkas::cocok($this->tokenPath(), $token);
    }

    /**
     * Hash token berkas untuk disimpan di sesi setelah gerbang token
     * dilewati; null bila berkas token tidak ada/tidak valid.
     */
    public function hashTokenBerkas(): ?string
    {
        $token = TokenBerkas::baca($this->tokenPath());

        return $token === null ? null : hash('sha256', $token);
    }

    /** Apakah hash token di sesi masih cocok dengan berkas token. */
    public function sesiTokenValid(?string $hashSesi): bool
    {
        $hashBerkas = $this->hashTokenBerkas();

        return $hashSesi !== null && $hashBerkas !== null
            && hash_equals($hashBerkas, $hashSesi);
    }

    /**
     * Apakah installer sudah terkunci permanen. Database yang belum
     * terkonfigurasi/belum termigrasi berarti belum terpasang; tetapi
     * database yang sudah terkonfigurasi di .env lalu error dianggap
     * terkunci (fail-closed), bukan membuka installer.
     */
    public function terkunci(): bool
    {
        if (is_file($this->lockPath())) {
            return true;
        }

        try {
            if (Schema::hasTable('pengaturan_desa')
                && PengaturanDesa::query()->whereNotNull('terpasang_at')->exists()) {
                $this->tulisBerkasKunci();

                return true;
            }

            if (Schema::hasTable('users') && User::query()->exists()) {
                $this->tulisBerkasKunci();

                return true;
            }
        } catch (Throwable $e) {
            if ($this->databaseBelumTerpasang($e)) {
                return false;
            }

            return $this->envPunyaKonfigurasiDatabase();
        }

        return false;
    }

    /**
     * Pastikan APP_KEY tersedia sebelum instalasi agar sesi dan CSRF
     * tetap bekerja di hosting segar yang belum punya .env/kunci.
     * Kunci dibuat dan disimpan ke .env tujuan; bila berkas tidak dapat
     * ditulis, kunci sementara dipakai untuk permintaan ini saja.
     */
    public function pastikanAppKey(): void
    {
        if (filled(config('app.key'))) {
            return;
        }

        $kunci = $this->bacaAppKeyDariEnv() ?? $this->buatAppKey();

        // Simpan agar permintaan berikutnya memakai kunci yang sama;
        // kegagalan menulis tidak fatal untuk permintaan ini.
        try {
            $this->tulisEnv(['APP_KEY' => $kunci]);
        } catch (Throwable) {
            // Pemeriksaan server akan menandai .env tidak dapat ditulis.
        }

        config(['app.key' => $kunci]);
        app()->forgetInstance('encrypter');
    }

    /**
     * Tes koneksi ke database tujuan tanpa menulis apa pun selain
     * berkas SQLite kosong pada mode tes.
     *
     * @param  array{db_host: ?string, db_port: ?int, db_nama: string, db_username: ?string, db_password: ?string}  $db
     * @return array{ok: bool, pesan: string}
     */
    public function tesKoneksi(array $db): array
    {
        try {
            $pdo = $this->buatPdo($db);
            $penolakan = $this->preflightDatabaseTujuan($pdo);
            if ($penolakan !== null) {
                return ['ok' => false, 'pesan' => $penolakan];
            }
            $versi = (string) $pdo->query(
                $this->koneksi() === 'sqlite'
                    ? 'SELECT sqlite_version()'
                    : 'SELECT VERSION()'
            )->fetchColumn();
        } catch (PDOException $e) {
            // Detail kesalahan PDO tidak ditampilkan/dicatat: dapat
            // memuat username dan host. Yang dibedakan hanya kelas
            // kegagalannya agar operator tahu harus memeriksa
            // kredensial/database atau host/jaringan.
            return ['ok' => false, 'pesan' => self::pesanGalatKoneksi($e)];
        } catch (Throwable) {
            return [
                'ok' => false,
                'pesan' => 'Koneksi database gagal. Periksa host, port, nama database, '
                    .'username, dan kata sandi di panel hosting '
                    .'(cPanel/DirectAdmin/aaPanel), lalu coba lagi.',
            ];
        }

        return [
            'ok' => true,
            'pesan' => 'Koneksi database berhasil'
                .($versi !== '' ? " (server {$versi})" : '').'.',
        ];
    }

    /**
     * Pesan tes koneksi yang membedakan kredensial/database ditolak
     * server dari host/jaringan tidak terjangkau, berdasarkan kode
     * galat MySQL/MariaDB. Detail mentah PDO (username, host) tidak
     * pernah ikut ditampilkan.
     */
    public static function pesanGalatKoneksi(PDOException $e): string
    {
        $kode = (int) ($e->errorInfo[1] ?? 0);
        $mentah = strtolower($e->getMessage());

        // 1044/1045 akses ditolak, 1049 database tidak ada,
        // 1130 host pengguna database tidak diizinkan menyambung,
        // 1142/1143/1227 hak akses kurang: server terjangkau,
        // isian kredensial/database yang salah.
        if (in_array($kode, [1044, 1045, 1049, 1130, 1142, 1143, 1227], true)
            || str_contains($mentah, 'access denied')
            || str_contains($mentah, 'unknown database')
            || str_contains($mentah, 'is not allowed to connect')) {
            return 'Server database terjangkau, tetapi akses ditolak. '
                .'Periksa nama database, username, dan kata sandi, serta '
                .'pastikan user database sudah ditambahkan ke database '
                .'tersebut dengan hak All Privileges dan host pengguna '
                .'database diizinkan menyambung (biasanya localhost) '
                .'di panel hosting (cPanel/DirectAdmin/aaPanel).';
        }

        // 2002/2003 tidak dapat menyambung, 2005 host tidak dikenal,
        // 2006/2013 sambungan putus: host/port/jaringan, bukan
        // kredensial.
        if (in_array($kode, [2002, 2003, 2005, 2006, 2013], true)
            || str_contains($mentah, 'connection refused')
            || str_contains($mentah, 'getaddrinfo')
            || str_contains($mentah, 'unknown mysql server host')
            || str_contains($mentah, 'timed out')) {
            return 'Server database tidak dapat dihubungi. Periksa host '
                .'dan port database (biasanya localhost dan 3306) dan '
                .'pastikan layanan MySQL/MariaDB berjalan di panel '
                .'hosting (cPanel/DirectAdmin/aaPanel), lalu coba lagi.';
        }

        return 'Koneksi database gagal. Periksa host, port, nama database, '
            .'username, dan kata sandi di panel hosting '
            .'(cPanel/DirectAdmin/aaPanel), lalu coba lagi.';
    }

    /**
     * Jalankan pemasangan penuh. Melempar InstallerGagalException
     * dengan pesan Bahasa Indonesia yang aman ditampilkan.
     *
     * @param  array<string, mixed>  $data  hasil validasi controller
     */
    public function pasang(array $data, string $appUrl): void
    {
        $kunciProses = $this->klaimProses();

        try {
            $this->pasangDiDalamKunci($data, $appUrl);
        } catch (InstallerGagalException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::error('Instalasi AwanDesa gagal', [
                'kelas' => $e::class,
                'pesan' => $this->bersihkanRahasia($e->getMessage(), $data),
            ]);

            throw new InstallerGagalException(
                'Instalasi gagal di tengah jalan dan tidak ada akun admin yang '
                .'dibuat. Periksa kembali isian database lalu coba lagi; langkah '
                .'yang sudah berjalan aman diulang. Bila tetap gagal, periksa '
                .'izin folder storage/ dan bootstrap/cache/ di File Manager.'
            );
        } finally {
            $this->lepasProses($kunciProses);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function pasangDiDalamKunci(array $data, string $appUrl): void
    {
        if ($this->terkunci()) {
            throw new InstallerGagalException(
                'AwanDesa sudah terpasang; installer terkunci permanen.'
            );
        }

        $tes = $this->tesKoneksi($data);
        if (! $tes['ok']) {
            throw new InstallerGagalException($tes['pesan']);
        }

        $isiEnv = $this->isiEnv($data, $appUrl);
        $this->tulisEnv($isiEnv);
        // APP_KEY final .env dipakai sejak sekarang: secret Turnstile
        // yang dienkripsi saat identitas disimpan harus terbaca dengan
        // kunci yang sama setelah pemasangan selesai.
        config(['app.key' => $isiEnv['APP_KEY']]);
        app()->forgetInstance('encrypter');
        $this->hapusCacheKonfigurasi();
        $this->siapkanKoneksiTujuan($data);
        $this->migrasiDanSeed();
        $this->buatAdminDanTandaiTerpasang($data);

        // Berkas kunci terakhir dan diverifikasi. Bila gagal ditulis,
        // pemasangan sebenarnya sudah selesai dan installer tetap
        // terkunci lewat database, tetapi operator harus tahu.
        if (! $this->tulisBerkasKunci()) {
            throw new InstallerGagalException(
                'Pemasangan selesai dan akun admin sudah dibuat, tetapi berkas '
                .'kunci storage/app/terpasang.lock tidak dapat ditulis. Buat '
                .'berkas itu manual lewat File Manager, hapus berkas token '
                .'pemasangan, lalu masuk dengan akun admin yang baru dibuat.'
            );
        }

        // Token sekali pakai dimusnahkan setelah berhasil; installer
        // sudah terkunci berkas kunci + database, jadi kegagalan
        // memusnahkan cukup dilaporkan lewat log.
        if (! TokenBerkas::klaimDanMusnahkan($this->tokenPath())) {
            Log::warning('Berkas token pemasangan tidak dapat dimusnahkan; hapus manual.');
        }
    }

    /**
     * Preflight database tujuan lewat PDO sebelum .env ditulis atau
     * migrasi dijalankan: tabel users/pengaturan_desa yang sudah berisi
     * berarti database bukan database segar. Mengembalikan pesan
     * penolakan, atau null bila database boleh dipakai.
     */
    private function preflightDatabaseTujuan(PDO $pdo): ?string
    {
        foreach (['users', 'pengaturan_desa'] as $tabel) {
            if (! $this->tabelAda($pdo, $tabel)) {
                continue;
            }

            $jumlah = (int) $pdo
                ->query("SELECT COUNT(*) FROM `{$tabel}`")
                ->fetchColumn();

            if ($jumlah > 0) {
                return 'Database tujuan sudah berisi data (tabel '.$tabel.'), '
                    .'jadi pemasangan ditolak tanpa mengubah apa pun. Gunakan '
                    .'database kosong yang baru dibuat di panel hosting '
                    .'(cPanel/DirectAdmin/aaPanel).';
            }
        }

        return null;
    }

    private function tabelAda(PDO $pdo, string $tabel): bool
    {
        if ($this->koneksi() === 'sqlite') {
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = ?"
            );
        } else {
            $stmt = $pdo->prepare(
                'SELECT COUNT(*) FROM information_schema.TABLES '
                .'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
            );
        }
        $stmt->execute([$tabel]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Kesalahan database yang berarti "belum terpasang": tabel belum
     * ada atau berkas SQLite belum ada. Kesalahan lain (koneksi,
     * akses ditolak) bukan tanda database segar.
     */
    private function databaseBelumTerpasang(Throwable $e): bool
    {
        $pesan = strtolower($e->getMessage());

        return str_contains($pesan, 'no such table')
            || str_contains($pesan, "doesn't exist")
            || str_contains($pesan, 'does not exist')
            || str_contains($pesan, 'base table or view not found');
    }

    private function envPunyaKonfigurasiDatabase(): bool
    {
        if (! is_file($this->envPath())) {
            return false;
        }

        $isi = (string) file_get_contents($this->envPath());

        return preg_match('/^\s*(?:export\s+)?DB_CONNECTION\s*=\s*\S+/mi', $isi) === 1
            && preg_match('/^\s*(?:export\s+)?DB_DATABASE\s*=\s*\S+/mi', $isi) === 1;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private function isiEnv(array $data, string $appUrl): array
    {
        $koneksi = $this->koneksi();

        return [
            'APP_NAME' => 'AwanDesa',
            'APP_ENV' => 'production',
            'APP_KEY' => $this->buatAppKey(),
            'APP_DEBUG' => 'false',
            'APP_URL' => $appUrl,
            'APP_LOCALE' => 'id',
            'APP_FALLBACK_LOCALE' => 'id',
            'APP_FAKER_LOCALE' => 'id_ID',
            'LOG_CHANNEL' => 'stack',
            'LOG_LEVEL' => 'warning',
            'DB_CONNECTION' => $koneksi,
            'DB_HOST' => (string) ($data['db_host'] ?? 'localhost'),
            'DB_PORT' => (string) ($data['db_port'] ?? 3306),
            'DB_DATABASE' => (string) $data['db_nama'],
            'DB_USERNAME' => (string) ($data['db_username'] ?? ''),
            'DB_PASSWORD' => (string) ($data['db_password'] ?? ''),
            'SESSION_DRIVER' => 'database',
            'SESSION_LIFETIME' => '120',
            'SESSION_SECURE_COOKIE' => str_starts_with(
                strtolower($appUrl), 'https://'
            ) ? 'true' : 'false',
            'CACHE_STORE' => 'database',
            'QUEUE_CONNECTION' => 'database',
            'FILESYSTEM_DISK' => 'local',
            'BROADCAST_CONNECTION' => 'log',
            'MAIL_MAILER' => 'log',
        ];
    }

    /**
     * Tulis/gabungkan kunci terkelola ke .env secara atomik: kunci lain
     * yang sudah ada dipertahankan, duplikat kunci terkelola dibuang.
     *
     * @param  array<string, string>  $terkelola
     */
    public function tulisEnv(array $terkelola): void
    {
        $path = $this->envPath();
        $dir = dirname($path);

        if (! is_dir($dir) || ! is_writable($dir)) {
            throw new InstallerGagalException(
                'Berkas .env tidak dapat ditulis. Periksa izin folder aplikasi '
                .'di File Manager (755), lalu coba lagi.'
            );
        }

        $barisLama = is_file($path)
            ? (preg_split('/\r\n|\r|\n/', (string) file_get_contents($path)) ?: [])
            : [];

        $hasil = [];
        $sudahDitulis = [];
        foreach ($barisLama as $baris) {
            // Kenali variasi export/spasi/huruf kecil agar kunci
            // terkelola tidak terduplikasi dalam bentuk lain.
            if (preg_match('/^\s*(?:export\s+)?([A-Za-z][A-Za-z0-9_]*)\s*=/i', $baris, $cocok) === 1
                && array_key_exists(strtoupper($cocok[1]), $terkelola)) {
                $kunci = strtoupper($cocok[1]);
                if (! isset($sudahDitulis[$kunci])) {
                    $hasil[] = $kunci.'='.$this->kutipEnv($terkelola[$kunci]);
                    $sudahDitulis[$kunci] = true;
                }

                continue;
            }
            $hasil[] = $baris;
        }

        foreach ($terkelola as $kunci => $nilai) {
            if (! isset($sudahDitulis[$kunci])) {
                $hasil[] = $kunci.'='.$this->kutipEnv($nilai);
            }
        }

        $isi = rtrim(implode("\n", $hasil), "\n")."\n";
        $this->bersihkanSisaEnvSementara($path);
        $sementara = $path.'.tmp-'.bin2hex(random_bytes(6));

        // Berkas sementara dibuat kosong berizin 0600 sebelum isinya
        // ditulis, agar rahasia tidak pernah sesaat terbaca pihak lain.
        $handle = @fopen($sementara, 'x');
        if ($handle === false) {
            throw new InstallerGagalException(
                'Berkas .env tidak dapat ditulis. Periksa izin folder aplikasi '
                .'di File Manager (755), lalu coba lagi.'
            );
        }

        try {
            if (! @chmod($sementara, 0600)
                || (fileperms($sementara) & 0777) !== 0600
                || fwrite($handle, $isi) === false
                || ! fflush($handle)) {
                throw new InstallerGagalException(
                    'Berkas .env tidak dapat ditulis dengan izin aman 600. '
                    .'Periksa izin folder aplikasi di File Manager, lalu coba lagi.'
                );
            }
        } catch (Throwable $e) {
            fclose($handle);
            @unlink($sementara);
            throw $e;
        }
        fclose($handle);

        if (! @rename($sementara, $path)) {
            @unlink($sementara);

            throw new InstallerGagalException(
                'Berkas .env tidak dapat disimpan. Periksa izin folder aplikasi '
                .'di File Manager (755), lalu coba lagi.'
            );
        }

        @chmod($path, 0600);
        if ((fileperms($path) & 0777) !== 0600) {
            throw new InstallerGagalException(
                'Berkas .env tersimpan tetapi izinnya bukan 600. Ubah izin '
                .'.env menjadi 600 lewat File Manager sebelum melanjutkan.'
            );
        }
    }

    /** Hapus sisa berkas .env.tmp-* lama dari pemasangan yang terputus. */
    private function bersihkanSisaEnvSementara(string $path): void
    {
        foreach (glob($path.'.tmp-*') ?: [] as $sisa) {
            if (is_file($sisa) && filemtime($sisa) < time() - 3600) {
                @unlink($sisa);
            }
        }
    }

    private function kutipEnv(string $nilai): string
    {
        if ($nilai === '') {
            return '';
        }

        // Nilai sederhana tanpa kutip; nilai lain dikutip ganda dengan
        // escape agar spasi, #, $, ", dan \ terbaca utuh oleh phpdotenv.
        if (preg_match('/^[A-Za-z0-9._:\/@+-]+$/', $nilai) === 1) {
            return $nilai;
        }

        return '"'.str_replace(
            ['\\', '"', '$'],
            ['\\\\', '\\"', '\\$'],
            $nilai
        ).'"';
    }

    private function bacaAppKeyDariEnv(): ?string
    {
        if (! is_file($this->envPath())) {
            return null;
        }

        $isi = (string) file_get_contents($this->envPath());
        if (preg_match('/^\s*(?:export\s+)?APP_KEY\s*=\s*(.+)$/mi', $isi, $cocok) === 1) {
            $kunci = trim($cocok[1], " \t\"'");

            return $kunci !== '' ? $kunci : null;
        }

        return null;
    }

    private function buatAppKey(): string
    {
        return 'base64:'.base64_encode(random_bytes(32));
    }

    private function hapusCacheKonfigurasi(): void
    {
        $path = (string) config(
            'awandesa.installer.config_cache_path',
            base_path('bootstrap/cache/config.php')
        );

        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function buatPdo(array $data): PDO
    {
        if ($this->koneksi() === 'sqlite') {
            $path = (string) $data['db_nama'];
            $dir = dirname($path);
            if (! is_dir($dir) || ! is_writable($dir)) {
                throw new PDOException('Folder database tidak dapat ditulis.');
            }
            if (! is_file($path)) {
                touch($path);
            }

            return new PDO('sqlite:'.$path, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 5,
            ]);
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $data['db_host'],
            (int) $data['db_port'],
            $data['db_nama'],
        );

        return new PDO(
            $dsn,
            (string) ($data['db_username'] ?? ''),
            (string) ($data['db_password'] ?? ''),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 5,
            ]
        );
    }

    /**
     * Arahkan koneksi bawaan aplikasi ke database tujuan selama
     * pemasangan, lewat koneksi dinamis bernama installer.
     *
     * @param  array<string, mixed>  $data
     */
    private function siapkanKoneksiTujuan(array $data): void
    {
        $koneksi = $this->koneksi();
        $konfigurasi = config("database.connections.{$koneksi}");
        $konfigurasi['url'] = null;

        if ($koneksi === 'sqlite') {
            $konfigurasi['database'] = (string) $data['db_nama'];
        } else {
            $konfigurasi['host'] = (string) $data['db_host'];
            $konfigurasi['port'] = (int) $data['db_port'];
            $konfigurasi['database'] = (string) $data['db_nama'];
            $konfigurasi['username'] = (string) ($data['db_username'] ?? '');
            $konfigurasi['password'] = (string) ($data['db_password'] ?? '');
        }

        config(['database.connections.installer' => $konfigurasi]);
        DB::purge('installer');
        config(['database.default' => 'installer']);
        DB::setDefaultConnection('installer');

        // Katalog izin harus disinkronkan ke database tujuan, bukan
        // dianggap sudah sinkron oleh permintaan/proses sebelumnya.
        app()->forgetInstance('katalog-izin-sinkron');
    }

    private function migrasiDanSeed(): void
    {
        $kodeMigrasi = Artisan::call('migrate', [
            '--database' => 'installer',
            '--force' => true,
            '--no-interaction' => true,
        ]);

        if ($kodeMigrasi !== 0) {
            throw new InstallerGagalException(
                'Migrasi database gagal. Pastikan user database memiliki hak '
                .'All Privileges di panel hosting (cPanel/DirectAdmin/aaPanel), '
                .'lalu coba lagi. Belum ada akun '
                .'admin yang dibuat.'
            );
        }

        $kodeSeed = Artisan::call('db:seed', [
            '--class' => 'Database\\Seeders\\PeranIzinSeeder',
            '--database' => 'installer',
            '--force' => true,
            '--no-interaction' => true,
        ]);

        if ($kodeSeed !== 0) {
            throw new InstallerGagalException(
                'Pengisian peran dan izin gagal. Coba lagi; langkah ini aman '
                .'diulang dan belum ada akun admin yang dibuat.'
            );
        }
    }

    /**
     * Identitas desa, tanda terpasang, dan akun admin pertama dalam
     * satu transaksi: gagal di mana pun berarti tidak ada admin dan
     * desa belum bertanda terpasang.
     *
     * @param  array<string, mixed>  $data
     */
    private function buatAdminDanTandaiTerpasang(array $data): void
    {
        DB::connection('installer')->transaction(function () use ($data): void {
            if (User::query()->lockForUpdate()->first() !== null) {
                throw new InstallerGagalException(
                    'Database tujuan sudah berisi akun, jadi installer tidak '
                    .'membuat admin baru. Gunakan database kosong, atau masuk '
                    .'dengan akun yang sudah ada.'
                );
            }

            $pengaturan = PengaturanDesa::query()->lockForUpdate()->first()
                ?? PengaturanDesa::current();

            if ($pengaturan->terpasang_at !== null) {
                throw new InstallerGagalException(
                    'AwanDesa sudah terpasang; installer terkunci permanen.'
                );
            }

            $pengaturan->fill([
                'nama_desa' => $data['nama_desa'],
                'kecamatan' => $data['kecamatan'],
                'kabupaten' => $data['kabupaten'],
                'provinsi' => $data['provinsi'],
                'kode_wilayah' => $data['kode_wilayah'] ?? null,
                'alamat' => $data['alamat'] ?? null,
                'telepon' => $data['telepon'] ?? null,
                'email' => $data['email_desa'] ?? null,
                'website' => $data['website'] ?? null,
                'nama_kepala_desa' => $data['nama_kepala_desa'] ?? null,
                'turnstile_site_key' => $this->teksOpsional($data['turnstile_site_key'] ?? null),
                // Cast model mengenkripsi secret dengan APP_KEY final.
                'turnstile_secret_key' => $this->teksOpsional($data['turnstile_secret_key'] ?? null),
                'terpasang_at' => now(),
                'versi_terpasang' => VersiApp::terpasang(),
            ])->save();

            $admin = User::create([
                'name' => $data['admin_nama'],
                'username' => $data['admin_username'],
                'email' => null,
                'password' => Hash::make((string) $data['admin_password']),
                'aktif' => true,
            ]);
            $admin->sinkronPeran('admin');
        });
    }

    private function tulisBerkasKunci(): bool
    {
        $path = $this->lockPath();
        $dir = dirname($path);

        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        if (! is_file($path)) {
            @file_put_contents(
                $path,
                'AwanDesa terpasang pada '.now()->toDateTimeString()
                    .' versi '.VersiApp::terpasang().'.
'
                    .'Jangan hapus berkas ini: installer terkunci selama berkas ini ada.
',
                LOCK_EX
            );
        }

        return is_file($path);
    }

    /**
     * Kunci proses eksklusif agar dua pemasangan bersamaan tidak
     * berlomba membuat admin.
     *
     * @return resource|null
     */
    private function klaimProses(): mixed
    {
        $dir = dirname($this->lockPath());
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $handle = @fopen($dir.'/installer-proses.lock', 'c');
        if ($handle === false) {
            // Fail-closed: tanpa kunci proses pemasangan tidak jalan.
            throw new InstallerGagalException(
                'Kunci proses pemasangan tidak dapat dibuat. Periksa izin '
                .'folder storage/app/ di File Manager (755), lalu coba lagi.'
            );
        }

        if (! flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);

            throw new InstallerGagalException(
                'Pemasangan lain sedang berjalan. Tunggu sebentar lalu muat '
                .'ulang halaman ini.'
            );
        }

        return $handle;
    }

    /**
     * @param  resource|null  $handle
     */
    private function lepasProses(mixed $handle): void
    {
        if (is_resource($handle)) {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function teksOpsional(mixed $nilai): ?string
    {
        return is_string($nilai) && trim($nilai) !== '' ? trim($nilai) : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function bersihkanRahasia(string $pesan, array $data): string
    {
        foreach (['db_password', 'admin_password', 'turnstile_secret_key'] as $kunci) {
            $rahasia = (string) ($data[$kunci] ?? '');
            if ($rahasia !== '') {
                $pesan = str_replace($rahasia, '[disembunyikan]', $pesan);
            }
        }

        return $pesan;
    }
}
