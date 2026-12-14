<?php

namespace App\Services;

use App\Models\JenisSurat;
use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\PerangkatDesa;
use App\Models\Surat;
use App\Models\User;
use App\Support\Audit;
use App\Support\CariNomor;
use App\Support\PolaCari;
use App\Support\PolaNomorSurat;
use App\Support\RenderSurat;
use App\Support\WaktuSurat;
use Carbon\Carbon;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    /**
     * Filter arsip dari query string; nilai tidak sah diabaikan
     * (dikembalikan kosong), rentang tanggal terbalik ditukar.
     * Dipakai panel dan API Android (kontrak §5.5) agar filter
     * arsipnya tidak pernah berbeda.
     *
     * @return array{q: string, jenis_surat_id: string, status: string, dari: string, sampai: string}
     */
    public function filterArsip(Request $request): array
    {
        $teks = fn (string $kunci): string => is_string($request->query($kunci))
            ? trim($request->query($kunci)) : '';

        $jenisId = $teks('jenis_surat_id');
        $status = $teks('status');
        $dari = $this->tanggalArsipSah($teks('dari'));
        $sampai = $this->tanggalArsipSah($teks('sampai'));
        if ($dari !== '' && $sampai !== '' && $dari > $sampai) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        return [
            'q' => mb_substr($teks('q'), 0, 100),
            'jenis_surat_id' => ctype_digit($jenisId) ? $jenisId : '',
            'status' => in_array(
                $status,
                [Surat::STATUS_TERBIT, Surat::STATUS_DIBATALKAN],
                true,
            ) ? $status : '',
            'dari' => $dari,
            'sampai' => $sampai,
        ];
    }

    /** Tanggal Y-m-d yang benar-benar ada, atau kosong. */
    private function tanggalArsipSah(string $nilai): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai) !== 1) {
            return '';
        }
        $tanggal = Carbon::createFromFormat('Y-m-d', $nilai);

        return $tanggal !== false && $tanggal->format('Y-m-d') === $nilai
            ? $nilai : '';
    }

    /**
     * Kueri arsip terfilter, terbaru dulu. Hanya kolom daftar dan
     * nama dari snapshot yang diambil; blob snapshot (isi surat,
     * NIK) tidak ikut dimuat untuk daftar/ekspor.
     *
     * @param  array{q: string, jenis_surat_id: string, status: string, dari: string, sampai: string}  $filter
     * @return Builder<Surat>
     */
    public function kueriArsip(array $filter): Builder
    {
        $query = Surat::query()
            ->select([
                'id', 'jenis_surat_id', 'sumber_manual', 'nomor_lengkap',
                'nomor_lengkap_beku',
                'keperluan', 'status', 'alasan_batal', 'penerbit_id',
                'diterbitkan_pada',
                'snapshot->jenis->nama as jenis_nama',
                'snapshot->warga->nama as nama_warga',
            ])
            ->with('penerbit:id,name')
            ->orderByDesc('diterbitkan_pada')
            ->orderByDesc('id');

        if ($filter['q'] !== '') {
            // Cari nomor atau nama warga snapshot saja. NIK tidak
            // pernah menjadi kunci pencarian, agar arsip tidak
            // menjadi oracle untuk menebak NIK. LOWER() karena
            // hasil ekstraksi JSON di MySQL berkolasi biner
            // (peka huruf), berbeda dari kolom teks biasa.
            $pola = PolaCari::mengandung($filter['q']);
            $kolomNama = $query->getQuery()->getGrammar()
                ->wrap('snapshot->warga->nama');
            $query->where(function (Builder $sub) use ($pola, $kolomNama): void {
                // Cari nomor beku yang tampil di arsip; kolom lama
                // hanya cadangan baris yang belum dibekukan.
                $sub->whereRaw(
                    'COALESCE(nomor_lengkap_beku, nomor_lengkap) LIKE ? ESCAPE ?',
                    [$pola, '\\'],
                )
                    ->orWhereRaw(
                        "LOWER({$kolomNama}) LIKE ? ESCAPE ?",
                        [mb_strtolower($pola), '\\'],
                    );
            });
        }
        if ($filter['jenis_surat_id'] !== '') {
            $query->where('jenis_surat_id', (int) $filter['jenis_surat_id']);
        }
        if ($filter['status'] !== '') {
            $query->where('status', $filter['status']);
        }
        // Filter dari/sampai adalah tanggal kalender Jakarta;
        // batasnya dikonversi ke UTC kolom diterbitkan_pada.
        if ($filter['dari'] !== '') {
            $query->where(
                'diterbitkan_pada', '>=',
                WaktuSurat::awalHariUtc($filter['dari']),
            );
        }
        if ($filter['sampai'] !== '') {
            $query->where(
                'diterbitkan_pada', '<',
                WaktuSurat::awalHariBerikutnyaUtc($filter['sampai']),
            );
        }

        return $query;
    }

    /** @return array<string, mixed> */
    public function barisArsip(Surat $surat): array
    {
        return [
            'id' => $surat->id,
            'nomor_lengkap' => $surat->nomorLengkapBeku(),
            'jenis_nama' => $surat->jenis_nama,
            'nama_warga' => $surat->nama_warga,
            'sumber_manual' => (bool) $surat->sumber_manual,
            'tanggal_terbit' => WaktuSurat::tanggal($surat->diterbitkan_pada),
            'penerbit_nama' => $surat->penerbit?->name,
            'status' => $surat->status,
        ];
    }

    /**
     * Detail arsip: snapshot isi persis saat terbit (kop, isi
     * render, penandatangan, keperluan, isian tambahan). Data
     * warga mentah tidak dikirim terpisah dari isi surat; NIK
     * hanya ada di isi_html sesuai redaksi, sama seperti cetak.
     *
     * @return array<string, mixed>
     */
    public function detailArsip(Surat $surat): array
    {
        $surat->load(['penerbit:id,name', 'jenisSurat']);
        $snapshot = $surat->snapshot ?? [];
        $penandatangan = is_array($snapshot['penandatangan'] ?? null)
            ? $snapshot['penandatangan'] : [];

        return [
            'id' => $surat->id,
            // Nomor beku saat terbit, bukan render ulang dari
            // kode jenis/pola nomor saat ini.
            'nomor_lengkap' => $surat->nomorLengkapBeku(),
            'jenis_nama' => $snapshot['jenis']['nama'] ?? null,
            'kode_klasifikasi' => $snapshot['jenis']['kode_klasifikasi']
                ?? $surat->kode_klasifikasi,
            'nama_warga' => $snapshot['warga']['nama'] ?? null,
            'sumber_manual' => (bool) ($snapshot['warga']['sumber_manual']
                ?? $surat->sumber_manual),
            'keperluan' => $snapshot['keperluan'] ?? $surat->keperluan,
            'isian_tambahan' => $this->isianTambahanDetail($surat),
            'kop' => $this->kopSnapshot($snapshot),
            // Snapshot tidak diubah; hanya tampilan dirapikan
            // (tabel identitas, RT/RW garis miring).
            'isi_html' => RenderSurat::rapikanUntukTampil(
                $snapshot['isi_html'] ?? '',
            ),
            'tanggal_label' => isset($snapshot['tanggal_surat'])
                ? RenderSurat::formatTanggalIndonesia(
                    $snapshot['tanggal_surat'],
                )
                : null,
            'penandatangan' => [
                'nama' => $penandatangan['nama'] ?? null,
                'jabatan' => $penandatangan['jabatan'] ?? null,
                'keterangan' => $penandatangan['keterangan'] ?? null,
            ],
            'penerbit_nama' => $surat->penerbit?->name,
            'status' => $surat->status,
            'alasan_batal' => $surat->alasan_batal,
            'dibatalkan_label' => $surat->dibatalkan_pada !== null
                ? RenderSurat::formatTanggalIndonesia(
                    $surat->dibatalkan_pada,
                )
                : null,
        ];
    }

    /**
     * Data lembar cetak surat persis halaman Cetak panel:
     * snapshot beku, kop, isi render terrapikan, penandatangan,
     * kode dan URL verifikasi tanpa NIK, status/alasan batal.
     * Dipakai panel (Inertia) dan PDF API Android (kontrak §7).
     *
     * @return array<string, mixed>
     */
    public function dataCetak(Surat $surat): array
    {
        $snapshot = $surat->snapshot ?? [];
        $penandatangan = is_array($snapshot['penandatangan'] ?? null)
            ? $snapshot['penandatangan'] : [];

        return [
            'kop' => $this->kopSnapshot($snapshot),
            'jenis_nama' => $snapshot['jenis']['nama'] ?? null,
            'nomor_lengkap' => $surat->nomorLengkapBeku(),
            'tanggal_label' => isset($snapshot['tanggal_surat'])
                ? RenderSurat::formatTanggalIndonesia(
                    $snapshot['tanggal_surat'],
                )
                : null,
            'isi_html' => RenderSurat::rapikanUntukTampil(
                $snapshot['isi_html'] ?? '',
            ),
            'nama_warga' => $snapshot['warga']['nama'] ?? null,
            'sumber_manual' => (bool) ($snapshot['warga']['sumber_manual']
                ?? $surat->sumber_manual),
            'penandatangan' => [
                'nama' => $penandatangan['nama'] ?? null,
                'jabatan' => $penandatangan['jabatan'] ?? null,
                'keterangan' => $penandatangan['keterangan'] ?? null,
            ],
            'kode_verifikasi' => $surat->kode_verifikasi,
            'url_verifikasi' => url('/verifikasi/'.$surat->kode_verifikasi),
            'status' => $surat->status,
            'alasan_batal' => $surat->alasan_batal,
        ];
    }

    /**
     * Ekspor daftar arsip terfilter ke CSV, pola ekspor penduduk
     * fase 1: tercatat audit, sel diamankan dari injeksi rumus.
     * Tanpa NIK dan tanpa kode verifikasi. Dipakai panel dan
     * API Android (kontrak §5.5).
     *
     * @param  array{q: string, jenis_surat_id: string, status: string, dari: string, sampai: string}  $filter
     */
    public function eksporCsv(Request $request, array $filter): StreamedResponse
    {
        $jumlah = $this->kueriArsip($filter)->count();
        // Kata cari berupa deretan digit panjang (mis. NIK) tidak
        // boleh tersimpan utuh di audit log.
        $filterAudit = $filter;
        $filterAudit['q'] = preg_replace_callback(
            '/\d{6,}/',
            fn (array $cocok): string => strlen($cocok[0]) === 16
                ? Penduduk::samarkan($cocok[0]) : '***',
            $filter['q'],
        );
        Audit::catat($request->user(), 'surat_diekspor', $request->user(), [
            'jumlah_baris' => [null, $jumlah],
            'filter' => [null, $filterAudit],
        ]);

        $namaBerkas = 'arsip-surat-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($filter): void {
            $keluar = fopen('php://output', 'w');
            fwrite($keluar, "\xEF\xBB\xBF");
            // Escape kosong: kutip di dalam sel digandakan sesuai
            // RFC 4180. Escape backslash bawaan PHP dapat dibobol
            // nilai berisi \" sehingga spreadsheet membaca sisa
            // nilai sebagai sel baru yang mungkin berupa rumus.
            fputcsv($keluar, [
                'Nomor Surat', 'Jenis Surat', 'Nama Warga', 'Sumber',
                'Keperluan', 'Tanggal Terbit', 'Penerbit', 'Status',
                'Alasan Batal',
            ], ',', '"', '');
            // Streaming per potongan agar hemat memori di shared hosting.
            $this->kueriArsip($filter)
                ->chunk(500, function ($baris) use ($keluar): void {
                    foreach ($baris as $s) {
                        fputcsv($keluar, array_map(
                            fn ($nilai): string => $this->amanCsv(
                                (string) ($nilai ?? ''),
                            ),
                            [
                                $s->nomorLengkapBeku(),
                                $s->jenis_nama,
                                $s->nama_warga,
                                $s->sumber_manual ? 'Manual' : 'Tercatat',
                                $s->keperluan,
                                WaktuSurat::tanggal($s->diterbitkan_pada),
                                $s->penerbit?->name,
                                $s->status === Surat::STATUS_DIBATALKAN
                                    ? 'Dibatalkan' : 'Terbit',
                                $s->alasan_batal,
                            ],
                        ), ',', '"', '');
                    }
                });
            fclose($keluar);
        }, $namaBerkas, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Isian tambahan snapshot dengan label definisi jenisnya;
     * kunci yang definisinya sudah tidak ada tetap ditampilkan
     * apa adanya agar arsip utuh.
     *
     * @return list<array{kunci: string, label: string, nilai: string}>
     */
    private function isianTambahanDetail(Surat $surat): array
    {
        $snapshot = $surat->snapshot ?? [];
        $isian = is_array($snapshot['isian_tambahan'] ?? null)
            ? $snapshot['isian_tambahan'] : [];
        $label = [];
        if ($surat->jenisSurat !== null) {
            foreach ($this->definisiField($surat->jenisSurat) as $definisi) {
                $label[$definisi['kunci']] = $definisi['label'];
            }
        }

        $hasil = [];
        foreach ($isian as $kunci => $nilai) {
            $hasil[] = [
                'kunci' => (string) $kunci,
                'label' => $label[$kunci] ?? (string) $kunci,
                'nilai' => is_scalar($nilai) ? (string) $nilai : '',
            ];
        }

        return $hasil;
    }

    /**
     * Kop dari snapshot beku, logo sebagai URL; path berkas logo
     * tidak pernah dikirim ke layar.
     *
     * @param  array<string, mixed>  $snapshot
     * @return array<string, ?string>
     */
    private function kopSnapshot(array $snapshot): array
    {
        $kop = is_array($snapshot['kop'] ?? null) ? $snapshot['kop'] : [];

        return [
            'nama_desa' => $kop['nama_desa'] ?? null,
            'kecamatan' => $kop['kecamatan'] ?? null,
            'kabupaten' => $kop['kabupaten'] ?? null,
            'provinsi' => $kop['provinsi'] ?? null,
            'alamat' => $kop['alamat'] ?? null,
            'telepon' => $kop['telepon'] ?? null,
            'email' => $kop['email'] ?? null,
            'website' => $kop['website'] ?? null,
            'kode_pos' => $kop['kode_pos'] ?? null,
            'logo_url' => $this->logoUrl($kop['logo_path'] ?? null),
        ];
    }

    /** Cegah injeksi rumus saat CSV dibuka di aplikasi spreadsheet. */
    private function amanCsv(string $nilai): string
    {
        $tanpaSpasiDepan = ltrim($nilai, " \t\r\n");

        // Awalan rumus dinetralkan, termasuk segmen sesudah ";"
        // atau tab: Excel locale Indonesia memakai ";" sebagai
        // pemisah kolom sehingga segmen itu bisa dibaca rumus.
        return preg_match('/^[=+\-@|%]/', $tanpaSpasiDepan) === 1
            || preg_match('/[;\t]\s*[=+\-@|%]/', $nilai) === 1
            ? "'".$tanpaSpasiDepan : $nilai;
    }

    /**
     * Data halaman buat surat, dipakai panel dan API Android
     * (kontrak §5.5 GET /surat/formulir): jenis aktif + definisi
     * field, perangkat penandatangan yang masih menjabat (yang
     * kedaluwarsa tidak ditawarkan, invarian §8 nomor 5), kop,
     * pola nomor efektif, dan izin tampilan pemanggil. Panel
     * membuang pola_nomor agar props-nya tetap persis.
     *
     * @return array<string, mixed>
     */
    public function dataFormulir(User $user): array
    {
        $pengaturan = PengaturanDesa::current();
        $kepala = PerangkatDesa::kepalaDesaAktif();
        $kepalaTercatat = PerangkatDesa::kepalaDesaTercatatAktif();
        $kepalaMasaLewat = $kepala === null
            && $kepalaTercatat !== null
            && $kepalaTercatat->masaJabatanLewat()
            && (trim((string) $pengaturan->nama_kepala_desa) === ''
                || trim((string) $pengaturan->nama_kepala_desa) === $kepalaTercatat->nama);
        $sekdes = PerangkatDesa::query()->masihMenjabat()
            ->where('jabatan_normalisasi', 'sekretaris desa')->first();
        $sekdesTercatat = PerangkatDesa::query()->aktif()
            ->where('jabatan_normalisasi', 'sekretaris desa')->first();

        return [
            // Jenis aktif saja: operator penerbit tidak perlu (dan
            // tidak berhak) membuka daftar kelola jenis surat.ubah.
            'jenis' => JenisSurat::query()->aktif()
                ->orderBy('urutan')->orderBy('nama')->get()
                ->map(fn (JenisSurat $j): array => [
                    'id' => $j->id,
                    'kunci_baku' => $j->kunci_baku,
                    'nama' => $j->nama,
                    'kode_klasifikasi' => $j->kode_klasifikasi,
                    'izinkan_nonaktif' => (bool) $j->izinkan_nonaktif,
                    'field_tambahan' => $this->definisiField($j),
                ])->all(),
            'perangkat' => PerangkatDesa::query()->masihMenjabat()
                ->orderBy('urutan')->orderBy('nama')->get()
                ->map(fn (PerangkatDesa $p): array => [
                    'id' => $p->id,
                    'nama' => $p->nama,
                    'jabatan' => $p->jabatan,
                ])->all(),
            'penandatangan' => [
                // Kepala masa lewat tidak ditawarkan; nama
                // pengaturan yang sama bukan jalan pintasnya.
                'kepala_nama' => PerangkatDesa::namaKepalaDesaSah(
                    $pengaturan->nama_kepala_desa,
                ),
                'kepala_masa_lewat' => $kepalaMasaLewat,
                'kepala_selesai' => $kepalaMasaLewat
                    ? $kepalaTercatat->selesai?->format('Y-m-d') : null,
                'sekdes_nama' => $sekdes?->nama,
                'sekdes_masa_lewat' => $sekdes === null
                    && $sekdesTercatat !== null
                    && $sekdesTercatat->masaJabatanLewat(),
                'sekdes_selesai' => $sekdes === null
                    && $sekdesTercatat !== null
                    && $sekdesTercatat->masaJabatanLewat()
                    ? $sekdesTercatat->selesai?->format('Y-m-d') : null,
            ],
            'kop' => $this->kop($pengaturan),
            // Pola nomor efektif untuk ditampilkan app; pola rusak
            // tetap ketahuan saat pratinjau/terbit (polaNomor()).
            'pola_nomor' => trim((string) $pengaturan->pola_nomor_surat) !== ''
                ? trim((string) $pengaturan->pola_nomor_surat)
                : PolaNomorSurat::POLA_BAWAAN,
            'tanggal_hari_ini' => WaktuSurat::sekarang()->format('Y-m-d'),
            'tanggal_label' => RenderSurat::formatTanggalIndonesia(
                WaktuSurat::sekarang(),
            ),
            'boleh_kelola_jenis' => $user->can('surat.ubah'),
            'boleh_lihat_surat' => $user->can('surat.lihat'),
            'boleh_lihat_penduduk' => $user->can('penduduk.lihat'),
        ];
    }

    /**
     * Pencarian penduduk untuk surat, anti-oracle seperti fase 1:
     * nama sebagian, NIK hanya persis 16 digit, hasil maks 20,
     * NIK tampil tersamar. Rute ini khusus pemegang
     * penduduk.lihat, sama seperti sumber tercatat.
     * Penduduk nonaktif ikut tampil beserta statusnya karena surat
     * kematian/pengantar pindah memang untuk mereka; kesesuaian
     * status dengan jenis surat ditegakkan SuratService saat
     * pratinjau/terbit, bukan dengan menyembunyikan orangnya.
     */
    public function cariPenduduk(User $user, mixed $qMentah): array
    {
        // q dari badan POST agar NIK lengkap tidak masuk URL.
        $q = trim(mb_substr(CariNomor::teks($qMentah), 0, 100));
        if ($q === '') {
            return [];
        }

        $bolehNik = $user->can('penduduk.lihat');
        $cari = $q;
        $nikPersis = $bolehNik && preg_match('/^\d{16}$/', $q) === 1;

        return Penduduk::query()
            ->where(function (Builder $sub) use ($cari, $q, $nikPersis): void {
                PolaCari::cocok($sub, 'nama', $cari);
                if ($nikPersis) {
                    $sub->orWhere('nik', $q);
                }
            })
            ->orderBy('nama')->limit(20)
            ->get(['id', 'nama', 'nik', 'status_aktif'])
            ->map(fn (Penduduk $p): array => [
                'id' => $p->id,
                'nama' => $p->nama,
                'nik_masked' => $bolehNik ? $p->nikMasked() : null,
                'status_aktif' => $p->status_aktif,
            ])->all();
    }

    /** Pratinjau render utuh; tidak menyimpan dan tidak membakar nomor. */
    public function pratinjauTampil(array $snapshot): array
    {
        // Hanya bagian yang ditampilkan layar pratinjau; data warga
        // mentah (termasuk NIK) tidak dikirim terpisah dari isi surat.
        $kop = $snapshot['kop'];
        $logoPath = $kop['logo_path'] ?? null;
        unset($kop['logo_path']);

        return [
            'kop' => [
                ...$kop,
                'logo_url' => $this->logoUrl($logoPath),
            ],
            'jenis' => $snapshot['jenis'],
            'nomor_lengkap' => null,
            'tanggal_surat' => $snapshot['tanggal_surat'],
            'tanggal_label' => RenderSurat::formatTanggalIndonesia(
                $snapshot['tanggal_surat'],
            ),
            'keperluan' => $snapshot['keperluan'],
            'isi_html' => RenderSurat::rapikanUntukTampil(
                $snapshot['isi_html'],
            ),
            'nama_warga' => $snapshot['warga']['nama'],
            'sumber_manual' => (bool) $snapshot['warga']['sumber_manual'],
            'penandatangan' => $snapshot['penandatangan'],
        ];
    }

    /**
     * Validasi ketat masukan formulir; hasil siap diteruskan ke
     * SuratService (yang memvalidasi ulang aturan bisnisnya).
     * Kolom lain pada request, termasuk tanggal apa pun, dibuang.
     *
     * @return array<string, mixed>
     */
    public function validasiMasukan(Request $request): array
    {
        $bilanganBulat = function (string $label): Closure {
            return function (string $atribut, mixed $nilai, Closure $gagal) use ($label): void {
                $sah = is_int($nilai)
                    || (is_string($nilai) && preg_match('/^-?\d{1,18}$/', $nilai) === 1);
                if (! $sah) {
                    $gagal("{$label} harus berupa bilangan bulat.");
                }
            };
        };
        $skalarTeks = function (string $atribut, mixed $nilai, Closure $gagal): void {
            if ($nilai !== null && ! is_string($nilai)
                && ! is_int($nilai) && ! is_float($nilai)) {
                $gagal('Isian harus berupa teks atau angka.');
            }
        };

        $data = $request->validate([
            'jenis_surat_id' => ['required', $bilanganBulat('Jenis surat')],
            'sumber' => ['required', 'string', Rule::in(['tercatat', 'manual'])],
            'penduduk_id' => ['nullable', $bilanganBulat('Penduduk')],
            'isian_manual' => ['nullable', 'array', 'max:12'],
            'isian_manual.*' => ['nullable', 'string', 'max:255'],
            'keperluan' => ['required', 'string', 'max:1000'],
            'isian_tambahan' => ['nullable', 'array', 'max:20'],
            'isian_tambahan.*' => [$skalarTeks],
            'penandatangan' => [
                'required', 'string',
                Rule::in(['kepala', 'an_sekdes', 'plt']),
            ],
            'penandatangan_id' => ['nullable', $bilanganBulat('Penandatangan')],
        ], [
            'jenis_surat_id.required' => 'Jenis surat wajib dipilih.',
            'sumber.required' => 'Sumber data warga wajib dipilih.',
            'sumber.in' => 'Sumber data warga harus tercatat atau manual.',
            'keperluan.required' => 'Keperluan surat wajib diisi.',
            'keperluan.string' => 'Keperluan surat harus berupa teks.',
            'keperluan.max' => 'Keperluan surat paling banyak 1000 karakter.',
            'isian_manual.array' => 'Isian manual tidak sah.',
            'isian_manual.*.string' => 'Isian manual harus berupa teks.',
            'isian_manual.*.max' => 'Isian manual paling banyak 255 karakter.',
            'isian_tambahan.array' => 'Isian tambahan tidak sah.',
            'penandatangan.required' => 'Penandatangan wajib dipilih.',
            'penandatangan.in' => 'Pilihan penandatangan tidak dikenal.',
        ]);

        // Ditolak sebelum penduduk_id dicari ke basis data, agar
        // id ada/tidak ada sama-sama 403 dan bukan oracle. Tanpa
        // ini operator surat.tambah saja bisa mengenumerasi id
        // lewat pratinjau dan memanen NIK/biodata tanpa audit.
        abort_if(
            $data['sumber'] === 'tercatat'
                && ! $request->user()->can('penduduk.lihat'),
            403,
            'Membuat surat dari data penduduk tercatat memerlukan '
            .'izin lihat penduduk. Gunakan isian manual atau minta '
            .'admin memberikan izin tersebut.',
        );

        $galat = [];
        $pendudukId = isset($data['penduduk_id']) ? (int) $data['penduduk_id'] : null;
        $manual = $data['isian_manual'] ?? null;
        $manualTerisi = is_array($manual)
            && array_filter($manual, fn ($v): bool => $v !== null && trim((string) $v) !== '') !== [];

        if ($data['sumber'] === 'tercatat') {
            if ($pendudukId === null || $pendudukId <= 0) {
                $galat['penduduk_id'] = 'Pilih penduduk yang akan dibuatkan surat.';
            }
            if ($manualTerisi) {
                $galat['isian_manual'] = 'Isian manual tidak boleh ikut terkirim untuk penduduk tercatat.';
            }
        } else {
            if ($pendudukId !== null) {
                $galat['penduduk_id'] = 'Penduduk tercatat tidak boleh ikut terkirim untuk isian manual.';
            }
            if (! is_array($manual) || $manual === []) {
                $galat['isian_manual.nama'] = 'Nama pada isian manual wajib diisi.';
            } elseif (array_diff(array_keys($manual), self::KUNCI_MANUAL) !== []) {
                $galat['isian_manual'] = 'Isian manual mengandung kolom yang tidak dikenal.';
            }
        }

        // Kunci isian tambahan harus persis definisi jenisnya; kunci
        // asing ditolak, bukan diam-diam dibuang service.
        $isianTambahan = $data['isian_tambahan'] ?? [];
        $jenis = JenisSurat::query()->find((int) $data['jenis_surat_id']);
        if ($jenis !== null && $isianTambahan !== []) {
            $kunciSah = array_column($this->definisiField($jenis), 'kunci');
            if (array_diff(array_keys($isianTambahan), $kunciSah) !== []) {
                $galat['isian_tambahan'] = 'Isian tambahan mengandung kolom yang tidak dikenal untuk jenis surat ini.';
            }
        }

        $penandatanganId = isset($data['penandatangan_id'])
            ? (int) $data['penandatangan_id'] : null;
        if ($data['penandatangan'] === 'plt') {
            if ($penandatanganId === null || $penandatanganId <= 0) {
                $galat['penandatangan_id'] = 'Pilih perangkat desa aktif sebagai Plt. Kepala Desa.';
            }
        } elseif ($penandatanganId !== null) {
            $galat['penandatangan_id'] = 'Perangkat penandatangan hanya dipilih untuk Plt. Kepala Desa.';
        }

        if ($galat !== []) {
            throw ValidationException::withMessages($galat);
        }

        return [
            'jenis_surat_id' => (int) $data['jenis_surat_id'],
            'penduduk_id' => $data['sumber'] === 'tercatat' ? $pendudukId : null,
            'isian_manual' => $data['sumber'] === 'manual' ? $manual : null,
            'keperluan' => $data['keperluan'],
            'isian_tambahan' => array_map(
                fn ($nilai): ?string => $nilai === null ? null : (string) $nilai,
                $isianTambahan,
            ),
            'penandatangan' => $data['penandatangan'],
            'penandatangan_id' => $penandatanganId,
            // Detail status penduduk pada pesan penolakan manual
            // hanya untuk pemegang penduduk.lihat.
            'boleh_detail_status_penduduk' => $request->user()
                ->can('penduduk.lihat'),
        ];
    }

    /** @return list<array{kunci: string, label: string, tipe: string, wajib: bool}> */
    public function definisiField(JenisSurat $jenis): array
    {
        $hasil = [];
        foreach ($jenis->field_tambahan ?? [] as $definisi) {
            if (! is_array($definisi) || ! is_string($definisi['kunci'] ?? null)) {
                continue;
            }
            $hasil[] = [
                'kunci' => $definisi['kunci'],
                'label' => (string) ($definisi['label'] ?? $definisi['kunci']),
                'tipe' => (string) ($definisi['tipe'] ?? 'teks'),
                'wajib' => (bool) ($definisi['wajib'] ?? false),
            ];
        }

        return $hasil;
    }

    /** @return array<string, ?string> */
    private function kop(PengaturanDesa $pengaturan): array
    {
        return [
            'nama_desa' => $pengaturan->nama_desa,
            'kecamatan' => $pengaturan->kecamatan,
            'kabupaten' => $pengaturan->kabupaten,
            'provinsi' => $pengaturan->provinsi,
            'alamat' => $pengaturan->alamat,
            'telepon' => $pengaturan->telepon,
            'email' => $pengaturan->email,
            'website' => $pengaturan->website,
            'kode_pos' => $pengaturan->kode_pos,
            'logo_url' => $this->logoUrl($pengaturan->logo_path),
        ];
    }

    /**
     * URL logo kop hanya untuk berkas logo yang dikenal bentuknya:
     * logo pengaturan dan salinan snapshot sama-sama
     * logo/<nama>.<ext gambar> (satu segmen, tanpa subfolder).
     * Snapshot lama berbentuk surat/logo/<hash>.<ext> tetap
     * dilayani agar arsip lama tidak kehilangan logo pada
     * document root public.
     */
    public function logoUrl(mixed $path): ?string
    {
        if (! is_string($path)
            || preg_match(
                '#^(?:logo/[A-Za-z0-9._-]+|surat/logo/[a-f0-9]{64})'
                .'\.(?:png|jpg|jpeg|webp)$#',
                trim($path),
            ) !== 1) {
            return null;
        }

        return Storage::disk('public')->url(trim($path));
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
