<?php

namespace App\Services;

use App\Models\AsetDesa;
use App\Models\AuditLog;
use App\Models\PengaturanDesa;
use App\Models\User;
use App\Support\Audit;
use App\Support\KatalogIzin;
use App\Support\KatalogJenisSurat;
use App\Support\KategoriReferensi;
use App\Support\RenderSurat;
use App\Support\VersiApp;
use Carbon\Carbon;
use Closure;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;
use ZipArchive;

/**
 * Backup dan restore AwanDesa untuk shared hosting tanpa worker.
 *
 * Backup dibuat per potongan request berantai (UI memanggil endpoint
 * potongan sampai selesai): tiap potongan menyalin sebagian baris
 * database atau berkas unggahan ke folder kerja privat, potongan
 * terakhir membungkusnya menjadi zip terenkripsi AES-256 dengan kata
 * sandi pilihan admin. Paket berisi dump JSON per tabel dan berkas
 * privat/publik; .env dan tabel ephemeral (sesi, cache, antrean)
 * tidak pernah ikut.
 *
 * Restore hanya menerima paket yang manifest dan checksum-nya valid,
 * dan wajib didahului backup pengaman segar (<24 jam) agar keadaan
 * sebelum restore selalu dapat dikembalikan.
 */
class BackupService
{
    /** Ekstensi unggahan sah aplikasi; selain ini tidak dibackup/direstore. */
    private const EKSTENSI_DIIZINKAN = [
        'publik' => ['png', 'jpg', 'jpeg', 'webp'],
        'privat' => ['png', 'jpg', 'jpeg', 'webp', 'xlsx'],
    ];

    /**
     * Tabel ephemeral yang tidak dibackup dan tidak direstore.
     * Selain ini semua tabel skema ikut backup/restore (daftarTabel),
     * termasuk tabel surat fase 2 (jenis_surat, surat,
     * penghitung_nomor_surat, jenis_surat_baku_terhapus), tabel
     * konten fase 3, tabel pengaduan v0.4.0 beserta foto
     * privatnya di prefix pengaduan/foto, dan tabel aset_desa
     * v0.5.0 beserta foto privatnya di prefix inventaris/foto
     * (berkas privat generik, ekstensi daftar putih saja).
     * personal_access_tokens (token HP aplikasi Android) juga
     * dilewati: restore tidak boleh menghidupkan lagi token yang
     * sudah dicabut, sama seperti sesi panel.
     */
    private const TABEL_DILEWATI = [
        'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches',
        'failed_jobs', 'password_reset_tokens', 'personal_access_tokens',
    ];

    /** @param  (Closure(): void)|null  $migrator  pengganti `migrate` untuk tes */
    public function __construct(private ?Closure $migrator = null) {}

    /** @var array<string, list<string>> */
    private array $cacheKolomTurunan = [];

    /**
     * Kolom turunan otomatis (generated column) satu tabel, mis.
     * nomor_kk_aktif, nik_aktif, jabatan_aktif_unik. Nilainya
     * dihitung database sendiri; mengisinya eksplisit saat insert
     * ditolak MariaDB maupun SQLite. Karena itu kolom ini tidak
     * ditulis ke dump backup dan dilewati saat restore, termasuk
     * restore paket lama yang dump-nya masih memuat kolom itu.
     *
     * @return list<string>
     */
    private function kolomTurunan(string $tabel): array
    {
        if (! isset($this->cacheKolomTurunan[$tabel])) {
            $this->cacheKolomTurunan[$tabel] = array_values(array_map(
                fn (array $kolom): string => $kolom['name'],
                array_filter(
                    Schema::getColumns($tabel),
                    fn (array $kolom): bool => ($kolom['generation'] ?? null) !== null,
                ),
            ));
        }

        return $this->cacheKolomTurunan[$tabel];
    }

    private function backupPath(): string
    {
        return rtrim((string) config('awandesa.backup_path'), '/');
    }

    private function privatPath(): string
    {
        return rtrim((string) config('awandesa.privat_path'), '/');
    }

    private function publikPath(): string
    {
        return rtrim((string) config('awandesa.publik_path'), '/');
    }

    /** Mulai pekerjaan backup; kembalikan id pekerjaan. */
    public function mulai(string $jenis, ?User $pengguna = null, ?string $kataSandi = null): string
    {
        $this->bersihkanStagingKedaluwarsa();
        File::ensureDirectoryExists($this->backupPath());
        $id = Str::random(16);
        $kerja = $this->dirKerja($id);
        File::ensureDirectoryExists("{$kerja}/isi/database");

        $tabel = [];
        $unitTotal = 0;
        foreach ($this->daftarTabel() as $nama) {
            $total = DB::table($nama)->count();
            $tabel[] = ['nama' => $nama, 'total' => $total, 'offset' => 0, 'selesai' => false];
            $unitTotal += max($total, 1);
        }

        $berkas = [];
        foreach (['privat' => $this->privatPath(), 'publik' => $this->publikPath()] as $asal => $akar) {
            foreach ($this->pindaiBerkas($akar) as $relatif) {
                $berkas[] = [
                    'asal' => $asal,
                    'relatif' => $relatif,
                    'entri' => "berkas/{$asal}/{$relatif}",
                ];
            }
        }
        $unitTotal += count($berkas);
        // Cap entri selaras batas paket saat restore (PaketZip).
        if (count($tabel) + count($berkas) + 1 > max(1, (int) config('awandesa.backup_maks_entri', 10000))) {
            File::deleteDirectory($kerja);
            throw ValidationException::withMessages([
                'pekerjaan' => 'Jumlah berkas unggahan melebihi batas paket backup. Hubungi pengelola aplikasi.',
            ]);
        }
        // Unit tambahan untuk tahap finalisasi zip per potongan.
        $unitTotal += count($tabel) + count($berkas);

        $this->simpanState($id, [
            'id' => $id,
            'jenis' => $jenis === 'pengaman' ? 'pengaman' : 'manual',
            'dibuat' => now()->toIso8601String(),
            'tabel' => $tabel,
            'berkas' => $berkas,
            'berkas_selesai' => 0,
            'unit_total' => max($unitTotal, 1),
            'unit_selesai' => 0,
            'pemilik_id' => $pengguna?->getKey(),
            // Hash untuk memastikan potongan lanjutan memakai kata
            // sandi yang sama; kata sandi aslinya tidak disimpan.
            'sandi_hash' => $kataSandi !== null ? Hash::make($kataSandi) : null,
            'tahap' => 'isi',
        ]);

        return $id;
    }

    /**
     * Kerjakan satu potongan. Kata sandi hanya dipakai pada potongan
     * terakhir untuk mengenkripsi zip dan tidak pernah disimpan.
     *
     * @return array{selesai: bool, persen: int, nama: string|null}
     */
    public function potongan(string $id, string $kataSandi, ?User $pengguna = null): array
    {
        $kerja = $this->dirKerja($id);
        if (! is_file("{$kerja}/state.json")) {
            throw ValidationException::withMessages([
                'pekerjaan' => 'Pekerjaan backup tidak ditemukan. Mulai backup baru.',
            ]);
        }
        $kunci = fopen("{$kerja}/kunci.lock", 'cb');
        // Satu potongan pada satu waktu: klik ganda/tab lain menunggu.
        flock($kunci, LOCK_EX);
        try {
            return $this->potonganDalam($id, $kataSandi, $pengguna);
        } finally {
            flock($kunci, LOCK_UN);
            fclose($kunci);
        }
    }

    /** @return array{selesai: bool, persen: int, nama: string|null} */
    private function potonganDalam(string $id, string $kataSandi, ?User $pengguna): array
    {
        $state = $this->bacaState($id);
        $this->pastikanPemilikDanSandi($state, $kataSandi, $pengguna);
        $kerja = $this->dirKerja($id);
        $barisPerPotongan = max(1, (int) config('awandesa.backup_baris_per_potongan', 1000));

        foreach ($state['tabel'] as $i => $tabel) {
            if ($tabel['selesai']) {
                continue;
            }
            $kolom = Schema::getColumnListing($tabel['nama']);
            $query = DB::table($tabel['nama']);
            if ($kolom !== []) {
                $query->orderBy($kolom[0]);
            }
            $baris = $query->offset($tabel['offset'])->limit($barisPerPotongan)->get();
            $turunan = $this->kolomTurunan($tabel['nama']);
            $tujuan = "{$kerja}/isi/database/{$tabel['nama']}.json";
            $handle = fopen($tujuan, $tabel['offset'] === 0 ? 'wb' : 'ab');
            foreach ($baris as $satu) {
                // Nilai biner bukan UTF-8 sah dibungkus base64 agar
                // tidak hilang diam-diam saat di-JSON-kan.
                $data = array_map(
                    fn (mixed $nilai): mixed => is_string($nilai) && ! mb_check_encoding($nilai, 'UTF-8')
                        ? ['__b64' => base64_encode($nilai)]
                        : $nilai,
                    array_diff_key((array) $satu, array_flip($turunan))
                );
                fwrite($handle, json_encode($data, JSON_UNESCAPED_UNICODE)."\n");
            }
            fclose($handle);

            $state['tabel'][$i]['offset'] += $baris->count();
            $state['unit_selesai'] += max($baris->count(), $tabel['total'] === 0 ? 1 : 0);
            if ($baris->count() < $barisPerPotongan
                || $state['tabel'][$i]['offset'] >= $tabel['total']) {
                $state['tabel'][$i]['selesai'] = true;
                if (! file_exists($tujuan)) {
                    File::put($tujuan, '');
                }
            }
            $this->simpanState($id, $state);

            return $this->progres($state);
        }

        $berkasPerPotongan = max(1, (int) config('awandesa.backup_berkas_per_potongan', 20));
        $diambil = 0;
        $byteDiambil = 0;
        while ($state['berkas_selesai'] < count($state['berkas'])
            && $diambil < $berkasPerPotongan && $byteDiambil < 33554432) {
            $berkas = $state['berkas'][$state['berkas_selesai']];
            $akar = $berkas['asal'] === 'privat' ? $this->privatPath() : $this->publikPath();
            $sumber = "{$akar}/{$berkas['relatif']}";
            $tujuan = "{$kerja}/isi/{$berkas['entri']}";
            File::ensureDirectoryExists(dirname($tujuan));
            if (is_file($sumber)) {
                if (! File::copy($sumber, $tujuan)) {
                    throw PaketZip::galat("Gagal menyalin berkas {$berkas['relatif']} untuk backup.");
                }
                $byteDiambil += (int) filesize($sumber);
            } else {
                // Berkas hilang di tengah backup: catat kosong agar
                // manifest tetap konsisten, bukan menggagalkan backup.
                File::put($tujuan, '');
            }
            $state['berkas_selesai']++;
            $state['unit_selesai']++;
            $diambil++;
        }
        if ($state['berkas_selesai'] < count($state['berkas'])) {
            $this->simpanState($id, $state);

            return $this->progres($state);
        }

        return $this->finalisasiPotongan($state, $kataSandi, $pengguna);
    }

    /** Batalkan pekerjaan backup yang belum selesai. */
    public function batalkan(string $id, ?User $pengguna = null): void
    {
        $kerja = $this->dirKerja($id);
        $kunci = is_dir($kerja) ? fopen("{$kerja}/kunci.lock", 'cb') : null;
        if ($kunci !== null) {
            flock($kunci, LOCK_EX);
        }
        try {
            $state = $this->bacaState($id);
            if (($state['pemilik_id'] ?? null) !== null
                && $pengguna?->getKey() !== $state['pemilik_id']) {
                throw ValidationException::withMessages([
                    'pekerjaan' => 'Pekerjaan backup ini milik admin lain.',
                ]);
            }
            File::deleteDirectory($kerja);
        } finally {
            if ($kunci !== null) {
                flock($kunci, LOCK_UN);
                fclose($kunci);
            }
        }
    }

    /** @param  array<string, mixed>  $state */
    private function pastikanPemilikDanSandi(array $state, string $kataSandi, ?User $pengguna): void
    {
        if (($state['pemilik_id'] ?? null) !== null
            && $pengguna?->getKey() !== $state['pemilik_id']) {
            throw ValidationException::withMessages([
                'pekerjaan' => 'Pekerjaan backup ini milik admin lain.',
            ]);
        }
        if (! empty($state['sandi_hash']) && ! Hash::check($kataSandi, $state['sandi_hash'])) {
            throw ValidationException::withMessages([
                'kata_sandi' => 'Kata sandi tidak sama dengan kata sandi saat backup dimulai.',
            ]);
        }
    }

    /** Pekerjaan backup yang belum selesai (terbaru), untuk dilanjutkan UI. */
    public function pekerjaanAktif(?User $pengguna = null): ?array
    {
        $this->bersihkanStagingKedaluwarsa();
        $terbaru = null;
        foreach (File::glob($this->backupPath().'/.kerja-*/state.json') ?: [] as $path) {
            $state = json_decode((string) File::get($path), true);
            if (is_array($state)
                && ($pengguna === null || ($state['pemilik_id'] ?? null) === null
                    || $state['pemilik_id'] === $pengguna->getKey())
                && ($terbaru === null || $state['dibuat'] > $terbaru['dibuat'])) {
                $terbaru = $state;
            }
        }
        if ($terbaru === null) {
            return null;
        }

        return [
            'id' => $terbaru['id'],
            'jenis' => $terbaru['jenis'],
            'dibuat' => $terbaru['dibuat'],
            'persen' => $this->persen($terbaru),
        ];
    }

    /**
     * Daftar backup tersimpan di server, terbaru dulu. Umur dan
     * label tanggal dihitung dari waktu buat sebenarnya pada meta
     * (bukan nama berkas yang memakai UTC), ditampilkan dalam
     * Asia/Jakarta. Backup pengaman hanya dapat dipilih untuk
     * restore/update bila umurnya tidak lebih dari 24 jam. Meta
     * dengan waktu buat rusak atau di masa depan tidak membuat
     * daftar gagal: umurnya tidak diketahui, tidak dapat dipilih,
     * dan urutannya di belakang yang waktunya sah.
     *
     * @return list<array{nama: string, jenis: string, dibuat: string, dibuat_label: string, umur_detik: int, umur_label: string, dapat_dipilih_pengaman: bool, ukuran: int, versi_app: string}>
     */
    public function daftar(): array
    {
        $this->bersihkanStagingKedaluwarsa();
        $hasil = [];
        foreach (File::glob($this->backupPath().'/*.json') ?: [] as $metaPath) {
            $meta = json_decode((string) File::get($metaPath), true);
            if (is_array($meta) && isset($meta['nama'])
                && is_string($meta['nama'])
                && preg_match('/^(backup|pengaman)-[A-Za-z0-9-]+\.zip$/', $meta['nama']) === 1
                && is_file($this->backupPath().'/'.$meta['nama'])) {
                $hasil[] = $this->lengkapiMeta($meta);
            }
        }
        usort($hasil, function (array $a, array $b): int {
            $aSah = $a['umur_detik'] !== PHP_INT_MAX;
            $bSah = $b['umur_detik'] !== PHP_INT_MAX;
            if ($aSah !== $bSah) {
                return $aSah ? -1 : 1;
            }

            return $aSah
                ? strcmp($b['dibuat'], $a['dibuat'])
                : strcmp($a['nama'], $b['nama']);
        });

        return $hasil;
    }

    /**
     * Lengkapi meta backup dengan umur, label tanggal Jakarta,
     * dan kelayakan dipilih sebagai backup pengaman.
     *
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    private function lengkapiMeta(array $meta): array
    {
        $dibuat = $this->parseDibuatMeta($meta['dibuat'] ?? null);
        // Waktu buat di masa depan tidak dipercaya: dulu umurnya
        // ter-clamp 0 sehingga pengaman masa depan bisa dipilih
        // melewati batas 24 jam. Sekarang sama seperti parse
        // gagal, umurnya tidak diketahui dan tidak dapat dipilih.
        $umurDetik = $dibuat === null || $dibuat->timestamp > now()->timestamp
            ? PHP_INT_MAX
            : now()->timestamp - $dibuat->timestamp;
        $jakarta = $dibuat?->copy()->setTimezone('Asia/Jakarta');
        $versi = $meta['versi_app'] ?? null;

        return [
            ...$meta,
            'nama' => (string) $meta['nama'],
            'jenis' => ($meta['jenis'] ?? null) === 'pengaman' ? 'pengaman' : 'manual',
            'dibuat' => is_string($meta['dibuat'] ?? null) ? $meta['dibuat'] : '',
            'dibuat_label' => $jakarta === null
                ? 'waktu buat tidak diketahui'
                : RenderSurat::formatTanggalIndonesia($jakarta)
                    .' pukul '.$jakarta->format('H.i').' WIB',
            'umur_detik' => $umurDetik,
            'umur_label' => $this->labelUmur($umurDetik),
            'dapat_dipilih_pengaman' => ($meta['jenis'] ?? null) === 'pengaman'
                && $umurDetik <= 24 * 3600,
            'ukuran' => is_numeric($meta['ukuran'] ?? null)
                ? (int) $meta['ukuran'] : 0,
            'versi_app' => is_scalar($versi) && (string) $versi !== ''
                ? (string) $versi : 'tidak diketahui',
        ];
    }

    /**
     * Parse waktu buat meta secara ketat. Aplikasi menulis
     * ISO 8601 (now()->toIso8601String()); bentuk lain, tanggal
     * kalender tidak sah (30 Februari), string kosong (yang oleh
     * Carbon::parse dibaca sebagai sekarang), dan nilai bukan
     * string dianggap rusak, bukan ditebak.
     */
    private function parseDibuatMeta(mixed $nilai): ?Carbon
    {
        if (! is_string($nilai)
            || preg_match(
                '/^(\d{4})-(\d{2})-(\d{2})'
                .'(?:[T ](\d{2}):(\d{2})(?::(\d{2})(?:\.\d+)?)?'
                .'\s*(?:Z|[+-]\d{2}:?\d{2})?)?$/',
                trim($nilai),
                $m,
            ) !== 1
            || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            || (isset($m[4]) && $m[4] !== ''
                && ((int) $m[4] > 23 || (int) $m[5] > 59
                    || (isset($m[6]) && $m[6] !== '' && (int) $m[6] > 59)))) {
            return null;
        }

        try {
            return Carbon::parse(trim($nilai));
        } catch (Throwable) {
            return null;
        }
    }

    /** Umur backup dalam bahasa manusia, mis. "7 jam 30 menit". */
    private function labelUmur(int $detik): string
    {
        if ($detik === PHP_INT_MAX) {
            return 'umur tidak diketahui';
        }
        if ($detik < 3600) {
            return max(1, intdiv($detik, 60)).' menit';
        }
        if ($detik < 24 * 3600) {
            $jam = intdiv($detik, 3600);
            $menit = intdiv($detik % 3600, 60);

            return $menit > 0 ? "{$jam} jam {$menit} menit" : "{$jam} jam";
        }
        $hari = intdiv($detik, 24 * 3600);
        $jam = intdiv($detik % (24 * 3600), 3600);

        return $jam > 0 ? "{$hari} hari {$jam} jam" : "{$hari} hari";
    }

    /** Path berkas backup untuk diunduh, atau null bila nama tidak sah. */
    public function pathUnduh(string $nama): ?string
    {
        if (preg_match('/^(backup|pengaman)-[A-Za-z0-9-]+\.zip$/', $nama) !== 1) {
            return null;
        }
        $path = $this->backupPath().'/'.$nama;

        return is_file($path) ? $path : null;
    }

    /** Hapus berkas backup + metanya dari server. False bila nama tidak sah/tidak ada. */
    public function hapus(string $nama): bool
    {
        if ($this->pathUnduh($nama) === null) {
            return false;
        }
        File::delete($this->backupPath().'/'.$nama);
        File::delete($this->backupPath().'/'.pathinfo($nama, PATHINFO_FILENAME).'.json');

        return true;
    }

    /**
     * Backup pengaman wajib ada dan berumur tidak lebih 24 jam
     * sebelum restore/update. Meta rusak atau waktu buat di masa
     * depan juga ditolak di server, walau dipaksakan klien.
     */
    public function pastikanPengamanSegar(?string $nama): string
    {
        $ditemukan = null;
        foreach ($this->daftar() as $meta) {
            if ($meta['nama'] === $nama) {
                $ditemukan = $meta;
                if ($meta['dapat_dipilih_pengaman']) {
                    $this->pastikanIntegritasPengaman($meta);

                    return $nama;
                }
            }
        }
        throw ValidationException::withMessages([
            'backup_pengaman' => ($nama === null || trim($nama) === '')
                ? 'Backup pengaman belum dipilih. Buat backup pengaman terlebih dahulu '
                    .'(menu Backup & Restore, jenis pengaman, maksimal berumur 24 jam), '
                    .'lalu pilih backup itu di sini sebelum melanjutkan.'
                : ($ditemukan !== null
                    && $ditemukan['umur_label'] === 'umur tidak diketahui'
                    ? "Backup pengaman {$nama} umurnya tidak diketahui "
                        .'(waktu buat pada meta rusak atau di masa depan), '
                        .'jadi tidak dapat dipilih. Buat backup pengaman baru, '
                        .'lalu pilih backup itu di sini.'
                    : "Backup pengaman {$nama} tidak ditemukan atau sudah berumur lebih dari "
                        .'24 jam. Buat backup pengaman baru, lalu pilih backup itu di sini.'),
        ]);
    }

    /** Pengaman harus utuh: ukuran cocok, zip terbaca, semua entri terenkripsi. */
    private function pastikanIntegritasPengaman(array $meta): void
    {
        $path = $this->backupPath().'/'.$meta['nama'];
        $zip = new ZipArchive;
        $sah = is_file($path)
            && (int) ($meta['ukuran'] ?? 0) === (int) filesize($path)
            && $zip->open($path) === true
            && $zip->statName('manifest.json') !== false;
        if ($sah) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                if (($zip->statIndex($i)['encryption_method'] ?? 0) === 0) {
                    $sah = false;
                    break;
                }
            }
            $zip->close();
        }
        if (! $sah) {
            throw ValidationException::withMessages([
                'backup_pengaman' => 'Backup pengaman rusak. Buat backup pengaman baru.',
            ]);
        }
    }

    /**
     * Restore paket backup: validasi penuh sebelum data disentuh,
     * lalu tukar berkas dan ganti isi database dalam transaksi.
     * Kegagalan di tengah mengembalikan berkas lama.
     */
    public function restore(string $pathPaket, string $kataSandi, ?string $namaPengaman, User $pengguna): void
    {
        $pengaman = $this->pastikanPengamanSegar($namaPengaman);
        ['zip' => $zip, 'manifest' => $manifest] = PaketZip::bukaTervalidasi($pathPaket, $kataSandi, wajibTerenkripsi: true);
        $rollback = null;

        try {
            if (($manifest['jenis'] ?? null) !== 'backup') {
                throw PaketZip::galat('Paket ini bukan paket backup AwanDesa.');
            }
            $versiPaket = (string) ($manifest['versi_app'] ?? '');
            if ($versiPaket === '' || version_compare($versiPaket, VersiApp::terpasang(), '>')) {
                throw PaketZip::galat(
                    "Paket dibuat aplikasi versi {$versiPaket} yang lebih baru dari versi terpasang. "
                    .'Perbarui aplikasi terlebih dahulu.'
                );
            }
            $tabelPaket = [];
            foreach (array_keys($manifest['berkas']) as $entri) {
                if (preg_match('#^database/([a-z0-9_]+)\.json$#', $entri, $m) === 1) {
                    $tabelPaket[] = $m[1];
                } elseif (preg_match('#^berkas/(privat|publik)/(.+)$#', $entri, $m) === 1) {
                    // Hanya ekstensi unggahan sah; php/htaccess/dotfile
                    // di tingkat mana pun ditolak sebelum data disentuh.
                    if (! $this->berkasDiizinkan($m[1], $m[2])) {
                        throw PaketZip::galat("Berkas paket tidak diizinkan: {$entri}");
                    }
                } else {
                    throw PaketZip::galat("Entri paket tidak dikenal: {$entri}");
                }
            }
            $tabelDikenal = $this->daftarTabel();
            foreach ($tabelPaket as $tabel) {
                if (! in_array($tabel, $tabelDikenal, true)) {
                    throw PaketZip::galat("Tabel {$tabel} dalam paket tidak dikenal aplikasi ini.");
                }
            }
            // Kelengkapan dinilai terhadap skema paket itu sendiri
            // (daftar tabel di manifest), bukan skema saat ini: backup
            // versi lama tetap dapat direstore, tabel yang baru ada
            // di versi sekarang dihapus lalu dibuat kembali kosong
            // oleh migrasi. Paket lama tanpa daftar tabel wajib
            // memuat tabel inti.
            $tabelManifest = $manifest['tabel'] ?? null;
            if (is_array($tabelManifest)) {
                $hilang = array_diff($tabelManifest, $tabelPaket);
                $lebih = array_diff($tabelPaket, $tabelManifest);
                if ($hilang !== [] || $lebih !== []) {
                    throw PaketZip::galat(
                        'Paket backup tidak lengkap terhadap manifestnya'
                        .($hilang !== [] ? ', tabel hilang: '.implode(', ', $hilang) : '')
                        .($lebih !== [] ? ', tabel tak terdaftar: '.implode(', ', $lebih) : '')
                        .'.'
                    );
                }
            } else {
                $hilang = array_diff(['users', 'pengaturan_desa', 'migrations'], $tabelPaket);
                if ($hilang !== []) {
                    throw PaketZip::galat(
                        'Paket backup tidak lengkap, tabel inti hilang: '.implode(', ', $hilang).'.'
                    );
                }
            }

            $staging = $this->backupPath().'/.restore-'.Str::random(12);
            File::ensureDirectoryExists($staging);
            try {
                foreach (array_keys($manifest['berkas']) as $entri) {
                    PaketZip::ekstrakEntri($zip, $entri, "{$staging}/{$entri}");
                }
                $rollback = $this->terapkanRestore($staging, $tabelPaket);
            } finally {
                File::deleteDirectory($staging);
            }
        } finally {
            $zip->close();
        }

        // Samakan skema bila backup berasal dari versi lebih lama.
        // Migrasi gagal: data dan berkas sebelum restore dikembalikan
        // dari salinan rollback, bukan dibiarkan setengah jadi.
        try {
            $this->jalankanMigrasi();
        } catch (Throwable $e) {
            $catatan = $this->pulihkanRollback($rollback, $tabelPaket);
            throw PaketZip::galat(
                'Migrasi setelah restore gagal: '.$this->pesanGalatAman($e).' '.$catatan
                ." Backup pengaman: {$pengaman}."
            );
        }
        if ($rollback !== null) {
            File::deleteDirectory($rollback);
        }

        // Cabut semua sesi: akun dan kata sandi bisa berubah oleh restore.
        // Token HP aplikasi Android ikut dicabut dengan alasan
        // yang sama; tabelnya memang tidak ikut isi backup.
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->delete();
        }
        if (Schema::hasTable('personal_access_tokens')) {
            DB::table('personal_access_tokens')->delete();
        }
        // Cookie "ingat saya" dari masa backup tidak boleh hidup
        // lagi sesudah restore; rotasi semua remember_token.
        if (Schema::hasColumn('users', 'remember_token')) {
            DB::table('users')->update(['remember_token' => null]);
        }

        // Akun pelaku mungkin tidak ada di database hasil restore;
        // audit tetap dicatat dengan snapshot username.
        AuditLog::create([
            'user_id' => User::whereKey($pengguna->getKey())->exists() ? $pengguna->getKey() : null,
            'username' => $pengguna->username ?? $pengguna->name,
            'aksi' => 'backup.restore',
            'model_type' => PengaturanDesa::class,
            'model_id' => PengaturanDesa::current()->getKey(),
            'perubahan' => [
                'versi_paket' => [null, $versiPaket],
                'backup_pengaman' => [null, $pengaman],
            ],
            'ip' => request()?->ip(),
            'user_agent' => request()?->userAgent(),
        ]);
    }

    /**
     * Terapkan restore, kembalikan path salinan rollback (berkas lama
     * + dump database lama) yang baru boleh dihapus setelah migrasi
     * pasca-restore berhasil.
     *
     * @param  list<string>  $tabelPaket
     */
    private function terapkanRestore(string $staging, array $tabelPaket): string
    {
        $rollback = $this->backupPath().'/.rollback-'.Str::random(12);
        $tabelSaatIni = $this->daftarTabel();
        $tabelBaru = array_values(array_diff($tabelSaatIni, $tabelPaket));
        try {
            File::ensureDirectoryExists("{$rollback}/database");
            // Dump semua tabel saat ini (termasuk tabel baru yang akan
            // dihapus) + skemanya, agar rollback tuntas. Kegagalan di
            // sini belum menyentuh data; salinan parsial dibersihkan.
            $this->dumpDatabase("{$rollback}/database", $tabelSaatIni);
            $skema = [];
            foreach ($tabelBaru as $tabel) {
                $skema[$tabel] = $this->skemaTabel($tabel);
            }
            File::put("{$rollback}/meta.json", json_encode([
                'tabel' => $tabelSaatIni,
                'skema_tabel_baru' => $skema,
            ]));
        } catch (Throwable) {
            File::deleteDirectory($rollback);
            throw PaketZip::galat(
                'Restore gagal sebelum data disentuh. Coba lagi; bila berulang hubungi pengelola hosting.'
            );
        }

        $ditukar = [];
        $gagalAsal = null;
        try {
            foreach (['privat' => $this->privatPath(), 'publik' => $this->publikPath()] as $asal => $akar) {
                // Catat SEBELUM menukar: kegagalan di tengah tukar
                // tetap masuk daftar yang harus dipulihkan.
                $ditukar[] = $asal;
                $gagalAsal = $asal;
                $this->tukarDirektori($akar, "{$staging}/berkas/{$asal}", "{$rollback}/{$asal}", $asal === 'privat');
                $gagalAsal = null;
            }
            $this->gantiDatabase("{$staging}/database", $tabelPaket);
            // Tabel versi baru yang tidak ada di paket dihapus agar
            // migrasi pasca-restore membuatnya kembali kosong.
            Schema::disableForeignKeyConstraints();
            try {
                foreach ($tabelBaru as $tabel) {
                    Schema::dropIfExists($tabel);
                }
            } finally {
                Schema::enableForeignKeyConstraints();
            }
        } catch (Throwable $e) {
            // tukarDirektori memulihkan dirinya sendiri bila gagal di
            // tengah (kode 1); direktori itu tidak ditukar balik lagi.
            $perluPulih = $ditukar;
            if ($e instanceof DomainException && $e->getCode() === 1 && $gagalAsal !== null) {
                $perluPulih = array_diff($perluPulih, [$gagalAsal]);
            }
            $gagalPulih = null;
            foreach ($perluPulih as $asal) {
                try {
                    $akar = $asal === 'privat' ? $this->privatPath() : $this->publikPath();
                    $this->tukarDirektori($akar, "{$rollback}/{$asal}", "{$rollback}/gagal-{$asal}", $asal === 'privat');
                } catch (Throwable $ePulih) {
                    // Direktori lain tetap dicoba dipulihkan.
                    $gagalPulih ??= $ePulih;
                }
            }
            try {
                // Database mungkin sudah terganti/terhapus sebagian:
                // kembalikan dari dump rollback.
                $this->pulihkanDatabaseRollback($rollback);
            } catch (Throwable $ePulih) {
                $gagalPulih ??= $ePulih;
            }
            if ($gagalPulih !== null) {
                // Salinan rollback TIDAK dihapus bila pemulihan gagal.
                throw PaketZip::galat(
                    'Restore gagal ('.$this->pesanGalatAman($e).') dan pengembalian juga gagal ('
                    .$this->pesanGalatAman($gagalPulih)."). Salinan keadaan lama dipertahankan di {$rollback}."
                );
            }
            File::deleteDirectory($rollback);
            throw $e instanceof ValidationException ? $e : PaketZip::galat(
                'Restore gagal dan data lama dipertahankan: '.$this->pesanGalatAman($e)
            );
        }

        return $rollback;
    }

    /**
     * Kembalikan keadaan sebelum restore dari salinan rollback.
     * Kembalikan catatan untuk pesan galat; salinan hanya dihapus
     * bila pengembalian tuntas.
     *
     * @param  list<string>  $tabelPaket
     */
    private function pulihkanRollback(?string $rollback, array $tabelPaket): string
    {
        if ($rollback === null || ! is_dir($rollback)) {
            return 'Salinan rollback tidak tersedia; pulihkan dari backup pengaman.';
        }
        $gagal = null;
        foreach (['privat' => $this->privatPath(), 'publik' => $this->publikPath()] as $asal => $akar) {
            try {
                $this->tukarDirektori($akar, "{$rollback}/{$asal}", "{$rollback}/gagal-{$asal}", $asal === 'privat');
            } catch (Throwable $e) {
                $gagal ??= $e;
            }
        }
        try {
            $this->pulihkanDatabaseRollback($rollback);
        } catch (Throwable $e) {
            $gagal ??= $e;
        }
        if ($gagal !== null) {
            return 'Pengembalian otomatis gagal ('.$this->pesanGalatAman($gagal)
                ."); salinan keadaan lama dipertahankan di {$rollback}, pulihkan manual atau dari backup pengaman.";
        }
        File::deleteDirectory($rollback);

        return 'Data dan berkas sebelum restore sudah dikembalikan.';
    }

    /** Buat kembali tabel baru yang terhapus lalu isi semua tabel dari dump rollback. */
    private function pulihkanDatabaseRollback(string $rollback): void
    {
        $meta = json_decode((string) File::get("{$rollback}/meta.json"), true);
        $tabel = is_array($meta['tabel'] ?? null) ? $meta['tabel'] : [];
        Schema::disableForeignKeyConstraints();
        try {
            foreach (($meta['skema_tabel_baru'] ?? []) as $nama => $sql) {
                if (is_string($sql) && $sql !== '' && ! Schema::hasTable($nama)) {
                    DB::statement($sql);
                }
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
        $this->gantiDatabase("{$rollback}/database", $tabel);
    }

    /** SQL CREATE TABLE untuk membuat kembali tabel yang dihapus restore. */
    private function skemaTabel(string $tabel): ?string
    {
        $driver = DB::connection()->getDriverName();
        if ($driver === 'sqlite') {
            $baris = DB::selectOne(
                "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?", [$tabel]
            );

            return $baris->sql ?? null;
        }
        if ($driver === 'mysql') {
            $baris = DB::selectOne("SHOW CREATE TABLE `{$tabel}`");
            $nilai = $baris !== null ? array_values((array) $baris) : [];

            return isset($nilai[1]) ? (string) $nilai[1] : null;
        }

        return null;
    }

    /** @param  list<string>  $tabel */
    private function dumpDatabase(string $dir, array $tabel): void
    {
        foreach ($tabel as $nama) {
            $kolom = Schema::getColumnListing($nama);
            $turunan = $this->kolomTurunan($nama);
            $handle = fopen("{$dir}/{$nama}.json", 'wb');
            DB::table($nama)->orderBy($kolom[0] ?? 'id')->chunk(1000, function ($baris) use ($handle, $turunan): void {
                foreach ($baris as $satu) {
                    $data = array_map(
                        fn (mixed $nilai): mixed => is_string($nilai) && ! mb_check_encoding($nilai, 'UTF-8')
                            ? ['__b64' => base64_encode($nilai)]
                            : $nilai,
                        array_diff_key((array) $satu, array_flip($turunan))
                    );
                    fwrite($handle, json_encode($data, JSON_UNESCAPED_UNICODE).'
');
                }
            });
            fclose($handle);
        }
    }

    /**
     * Pesan galat yang aman ditampilkan ke admin: galat basis data
     * mentah (SQLSTATE, teks SQL, nama tabel/kolom) tidak dibocorkan
     * ke layar, cukup dicatat di log server untuk pengelola.
     */
    private function pesanGalatAman(Throwable $e): string
    {
        if ($e instanceof QueryException
            || str_contains($e->getMessage(), 'SQLSTATE')) {
            report($e);

            return 'data dalam paket tidak cocok dengan struktur aplikasi ini. '
                .'Periksa paketnya, atau hubungi pengelola aplikasi bila berulang.';
        }

        return $e->getMessage();
    }

    /**
     * Baca dump JSON satu tabel (satu baris JSON per baris berkas).
     *
     * @return list<array<string, mixed>>
     */
    private function bacaDumpJson(string $path, string $tabel): array
    {
        $hasil = [];
        $handle = fopen($path, 'rb');
        while (($baris = fgets($handle)) !== false) {
            $baris = trim($baris);
            if ($baris === '') {
                continue;
            }
            $data = json_decode($baris, true);
            if (! is_array($data)) {
                fclose($handle);
                throw PaketZip::galat("Data tabel {$tabel} dalam paket rusak.");
            }
            $hasil[] = array_map(
                fn (mixed $nilai): mixed => is_array($nilai) && isset($nilai['__b64'])
                    ? base64_decode((string) $nilai['__b64'])
                    : $nilai,
                $data
            );
        }
        fclose($handle);

        return $hasil;
    }

    /**
     * Petakan penghitung nomor surat format lama (v0.2.0: per
     * jenis_surat_id) ke format sekarang (per kode_klasifikasi,
     * NOT NULL sejak migrasi 210000), memakai kode dari dump
     * jenis_surat dalam paket yang sama. Baris berkode dan tahun
     * sama digabung mengambil nilai_terakhir terbesar agar urutan
     * tidak mundur, dan id lama dibuang. Kembalikan null bila dump
     * sudah format sekarang (termasuk dump rollback) sehingga jalur
     * impor biasa yang dipakai.
     *
     * @param  list<string>  $tabelPaket
     * @return list<array<string, mixed>>|null
     */
    private function petakanPenghitungLama(string $dir, array $tabelPaket): ?array
    {
        if (! in_array('penghitung_nomor_surat', $tabelPaket, true)
            || ! Schema::hasColumn('penghitung_nomor_surat', 'kode_klasifikasi')
            || Schema::hasColumn('penghitung_nomor_surat', 'jenis_surat_id')
            || ! is_file("{$dir}/penghitung_nomor_surat.json")) {
            return null;
        }
        $barisLama = $this->bacaDumpJson(
            "{$dir}/penghitung_nomor_surat.json", 'penghitung_nomor_surat',
        );
        $perluPetakan = false;
        foreach ($barisLama as $baris) {
            if (trim((string) ($baris['kode_klasifikasi'] ?? '')) === '') {
                $perluPetakan = true;
                break;
            }
        }
        if (! $perluPetakan) {
            return null;
        }

        $kodeJenis = [];
        if (in_array('jenis_surat', $tabelPaket, true)
            && is_file("{$dir}/jenis_surat.json")) {
            foreach ($this->bacaDumpJson("{$dir}/jenis_surat.json", 'jenis_surat') as $jenis) {
                if (isset($jenis['id'])) {
                    $kodeJenis[$jenis['id']] = trim((string) ($jenis['kode_klasifikasi'] ?? ''));
                }
            }
        }

        $gabungan = [];
        foreach ($barisLama as $baris) {
            $kode = trim((string) ($baris['kode_klasifikasi'] ?? ''));
            if ($kode === '') {
                $kode = $kodeJenis[$baris['jenis_surat_id'] ?? null] ?? '';
            }
            if ($kode === '') {
                throw PaketZip::galat(
                    'Paket backup memuat penghitung nomor surat yang jenis suratnya '
                    .'tidak ada dalam paket yang sama, sehingga nomor urutnya tidak '
                    .'dapat dipetakan. Paket tidak dapat direstore.'
                );
            }
            $tahun = $baris['tahun'] ?? null;
            $kunci = $kode."\0".json_encode($tahun);
            $nilai = (int) ($baris['nilai_terakhir'] ?? 0);
            if (! isset($gabungan[$kunci])) {
                $gabungan[$kunci] = [
                    'kode_klasifikasi' => $kode,
                    'tahun' => $tahun,
                    'nilai_terakhir' => $nilai,
                    'created_at' => $baris['created_at'] ?? null,
                    'updated_at' => $baris['updated_at'] ?? null,
                ];

                continue;
            }
            $gabungan[$kunci]['nilai_terakhir'] = max(
                $gabungan[$kunci]['nilai_terakhir'], $nilai,
            );
            foreach (['created_at' => 'min', 'updated_at' => 'max'] as $kolom => $pilih) {
                $calon = $baris[$kolom] ?? null;
                $sekarang = $gabungan[$kunci][$kolom];
                if ($calon !== null && ($sekarang === null
                    || ($pilih === 'min' ? $calon < $sekarang : $calon > $sekarang))) {
                    $gabungan[$kunci][$kolom] = $calon;
                }
            }
        }

        return array_values($gabungan);
    }

    /** Ganti isi tabel dari dump JSON per tabel, dalam satu transaksi. */
    private function gantiDatabase(string $dir, array $tabelPaket): void
    {
        // Paket versi lama dipetakan sebelum transaksi dimulai,
        // agar kegagalan pemetaan tidak menyentuh data sama sekali.
        $penghitungTerpetakan = $this->petakanPenghitungLama($dir, $tabelPaket);
        Schema::disableForeignKeyConstraints();
        try {
            DB::transaction(function () use ($dir, $tabelPaket, $penghitungTerpetakan): void {
                if (DB::connection()->getDriverName() === 'sqlite') {
                    // PRAGMA foreign_keys tidak berpengaruh di dalam
                    // transaksi (mis. transaksi luar), jadi tunda
                    // pemeriksaan FK sampai commit: tabel induk boleh
                    // dikosongkan sebelum tabel anaknya selama isi
                    // akhir konsisten.
                    DB::statement('PRAGMA defer_foreign_keys = ON');
                }
                foreach ($tabelPaket as $tabel) {
                    DB::table($tabel)->delete();
                    if ($tabel === 'penghitung_nomor_surat'
                        && $penghitungTerpetakan !== null) {
                        foreach (array_chunk($penghitungTerpetakan, 500) as $batch) {
                            DB::table($tabel)->insert($batch);
                        }

                        continue;
                    }
                    $kolom = array_values(array_diff(
                        Schema::getColumnListing($tabel),
                        $this->kolomTurunan($tabel),
                    ));
                    $batch = [];
                    $handle = fopen("{$dir}/{$tabel}.json", 'rb');
                    while (($baris = fgets($handle)) !== false) {
                        $baris = trim($baris);
                        if ($baris === '') {
                            continue;
                        }
                        $data = json_decode($baris, true);
                        if (! is_array($data)) {
                            fclose($handle);
                            throw PaketZip::galat("Data tabel {$tabel} dalam paket rusak.");
                        }
                        $data = array_map(
                            fn (mixed $nilai): mixed => is_array($nilai) && isset($nilai['__b64'])
                                ? base64_decode((string) $nilai['__b64'])
                                : $nilai,
                            $data
                        );
                        $data = array_intersect_key($data, array_flip($kolom));
                        if ($tabel === 'aset_desa'
                            && in_array('pencatatan', $kolom, true)) {
                            // Backup v0.5.x memuat slug kategori
                            // lama tanpa kolom pencatatan. Petakan
                            // saat restore (pemetaan yang sama
                            // dengan migrasi kategori OpenSID, yang
                            // juga jalan sesudah restore) agar data
                            // langsung sah di skema baru walau
                            // migrasi sudah tercatat; baris kategori
                            // resmi berpencatatan sah, termasuk dump
                            // rollback, tidak berubah.
                            $data = [...$data, ...AsetDesa::petakanKategoriLama(
                                (string) ($data['kategori'] ?? ''),
                                (int) ($data['jumlah'] ?? 1),
                                isset($data['pencatatan'])
                                    ? (string) $data['pencatatan'] : null,
                            )];
                        }
                        $batch[] = $data;
                        if (count($batch) >= 500) {
                            DB::table($tabel)->insert($batch);
                            $batch = [];
                        }
                    }
                    fclose($handle);
                    if ($batch !== []) {
                        DB::table($tabel)->insert($batch);
                    }
                }
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    /**
     * Ganti isi $akar dengan isi $sumber, memindahkan isi lama ke
     * $cadangan. Folder backup di dalam privat tidak ikut ditukar.
     */
    protected function tukarDirektori(string $akar, string $sumber, string $cadangan, bool $privat): void
    {
        $lamaDipindah = [];
        $baruDipindah = [];
        try {
            // Seluruh tahap di dalam try: kegagalan ensure sebelum
            // ada yang pindah pun menjadi kode 1 (belum terganggu),
            // sehingga pemanggil tidak menukar balik direktori yang
            // belum tersentuh sampai kosong.
            $this->pastikanDirektori($akar);
            $this->pastikanDirektori($cadangan);
            $namaBackup = null;
            if ($privat && str_starts_with($this->backupPath().'/', $akar.'/')) {
                $namaBackup = explode('/', substr($this->backupPath(), strlen($akar) + 1))[0];
            }
            foreach (File::directories($akar) as $dir) {
                if (basename($dir) !== $namaBackup) {
                    $this->pindah($dir, $cadangan.'/'.basename($dir));
                    $lamaDipindah[] = basename($dir);
                }
            }
            foreach (File::files($akar) as $berkas) {
                $this->pindah($berkas->getPathname(), $cadangan.'/'.$berkas->getFilename());
                $lamaDipindah[] = $berkas->getFilename();
            }
            if (is_dir($sumber)) {
                foreach (File::directories($sumber) as $dir) {
                    if (basename($dir) !== $namaBackup) {
                        $this->pindah($dir, $akar.'/'.basename($dir));
                        $baruDipindah[] = basename($dir);
                    }
                }
                foreach (File::files($sumber) as $berkas) {
                    $this->pindah($berkas->getPathname(), $akar.'/'.$berkas->getFilename());
                    $baruDipindah[] = $berkas->getFilename();
                }
            }
        } catch (Throwable $e) {
            // Gagal di tengah: kembalikan keadaan semula sebisa
            // mungkin. Kode 1 = belum pindah/sudah dipulihkan;
            // kode 2 = belum pulih, pemanggil wajib mempertahankan
            // salinan cadangan.
            try {
                foreach ($baruDipindah as $nama) {
                    $this->pastikanDirektori(dirname("{$sumber}/{$nama}"));
                    $this->pindah("{$akar}/{$nama}", "{$sumber}/{$nama}");
                }
                foreach ($lamaDipindah as $nama) {
                    $dari = "{$cadangan}/{$nama}";
                    $ke = "{$akar}/{$nama}";
                    if (file_exists($dari) && ! file_exists($ke)) {
                        $this->pindah($dari, $ke);
                    }
                }
            } catch (Throwable $gagalUndo) {
                throw new DomainException(
                    'Penukaran berkas gagal dan pemulihan sebagian gagal: '.$gagalUndo->getMessage(),
                    2, $e
                );
            }
            throw new DomainException('Penukaran berkas gagal: '.$e->getMessage(), 1, $e);
        }
    }

    /** ensureDirectoryExists yang jujur: gagal membuat = exception. */
    private function pastikanDirektori(string $path): void
    {
        File::ensureDirectoryExists($path);
        if (! is_dir($path)) {
            throw new \RuntimeException("Gagal membuat direktori {$path}.");
        }
    }

    /** Pindah berkas/direktori; return false dari File::move* = exception. */
    private function pindah(string $dari, string $ke): void
    {
        $berhasil = is_dir($dari)
            ? File::moveDirectory($dari, $ke)
            : File::move($dari, $ke);
        if (! $berhasil || ! file_exists($ke)) {
            throw new \RuntimeException("Gagal memindahkan {$dari} ke {$ke}.");
        }
    }

    /**
     * Tahap akhir backup per potongan: entri zip ditambah sebagian
     * demi sebagian agar request tidak raksasa. Potongan terakhir
     * menulis manifest, membuka ulang zip untuk verifikasi, baru
     * menerbitkan berkas dan menerapkan retensi.
     *
     * @param  array<string, mixed>  $state
     * @return array{selesai: bool, persen: int, nama: string|null}
     */
    private function finalisasiPotongan(array $state, string $kataSandi, ?User $pengguna): array
    {
        $kerja = $this->dirKerja($state['id']);
        if (($state['tahap'] ?? 'isi') !== 'finalisasi') {
            $entri = [];
            foreach (File::allFiles("{$kerja}/isi") as $berkas) {
                $entri[] = str_replace('\\', '/', $berkas->getRelativePathname());
            }
            sort($entri);
            $awalan = $state['jenis'] === 'pengaman' ? 'pengaman' : 'backup';
            $state['tahap'] = 'finalisasi';
            $state['entri_final'] = $entri;
            $state['entri_selesai'] = 0;
            $state['checksums'] = [];
            $state['nama_tujuan'] = $awalan.'-'.now()->format('Ymd-His')
                .'-'.Str::lower(Str::random(6)).'.zip';
        }

        $zipPath = "{$kerja}/paket.zip";
        $zip = new ZipArchive;
        $bendera = $state['entri_selesai'] === 0 ? ZipArchive::CREATE | ZipArchive::OVERWRITE : 0;
        if ($zip->open($zipPath, $bendera) !== true) {
            throw PaketZip::galat('Gagal membuat berkas backup di server.');
        }
        $perPotongan = max(1, (int) config('awandesa.backup_berkas_per_potongan', 20));
        $diambil = 0;
        $byteDiambil = 0;
        while ($state['entri_selesai'] < count($state['entri_final'])
            && $diambil < $perPotongan && $byteDiambil < 33554432) {
            $entri = $state['entri_final'][$state['entri_selesai']];
            $path = "{$kerja}/isi/{$entri}";
            $state['checksums'][$entri] = hash_file('sha256', $path);
            if (! $zip->addFile($path, $entri)
                || ! $zip->setEncryptionName($entri, ZipArchive::EM_AES_256, $kataSandi)) {
                $zip->close();
                throw PaketZip::galat("Gagal memasukkan {$entri} ke paket backup.");
            }
            $byteDiambil += (int) filesize($path);
            $state['entri_selesai']++;
            $state['unit_selesai']++;
            $diambil++;
        }
        if ($state['entri_selesai'] < count($state['entri_final'])) {
            if (! $zip->close()) {
                throw PaketZip::galat('Gagal menulis paket backup di server.');
            }
            $this->simpanState($state['id'], $state);

            return $this->progres($state);
        }

        ksort($state['checksums']);
        $manifest = [
            'jenis' => 'backup',
            'versi_app' => VersiApp::terpasang(),
            'tabel' => array_column($state['tabel'], 'nama'),
            'dibuat' => now()->toIso8601String(),
            'berkas' => $state['checksums'],
        ];
        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT));
        $zip->setEncryptionName('manifest.json', ZipArchive::EM_AES_256, $kataSandi);
        if (! $zip->close()) {
            throw PaketZip::galat('Gagal menulis paket backup di server.');
        }

        // Buka ulang dan verifikasi sebelum diterbitkan/retensi:
        // backup yang tidak terbaca tidak boleh menggusur yang lama.
        $periksa = new ZipArchive;
        $sah = $periksa->open($zipPath) === true
            && $periksa->numFiles === count($state['entri_final']) + 1;
        if ($sah) {
            $periksa->setPassword($kataSandi);
            $terbaca = json_decode((string) $periksa->getFromName('manifest.json'), true);
            $sah = is_array($terbaca) && ($terbaca['berkas'] ?? null) === $state['checksums'];
            $periksa->close();
        }
        if (! $sah) {
            throw PaketZip::galat('Paket backup hasil akhir tidak lolos verifikasi. Coba lagi.');
        }

        $nama = $state['nama_tujuan'];
        if (! File::move($zipPath, $this->backupPath().'/'.$nama)) {
            throw PaketZip::galat('Gagal menerbitkan berkas backup di server.');
        }
        File::put($this->backupPath().'/'.pathinfo($nama, PATHINFO_FILENAME).'.json', json_encode([
            'nama' => $nama,
            'jenis' => $state['jenis'],
            'dibuat' => $manifest['dibuat'],
            'ukuran' => (int) filesize($this->backupPath().'/'.$nama),
            'versi_app' => $manifest['versi_app'],
        ]));
        File::deleteDirectory($kerja);
        $this->terapkanRetensi();
        if ($pengguna !== null) {
            Audit::catat($pengguna, 'backup.buat', PengaturanDesa::current(), [
                'berkas' => [null, $nama],
                'jenis' => [null, $state['jenis']],
            ]);
        }

        return ['selesai' => true, 'persen' => 100, 'nama' => $nama];
    }

    private function terapkanRetensi(): void
    {
        $retensi = max(1, (int) config('awandesa.backup_retensi', 5));
        foreach (array_slice($this->daftar(), $retensi) as $meta) {
            File::delete($this->backupPath().'/'.$meta['nama']);
            File::delete($this->backupPath().'/'.pathinfo($meta['nama'], PATHINFO_FILENAME).'.json');
        }
    }

    /** @return list<string> */
    private function daftarTabel(): array
    {
        $nama = [];
        foreach (Schema::getTables() as $tabel) {
            if (! in_array($tabel['name'], self::TABEL_DILEWATI, true)
                && ! str_starts_with($tabel['name'], 'sqlite_')) {
                $nama[] = $tabel['name'];
            }
        }
        sort($nama);

        return $nama;
    }

    /**
     * Path relatif berkas di bawah $akar, tanpa folder backup dan
     * tanpa berkas .env* di tingkat mana pun.
     *
     * @return list<string>
     */
    private function pindaiBerkas(string $akar): array
    {
        if (! is_dir($akar)) {
            return [];
        }
        $hasil = [];
        foreach (File::allFiles($akar) as $berkas) {
            $path = $berkas->getPathname();
            $relatif = str_replace('\\', '/', $berkas->getRelativePathname());
            if (str_starts_with($path, $this->backupPath().'/')
                || ! $this->berkasDiizinkan(
                    $akar === $this->privatPath() ? 'privat' : 'publik', $relatif
                )) {
                continue;
            }
            $hasil[] = $relatif;
        }
        sort($hasil);

        return $hasil;
    }

    /**
     * Berkas unggahan sah: ekstensi daftar putih per asal dan tidak
     * ada segmen dotfile (.env, .htaccess, .tersembunyi) di tingkat
     * mana pun.
     */
    private function berkasDiizinkan(string $asal, string $relatif): bool
    {
        foreach (explode('/', $relatif) as $segmen) {
            if ($segmen === '' || str_starts_with($segmen, '.')) {
                return false;
            }
        }
        $ekstensi = strtolower(pathinfo($relatif, PATHINFO_EXTENSION));

        return in_array($ekstensi, self::EKSTENSI_DIIZINKAN[$asal] ?? [], true);
    }

    private function dirKerja(string $id): string
    {
        if (preg_match('/^[A-Za-z0-9]{8,32}$/', $id) !== 1) {
            throw ValidationException::withMessages(['pekerjaan' => 'Pekerjaan backup tidak dikenal.']);
        }

        return $this->backupPath().'/.kerja-'.$id;
    }

    /** @return array<string, mixed> */
    private function bacaState(string $id): array
    {
        $path = $this->dirKerja($id).'/state.json';
        $state = is_file($path) ? json_decode((string) File::get($path), true) : null;
        if (! is_array($state)) {
            throw ValidationException::withMessages([
                'pekerjaan' => 'Pekerjaan backup tidak ditemukan. Mulai backup baru.',
            ]);
        }

        return $state;
    }

    /** @param  array<string, mixed>  $state */
    private function simpanState(string $id, array $state): void
    {
        File::put($this->dirKerja($id).'/state.json', json_encode($state));
    }

    /** @param  array<string, mixed>  $state */
    private function persen(array $state): int
    {
        return min(99, (int) floor(100 * $state['unit_selesai'] / max(1, $state['unit_total'])));
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array{selesai: bool, persen: int, nama: string|null}
     */
    private function progres(array $state): array
    {
        return ['selesai' => false, 'persen' => $this->persen($state), 'nama' => null];
    }

    /**
     * Sapu staging plaintext yang ditinggalkan: folder kerja/restore/
     * update >24 jam, salinan rollback >7 hari.
     */
    private function bersihkanStagingKedaluwarsa(): void
    {
        foreach (['.kerja-*', '.restore-*', '.update-*'] as $pola) {
            foreach (File::glob($this->backupPath().'/'.$pola) ?: [] as $dir) {
                if (is_dir($dir) && filemtime($dir) < now()->subDay()->timestamp) {
                    File::deleteDirectory($dir);
                }
            }
        }
        foreach (File::glob($this->backupPath().'/.rollback-*') ?: [] as $dir) {
            if (is_dir($dir) && filemtime($dir) < now()->subDays(7)->timestamp) {
                File::deleteDirectory($dir);
            }
        }
    }

    private function jalankanMigrasi(): void
    {
        if ($this->migrator !== null) {
            ($this->migrator)();
        } else {
            Artisan::call('migrate', ['--force' => true]);
        }
        // Katalog izin, kategori master, dan jenis surat baku versi
        // aplikasi ini harus tersedia sesudah migrasi, tanpa menunggu
        // seeder manual. Paksa: database baru saja diganti/dimigrasi
        // di permintaan yang sama. Kegagalan di sini menggagalkan
        // update/restore sehingga jalur rollback pemanggil yang
        // menanganinya.
        KatalogIzin::sinkronkan(paksa: true);
        KategoriReferensi::sinkronkan();
        KatalogJenisSurat::sinkronkan();
    }
}
