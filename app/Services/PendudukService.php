<?php

namespace App\Services;

use App\Models\Dusun;
use App\Models\KategoriReferensi as Kategori;
use App\Models\Keluarga;
use App\Models\Penduduk;
use App\Models\PeristiwaPenduduk;
use App\Models\Rt;
use App\Models\Rw;
use App\Support\Audit;
use App\Support\CariNomor;
use App\Support\FotoPenduduk;
use App\Support\OpsiWilayah;
use App\Support\PathFoto;
use App\Support\PelanggaranUnik;
use App\Support\PolaCari;
use App\Support\RenderSurat;
use App\Support\TautanPerangkat;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Logika data penduduk yang dipakai bersama panel web dan API
 * Android (kontrak §5.2): validasi, foto privat, audit, kunci
 * optimistis, dan penyamaran NIK/KK hanya ada di sini agar kedua
 * jalur tidak menyimpang. Izin per aksi tetap dicek pemanggil
 * (rute panel can:..., rute API izin.api:...).
 */
class PendudukService
{
    /** Kolom kategori wajib: kolom => [jenis, label]. */
    private const KATEGORI_WAJIB = [
        'agama_id' => ['agama', 'Agama'],
        'pendidikan_id' => ['pendidikan', 'Pendidikan'],
        'pekerjaan_id' => ['pekerjaan', 'Pekerjaan'],
        'status_perkawinan_id' => ['status_perkawinan', 'Status perkawinan'],
        'hubungan_keluarga_id' => ['hubungan_keluarga', 'Hubungan keluarga'],
        'status_domisili_id' => ['status_domisili', 'Status domisili'],
    ];

    private const KATEGORI_OPSIONAL = [
        'golongan_darah_id' => ['golongan_darah', 'Golongan darah'],
        'disabilitas_id' => ['disabilitas', 'Disabilitas'],
    ];

    public const KOLOM = [
        'keluarga_id', 'nik', 'nama', 'jenis_kelamin', 'tempat_lahir',
        'tanggal_lahir', 'agama_id', 'pendidikan_id', 'pekerjaan_id',
        'status_perkawinan_id', 'hubungan_keluarga_id', 'status_domisili_id',
        'golongan_darah_id', 'disabilitas_id', 'dusun_id', 'rw_id', 'rt_id',
        'alamat', 'domisili_luar', 'punya_ktp', 'punya_kk', 'nama_ayah',
        'nama_ibu', 'telepon', 'status_aktif',
    ];

    public function buat(Request $request): Penduduk
    {
        // Penduduk baru selalu dicatat aktif. Kelahiran dan pindah
        // datang dicatat sebagai peristiwa awal dalam transaksi yang
        // sama, terhubung ke keluarga yang dipilih pada formulir.
        $peristiwa = $request->validate([
            'peristiwa_jenis' => ['nullable', Rule::in(['lahir', 'pindah_datang'])],
            'peristiwa_tanggal' => ['nullable', 'required_with:peristiwa_jenis', 'date'],
            'peristiwa_keterangan' => ['nullable', 'string', 'max:1000'],
            'peristiwa_asal' => ['nullable', 'string', 'max:255'],
        ], [
            'peristiwa_tanggal.required_with' => 'Tanggal peristiwa wajib diisi.',
        ]);
        $data = $this->validasi($request->all(), null);
        if ($data['status_aktif'] !== 'aktif') {
            throw ValidationException::withMessages([
                'status_aktif' => 'Penduduk baru dicatat dengan status aktif. Status meninggal atau pindah dicatat lewat peristiwa penduduk.',
            ]);
        }
        $foto = $this->simpanFoto($request);

        try {
            $penduduk = DB::transaction(function () use ($request, $data, $foto, $peristiwa): Penduduk {
                if ($data['keluarga_id'] !== null) {
                    // Kunci keluarga tujuan agar tidak dihapus bersamaan.
                    Keluarga::query()->whereKey($data['keluarga_id'])
                        ->lockForUpdate()->firstOrFail();
                }
                $penduduk = Penduduk::create([...$data, 'foto' => $foto, 'versi' => 1]);
                Audit::catat($request->user(), 'penduduk_dibuat', $penduduk,
                    $this->perubahanAudit([], $penduduk->getAttributes()));
                if (! empty($peristiwa['peristiwa_jenis'])) {
                    app(PeristiwaService::class)->catat(
                        $penduduk,
                        $peristiwa['peristiwa_jenis'],
                        Carbon::parse($peristiwa['peristiwa_tanggal']),
                        [
                            'user' => $request->user(),
                            'awal' => true,
                            'keterangan' => $peristiwa['peristiwa_keterangan'] ?? null,
                            'asal' => $peristiwa['peristiwa_asal'] ?? null,
                        ],
                    );
                }

                return $penduduk;
            }, 3);
        } catch (QueryException $e) {
            FotoPenduduk::hapus($foto);
            throw $this->terjemahkanUnik($e);
        } catch (ValidationException $e) {
            // Galat peristiwa awal tampil pada kolom formulirnya dan
            // foto yang terlanjur tersimpan ikut dibersihkan.
            FotoPenduduk::hapus($foto);
            throw $this->petakanGalatPeristiwa($e);
        } catch (\Throwable $e) {
            FotoPenduduk::hapus($foto);
            throw $e;
        }

        return $penduduk;
    }

    /**
     * Autocomplete keluarga untuk formulir penduduk: nomor KK tersamar,
     * pencarian nama kepala/alamat sebagian, nomor KK hanya persis
     * 16 digit. Maksimal 20 hasil.
     */
    public function cariKeluarga(string $q): array
    {
        $q = trim($q);
        $query = Keluarga::query()->with([
            'kepalaKeluarga:id,nama', 'dusun:id,nama', 'rw:id,nama', 'rt:id,nama',
        ]);
        if ($q !== '') {
            $cari = $q;
            $query->where(function (Builder $sub) use ($q, $cari): void {
                PolaCari::cocok($sub, 'alamat', $cari);
                $sub->orWhereHas('kepalaKeluarga', fn (Builder $k) => PolaCari::cocok($k, 'nama', $cari));
                if (preg_match('/^\d{16}$/', $q) === 1) {
                    $sub->orWhere('nomor_kk', $q);
                }
            });
        }

        return $query->orderBy('id')->limit(20)->get()
            ->map(fn (Keluarga $k): array => $this->ringkasKeluarga($k))->all();
    }

    public function ubah(Request $request, Penduduk $penduduk): Penduduk
    {
        $versi = $request->validate([
            'versi' => ['required', 'integer'],
        ], ['versi.required' => 'Versi data wajib disertakan.'])['versi'];

        // Foto diproses sebelum transaksi agar pengulangan transaksi
        // akibat deadlock tidak membuat berkas ganda.
        $fotoBaru = $this->simpanFoto($request);
        try {
            DB::transaction(function () use ($request, $penduduk, $versi, $fotoBaru): void {
                $terkunci = Penduduk::query()->whereKey($penduduk->getKey())
                    ->lockForUpdate()->firstOrFail();
                if ((int) $versi !== $terkunci->versi) {
                    throw ValidationException::withMessages([
                        'versi' => 'Data ini sudah diubah pengguna lain. Muat ulang halaman untuk melihat data terbaru.',
                    ]);
                }

                $gabungan = array_merge(
                    $terkunci->only(self::KOLOM),
                    $request->only(self::KOLOM),
                );
                $gabungan['tanggal_lahir'] = $terkunci->tanggal_lahir?->format('Y-m-d');
                if ($request->has('tanggal_lahir')) {
                    $gabungan['tanggal_lahir'] = $request->input('tanggal_lahir');
                }
                $data = $this->validasi($gabungan, $terkunci);
                if ($data['status_aktif'] !== $terkunci->status_aktif) {
                    throw ValidationException::withMessages([
                        'status_aktif' => 'Status aktif hanya berubah lewat peristiwa penduduk (meninggal, pindah keluar, atau pindah datang).',
                    ]);
                }
                // Data identitas penting hanya berubah lewat peristiwa
                // perubahan data agar riwayatnya tercatat beralasan.
                foreach ([
                    'nama' => 'Nama', 'nik' => 'NIK',
                    'jenis_kelamin' => 'Jenis kelamin',
                    'tempat_lahir' => 'Tempat lahir',
                    'tanggal_lahir' => 'Tanggal lahir',
                ] as $kolom => $label) {
                    $lama = $kolom === 'tanggal_lahir'
                        ? $terkunci->tanggal_lahir?->format('Y-m-d')
                        : $terkunci->{$kolom};
                    if ((string) ($data[$kolom] ?? '') !== (string) ($lama ?? '')) {
                        throw ValidationException::withMessages([
                            $kolom => "{$label} adalah data penting dan hanya dapat diubah lewat peristiwa perubahan data pada halaman peristiwa penduduk.",
                        ]);
                    }
                }

                // Urutan kunci konsisten: baris penduduk dahulu, lalu
                // baris keluarga terkait (kepala dan tujuan pindah),
                // dan keadaan kepala diperiksa ulang setelah terkunci.
                $keluargaTerkait = Keluarga::query()
                    ->where('kepala_keluarga_id', $terkunci->id)
                    ->when($data['keluarga_id'] !== null,
                        fn ($q) => $q->orWhere('id', $data['keluarga_id']))
                    ->orderBy('id')->lockForUpdate()->get();
                $adalahKepala = $keluargaTerkait
                    ->contains('kepala_keluarga_id', $terkunci->id);
                if ($adalahKepala
                    && ((int) ($data['keluarga_id'] ?? 0) !== (int) $terkunci->keluarga_id
                        || $data['status_aktif'] !== 'aktif')) {
                    throw ValidationException::withMessages([
                        'keluarga_id' => 'Penduduk ini kepala keluarga. Ganti kepala keluarga terlebih dahulu sebelum memindahkan atau menonaktifkannya.',
                    ]);
                }

                $sebelum = $terkunci->getAttributes();
                $terkunci->fill($data);
                if ($fotoBaru !== null) {
                    $terkunci->foto = $fotoBaru;
                } elseif ($request->boolean('hapus_foto')) {
                    $terkunci->foto = null;
                }
                $terkunci->versi = $terkunci->versi + 1;
                $terkunci->save();

                $perubahan = $this->perubahanAudit($sebelum, $terkunci->getAttributes());
                // Pindah KK, alamat, atau wilayah lewat ubah data
                // tercatat di riwayat peristiwa (bukan hanya audit),
                // agar perpindahan antar-KK terbaca di detail.
                $riwayatId = $this->catatRiwayatDomisili(
                    $request, $terkunci, $sebelum,
                );
                if ($riwayatId !== null) {
                    $perubahan['riwayat_peristiwa_id'] = [null, $riwayatId];
                }
                if ($perubahan !== []) {
                    Audit::catat($request->user(), 'penduduk_diubah', $terkunci, $perubahan);
                }
                if (($fotoBaru !== null || $request->boolean('hapus_foto'))
                    && ($sebelum['foto'] ?? null) !== null) {
                    // Berkas lama hanya dihapus setelah transaksi
                    // benar-benar commit.
                    $fotoLama = $sebelum['foto'];
                    DB::afterCommit(
                        fn () => FotoPenduduk::hapus($fotoLama),
                    );
                }
            }, 3);
        } catch (QueryException $e) {
            FotoPenduduk::hapus($fotoBaru);
            throw $this->terjemahkanUnik($e);
        } catch (\Throwable $e) {
            FotoPenduduk::hapus($fotoBaru);
            throw $e;
        }

        return $penduduk->refresh();
    }

    public function hapus(Request $request, Penduduk $penduduk): void
    {
        $valid = $request->validate([
            'alasan_hapus' => ['required', 'string', 'min:3', 'max:255'],
            'versi' => ['nullable', 'integer'],
        ], [
            'alasan_hapus.required' => 'Alasan penghapusan wajib diisi.',
            'alasan_hapus.min' => 'Alasan penghapusan minimal 3 karakter.',
        ]);
        $alasan = trim((string) $valid['alasan_hapus']);
        $versi = $valid['versi'] ?? null;

        DB::transaction(function () use ($request, $penduduk, $alasan, $versi): void {
            $terkunci = Penduduk::query()->whereKey($penduduk->getKey())
                ->lockForUpdate()->firstOrFail();
            if ($versi !== null && (int) $versi !== $terkunci->versi) {
                throw ValidationException::withMessages([
                    'versi' => 'Data ini sudah diubah pengguna lain. Muat ulang halaman untuk melihat data terbaru.',
                ]);
            }
            $adalahKepala = Keluarga::query()
                ->where('kepala_keluarga_id', $terkunci->id)
                ->orderBy('id')->lockForUpdate()->exists();
            if ($adalahKepala) {
                throw ValidationException::withMessages([
                    'penduduk' => 'Penduduk ini kepala keluarga. Ganti kepala keluarga terlebih dahulu sebelum menghapusnya.',
                ]);
            }
            $terkunci->alasan_hapus = $alasan;
            $terkunci->versi = $terkunci->versi + 1;
            $terkunci->save();
            $terkunci->delete();
            Audit::catat($request->user(), 'penduduk_dihapus', $terkunci, [
                'nama' => [$terkunci->nama, null],
                'nik' => [Penduduk::samarkan($terkunci->nik), null],
                'alasan_hapus' => [null, $alasan],
            ]);
            // Tautan perangkat aktif ke penduduk terhapus dilepas
            // dalam transaksi yang sama, tercatat di audit.
            TautanPerangkat::lepasPenduduk(
                $request->user(),
                $terkunci,
                'Data penduduk dihapus.',
            );
        }, 3);

    }

    /** Sajikan foto dari disk privat; izin penduduk.lihat di rute. */
    public function foto(Penduduk $penduduk): BinaryFileResponse|StreamedResponse
    {
        if (! PathFoto::sah($penduduk->foto, 'penduduk/foto/')
            || ! FotoPenduduk::pastikanPrivat($penduduk->foto)) {
            abort(404);
        }

        return Storage::disk('privat')->response($penduduk->foto);
    }

    /**
     * @param  array<string, string>  $filter
     * @return Builder<Penduduk>
     */
    public function kueriDaftar(
        array $filter,
        ?string $nomor = null,
        bool $kedaluwarsa = false,
    ): Builder {
        $query = Penduduk::query();
        if ($kedaluwarsa) {
            // Token tidak dikenal: hasil kosong, bukan semua data.
            $query->whereRaw('1 = 0');
        }
        if ($nomor !== null) {
            // NIK hanya cocok persis lengkap agar pencarian tidak
            // menjadi oracle untuk menebak NIK.
            $query->where('nik', $nomor);
        } elseif ($filter['q'] !== '') {
            $cari = $filter['q'];
            $query->where(
                fn (Builder $q) => PolaCari::cocok($q, 'nama', $cari),
            );
        }
        foreach (['dusun_id', 'rw_id', 'rt_id', 'status_domisili_id'] as $kolom) {
            if ($filter[$kolom] !== '' && ctype_digit($filter[$kolom])) {
                $query->where($kolom, (int) $filter[$kolom]);
            }
        }
        if (in_array($filter['status_aktif'], ['aktif', 'meninggal', 'pindah'], true)) {
            $query->where('status_aktif', $filter['status_aktif']);
        }

        return $query;
    }

    /** @return array<string, mixed> */
    public function barisDaftar(Penduduk $p): array
    {
        return [
            'id' => $p->id,
            'nama' => $p->nama,
            'nik_masked' => $p->nikMasked(),
            'jenis_kelamin' => $p->jenis_kelamin,
            'tanggal_lahir' => $p->tanggal_lahir?->format('Y-m-d'),
            'hubungan_keluarga' => $p->hubunganKeluarga?->nama,
            'status_domisili' => $p->statusDomisili?->nama,
            'status_aktif' => $p->status_aktif,
            'domisili_luar' => $p->domisili_luar,
            'dusun' => $p->dusun?->nama,
            'rw' => $p->rw?->nama,
            'rt' => $p->rt?->nama,
            'versi' => $p->versi,
        ];
    }

    /**
     * Data cetak daftar hasil filter yang sama dengan daftar,
     * dipakai halaman cetak panel dan PDF API Android agar isi
     * keduanya tidak menyimpang. NIK hanya tersamar; alamat,
     * telepon, dan nama orang tua tidak ikut.
     *
     * @param  array<string, string>  $filter
     * @return array{judul: string, orientasi: string, saring: list<string>,
     *               keterangan_jumlah: string,
     *               kolom: list<array{kunci: string, label: string, rata?: string}>,
     *               baris: list<array<string, string>>}
     */
    public function dataCetak(array $filter, ?string $nomor, bool $kedaluwarsa = false): array
    {
        $penduduk = $this->kueriDaftar($filter, $nomor, $kedaluwarsa)
            ->with(['dusun:id,nama', 'rw:id,nama', 'rt:id,nama',
                'hubunganKeluarga:id,nama', 'statusDomisili:id,nama'])
            ->orderBy('nama')->orderBy('id')->get();

        $saring = [];
        if ($kedaluwarsa) {
            $saring[] = CariNomor::PESAN_KEDALUWARSA;
        } elseif ($nomor !== null) {
            $saring[] = 'NIK: '.Penduduk::samarkan($nomor);
        } elseif ($filter['q'] !== '') {
            $saring[] = 'Kata cari: '.$filter['q'];
        }
        foreach ([
            ['dusun_id', Dusun::class, 'Dusun'],
            ['rw_id', Rw::class, 'RW'],
            ['rt_id', Rt::class, 'RT'],
            ['status_domisili_id', Kategori::class, 'Domisili'],
        ] as [$kunci, $model, $label]) {
            if ($filter[$kunci] !== '' && ctype_digit($filter[$kunci])) {
                $nama = $model::query()->whereKey((int) $filter[$kunci])->value('nama');
                if ($nama !== null) {
                    $saring[] = $label.': '.$nama;
                }
            }
        }
        if (in_array($filter['status_aktif'], ['aktif', 'meninggal', 'pindah'], true)) {
            $saring[] = 'Status: '.ucfirst($filter['status_aktif']);
        }

        return [
            'judul' => 'Daftar Penduduk',
            'orientasi' => 'mendatar',
            'saring' => $saring,
            'keterangan_jumlah' => $penduduk->count().' penduduk',
            'kolom' => [
                ['kunci' => 'nama', 'label' => 'Nama'],
                ['kunci' => 'nik', 'label' => 'NIK (tersamar)'],
                ['kunci' => 'jenis_kelamin', 'label' => 'L/P', 'rata' => 'tengah'],
                ['kunci' => 'tanggal_lahir', 'label' => 'Tanggal Lahir'],
                ['kunci' => 'hubungan', 'label' => 'Hubungan Keluarga'],
                ['kunci' => 'wilayah', 'label' => 'Dusun / RW / RT'],
                ['kunci' => 'status', 'label' => 'Status'],
            ],
            'baris' => $penduduk->map(fn (Penduduk $p): array => [
                'nama' => $p->nama,
                'nik' => $p->nikMasked() ?? '-',
                'jenis_kelamin' => $p->jenis_kelamin,
                'tanggal_lahir' => $p->tanggal_lahir === null ? '-'
                    : RenderSurat::formatTanggalIndonesia($p->tanggal_lahir),
                'hubungan' => $p->hubunganKeluarga?->nama ?? '-',
                'wilayah' => collect([$p->dusun?->nama, $p->rw?->nama, $p->rt?->nama])
                    ->filter()->implode(' / ') ?: '-',
                'status' => ucfirst($p->status_aktif)
                    .($p->statusDomisili?->nama ? ' · '.$p->statusDomisili->nama : ''),
            ])->all(),
        ];
    }

    /**
     * Ekspor CSV hasil filter yang sama dengan daftar, dipakai
     * panel dan API Android. Audit tanpa NIK utuh: kata cari
     * deretan digit panjang disamarkan sebelum dicatat.
     *
     * @param  array<string, string>  $filter
     */
    public function eksporCsv(Request $request, array $filter, ?string $nomor): StreamedResponse
    {
        $jumlah = $this->kueriDaftar($filter, $nomor)->count();
        $filterAudit = array_diff_key($filter, ['cari' => true, 'cari_label' => true]);
        $filterAudit['q'] = preg_replace_callback(
            '/\d{6,}/',
            fn (array $cocok): string => strlen($cocok[0]) === 16
                ? Penduduk::samarkan($cocok[0]) : '***',
            $filter['q'],
        );
        Audit::catat($request->user(), 'penduduk_diekspor', $request->user(), [
            'jumlah_baris' => [null, $jumlah],
            'filter' => [null, $filterAudit],
        ]);

        $namaBerkas = 'penduduk-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($filter, $nomor): void {
            $keluar = fopen('php://output', 'w');
            fwrite($keluar, "\xEF\xBB\xBF");
            // Escape kosong: kutip di dalam sel digandakan sesuai
            // RFC 4180. Escape backslash bawaan PHP dapat dibobol
            // nilai berisi \" sehingga spreadsheet membaca sisa
            // nilai sebagai sel baru yang mungkin berupa rumus.
            fputcsv($keluar, [
                'NIK', 'Nama', 'Jenis Kelamin', 'Tempat Lahir',
                'Tanggal Lahir', 'Agama', 'Pendidikan', 'Pekerjaan',
                'Status Perkawinan', 'Hubungan Keluarga', 'Status Domisili',
                'Golongan Darah', 'Disabilitas', 'Nomor KK', 'Dusun', 'RW',
                'RT', 'Alamat', 'Domisili Luar Desa', 'Punya KTP',
                'Punya KK', 'Nama Ayah', 'Nama Ibu', 'Telepon',
                'Status Aktif',
            ], ',', '"', '');
            // Streaming per potongan agar hemat memori di shared hosting.
            $this->kueriDaftar($filter, $nomor)
                ->with([
                    'keluarga', 'dusun', 'rw', 'rt', 'agama', 'pendidikan',
                    'pekerjaan', 'statusPerkawinan', 'hubunganKeluarga',
                    'statusDomisili', 'golonganDarah', 'disabilitas',
                ])
                ->orderBy('id')
                ->chunkById(500, function ($baris) use ($keluar): void {
                    foreach ($baris as $p) {
                        fputcsv($keluar, array_map(
                            fn ($nilai): string => $this->amanCsv((string) ($nilai ?? '')),
                            [
                                // Awalan petik agar spreadsheet membaca
                                // NIK/KK sebagai teks, bukan angka.
                                "'".$p->nik, $p->nama,
                                $p->jenis_kelamin === 'L' ? 'Laki-laki' : 'Perempuan',
                                $p->tempat_lahir,
                                $p->tanggal_lahir?->format('Y-m-d'),
                                $p->agama?->nama, $p->pendidikan?->nama,
                                $p->pekerjaan?->nama,
                                $p->statusPerkawinan?->nama,
                                $p->hubunganKeluarga?->nama,
                                $p->statusDomisili?->nama,
                                $p->golonganDarah?->nama,
                                $p->disabilitas?->nama,
                                $p->keluarga?->nomor_kk !== null
                                    ? "'".$p->keluarga->nomor_kk : null,
                                $p->dusun?->nama,
                                $p->rw?->nama, $p->rt?->nama, $p->alamat,
                                $p->domisili_luar ? 'Ya' : 'Tidak',
                                $p->punya_ktp ? 'Ya' : 'Tidak',
                                $p->punya_kk ? 'Ya' : 'Tidak',
                                $p->nama_ayah, $p->nama_ibu, $p->telepon,
                                $p->status_aktif,
                            ],
                        ), ',', '"', '');
                    }
                });
            fclose($keluar);
        }, $namaBerkas, ['Content-Type' => 'text/csv; charset=UTF-8']);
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

    /** @return array<string, mixed> */
    public function detail(Penduduk $p, ?string $fotoUrl = null): array
    {
        return [
            ...$this->barisDaftar($p),
            'nik' => $p->nik,
            'tempat_lahir' => $p->tempat_lahir,
            'agama' => $p->agama?->nama,
            'pendidikan' => $p->pendidikan?->nama,
            'pekerjaan' => $p->pekerjaan?->nama,
            'status_perkawinan' => $p->statusPerkawinan?->nama,
            'golongan_darah' => $p->golonganDarah?->nama,
            'disabilitas' => $p->disabilitas?->nama,
            'nomor_kk' => $p->keluarga?->nomor_kk,
            'keluarga_id' => $p->keluarga_id,
            'alamat' => $p->alamat,
            'punya_ktp' => $p->punya_ktp,
            'punya_kk' => $p->punya_kk,
            'nama_ayah' => $p->nama_ayah,
            'nama_ibu' => $p->nama_ibu,
            'telepon' => $p->telepon,
            'foto_url' => $fotoUrl,
        ];
    }

    /**
     * Ringkasan keluarga untuk pilihan formulir, termasuk wilayah dan
     * alamat KK agar formulir penduduk dapat mengisi otomatis dan
     * memperingatkan bila wilayah penduduk berbeda dari KK-nya.
     *
     * @return array<string, mixed>
     */
    public function ringkasKeluarga(Keluarga $keluarga): array
    {
        return [
            'id' => $keluarga->id,
            'nomor_kk_masked' => Penduduk::samarkan($keluarga->nomor_kk),
            'kepala' => $keluarga->kepalaKeluarga?->nama,
            'alamat' => $keluarga->alamat,
            'dusun_id' => $keluarga->dusun_id,
            'rw_id' => $keluarga->rw_id,
            'rt_id' => $keluarga->rt_id,
            'dusun' => $keluarga->dusun?->nama,
            'rw' => $keluarga->rw?->nama,
            'rt' => $keluarga->rt?->nama,
            'domisili_luar' => (bool) $keluarga->domisili_luar,
        ];
    }

    /**
     * Validasi data lengkap penduduk (hasil gabungan pada ubah).
     *
     * @param  array<string, mixed>  $masukan
     * @return array<string, mixed>
     */
    private function validasi(array $masukan, ?Penduduk $abaikan): array
    {
        $aturan = [
            'keluarga_id' => ['nullable', 'integer',
                Rule::exists('keluarga', 'id')->whereNull('deleted_at')],
            'nik' => ['required', 'string', 'regex:/^\d{16}$/'],
            'nama' => ['required', 'string', 'max:100'],
            'jenis_kelamin' => ['required', Rule::in(['L', 'P'])],
            'tempat_lahir' => ['required', 'string', 'max:100'],
            'tanggal_lahir' => ['required', 'date', 'before_or_equal:today'],
            'dusun_id' => ['required', 'integer', 'exists:dusun,id'],
            'rw_id' => ['required', 'integer', 'exists:rw,id'],
            'rt_id' => ['required', 'integer', 'exists:rt,id'],
            'alamat' => ['nullable', 'string', 'max:500'],
            'domisili_luar' => ['nullable', 'boolean'],
            'punya_ktp' => ['nullable', 'boolean'],
            'punya_kk' => ['nullable', 'boolean'],
            'nama_ayah' => ['nullable', 'string', 'max:100'],
            'nama_ibu' => ['nullable', 'string', 'max:100'],
            'telepon' => ['nullable', 'string', 'max:20',
                'regex:/^[0-9+\-\s()]+$/'],
            'status_aktif' => ['nullable', Rule::in(['aktif', 'meninggal', 'pindah'])],
        ];
        $pesan = [
            'nik.required' => 'NIK wajib diisi.',
            'nik.regex' => 'NIK harus 16 digit angka.',
            'nama.required' => 'Nama wajib diisi.',
            'jenis_kelamin.required' => 'Jenis kelamin wajib dipilih.',
            'tempat_lahir.required' => 'Tempat lahir wajib diisi.',
            'tanggal_lahir.required' => 'Tanggal lahir wajib diisi.',
            'tanggal_lahir.before_or_equal' => 'Tanggal lahir tidak boleh di masa depan.',
            'dusun_id.required' => 'Dusun wajib dipilih.',
            'rw_id.required' => 'RW wajib dipilih.',
            'rt_id.required' => 'RT wajib dipilih.',
            'telepon.regex' => 'Nomor telepon hanya boleh berisi angka dan tanda + - ( ).',
        ];
        foreach ([...self::KATEGORI_WAJIB, ...self::KATEGORI_OPSIONAL] as $kolom => [$jenis, $label]) {
            $wajib = array_key_exists($kolom, self::KATEGORI_WAJIB);
            $aturan[$kolom] = [
                $wajib ? 'required' : 'nullable', 'integer',
                Rule::exists('kategori_referensi', 'id')->where('jenis', $jenis),
            ];
            $pesan["{$kolom}.required"] = "{$label} wajib dipilih.";
            $pesan["{$kolom}.exists"] = "{$label} yang dipilih tidak ditemukan.";
        }

        $data = Validator::make($masukan, $aturan, $pesan)->validate();

        // Kategori nonaktif tidak boleh dipilih baru; nilai lama yang
        // sama tetap diterima agar data lama masih bisa diubah.
        foreach ([...self::KATEGORI_WAJIB, ...self::KATEGORI_OPSIONAL] as $kolom => [$jenis, $label]) {
            $id = $data[$kolom] ?? null;
            if ($id === null) {
                continue;
            }
            $kategori = Kategori::find($id);
            if ($kategori !== null && ! $kategori->aktif
                && (int) $id !== (int) ($abaikan?->{$kolom} ?? 0)) {
                throw ValidationException::withMessages([
                    $kolom => "{$label} tersebut sudah tidak aktif. Pilih kategori lain.",
                ]);
            }
        }

        OpsiWilayah::pastikanHierarki(
            (int) $data['dusun_id'], (int) $data['rw_id'], (int) $data['rt_id'], true,
        );

        $nikDipakai = Penduduk::query()->where('nik', $data['nik'])
            ->when($abaikan !== null, fn ($q) => $q->whereKeyNot($abaikan->id))
            ->exists();
        if ($nikDipakai) {
            throw ValidationException::withMessages([
                'nik' => 'NIK tersebut sudah terdaftar pada penduduk lain.',
            ]);
        }

        foreach (['nama', 'tempat_lahir', 'alamat', 'nama_ayah', 'nama_ibu', 'telepon'] as $kolom) {
            if (is_string($data[$kolom] ?? null)) {
                $data[$kolom] = trim($data[$kolom]);
                if ($data[$kolom] === '' && $kolom !== 'nama' && $kolom !== 'tempat_lahir') {
                    $data[$kolom] = null;
                }
            }
        }
        if ($data['nama'] === '') {
            throw ValidationException::withMessages(['nama' => 'Nama wajib diisi.']);
        }
        foreach (['domisili_luar', 'punya_ktp', 'punya_kk'] as $kolom) {
            $data[$kolom] = (bool) ($data[$kolom] ?? false);
        }
        $data['status_aktif'] = $data['status_aktif'] ?? 'aktif';
        $data['keluarga_id'] = $data['keluarga_id'] ?? null;
        foreach (array_keys(self::KATEGORI_OPSIONAL) as $kolom) {
            $data[$kolom] = $data[$kolom] ?? null;
        }

        return $data;
    }

    private function simpanFoto(Request $request): ?string
    {
        if (! $request->hasFile('foto')) {
            return null;
        }
        $request->validate([
            'foto' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'foto.image' => 'Foto harus berupa gambar.',
            'foto.max' => 'Foto maksimal 2 MB.',
        ]);

        return FotoPenduduk::simpan($request->file('foto'));
    }

    /**
     * Catat perubahan keluarga/alamat/wilayah sebagai peristiwa
     * perubahan data. Nilai tampil memakai label keluarga (KK
     * tersamar) dan nama wilayah; nilai asli hanya privat untuk
     * pemulihan pembatalan. Penduduk meninggal tidak diberi
     * peristiwa baru; perubahannya tetap tercatat di audit.
     *
     * @param  array<string, mixed>  $sebelum
     */
    private function catatRiwayatDomisili(
        Request $request, Penduduk $terkunci, array $sebelum,
    ): ?int {
        if ($terkunci->status_aktif === 'meninggal') {
            return null;
        }
        $kolomDomisili = [
            'keluarga_id', 'dusun_id', 'rw_id', 'rt_id', 'alamat',
            'domisili_luar',
        ];
        $lama = [];
        $baru = [];
        $selisih = [];
        foreach ($kolomDomisili as $kolom) {
            $nilaiLama = $sebelum[$kolom] ?? null;
            $nilaiBaru = $terkunci->{$kolom};
            if ($kolom === 'domisili_luar') {
                $nilaiLama = (bool) $nilaiLama;
                $nilaiBaru = (bool) $nilaiBaru;
            }
            if ((string) ($nilaiLama ?? '') === (string) ($nilaiBaru ?? '')) {
                continue;
            }
            $lama[$kolom] = $nilaiLama;
            $baru[$kolom] = $nilaiBaru;
            $selisih[$kolom] = [
                $this->labelDomisili($kolom, $nilaiLama),
                $this->labelDomisili($kolom, $nilaiBaru),
            ];
        }
        if ($selisih === []) {
            return null;
        }

        $peristiwa = PeristiwaPenduduk::create([
            'penduduk_id' => $terkunci->id,
            'keluarga_id' => $terkunci->keluarga_id,
            'jenis' => 'perubahan_data',
            'tanggal' => now('Asia/Jakarta')->format('Y-m-d'),
            'keterangan' => 'Perubahan keluarga, alamat, atau wilayah lewat ubah data penduduk.',
            'data' => ['perubahan' => $selisih],
            'data_privat' => [
                'perubahan' => ['lama' => $lama, 'baru' => $baru],
            ],
            'dicatat_oleh' => $request->user()?->id,
            'versi' => 1,
        ]);

        return $peristiwa->id;
    }

    /** Label terbaca nilai domisili untuk riwayat; KK tersamar. */
    private function labelDomisili(string $kolom, mixed $nilai): mixed
    {
        if ($nilai === null || $nilai === '') {
            return $kolom === 'keluarga_id' ? 'Tanpa KK' : null;
        }
        if ($kolom === 'keluarga_id') {
            $keluarga = Keluarga::query()
                ->with('kepalaKeluarga:id,nama')->find((int) $nilai);
            if ($keluarga === null) {
                return 'Keluarga tidak ditemukan';
            }
            $kepala = $keluarga->kepalaKeluarga?->nama;
            $kk = Penduduk::samarkan($keluarga->nomor_kk);

            return 'Keluarga '.($kepala ?? 'tanpa kepala')
                .($kk !== null ? " (KK {$kk})" : ' (tanpa nomor KK)');
        }
        $tabel = match ($kolom) {
            'dusun_id' => 'dusun',
            'rw_id' => 'rw',
            'rt_id' => 'rt',
            default => null,
        };
        if ($tabel !== null) {
            return DB::table($tabel)->where('id', (int) $nilai)->value('nama')
                ?? $nilai;
        }
        if ($kolom === 'domisili_luar') {
            return $nilai ? 'Ya' : 'Tidak';
        }

        return $nilai;
    }

    /**
     * Selisih untuk audit; nomor sensitif selalu tersamar di log.
     *
     * @param  array<string, mixed>  $sebelum
     * @param  array<string, mixed>  $sesudah
     * @return array<string, array{mixed, mixed}>
     */
    private function perubahanAudit(array $sebelum, array $sesudah): array
    {
        $perubahan = [];
        foreach ([...self::KOLOM, 'foto'] as $kolom) {
            $lama = $sebelum[$kolom] ?? null;
            $baru = $sesudah[$kolom] ?? null;
            if ((string) ($lama ?? '') === (string) ($baru ?? '')) {
                continue;
            }
            if ($kolom === 'nik') {
                $lama = Penduduk::samarkan($lama);
                $baru = Penduduk::samarkan($baru);
            }
            if ($kolom === 'telepon') {
                $lama = $lama === null ? null : '***'.substr((string) $lama, -3);
                $baru = $baru === null ? null : '***'.substr((string) $baru, -3);
            }
            $perubahan[$kolom] = [$lama, $baru];
        }

        return $perubahan;
    }

    /** Petakan galat layanan peristiwa ke kolom formulir tambah. */
    private function petakanGalatPeristiwa(ValidationException $e): ValidationException
    {
        $peta = [
            'tanggal' => 'peristiwa_tanggal',
            'jenis' => 'peristiwa_jenis',
            'keterangan' => 'peristiwa_keterangan',
            'asal' => 'peristiwa_asal',
        ];
        $galat = [];
        foreach ($e->errors() as $kolom => $pesan) {
            $galat[$peta[$kolom] ?? $kolom] = $pesan;
        }

        return ValidationException::withMessages($galat);
    }

    private function terjemahkanUnik(QueryException $e): ValidationException|QueryException
    {
        if (PelanggaranUnik::adalah($e)) {
            return ValidationException::withMessages([
                'nik' => 'NIK tersebut sudah terdaftar pada penduduk lain.',
            ]);
        }

        return $e;
    }
}
