<?php

namespace App\Services;

use App\Models\JenisSurat;
use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\PerangkatDesa;
use App\Models\Surat;
use App\Models\User;
use App\Support\Audit;
use App\Support\PolaNomorSurat;
use App\Support\RenderSurat;
use App\Support\WaktuSurat;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Penerbitan dan pembatalan surat keterangan/pengantar operator.
 *
 * Penerbitan berjalan dalam satu transaksi: semua validasi (jenis
 * aktif, penduduk aktif, keperluan, field tambahan wajib,
 * penandatangan) selesai sebelum nomor urut diambil, lalu baris
 * penghitung per (kode klasifikasi, tahun) dibuat bila belum ada
 * (insertOrIgnore) dan dikunci (lockForUpdate) dalam transaksi yang
 * sama — kunci pada baris yang belum ada tidak mengunci apa pun di
 * MySQL, jadi urutan ini yang menjamin dua operator bersamaan tidak
 * mendapat nomor sama. Kegagalan di titik mana pun menggulung balik
 * transaksi, sehingga nomor tidak terbakar kecuali surat benar-benar
 * terbit; nomor surat yang dibatalkan tidak pernah dipakai ulang
 * karena penghitung hanya naik.
 *
 * Isi final dibekukan sebagai snapshot (kop, redaksi hasil render,
 * penandatangan, data warga) sehingga arsip tidak berubah walau data
 * penduduk, template, atau pengaturan berubah sesudahnya. Tanggal
 * surat dikunci hari terbit; tidak dapat dipilih atau dimundurkan.
 */
class SuratService
{
    /**
     * Status nonaktif yang boleh dilayani per jenis baku: surat
     * kematian hanya untuk yang meninggal, pengantar pindah hanya
     * untuk yang pindah keluar; peta ini mengunci jenis baku walau
     * flag-nya menyala. Jenis buatan desa (tanpa kunci_baku) yang
     * flag izinkan_nonaktif-nya dinyalakan admin boleh melayani
     * kedua status nonaktif (meninggal dan pindah).
     *
     * @var array<string, list<string>>
     */
    private const STATUS_NONAKTIF_PER_JENIS = [
        'kematian' => ['meninggal'],
        'pengantar_pindah' => ['pindah'],
    ];

    /** Kunci isian manual yang dikenal (sumber tanpa penduduk). */
    private const KUNCI_MANUAL = [
        'nama', 'nik', 'tempat_lahir', 'tanggal_lahir', 'jenis_kelamin',
        'agama', 'pekerjaan', 'status_perkawinan', 'alamat', 'dusun',
        'rw', 'rt',
    ];

    /**
     * Terbitkan satu surat.
     *
     * $data yang dikenal:
     * - jenis_surat_id (wajib; atau jenis_surat berisi model/id)
     * - penduduk_id (atau penduduk berisi model/id); kosong berarti
     *   sumber manual
     * - isian_manual: {nama (wajib), nik, tempat_lahir,
     *   tanggal_lahir (Y-m-d), jenis_kelamin, agama, pekerjaan,
     *   status_perkawinan, alamat, dusun, rw, rt}
     * - keperluan (wajib; semua template baku merujuknya)
     * - isian_tambahan: peta kunci field tambahan jenis => nilai
     * - penandatangan: 'kepala' (bawaan), 'an_sekdes', atau 'plt';
     *   boleh juga ['mode' => ..., 'perangkat_id' => ...]
     * - penandatangan_id: perangkat aktif penandatangan Plt.
     * - boleh_detail_status_penduduk: true hanya bila pemanggil
     *   berizin penduduk.lihat; tanpa itu pesan penolakan manual
     *   ber-NIK generik dan identik untuk penduduk aktif maupun
     *   meninggal/pindah agar statusnya tidak bocor
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function terbitkan(array $data, User $penerbit): Surat
    {
        // Ulangi saat deadlock (dua operator bersamaan di MySQL);
        // ValidationException tidak ikut diulang.
        return DB::transaction(function () use ($data, $penerbit): Surat {
            $jenis = $this->jenisAktif($data);
            $keperluan = $this->keperluan($data);
            $isianTambahan = $this->isianTambahan($jenis, $data);
            [$penduduk, $isianManual] = $this->sumberWarga($jenis, $data);
            $pengaturan = PengaturanDesa::current();
            $penandatangan = $this->penandatangan($data, $pengaturan);
            $pola = $this->polaNomor($pengaturan);

            // Timestamp tersimpan tetap UTC; tanggal terbit dan
            // bulan/tahun nomor mengikuti hari kalender Jakarta.
            $sekarangUtc = now();
            $sekarang = WaktuSurat::keJakarta($sekarangUtc);
            $tahun = (int) $sekarang->format('Y');

            // Semua validasi sudah lolos; baru sekarang nomor diambil.
            // Urut per kode klasifikasi per tahun: jenis berbeda
            // yang berbagi kode yang sama tidak boleh menerbitkan
            // nomor lengkap yang identik.
            $kodeKlasifikasi = trim((string) $jenis->kode_klasifikasi);
            $nomorUrut = $this->ambilNomorUrut($kodeKlasifikasi, $tahun);
            $nomorLengkap = PolaNomorSurat::format($pola, [
                'kode' => $kodeKlasifikasi,
                'nomor_urut' => $nomorUrut,
                'kode_desa' => $this->kodeDesa($pengaturan),
                'tanggal' => $sekarang,
            ]);

            $warga = $penduduk !== null
                ? $this->dataWargaPenduduk($penduduk)
                : $this->dataWargaManual($isianManual);
            $snapshot = $this->snapshot(
                $jenis, $pengaturan, $penandatangan, $warga,
                $isianTambahan, $keperluan, $nomorLengkap, $nomorUrut,
                $tahun, $sekarang,
            );

            $surat = Surat::create([
                'jenis_surat_id' => $jenis->id,
                'penduduk_id' => $penduduk?->id,
                'sumber_manual' => $penduduk === null,
                'isian_manual' => $penduduk === null ? $isianManual : null,
                'nomor_urut' => $nomorUrut,
                'tahun' => $tahun,
                'nomor_lengkap' => $nomorLengkap,
                // Dibekukan saat terbit: tampilan membaca kolom ini,
                // bukan render ulang dari kode jenis/pola saat ini.
                'nomor_lengkap_beku' => $nomorLengkap,
                'kode_klasifikasi' => $kodeKlasifikasi,
                'keperluan' => $keperluan,
                'isian_tambahan' => $isianTambahan,
                'snapshot' => $snapshot,
                'kode_verifikasi' => $this->kodeVerifikasiBaru(),
                'status' => Surat::STATUS_TERBIT,
                'penerbit_id' => $penerbit->id,
                'penandatangan' => $penandatangan,
                'diterbitkan_pada' => $sekarangUtc,
            ]);

            // Audit tanpa NIK penuh: cukup nomor, jenis, dan nama;
            // pola 16 digit di teks bebas ikut disamarkan.
            Audit::catat($penerbit, 'surat_diterbitkan', $surat, [
                'nomor_lengkap' => [null, $nomorLengkap],
                'jenis_surat' => [null, $jenis->nama],
                'nama_warga' => [null, $this->samarkanAngkaPanjang((string) $warga['nama'])],
                'sumber_manual' => [null, $penduduk === null],
                'keperluan' => [null, $this->samarkanAngkaPanjang($keperluan)],
            ]);

            return $surat;
        }, attempts: 3);
    }

    /**
     * Pratinjau surat utuh tanpa menerbitkan: validasi dan render
     * yang persis sama dengan terbitkan(), tetapi tanpa mengambil
     * nomor, tanpa menyimpan surat/audit, dan tanpa menyalin logo
     * kop. Tanggal tetap hari ini; nomor tampil sebagai penanda
     * bahwa nomor baru terbit saat surat diterbitkan. Hasilnya
     * berbentuk snapshot yang sama, dengan nomor null.
     *
     * @param  array<string, mixed>  $data  sama seperti terbitkan()
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function pratinjau(array $data): array
    {
        $jenis = $this->jenisAktif($data);
        $keperluan = $this->keperluan($data);
        $isianTambahan = $this->isianTambahan($jenis, $data);
        [$penduduk, $isianManual] = $this->sumberWarga($jenis, $data);
        $pengaturan = PengaturanDesa::current();
        $penandatangan = $this->penandatangan($data, $pengaturan);
        // Pola nomor yang rusak harus ketahuan sejak pratinjau,
        // bukan baru saat operator menekan Terbitkan.
        $this->polaNomor($pengaturan);

        $sekarang = WaktuSurat::sekarang();
        $warga = $penduduk !== null
            ? $this->dataWargaPenduduk($penduduk)
            : $this->dataWargaManual($isianManual);

        return $this->snapshot(
            $jenis, $pengaturan, $penandatangan, $warga,
            $isianTambahan, $keperluan, null, null,
            (int) $sekarang->format('Y'), $sekarang,
            bekukanLogo: false,
        );
    }

    /**
     * Batalkan surat terbit dengan alasan. Nomornya tidak dipakai
     * ulang; snapshot tetap utuh sebagai arsip.
     *
     * @throws ValidationException
     */
    public function batalkan(Surat $surat, string $alasan, User $aktor): void
    {
        $alasan = trim($alasan);
        if ($alasan === '') {
            $this->gagal('alasan_batal', 'Alasan pembatalan wajib diisi.');
        }
        if (mb_strlen($alasan) > 1000) {
            $this->gagal('alasan_batal', 'Alasan pembatalan paling banyak 1000 karakter.');
        }

        DB::transaction(function () use ($surat, $alasan, $aktor): void {
            $terkunci = Surat::query()->whereKey($surat->id)
                ->lockForUpdate()->first();
            if ($terkunci === null) {
                $this->gagal('surat', 'Surat tidak ditemukan.');
            }
            if ($terkunci->status !== Surat::STATUS_TERBIT) {
                $this->gagal('surat', 'Surat ini sudah dibatalkan.');
            }

            $terkunci->update([
                'status' => Surat::STATUS_DIBATALKAN,
                'alasan_batal' => $alasan,
                'dibatalkan_pada' => now(),
            ]);
            $surat->forceFill($terkunci->getAttributes());

            Audit::catat($aktor, 'surat_dibatalkan', $terkunci, [
                'nomor_lengkap' => [$terkunci->nomorLengkapBeku(), $terkunci->nomorLengkapBeku()],
                'status' => [Surat::STATUS_TERBIT, Surat::STATUS_DIBATALKAN],
                'alasan_batal' => [null, $this->samarkanAngkaPanjang($alasan)],
            ]);
        }, attempts: 3);
    }

    // -----------------------------------------------------------------
    // Validasi dan penyiapan (semua sebelum nomor diambil)
    // -----------------------------------------------------------------

    /** @param array<string, mixed> $data */
    private function jenisAktif(array $data): JenisSurat
    {
        $id = $data['jenis_surat_id'] ?? $data['jenis_surat'] ?? null;
        if ($id instanceof JenisSurat) {
            $id = $id->id;
        }
        $jenis = is_numeric($id) ? JenisSurat::query()->find((int) $id) : null;
        if ($jenis === null) {
            $this->gagal('jenis_surat_id', 'Jenis surat tidak ditemukan.');
        }
        if (! $jenis->aktif) {
            $this->gagal('jenis_surat_id', 'Jenis surat ini sedang nonaktif.');
        }

        return $jenis;
    }

    /** @param array<string, mixed> $data */
    private function keperluan(array $data): string
    {
        $keperluan = trim((string) ($data['keperluan'] ?? ''));
        if ($keperluan === '') {
            $this->gagal('keperluan', 'Keperluan surat wajib diisi.');
        }
        if (mb_strlen($keperluan) > 1000) {
            $this->gagal('keperluan', 'Keperluan surat paling banyak 1000 karakter.');
        }

        return $keperluan;
    }

    /**
     * Nilai field tambahan sesuai definisi jenis; kunci di luar
     * definisi dibuang, yang wajib tidak boleh kosong, tipe tanggal
     * harus Y-m-d sah, tipe jam HH:MM sah, tipe angka numerik, dan
     * NIK pelapor 16 digit. Penghasilan per bulan dan jumlah
     * pengikut wajib bilangan bulat 0 atau lebih (pemisah ribuan
     * titik boleh, desimal dan negatif tidak) dan disimpan dalam
     * bentuk kanonis tanpa pemisah/nol di depan. Nilai lain
     * disimpan mentah (tanggal tetap Y-m-d) agar render yang
     * memformatnya.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private function isianTambahan(JenisSurat $jenis, array $data): array
    {
        $masukan = is_array($data['isian_tambahan'] ?? null)
            ? $data['isian_tambahan'] : [];
        $hasil = [];

        foreach ($jenis->field_tambahan ?? [] as $definisi) {
            if (! is_array($definisi) || ! is_string($definisi['kunci'] ?? null)) {
                continue;
            }
            $kunci = $definisi['kunci'];
            $label = is_string($definisi['label'] ?? null)
                ? $definisi['label'] : $kunci;
            $nilai = $masukan[$kunci] ?? null;
            $nilai = is_scalar($nilai) ? trim((string) $nilai) : '';

            if ($nilai === '') {
                if (! empty($definisi['wajib'])) {
                    $this->gagal(
                        "isian_tambahan.{$kunci}",
                        "{$label} wajib diisi.",
                    );
                }

                continue;
            }

            $tipe = $definisi['tipe'] ?? 'teks';
            if ($tipe === 'tanggal' && ! $this->tanggalSah($nilai)) {
                $this->gagal(
                    "isian_tambahan.{$kunci}",
                    "{$label} harus tanggal yang sah.",
                );
            }
            if ($tipe === 'jam'
                && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $nilai) !== 1) {
                $this->gagal(
                    "isian_tambahan.{$kunci}",
                    "{$label} harus jam yang sah, misalnya 08:30.",
                );
            }
            if ($kunci === 'nik_pelapor'
                && preg_match('/^\d{16}$/', $nilai) !== 1) {
                $this->gagal(
                    "isian_tambahan.{$kunci}",
                    "{$label} harus 16 digit angka.",
                );
            }
            if (in_array($kunci, ['penghasilan_per_bulan', 'jumlah_pengikut'], true)) {
                // Bilangan bulat nonnegatif; titik hanya sebagai
                // pemisah ribuan berkelompok tiga ("1.500.000"),
                // sehingga "1.5" dan "1,5" desimal ikut tertolak.
                if (preg_match('/^(?:\d+|\d{1,3}(?:\.\d{3})+)$/', $nilai) !== 1) {
                    $this->gagal(
                        "isian_tambahan.{$kunci}",
                        "{$label} harus bilangan bulat 0 atau lebih.",
                    );
                }
                $nilai = ltrim(str_replace('.', '', $nilai), '0');
                $nilai = $nilai === '' ? '0' : $nilai;
            }
            if ($tipe === 'angka' && ! is_numeric(str_replace(['.', ','], ['', '.'], $nilai))) {
                $this->gagal(
                    "isian_tambahan.{$kunci}",
                    "{$label} harus berupa angka.",
                );
            }
            if (mb_strlen($nilai) > 1000) {
                $this->gagal(
                    "isian_tambahan.{$kunci}",
                    "{$label} paling banyak 1000 karakter.",
                );
            }
            $hasil[$kunci] = $nilai;
        }

        return $hasil;
    }

    /**
     * Sumber data warga: penduduk tercatat (barisnya dikunci agar
     * status aktif tidak berubah di tengah penerbitan) atau isian
     * manual untuk orang yang belum tercatat.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: ?Penduduk, 1: ?array<string, string>}
     */
    private function sumberWarga(JenisSurat $jenis, array $data): array
    {
        $pendudukId = $data['penduduk_id'] ?? $data['penduduk'] ?? null;
        if ($pendudukId instanceof Penduduk) {
            $pendudukId = $pendudukId->id;
        }

        if (is_numeric($pendudukId) && (int) $pendudukId > 0) {
            $penduduk = Penduduk::query()->whereKey((int) $pendudukId)
                ->lockForUpdate()->first();
            if ($penduduk === null) {
                $this->gagal('penduduk_id', 'Data penduduk tidak ditemukan.');
            }
            if ($penduduk->status_aktif !== 'aktif'
                && ! $this->statusDiizinkan($jenis, $penduduk->status_aktif)) {
                $this->gagal(
                    'penduduk_id',
                    'Surat ini tidak dapat diterbitkan untuk penduduk '
                    .'yang sudah '.$this->labelStatusNonaktif($penduduk->status_aktif).'.',
                );
            }
            $penduduk->loadMissing([
                'agama', 'pekerjaan', 'statusPerkawinan', 'dusun', 'rw', 'rt',
            ]);

            return [$penduduk, null];
        }

        $manual = $data['isian_manual'] ?? $data['manual'] ?? null;
        if (! is_array($manual) || $manual === []) {
            $this->gagal(
                'penduduk_id',
                'Pilih penduduk atau isi data manual untuk orang yang '
                .'belum tercatat.',
            );
        }

        $isianManual = $this->isianManual($manual);
        $this->pastikanManualBolehDipakai(
            $jenis,
            $isianManual,
            ($data['boleh_detail_status_penduduk'] ?? false) === true,
        );

        return [null, $isianManual];
    }

    /** Apakah status nonaktif ini boleh dilayani jenis surat ini. */
    private function statusDiizinkan(JenisSurat $jenis, string $status): bool
    {
        if (! $jenis->izinkan_nonaktif) {
            return false;
        }
        // Jenis buatan desa: flag admin dihormati untuk meninggal
        // dan pindah. Jenis baku: tetap peta status per jenis.
        $boleh = $jenis->kunci_baku === null
            ? ['meninggal', 'pindah']
            : (self::STATUS_NONAKTIF_PER_JENIS[$jenis->kunci_baku] ?? []);

        return in_array($status, $boleh, true);
    }

    private function labelStatusNonaktif(string $status): string
    {
        return match ($status) {
            'meninggal' => 'meninggal dunia',
            'pindah' => 'pindah keluar',
            default => 'tidak aktif',
        };
    }

    /**
     * Isian manual ber-NIK tidak boleh melewati data penduduk
     * tercatat:
     *
     * - NIK penduduk aktif: selalu tolak, nama bebas pada isian
     *   manual tidak boleh menggantikan data tercatatnya. Operator
     *   diarahkan memilih penduduk tercatat.
     * - NIK penduduk nonaktif: tolak bila jenis ini tidak melayani
     *   status itu (aturan lama); jenis yang sesuai tetap boleh
     *   manual, misalnya surat kematian untuk yang meninggal.
     * - NIK belum tercatat: boleh manual seperti biasa.
     *
     * Baris yang cocok dikunci agar status tidak berubah di tengah
     * penerbitan, sama seperti jalur penduduk tercatat. Detail
     * status hanya disebut bila pemanggil berizin penduduk.lihat;
     * tanpa izin itu pesan penolakan penduduk aktif dan
     * meninggal/pindah identik persis, agar menebak NIK lewat
     * isian manual tidak menjadi oracle status seseorang.
     *
     * @param  array<string, string>  $isianManual
     */
    private function pastikanManualBolehDipakai(
        JenisSurat $jenis,
        array $isianManual,
        bool $bolehDetailStatus,
    ): void {
        $nik = $isianManual['nik'] ?? null;
        if ($nik === null) {
            return;
        }

        // Satu pesan generik yang sama untuk semua penolakan tanpa
        // izin penduduk.lihat: beda redaksi saja sudah membocorkan
        // apakah NIK itu penduduk aktif atau meninggal/pindah.
        $pesanGenerik = 'Isian manual dengan NIK ini tidak dapat '
            .'dipakai. Periksa kembali NIK yang diisi atau hubungi '
            .'admin desa.';
        $tercatat = Penduduk::query()->where('nik', $nik)
            ->lockForUpdate()->get();
        foreach ($tercatat as $penduduk) {
            if ($penduduk->status_aktif === 'aktif') {
                $this->gagal(
                    'isian_manual.nik',
                    $bolehDetailStatus
                        ? 'NIK ini tercatat sebagai penduduk aktif. '
                            .'Pilih penduduk tercatat tersebut, jangan '
                            .'memakai isian manual.'
                        : $pesanGenerik,
                );
            }
        }
        foreach ($tercatat as $penduduk) {
            if (! $this->statusDiizinkan($jenis, $penduduk->status_aktif)) {
                $this->gagal(
                    'isian_manual.nik',
                    $bolehDetailStatus
                        ? 'NIK ini tercatat sebagai penduduk yang sudah '
                            .$this->labelStatusNonaktif($penduduk->status_aktif)
                            .'; surat ini tidak dapat diterbitkan untuknya. '
                            .'Gunakan data penduduk tercatat bila memang jenis '
                            .'suratnya sesuai.'
                        : $pesanGenerik,
                );
            }
        }
    }

    /**
     * @param  array<string, mixed>  $manual
     * @return array<string, string>
     */
    private function isianManual(array $manual): array
    {
        $hasil = [];
        foreach (self::KUNCI_MANUAL as $kunci) {
            $nilai = $manual[$kunci] ?? null;
            $nilai = is_scalar($nilai) ? trim((string) $nilai) : '';
            if ($nilai !== '') {
                $hasil[$kunci] = $nilai;
            }
        }

        if (($hasil['nama'] ?? '') === '') {
            $this->gagal('isian_manual.nama', 'Nama pada isian manual wajib diisi.');
        }
        if (isset($hasil['nik']) && ! preg_match('/^\d{16}$/', $hasil['nik'])) {
            $this->gagal('isian_manual.nik', 'NIK harus 16 digit angka bila diisi.');
        }
        if (isset($hasil['tanggal_lahir'])) {
            if (! $this->tanggalSah($hasil['tanggal_lahir'])) {
                $this->gagal(
                    'isian_manual.tanggal_lahir',
                    'Tanggal lahir harus tanggal yang sah.',
                );
            }
            if ($hasil['tanggal_lahir'] > WaktuSurat::sekarang()->format('Y-m-d')) {
                $this->gagal(
                    'isian_manual.tanggal_lahir',
                    'Tanggal lahir tidak boleh melewati hari ini.',
                );
            }
        }
        foreach ($hasil as $kunci => $nilai) {
            if (mb_strlen($nilai) > 255) {
                $this->gagal(
                    "isian_manual.{$kunci}",
                    'Isian manual paling banyak 255 karakter.',
                );
            }
        }

        return $hasil;
    }

    /**
     * Penandatangan per surat: kepala desa, a.n. Kepala Desa oleh
     * Sekretaris Desa aktif, atau Plt. Kepala Desa (perangkat aktif
     * pilihan, bawaan sekretaris aktif). Nama kepala desa dari
     * perangkat aktif, bila kosong dari pengaturan desa.
     *
     * @param  array<string, mixed>  $data
     * @return array{nama: string, jabatan: string, keterangan: ?string, mode: string}
     */
    private function penandatangan(array $data, PengaturanDesa $pengaturan): array
    {
        $pilihan = $data['penandatangan'] ?? 'kepala';
        $perangkatId = $data['penandatangan_id'] ?? null;
        if (is_array($pilihan)) {
            $perangkatId = $pilihan['perangkat_id'] ?? $perangkatId;
            $pilihan = $pilihan['mode'] ?? 'kepala';
        }
        $mode = match (strtolower(trim((string) $pilihan))) {
            'kepala', 'kepala_desa', '' => 'kepala',
            'an_sekdes', 'an', 'a.n.', 'atas_nama' => 'an_sekdes',
            'plt' => 'plt',
            default => $this->gagal(
                'penandatangan',
                'Pilihan penandatangan tidak dikenal.',
            ),
        };

        if ($mode === 'kepala') {
            $kepala = PerangkatDesa::kepalaDesaAktif();
            $namaPengaturan = trim((string) $pengaturan->nama_kepala_desa);
            if ($kepala === null) {
                $tercatat = PerangkatDesa::kepalaDesaTercatatAktif();
                // Nama pengaturan yang sama dengan kepala yang masa
                // jabatannya lewat bukan jalan pintas penandatangan.
                // Nama pengaturan berbeda tetap dihormati sebagai
                // isian manual operator.
                if ($tercatat !== null && $tercatat->masaJabatanLewat()
                    && ($namaPengaturan === '' || $namaPengaturan === $tercatat->nama)) {
                    $this->gagal(
                        'penandatangan',
                        "Masa jabatan Kepala Desa {$tercatat->nama} sudah lewat pada "
                        .RenderSurat::formatTanggalIndonesia($tercatat->selesai)
                        .'. Perpanjang masa jabatannya di menu Perangkat Desa, '
                        .'atau pilih penandatangan a.n./Plt. yang masih menjabat.',
                    );
                }
            }
            $nama = $kepala?->nama ?: $namaPengaturan;
            if ($nama === '') {
                $this->gagal(
                    'penandatangan',
                    'Nama kepala desa belum diisi pada perangkat desa '
                    .'atau pengaturan desa.',
                );
            }

            return [
                'nama' => $nama,
                'jabatan' => 'Kepala Desa',
                'keterangan' => null,
                'mode' => 'kepala',
            ];
        }

        if ($mode === 'an_sekdes') {
            $sekdes = $this->perangkatAktif('sekretaris desa');
            if ($sekdes === null) {
                $tercatat = PerangkatDesa::query()->aktif()
                    ->where('jabatan_normalisasi', 'sekretaris desa')->first();
                $this->gagal(
                    'penandatangan',
                    $tercatat !== null && $tercatat->masaJabatanLewat()
                        ? "Masa jabatan Sekretaris Desa {$tercatat->nama} sudah lewat pada "
                            .RenderSurat::formatTanggalIndonesia($tercatat->selesai)
                            .'. Perpanjang masa jabatannya di menu Perangkat Desa, '
                            .'atau pilih penandatangan lain yang masih menjabat.'
                        : 'Tidak ada Sekretaris Desa yang masih menjabat untuk '
                            .'menandatangani a.n. Kepala Desa.',
                );
            }

            return [
                'nama' => $sekdes->nama,
                'jabatan' => 'Sekretaris Desa',
                'keterangan' => 'a.n. Kepala Desa',
                'mode' => 'an_sekdes',
            ];
        }

        // Plt.: perangkat yang masih menjabat pilihan operator,
        // bawaan sekretaris yang masih menjabat.
        $plt = null;
        if (is_numeric($perangkatId) && (int) $perangkatId > 0) {
            $plt = PerangkatDesa::query()->masihMenjabat()
                ->whereKey((int) $perangkatId)->first();
            if ($plt === null) {
                $tercatat = PerangkatDesa::query()
                    ->whereKey((int) $perangkatId)->first();
                $this->gagal(
                    'penandatangan',
                    $tercatat !== null && $tercatat->masaJabatanLewat()
                        ? "Masa jabatan {$tercatat->nama} sudah lewat pada "
                            .RenderSurat::formatTanggalIndonesia($tercatat->selesai)
                            .', jadi tidak bisa menjadi Plt. Kepala Desa. '
                            .'Perpanjang masa jabatannya di menu Perangkat Desa '
                            .'atau pilih perangkat yang masih menjabat.'
                        : 'Perangkat desa penandatangan Plt. tidak ditemukan '
                            .'atau sedang nonaktif.',
                );
            }
        } else {
            $plt = $this->perangkatAktif('sekretaris desa');
            if ($plt === null) {
                $this->gagal(
                    'penandatangan',
                    'Pilih perangkat desa yang masih menjabat sebagai Plt. Kepala Desa.',
                );
            }
        }

        return [
            'nama' => $plt->nama,
            'jabatan' => 'Plt. Kepala Desa',
            'keterangan' => $plt->jabatan,
            'mode' => 'plt',
        ];
    }

    /** Perangkat jabatan ini yang masih menjabat hari ini. */
    private function perangkatAktif(string $jabatanNormalisasi): ?PerangkatDesa
    {
        return PerangkatDesa::query()->masihMenjabat()
            ->where('jabatan_normalisasi', $jabatanNormalisasi)
            ->first();
    }

    private function polaNomor(PengaturanDesa $pengaturan): string
    {
        $pola = trim((string) $pengaturan->pola_nomor_surat);
        if ($pola === '') {
            return PolaNomorSurat::POLA_BAWAAN;
        }
        $kesalahan = PolaNomorSurat::validasi($pola);
        if ($kesalahan !== null) {
            // Pola lama tersimpan yang tidak lagi memenuhi syarat
            // (mis. tanpa {kode}/{tahun}) tidak memblokir diam-diam:
            // pesannya menyebut penanda yang kurang dan tempat
            // memperbaikinya. Migrasi v0.2.1 melengkapi pola lama
            // yang masih dapat dilengkapi otomatis.
            $this->gagal(
                'pola_nomor_surat',
                $kesalahan.' Perbaiki pola nomor surat di menu '
                .'Pengaturan Desa, lalu coba lagi.',
            );
        }

        return $pola;
    }

    /**
     * Kode desa singkat untuk pola nomor. Desa terpasang sebelum
     * fase 2 bisa belum memilikinya (null); turunkan dari nama desa
     * agar nomor tidak ber-segmen kosong.
     */
    private function kodeDesa(PengaturanDesa $pengaturan): string
    {
        $kode = trim((string) $pengaturan->kode_desa_singkat);

        return $kode !== ''
            ? $kode
            : PengaturanDesa::kodeDesaSingkatDariNama(
                (string) $pengaturan->nama_desa,
            );
    }

    // -----------------------------------------------------------------
    // Penomoran dan snapshot
    // -----------------------------------------------------------------

    /**
     * Ambil nomor urut berikutnya per (kode klasifikasi, tahun).
     * Baris penghitung dibuat dulu (insertOrIgnore) lalu dikunci
     * dalam transaksi yang sama; unik (kode, tahun) menjamin satu
     * baris yang sama dikunci dua operator bersamaan walau jenis
     * suratnya berbeda. Di bawah kunci itu nomor berikutnya
     * melewati yang terbesar dari penghitung dan nomor_urut arsip
     * kode+tahun yang sama, agar restore yang mengembalikan
     * penghitung tertinggal (atau tanpa baris penghitung) tidak
     * membuat nomor dobel baru; nomor dobel lama tidak diubah.
     * Pemanggil wajib sudah di dalam transaksi.
     */
    private function ambilNomorUrut(string $kodeKlasifikasi, int $tahun): int
    {
        DB::table('penghitung_nomor_surat')->insertOrIgnore([
            'kode_klasifikasi' => $kodeKlasifikasi,
            'tahun' => $tahun,
            'nilai_terakhir' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $penghitung = DB::table('penghitung_nomor_surat')
            ->where('kode_klasifikasi', $kodeKlasifikasi)
            ->where('tahun', $tahun)
            ->lockForUpdate()
            ->first();
        if ($penghitung === null) {
            // insertOrIgnore baru saja memastikan barisnya ada;
            // null berarti ada yang menghapusnya di tengah jalan.
            throw new RuntimeException(
                'Baris penghitung nomor surat tidak ditemukan.',
            );
        }

        $maksArsip = DB::table('surat')
            ->where('kode_klasifikasi', $kodeKlasifikasi)
            ->where('tahun', $tahun)
            ->max('nomor_urut');
        $nomor = max((int) $penghitung->nilai_terakhir, (int) $maksArsip) + 1;
        DB::table('penghitung_nomor_surat')
            ->where('id', $penghitung->id)
            ->update([
                'nilai_terakhir' => $nomor,
                'updated_at' => now(),
            ]);

        return $nomor;
    }

    /** Kode verifikasi QR: 128 bit acak sebagai hex 32 karakter. */
    private function kodeVerifikasiBaru(): string
    {
        do {
            $kode = bin2hex(random_bytes(16));
        } while (Surat::query()->where('kode_verifikasi', $kode)->exists());

        return $kode;
    }

    /**
     * Bekukan kop, isi render, penandatangan, dan data warga persis
     * seperti saat terbit. Tanggal diberikan mentah (DateTime/Y-m-d)
     * ke RenderSurat agar umur dan tanggal Indonesia terhitung benar.
     *
     * @param  array{nama: string, jabatan: string, keterangan: ?string, mode: string}  $penandatangan
     * @param  array<string, mixed>  $warga
     * @param  array<string, string>  $isianTambahan
     * @return array<string, mixed>
     */
    private function snapshot(
        JenisSurat $jenis,
        PengaturanDesa $pengaturan,
        array $penandatangan,
        array $warga,
        array $isianTambahan,
        string $keperluan,
        ?string $nomorLengkap,
        ?int $nomorUrut,
        int $tahun,
        Carbon $sekarang,
        bool $bekukanLogo = true,
    ): array {
        // Kepala masa lewat tidak mengisi variabel template,
        // walau penandatangannya Plt/a.n. yang sah; fallback
        // manual nama pengaturan berbeda tetap dihormati, dan
        // bila tidak ada nama kepala sah yang tampil adalah
        // penandatangan surat ini.
        $namaKepalaDesa = PerangkatDesa::namaKepalaDesaSah(
            $pengaturan->nama_kepala_desa,
        ) ?? $penandatangan['nama'];

        $nilai = [
            'nama' => $warga['nama'],
            'nik' => $warga['nik'],
            'tempat_lahir' => $warga['tempat_lahir'],
            'tanggal_lahir' => $warga['tanggal_lahir'],
            'jenis_kelamin' => $warga['jenis_kelamin'],
            'agama' => $warga['agama'],
            'pekerjaan' => $warga['pekerjaan'],
            'status_perkawinan' => $warga['status_perkawinan'],
            'alamat' => $warga['alamat'],
            'dusun' => $warga['dusun'],
            'rw' => $warga['rw'],
            'rt' => $warga['rt'],
            'keperluan' => $keperluan,
            'nama_desa' => $pengaturan->nama_desa,
            'kecamatan' => $pengaturan->kecamatan,
            'kabupaten' => $pengaturan->kabupaten,
            'tanggal_surat' => $sekarang,
            // Pratinjau belum punya nomor; penanda jujur di badan
            // surat agar operator tidak mengira nomor sudah terbit.
            'nomor_surat' => $nomorLengkap
                ?? '(nomor terbit saat surat diterbitkan)',
            'nama_kepala_desa' => $namaKepalaDesa,
            'pembuka_penandatangan' => $this->pembukaPenandatangan(
                $penandatangan,
                $pengaturan,
            ),
        ];
        foreach ($isianTambahan as $kunci => $isi) {
            $nilai['isian_'.$kunci] = $kunci === 'penghasilan_per_bulan'
                ? $this->formatRupiah($isi)
                : $isi;
        }

        $manual = ($warga['sumber_manual'] ?? false) === true;
        if ($manual) {
            // Field identitas manual yang kosong tampil bertanda
            // strip, bukan hilang diam-diam membingungkan. Hanya
            // nilai render; snapshot warga tetap null apa adanya.
            // Dusun/RT/RW tetap segmen alamat yang dibuang bila
            // kosong agar baris alamat tidak penuh strip.
            foreach ([
                'nik', 'tempat_lahir', 'tanggal_lahir', 'jenis_kelamin',
                'agama', 'pekerjaan', 'status_perkawinan', 'alamat',
            ] as $kunci) {
                if (trim((string) ($nilai[$kunci] ?? '')) === '') {
                    $nilai[$kunci] = '-';
                }
            }
        }
        $template = $this->sesuaikanTemplate(
            $jenis->template_redaksi,
            $manual,
            $isianTambahan,
        );

        return [
            'kop' => [
                'nama_desa' => $pengaturan->nama_desa,
                'kecamatan' => $pengaturan->kecamatan,
                'kabupaten' => $pengaturan->kabupaten,
                'provinsi' => $pengaturan->provinsi,
                'alamat' => $pengaturan->alamat,
                'telepon' => $pengaturan->telepon,
                'email' => $pengaturan->email,
                'website' => $pengaturan->website,
                'kode_pos' => $pengaturan->kode_pos,
                // Pratinjau tidak menyalin berkas: logo pengaturan
                // saat ini cukup, pembekuan hanya untuk arsip terbit.
                'logo_path' => $bekukanLogo
                    ? $this->bekukanLogo($pengaturan)
                    : $pengaturan->logo_path,
            ],
            'jenis' => [
                'id' => $jenis->id,
                'kunci_baku' => $jenis->kunci_baku,
                'nama' => $jenis->nama,
                'kode_klasifikasi' => $jenis->kode_klasifikasi,
            ],
            'nomor_lengkap' => $nomorLengkap,
            'nomor_urut' => $nomorUrut,
            'tahun' => $tahun,
            'tanggal_surat' => $sekarang->format('Y-m-d'),
            'keperluan' => $keperluan,
            'template_redaksi' => $jenis->template_redaksi,
            'isi_html' => RenderSurat::render($template, $nilai),
            'warga' => [
                ...$warga,
                'umur' => RenderSurat::hitungUmur(
                    $warga['tanggal_lahir'],
                    $sekarang,
                ),
            ],
            'isian_tambahan' => $isianTambahan,
            'penandatangan' => $penandatangan,
        ];
    }

    /**
     * Sesuaikan template sesaat sebelum render (template tersimpan
     * dan snapshot template_redaksi tidak diubah):
     *
     * - Sumber manual (belum tercatat): redaksi tidak boleh
     *   mengklaim "benar penduduk desa". Frasa baku katalog diganti
     *   keterangan berdasarkan keterangan yang diberikan + belum
     *   tercatat; template buatan desa yang tidak memuat frasa itu
     *   mendapat paragraf catatan yang sama agar tetap jujur.
     * - Pembuka lama yang menulis Kepala Desa secara harfiah
     *   diganti placeholder pembuka_penandatangan, agar surat
     *   a.n./Plt. tidak berbunyi seolah kepala desa sendiri yang
     *   menerangkan, termasuk varian buatan desa tanpa koma
     *   antarwilayah. Template katalog baru sudah memakai
     *   placeholder itu; snapshot surat lama tidak disentuh.
     * - Penghasilan per bulan (SKTM) dan jumlah pengikut (pindah)
     *   yang diisi harus tercetak: field-nya tidak wajib, jadi
     *   tidak dirujuk template baku (field dirujuk redaksi wajib
     *   diisi). Bila diisi dan template belum merujuknya, barisnya
     *   disisipkan sebelum paragraf keperluan/penutup. Kosong:
     *   tidak ada baris.
     *
     * @param  array<string, string>  $isianTambahan
     */
    private function sesuaikanTemplate(
        string $template,
        bool $manual,
        array $isianTambahan,
    ): string {
        // CRLF dinormalisasi agar sisipan paragraf di bawah
        // menemukan pemisah paragrafnya; template tersimpan dan
        // snapshot template_redaksi tidak diubah.
        $template = RenderSurat::gantiPembukaLiteral($template);

        if ($manual) {
            $template = preg_replace(
                '/Yang bersangkutan adalah benar penduduk Desa '
                .'\{\{[ \t]*nama_desa[ \t]*\}\} yang /',
                'Berdasarkan keterangan yang diberikan, yang '
                .'bersangkutan belum tercatat dalam data penduduk '
                .'Desa {{nama_desa}} dan ',
                $template,
            ) ?? $template;
            $template = preg_replace(
                '/Yang bersangkutan adalah benar penduduk Desa '
                .'\{\{[ \t]*nama_desa[ \t]*\}\}\./',
                'Berdasarkan keterangan yang diberikan, yang '
                .'bersangkutan belum tercatat dalam data penduduk '
                .'Desa {{nama_desa}}.',
                $template,
            ) ?? $template;
            // Frasa sisa pada template buatan desa.
            $template = str_replace(
                'adalah benar penduduk',
                'belum tercatat sebagai penduduk berdasarkan '
                .'keterangan yang diberikan',
                $template,
            );
            if (! str_contains($template, 'belum tercatat')) {
                // Catatan sebelum paragraf keperluan/penutup, bukan
                // sesudah "Demikian..." di akhir surat.
                $template = RenderSurat::sisipkanParagrafSebelumPenutup(
                    $template,
                    'Catatan: surat ini dibuat berdasarkan keterangan '
                    .'yang diberikan; yang bersangkutan belum tercatat '
                    .'dalam data penduduk Desa {{nama_desa}}.',
                );
            }
        }

        foreach ([
            'penghasilan_per_bulan' => 'Penghasilan per bulan: '
                .'Rp{{isian_penghasilan_per_bulan}}',
            'jumlah_pengikut' => 'Jumlah pengikut: '
                .'{{isian_jumlah_pengikut}} orang',
        ] as $kunci => $baris) {
            $nilai = trim($isianTambahan[$kunci] ?? '');
            $polaIsi = '\{\{[ \t]*isian_'.$kunci.'[ \t]*\}\}';
            $pola = '/'.$polaIsi.'/';
            if ($nilai === '') {
                // Field opsional kosong: baris berlabelnya hilang
                // bersih, bukan tercetak sebagai lubang kosong.
                // Placeholder di tengah kalimat buatan desa hanya
                // tokennya yang dibuang agar kalimat utuh.
                $template = preg_replace_callback(
                    '/^[^\n]*'.$polaIsi.'[^\n]*$/m',
                    fn (array $m): string => preg_match(
                        '/^\s*(?:Penghasilan per bulan|Jumlah pengikut)\b[^.]*$/',
                        $m[0],
                    ) === 1 ? '' : (preg_replace($pola, '', $m[0]) ?? $m[0]),
                    $template,
                ) ?? $template;
                $template = preg_replace("/\n{3,}/", "\n\n", $template)
                    ?? $template;
            } elseif (preg_match($pola, $template) !== 1) {
                // Template lama/buatan desa tanpa placeholder tetap
                // mencetak nilai yang diisi, sekali.
                $template = RenderSurat::sisipkanParagrafSebelumPenutup(
                    $template,
                    $baris,
                );
            }
        }

        return $template;
    }

    /**
     * Frasa jabatan + wilayah untuk pembuka surat, mengikuti
     * penandatangan: kepala desa sendiri, Sekretaris Desa atas
     * nama kepala desa, atau Plt. kepala desa.
     *
     * @param  array{nama: string, jabatan: string, keterangan: ?string, mode: string}  $penandatangan
     */
    private function pembukaPenandatangan(
        array $penandatangan,
        PengaturanDesa $pengaturan,
    ): string {
        $wilayah = 'Desa '.trim((string) $pengaturan->nama_desa);
        if (trim((string) $pengaturan->kecamatan) !== '') {
            $wilayah .= ', Kecamatan '.trim((string) $pengaturan->kecamatan);
        }
        if (trim((string) $pengaturan->kabupaten) !== '') {
            $wilayah .= ', Kabupaten '.trim((string) $pengaturan->kabupaten);
        }

        return match ($penandatangan['mode']) {
            'an_sekdes' => 'Sekretaris '.$wilayah
                .', atas nama Kepala Desa',
            'plt' => 'Plt. Kepala '.$wilayah,
            default => 'Kepala '.$wilayah,
        };
    }

    /** Angka penghasilan menjadi pemisah ribuan Indonesia. */
    private function formatRupiah(string $nilai): string
    {
        $bersih = str_replace(['.', ' '], '', trim($nilai));
        if (preg_match('/^\d+$/', $bersih) === 1) {
            // Kelompokkan sebagai string agar bilangan bulat besar
            // tidak kehilangan ketepatan lewat float.
            $bersih = ltrim($bersih, '0');

            return $bersih === ''
                ? '0'
                : strrev(implode('.', str_split(strrev($bersih), 3)));
        }
        $bersih = str_replace(',', '.', $bersih);
        if (! is_numeric($bersih)) {
            return $nilai;
        }
        $angka = (float) $bersih;

        return number_format(
            $angka,
            floor($angka) === $angka ? 0 : 2,
            ',',
            '.',
        );
    }

    /** @return array<string, mixed> */
    private function dataWargaPenduduk(Penduduk $penduduk): array
    {
        return [
            'sumber_manual' => false,
            'penduduk_id' => $penduduk->id,
            'nama' => $penduduk->nama,
            'nik' => $penduduk->nik,
            'tempat_lahir' => $penduduk->tempat_lahir,
            // Mentah Y-m-d, bukan teks terformat, agar umur terhitung.
            'tanggal_lahir' => $penduduk->tanggal_lahir?->format('Y-m-d'),
            'jenis_kelamin' => $this->labelJenisKelamin($penduduk->jenis_kelamin),
            'agama' => $penduduk->agama?->nama,
            'pekerjaan' => $penduduk->pekerjaan?->nama,
            'status_perkawinan' => $penduduk->statusPerkawinan?->nama,
            'alamat' => $penduduk->alamat,
            'dusun' => $penduduk->dusun?->nama,
            'rw' => $penduduk->rw?->nama,
            'rt' => $penduduk->rt?->nama,
        ];
    }

    /**
     * @param  array<string, string>  $manual
     * @return array<string, mixed>
     */
    private function dataWargaManual(array $manual): array
    {
        return [
            'sumber_manual' => true,
            'penduduk_id' => null,
            'nama' => $manual['nama'],
            'nik' => $manual['nik'] ?? null,
            'tempat_lahir' => $manual['tempat_lahir'] ?? null,
            'tanggal_lahir' => $manual['tanggal_lahir'] ?? null,
            'jenis_kelamin' => $this->labelJenisKelamin($manual['jenis_kelamin'] ?? null),
            'agama' => $manual['agama'] ?? null,
            'pekerjaan' => $manual['pekerjaan'] ?? null,
            'status_perkawinan' => $manual['status_perkawinan'] ?? null,
            'alamat' => $manual['alamat'] ?? null,
            'dusun' => $manual['dusun'] ?? null,
            'rw' => $manual['rw'] ?? null,
            'rt' => $manual['rt'] ?? null,
        ];
    }

    private function labelJenisKelamin(?string $jenisKelamin): ?string
    {
        return match (strtoupper(trim((string) $jenisKelamin))) {
            'L', 'LAKI-LAKI' => 'Laki-laki',
            'P', 'PEREMPUAN' => 'Perempuan',
            '' => null,
            default => trim((string) $jenisKelamin),
        };
    }

    /**
     * Salin logo kop ke berkas khusus surat agar cetak ulang arsip
     * tidak kehilangan logo saat logo pengaturan diganti. Salinan
     * disimpan di folder logo/ yang sama dengan logo pengaturan
     * (logo/<hash>.<ext>) agar URL-nya lolos storage/.htaccess pada
     * document root akar, yang hanya meloloskan storage/logo/*.
     * Nama salinan dari hash isi: logo yang sama berbagi satu
     * berkas, isinya tidak pernah berubah, dan namanya tidak pernah
     * sama dengan nama acak logo pengaturan, sehingga penghapusan
     * logo pengaturan (hanya path spesifiknya) tidak menyentuh
     * salinan ini. Disk public yang sama membuat salinan ikut
     * backup pohon publik. Logo yang berkasnya sudah hilang
     * dibekukan sebagai tanpa logo, bukan referensi menggantung.
     */
    private function bekukanLogo(PengaturanDesa $pengaturan): ?string
    {
        $path = trim((string) $pengaturan->logo_path);
        if ($path === '') {
            return null;
        }
        $ekstensi = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $disk = Storage::disk('public');
        if (! str_starts_with($path, 'logo/')
            || str_contains($path, '..')
            || ! in_array($ekstensi, ['png', 'jpg', 'jpeg', 'webp'], true)
            || ! $disk->exists($path)) {
            Log::warning('Logo kop surat tidak dapat dibekukan.', [
                'path' => $path,
            ]);

            return null;
        }

        $isi = $disk->get($path);
        if (! is_string($isi) || $isi === '') {
            Log::warning('Berkas logo kop surat kosong.', ['path' => $path]);

            return null;
        }

        // jpeg dinormalkan ke jpg: pola lolos storage/.htaccess
        // hanya mengenal png/jpg/webp.
        $salinan = 'logo/'.hash('sha256', $isi).'.'
            .($ekstensi === 'jpeg' ? 'jpg' : $ekstensi);
        if (! $disk->exists($salinan) && ! $disk->put($salinan, $isi)) {
            throw new RuntimeException(
                'Logo kop surat gagal disalin untuk arsip surat.',
            );
        }

        return $salinan;
    }

    /**
     * Samarkan pola 16 digit berurutan (NIK) di teks bebas audit:
     * enam awal dan empat akhir saja, sama seperti Penduduk::samarkan.
     */
    private function samarkanAngkaPanjang(string $teks): string
    {
        return preg_replace_callback(
            '/\d{16}/',
            fn (array $m): string => Penduduk::samarkan($m[0]) ?? $m[0],
            $teks,
        ) ?? $teks;
    }

    private function tanggalSah(string $tanggal): bool
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $tanggal, $bagian)) {
            return false;
        }

        return checkdate((int) $bagian[2], (int) $bagian[3], (int) $bagian[1]);
    }

    /** @throws ValidationException selalu */
    private function gagal(string $kunci, string $pesan): never
    {
        throw ValidationException::withMessages([$kunci => $pesan]);
    }
}
