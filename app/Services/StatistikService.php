<?php

namespace App\Services;

use App\Models\Keluarga;
use App\Models\Penduduk;
use App\Models\PeristiwaPenduduk;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Statistik penduduk desa.
 *
 * Semua angka penduduk hanya menghitung penduduk aktif, kecuali
 * peristiwa pada bulan acuan yang memang mencatat kejadian (termasuk
 * meninggal dan pindah keluar) dan diberi label eksplisit di tampilan.
 * Status penduduk selalu data terkini, bukan potret masa lalu;
 * tanggal acuan hanya menentukan kelompok umur dan bulan peristiwa.
 * Agregasi dilakukan dengan GROUP BY di database agar ringan di shared
 * hosting; tidak ada pemuatan seluruh baris penduduk ke PHP.
 *
 * Ringkasan di-cache lima menit per tanggal acuan. Versi cache naik
 * setelah transaksi perubahan data sumber commit (lihat
 * AppServiceProvider), digabung sekali per transaksi agar impor
 * per potongan (satu transaksi per potongan) tidak menaikkan versi
 * ribuan kali. Di luar transaksi setiap perubahan langsung
 * menginvalidasi; tidak ada penekanan antar-request/proses.
 */
class StatistikService
{
    /** Kategori master: nama statistik => [jenis referensi, kolom penduduk]. */
    private const KATEGORI_MASTER = [
        'agama' => ['agama', 'agama_id'],
        'pendidikan' => ['pendidikan', 'pendidikan_id'],
        'pekerjaan' => ['pekerjaan', 'pekerjaan_id'],
        'status_perkawinan' => ['status_perkawinan', 'status_perkawinan_id'],
    ];

    public const KATEGORI = [
        'wilayah', 'jenis_kelamin', 'umur', 'agama', 'pendidikan',
        'pekerjaan', 'status_perkawinan',
    ];

    private const KUNCI_VERSI = 'statistik.versi';

    /** Invalidasi terjadwal menunggu commit transaksi berjalan. */
    private static bool $menungguInvalidasi = false;

    /**
     * Jadwalkan kenaikan versi cache setelah transaksi commit, agar
     * proses lain tidak mengisi cache dari data yang belum commit dan
     * rollback tidak menginvalidasi apa pun.
     *
     * Penggabungan hanya di dalam transaksi: perubahan berikutnya
     * dalam transaksi yang sama tidak menjadwalkan lagi. Di luar
     * transaksi afterCommit berjalan seketika, jadi setiap perubahan
     * langsung menaikkan versi dan flag tidak pernah menekan
     * invalidasi request berikutnya dalam proses yang sama.
     */
    public static function lupakanCache(): void
    {
        if (self::$menungguInvalidasi) {
            return;
        }
        self::$menungguInvalidasi = true;

        try {
            // Flag hanya dibersihkan callback commit/rollback, tidak
            // pernah saat ringkasan dibaca.
            DB::afterRollback(function (): void {
                self::$menungguInvalidasi = false;
            });
            DB::afterCommit(function (): void {
                self::$menungguInvalidasi = false;
                try {
                    Cache::add(self::KUNCI_VERSI, 1);
                    Cache::increment(self::KUNCI_VERSI);
                } catch (Throwable) {
                    // Cache belum siap (misalnya saat pemasangan):
                    // ringkasan berikutnya dihitung ulang setelah TTL.
                }
            });
        } catch (Throwable) {
            self::$menungguInvalidasi = false;
        }
    }

    /**
     * Ringkasan desa untuk dashboard dan halaman statistik. Status
     * penduduk terkini; tanggal acuan hanya untuk umur dan bulan
     * peristiwa.
     *
     * @return array<string, mixed>
     */
    public function ringkasan(?Carbon $tanggalAcuan = null): array
    {
        // Tanggal acuan bawaan hari kalender Jakarta, bukan UTC
        // server: pukul 00.30 WIB dashboard tidak boleh masih
        // menampilkan tanggal kemarin.
        $acuan = ($tanggalAcuan ?? Carbon::now('Asia/Jakarta'))
            ->copy()->startOfDay();

        if (self::$menungguInvalidasi || DB::transactionLevel() > 0) {
            // Selama transaksi berjalan bacaan selalu hitung segar
            // tanpa membaca atau menyimpan cache: menyimpan hasil
            // data belum commit ke cache versi lama akan mengotori
            // cache bila transaksi rollback. Flag menunggu tidak
            // dibersihkan di sini; callback commit/rollback yang
            // membersihkannya.
            return $this->hitungRingkasan($acuan);
        }

        try {
            $versi = (int) Cache::get(self::KUNCI_VERSI, 1);

            return Cache::remember(
                "statistik.ringkasan.{$versi}.{$acuan->format('Y-m-d')}",
                now()->addMinutes(5),
                fn (): array => $this->hitungRingkasan($acuan),
            );
        } catch (Throwable) {
            // Cache bermasalah tidak boleh menjatuhkan dashboard.
            return $this->hitungRingkasan($acuan);
        }
    }

    /**
     * Sebaran penduduk aktif per satu kategori.
     *
     * @return list<array{id: int|string, label: string, jumlah: int, persen: float}>
     */
    public function perKategori(string $kategori, Carbon $tanggalAcuan): array
    {
        return $this->perKategoriDenganTotal(
            $kategori,
            $tanggalAcuan,
            Penduduk::aktif()->count(),
        );
    }

    /** @return list<array{id: int|string, label: string, jumlah: int, persen: float}> */
    private function perKategoriDenganTotal(
        string $kategori,
        Carbon $tanggalAcuan,
        int $total,
    ): array {
        $acuan = $tanggalAcuan->copy()->startOfDay();

        $baris = match (true) {
            isset(self::KATEGORI_MASTER[$kategori]) => $this->perKategoriMaster($kategori, $total),
            $kategori === 'umur' => $this->perUmur($acuan),
            $kategori === 'wilayah' => $this->perWilayah(),
            $kategori === 'jenis_kelamin' => $this->perJenisKelamin(),
            default => throw new InvalidArgumentException(
                "Kategori statistik tidak dikenal: {$kategori}",
            ),
        };

        return array_map(fn (array $satu): array => [
            ...$satu,
            'persen' => $total > 0 ? round($satu['jumlah'] * 100 / $total, 1) : 0.0,
        ], $baris);
    }

    /** @return array<string, mixed> */
    private function hitungRingkasan(Carbon $acuan): array
    {
        $total = Penduduk::aktif()->count();
        $jenisKelamin = $this->perKategoriDenganTotal('jenis_kelamin', $acuan, $total);
        $perLabel = collect($jenisKelamin)->keyBy('label');

        $kategori = [];
        foreach (self::KATEGORI as $nama) {
            $kategori[$nama] = $nama === 'jenis_kelamin'
                ? $jenisKelamin
                : $this->perKategoriDenganTotal($nama, $acuan, $total);
        }

        return [
            'tanggal_acuan' => $acuan->format('Y-m-d'),
            'total_aktif' => $total,
            'laki_laki' => $perLabel['Laki-laki']['jumlah'] ?? 0,
            'perempuan' => $perLabel['Perempuan']['jumlah'] ?? 0,
            'total_keluarga' => Keluarga::query()->count(),
            'keluarga_tanpa_kepala' => $this->keluargaTanpaKepala(),
            'jumlah_dusun' => DB::table('dusun')->count(),
            'jumlah_rw' => DB::table('rw')->count(),
            'jumlah_rt' => DB::table('rt')->count(),
            'kategori' => $kategori,
            'peristiwa_bulan_ini' => $this->peristiwaBulanIni($acuan),
            'data_belum_lengkap' => $this->dataBelumLengkap(),
        ];
    }

    /**
     * Kategori master yang dapat disesuaikan admin: semua kategori
     * aktif tampil walau nol; kategori nonaktif tampil hanya bila
     * masih dipakai penduduk aktif, agar total tetap cocok.
     *
     * @return list<array{id: int|string, label: string, jumlah: int}>
     */
    private function perKategoriMaster(string $kategori, int $total): array
    {
        [$jenis, $kolom] = self::KATEGORI_MASTER[$kategori];

        $baris = DB::table('kategori_referensi as k')
            ->leftJoin('penduduk as p', function ($join) use ($kolom): void {
                $join->on("p.{$kolom}", '=', 'k.id')
                    ->where('p.status_aktif', 'aktif')
                    ->whereNull('p.deleted_at');
            })
            ->where('k.jenis', $jenis)
            ->groupBy('k.id', 'k.nama', 'k.urutan', 'k.aktif')
            ->orderBy('k.urutan')->orderBy('k.nama')
            ->selectRaw('k.id, k.nama, k.aktif, COUNT(p.id) as jumlah')
            ->get();

        $hasil = [];
        foreach ($baris as $satu) {
            $jumlah = (int) $satu->jumlah;
            if (! $satu->aktif && $jumlah === 0) {
                continue;
            }
            $hasil[] = [
                'id' => $satu->id,
                'label' => $satu->aktif ? $satu->nama : "{$satu->nama} (nonaktif)",
                'jumlah' => $jumlah,
            ];
        }

        // Penduduk yang kategorinya hilang atau salah jenis tidak
        // boleh lenyap dari total.
        $terhitung = array_sum(array_column($hasil, 'jumlah'));
        $sisa = $total - $terhitung;
        if ($sisa > 0) {
            $hasil[] = ['id' => 'belum-terisi', 'label' => 'Belum terisi', 'jumlah' => $sisa];
        }

        return $hasil;
    }

    /**
     * Kelompok umur lima tahunan per tanggal acuan, dihitung dari
     * rentang tanggal lahir di SQL (portabel MySQL dan SQLite).
     *
     * @return list<array{id: int|string, label: string, jumlah: int}>
     */
    private function perUmur(Carbon $acuan): array
    {
        $kelompok = [];
        for ($awal = 0; $awal < 80; $awal += 5) {
            $kelompok[] = ["{$awal}-".($awal + 4).' tahun', $awal, $awal + 4];
        }
        $kelompok[] = ['80 tahun ke atas', 80, null];

        $kasus = [];
        $ikatan = [];
        foreach ($kelompok as [$label, $awal, $akhir]) {
            if ($akhir === null) {
                $kasus[] = 'WHEN tanggal_lahir <= ? THEN ?';
                $ikatan[] = $acuan->copy()->subYearsNoOverflow($awal)->format('Y-m-d');
            } else {
                $kasus[] = 'WHEN tanggal_lahir > ? AND tanggal_lahir <= ? THEN ?';
                $ikatan[] = $acuan->copy()->subYearsNoOverflow($akhir + 1)->format('Y-m-d');
                $ikatan[] = $acuan->copy()->subYearsNoOverflow($awal)->format('Y-m-d');
            }
            $ikatan[] = $label;
        }

        $terhitung = Penduduk::aktif()
            ->selectRaw(
                'CASE '.implode(' ', $kasus).' ELSE ? END as kelompok, COUNT(*) as jumlah',
                [...$ikatan, 'Tanggal lahir setelah tanggal acuan'],
            )
            ->groupBy('kelompok')
            ->pluck('jumlah', 'kelompok');

        $hasil = [];
        foreach ($kelompok as [$label]) {
            $hasil[] = ['id' => $label, 'label' => $label, 'jumlah' => (int) ($terhitung[$label] ?? 0)];
        }
        $aneh = (int) ($terhitung['Tanggal lahir setelah tanggal acuan'] ?? 0);
        if ($aneh > 0) {
            $hasil[] = [
                'id' => 'lahir-setelah-acuan',
                'label' => 'Tanggal lahir setelah tanggal acuan',
                'jumlah' => $aneh,
            ];
        }

        return $hasil;
    }

    /** @return list<array{id: int|string, label: string, jumlah: int}> */
    private function perWilayah(): array
    {
        return DB::table('dusun as d')
            ->leftJoin('penduduk as p', function ($join): void {
                $join->on('p.dusun_id', '=', 'd.id')
                    ->where('p.status_aktif', 'aktif')
                    ->whereNull('p.deleted_at');
            })
            ->groupBy('d.id', 'd.nama')
            ->orderBy('d.nama')
            ->selectRaw('d.id, d.nama, COUNT(p.id) as jumlah')
            ->get()
            ->map(fn ($satu): array => [
                'id' => $satu->id,
                'label' => $satu->nama,
                'jumlah' => (int) $satu->jumlah,
            ])->all();
    }

    /** @return list<array{id: int|string, label: string, jumlah: int}> */
    private function perJenisKelamin(): array
    {
        $terhitung = Penduduk::aktif()
            ->groupBy('jenis_kelamin')
            ->selectRaw('jenis_kelamin, COUNT(*) as jumlah')
            ->pluck('jumlah', 'jenis_kelamin');

        $hasil = [
            ['id' => 'L', 'label' => 'Laki-laki', 'jumlah' => (int) ($terhitung['L'] ?? 0)],
            ['id' => 'P', 'label' => 'Perempuan', 'jumlah' => (int) ($terhitung['P'] ?? 0)],
        ];
        $sisa = (int) $terhitung->sum() - $hasil[0]['jumlah'] - $hasil[1]['jumlah'];
        if ($sisa > 0) {
            $hasil[] = ['id' => 'belum-terisi', 'label' => 'Belum terisi', 'jumlah' => $sisa];
        }

        return $hasil;
    }

    /** Keluarga tanpa kepala aktif: belum ditunjuk atau kepalanya tidak aktif lagi. */
    private function keluargaTanpaKepala(): int
    {
        return (int) DB::table('keluarga as k')
            ->leftJoin('penduduk as kepala', 'kepala.id', '=', 'k.kepala_keluarga_id')
            ->whereNull('k.deleted_at')
            ->where(fn ($query) => $query
                ->whereNull('k.kepala_keluarga_id')
                ->orWhere('kepala.status_aktif', '!=', 'aktif')
                ->orWhereNotNull('kepala.deleted_at'))
            ->count('k.id');
    }

    /**
     * Kejadian bulan berjalan menurut tanggal acuan, termasuk
     * penduduk yang kini tidak aktif lagi; peristiwa yang dibatalkan
     * dan peristiwa penduduk yang sudah terhapus lunak tidak
     * dihitung.
     *
     * @return list<array{kunci: string, jenis: string, label: string, jumlah: int}>
     */
    private function peristiwaBulanIni(Carbon $acuan): array
    {
        $terhitung = PeristiwaPenduduk::query()
            ->join('penduduk', 'penduduk.id', '=', 'peristiwa_penduduk.penduduk_id')
            ->whereNull('penduduk.deleted_at')
            ->whereNull('peristiwa_penduduk.dibatalkan_pada')
            ->whereBetween('peristiwa_penduduk.tanggal', [
                $acuan->copy()->startOfMonth()->format('Y-m-d'),
                $acuan->copy()->endOfMonth()->format('Y-m-d'),
            ])
            ->groupBy('peristiwa_penduduk.jenis')
            ->selectRaw('peristiwa_penduduk.jenis, COUNT(*) as jumlah')
            ->pluck('jumlah', 'jenis');

        return array_map(fn (string $jenis): array => [
            'kunci' => $jenis,
            'jenis' => $jenis,
            'label' => PeristiwaPenduduk::LABEL[$jenis],
            'jumlah' => (int) ($terhitung[$jenis] ?? 0),
        ], PeristiwaPenduduk::JENIS);
    }

    /**
     * Kelengkapan data penduduk aktif dalam satu query agregat.
     *
     * @return list<array{kunci: string, label: string, jumlah: int}>
     */
    private function dataBelumLengkap(): array
    {
        $definisi = [
            'tanpa_keluarga' => ['Belum masuk keluarga', 'keluarga_id IS NULL'],
            'alamat_kosong' => ['Alamat kosong', "(alamat IS NULL OR TRIM(alamat) = '')"],
            'telepon_kosong' => ['Nomor telepon kosong', "(telepon IS NULL OR TRIM(telepon) = '')"],
            'nama_orang_tua_kosong' => [
                'Nama ayah atau ibu kosong',
                "(nama_ayah IS NULL OR TRIM(nama_ayah) = '' OR nama_ibu IS NULL OR TRIM(nama_ibu) = '')",
            ],
            'golongan_darah_kosong' => ['Golongan darah kosong', 'golongan_darah_id IS NULL'],
        ];

        $pilihan = [];
        foreach ($definisi as $kunci => [, $syarat]) {
            $pilihan[] = "SUM(CASE WHEN {$syarat} THEN 1 ELSE 0 END) as {$kunci}";
        }

        $baris = Penduduk::aktif()->selectRaw(implode(', ', $pilihan))->first();

        $hasil = [];
        foreach ($definisi as $kunci => [$label]) {
            $hasil[] = [
                'kunci' => $kunci,
                'label' => $label,
                'jumlah' => (int) ($baris->{$kunci} ?? 0),
            ];
        }

        return $hasil;
    }
}
