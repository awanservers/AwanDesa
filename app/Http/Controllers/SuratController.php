<?php

namespace App\Http\Controllers;

use App\Models\JenisSurat;
use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\PerangkatDesa;
use App\Models\Surat;
use App\Services\SuratService;
use App\Support\Audit;
use App\Support\CariNomor;
use App\Support\PolaCari;
use App\Support\RenderSurat;
use App\Support\WaktuSurat;
use Carbon\Carbon;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Buat surat layanan operator (fase 2): halaman formulir, pencarian
 * penduduk anti-oracle, pratinjau tanpa nomor, penerbitan, cetak
 * dari snapshot beku, dan arsip layanan (daftar, detail snapshot,
 * pembatalan, ekspor CSV). Aksi buat berizin surat.tambah, arsip
 * dan cetak berizin surat.lihat, batal berizin surat.ubah, ekspor
 * berizin surat.ekspor; kelola jenis tetap surat.ubah.
 *
 * Controller menutup tipe masukan yang longgar di SuratService:
 * id harus bilangan bulat (bukan float, bool, array, atau teks
 * berawalan angka), teks harus string, nilai isian harus skalar
 * bukan bool/array, kunci isian di luar definisi ditolak, dan
 * sumber tercatat/manual tidak boleh tercampur. Tanggal surat
 * tidak pernah dibaca dari request: selalu hari terbit (service).
 *
 * Sumber tercatat juga wajib penduduk.lihat, di pratinjau maupun
 * store: surat.tambah saja tidak boleh memanen NIK/biodata dengan
 * menebak penduduk_id. Sumber manual tetap cukup surat.tambah,
 * dan pesan penolakan manual ber-NIK dibuat generik dan identik
 * untuk penduduk aktif maupun nonaktif bagi yang tidak memegang
 * penduduk.lihat (lihat SuratService).
 */
class SuratController extends Controller
{
    /** Kunci isian manual yang dikenal, sama dengan SuratService. */
    private const KUNCI_MANUAL = [
        'nama', 'nik', 'tempat_lahir', 'tanggal_lahir', 'jenis_kelamin',
        'agama', 'pekerjaan', 'status_perkawinan', 'alamat', 'dusun',
        'rw', 'rt',
    ];

    /**
     * Arsip layanan: daftar surat terbit/dibatalkan, terbaru dulu.
     * Nama warga dan nama jenis dibaca dari snapshot (arsip tidak
     * berubah walau data penduduk/jenis berubah); snapshot utuh,
     * NIK, dan kode verifikasi tidak dikirim ke daftar.
     */
    public function index(Request $request): Response
    {
        $filter = $this->filterArsip($request);
        $halaman = $this->kueriArsip($filter)
            ->paginate(25)
            ->withQueryString();
        $user = $request->user();

        return Inertia::render('Surat/Index', [
            'surat' => [
                'data' => collect($halaman->items())
                    ->map(fn (Surat $s): array => $this->barisArsip($s))
                    ->all(),
                'links' => $halaman->linkCollection()->all(),
                'total' => $halaman->total(),
                'per_page' => $halaman->perPage(),
                'current_page' => $halaman->currentPage(),
                'last_page' => $halaman->lastPage(),
            ],
            'filter' => $filter,
            // Semua jenis termasuk nonaktif: surat lama dari jenis
            // yang kini nonaktif tetap harus dapat difilter.
            'jenis' => JenisSurat::query()
                ->orderBy('urutan')->orderBy('nama')->get(['id', 'nama'])
                ->map(fn (JenisSurat $j): array => [
                    'id' => $j->id, 'nama' => $j->nama,
                ])->all(),
            'izin' => [
                'tambah' => $user->can('surat.tambah'),
                'ubah' => $user->can('surat.ubah'),
                'ekspor' => $user->can('surat.ekspor'),
            ],
        ]);
    }

    /**
     * Detail arsip: snapshot isi persis saat terbit (kop, isi
     * render, penandatangan, keperluan, isian tambahan). Data
     * warga mentah tidak dikirim terpisah dari isi surat; NIK
     * hanya ada di isi_html sesuai redaksi, sama seperti cetak.
     */
    public function show(Request $request, Surat $surat): Response
    {
        $surat->load(['penerbit:id,name', 'jenisSurat']);
        $snapshot = $surat->snapshot ?? [];
        $penandatangan = is_array($snapshot['penandatangan'] ?? null)
            ? $snapshot['penandatangan'] : [];

        return Inertia::render('Surat/Detail', [
            'surat' => [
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
            ],
            'izin' => [
                'tambah' => $request->user()->can('surat.tambah'),
                'ubah' => $request->user()->can('surat.ubah'),
            ],
        ]);
    }

    /**
     * Batalkan surat terbit dengan alasan wajib (surat.ubah).
     * Snapshot tetap utuh dan nomor tidak dipakai ulang; aturan
     * dan auditnya ditegakkan SuratService::batalkan.
     */
    public function batal(
        Request $request,
        Surat $surat,
        SuratService $service,
    ): RedirectResponse {
        $data = $request->validate([
            'alasan_batal' => ['required', 'string', 'max:1000'],
        ], [
            'alasan_batal.required' => 'Alasan pembatalan wajib diisi.',
            'alasan_batal.string' => 'Alasan pembatalan harus berupa teks.',
            'alasan_batal.max' => 'Alasan pembatalan paling banyak 1000 karakter.',
        ]);

        $service->batalkan($surat, $data['alasan_batal'], $request->user());

        // Detail arsip wajib surat.lihat; pengubah tanpa izin itu
        // diarahkan ke daftar jenis (sama-sama surat.ubah), bukan
        // ke halaman yang akan menolaknya dengan 403.
        $tujuan = $request->user()->can('surat.lihat')
            ? redirect()->route('surat.show', $surat)
            : redirect()->route('surat.jenis.index');

        return $tujuan->with(
            'status',
            "Surat nomor {$surat->nomorLengkapBeku()} berhasil dibatalkan. "
            .'Nomor tersebut tidak dipakai ulang.',
        );
    }

    /**
     * Ekspor daftar arsip terfilter ke CSV (surat.ekspor), pola
     * ekspor penduduk fase 1: tercatat audit, sel diamankan dari
     * injeksi rumus. Tanpa NIK dan tanpa kode verifikasi.
     */
    public function ekspor(Request $request): StreamedResponse
    {
        $filter = $this->filterArsip($request);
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

    public function create(Request $request): Response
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

        return Inertia::render('Surat/Buat', [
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
            'tanggal_hari_ini' => WaktuSurat::sekarang()->format('Y-m-d'),
            'tanggal_label' => RenderSurat::formatTanggalIndonesia(
                WaktuSurat::sekarang(),
            ),
            'boleh_kelola_jenis' => $request->user()->can('surat.ubah'),
            'boleh_lihat_surat' => $request->user()->can('surat.lihat'),
            'boleh_lihat_penduduk' => $request->user()->can('penduduk.lihat'),
        ]);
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
    public function cariPenduduk(Request $request): JsonResponse
    {
        // q dari badan POST agar NIK lengkap tidak masuk URL.
        $q = trim(mb_substr(CariNomor::teks($request->input('q')), 0, 100));
        if ($q === '') {
            return response()->json([]);
        }

        $bolehNik = $request->user()->can('penduduk.lihat');
        $cari = $q;
        $nikPersis = $bolehNik && preg_match('/^\d{16}$/', $q) === 1;

        return response()->json(
            Penduduk::query()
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
                ])->all(),
        );
    }

    /** Pratinjau render utuh; tidak menyimpan dan tidak membakar nomor. */
    public function pratinjau(Request $request, SuratService $service): JsonResponse
    {
        $snapshot = $service->pratinjau($this->validasi($request));

        // Hanya bagian yang ditampilkan layar pratinjau; data warga
        // mentah (termasuk NIK) tidak dikirim terpisah dari isi surat.
        $kop = $snapshot['kop'];
        $logoPath = $kop['logo_path'] ?? null;
        unset($kop['logo_path']);

        return response()->json([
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
        ]);
    }

    public function store(Request $request, SuratService $service): RedirectResponse
    {
        $surat = $service->terbitkan($this->validasi($request), $request->user());

        // Nama jenis baku sudah diawali "Surat ..." (mis. Surat
        // Keterangan Domisili); jangan ditambah awalan lagi agar
        // tidak menjadi "Surat Surat Keterangan ...".
        $status = "{$surat->snapshot['jenis']['nama']} nomor "
            ."{$surat->nomorLengkapBeku()} berhasil diterbitkan.";

        // Langsung ke halaman cetak bila penerbit boleh melihatnya;
        // tanpa surat.lihat kembali ke formulir, bukan ke 403.
        if ($request->user()->can('surat.lihat')) {
            return redirect()->route('surat.cetak', $surat)
                ->with('status', $status);
        }

        return redirect()->route('surat.buat')->with('status', $status);
    }

    /**
     * Cetak (ulang) surat persis dari snapshot beku: kop termasuk
     * salinan logo logo/<hash>, isi render, dan penandatangan saat
     * terbit. Data penduduk, template, pengaturan desa, dan
     * perangkat yang berubah sesudahnya tidak pernah dibaca di
     * sini. Data warga mentah tidak dikirim terpisah; NIK penuh
     * hanya ada di isi_html sesuai template. Kode dan URL
     * verifikasi tidak memuat NIK; QR dibuat lokal di browser dari
     * URL /verifikasi/{kode} (halaman publiknya Task 9).
     * Surat dibatalkan dicetak dengan tanda DIBATALKAN jelas di
     * lembar cetak (watermark + stempel beserta alasan, dirender
     * halaman Cetak dari status/alasan ini), bukan hanya banner
     * layar, agar cetakan ulangnya tidak beredar sebagai surat sah.
     * Cetak ulang dari arsip (?dari=arsip) ditandai sebagai
     * cetakan arsip di layar saja, kertas tidak diubah.
     */
    public function cetak(Request $request, Surat $surat): Response
    {
        $snapshot = $surat->snapshot ?? [];
        $penandatangan = is_array($snapshot['penandatangan'] ?? null)
            ? $snapshot['penandatangan'] : [];

        return Inertia::render('Surat/Cetak', [
            'kop' => $this->kopSnapshot($snapshot),
            'jenis_nama' => $snapshot['jenis']['nama'] ?? null,
            'nomor_lengkap' => $surat->nomorLengkapBeku(),
            'tanggal_label' => isset($snapshot['tanggal_surat'])
                ? RenderSurat::formatTanggalIndonesia(
                    $snapshot['tanggal_surat'],
                )
                : null,
            // Snapshot tidak diubah; hanya tampilan cetak dirapikan
            // (tabel identitas, RT/RW garis miring) agar cetakan
            // snapshot lama tetap rapi.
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
            'dari_arsip' => $request->query('dari') === 'arsip',
            'boleh_buat' => $request->user()->can('surat.tambah'),
        ]);
    }

    /**
     * Filter arsip dari query string; nilai tidak sah diabaikan
     * (dikembalikan kosong), rentang tanggal terbalik ditukar.
     *
     * @return array{q: string, jenis_surat_id: string, status: string, dari: string, sampai: string}
     */
    private function filterArsip(Request $request): array
    {
        $teks = fn (string $kunci): string => is_string($request->query($kunci))
            ? trim($request->query($kunci)) : '';

        $jenisId = $teks('jenis_surat_id');
        $status = $teks('status');
        $dari = $this->tanggalSah($teks('dari'));
        $sampai = $this->tanggalSah($teks('sampai'));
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
    private function tanggalSah(string $nilai): string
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
    private function kueriArsip(array $filter): Builder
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
    private function barisArsip(Surat $surat): array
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

        return preg_match('/^[=+\-@]/', $tanpaSpasiDepan) === 1
            ? "'".$tanpaSpasiDepan : $nilai;
    }

    /**
     * Validasi ketat masukan formulir; hasil siap diteruskan ke
     * SuratService (yang memvalidasi ulang aturan bisnisnya).
     * Kolom lain pada request, termasuk tanggal apa pun, dibuang.
     *
     * @return array<string, mixed>
     */
    private function validasi(Request $request): array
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
    private function definisiField(JenisSurat $jenis): array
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
    private function logoUrl(mixed $path): ?string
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
}
