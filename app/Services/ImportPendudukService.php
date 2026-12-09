<?php

namespace App\Services;

use App\Models\Dusun;
use App\Models\ImportJob;
use App\Models\KategoriReferensi as Kategori;
use App\Models\Keluarga;
use App\Models\Penduduk;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;
use App\Support\Audit;
use App\Support\KategoriReferensi;
use App\Support\NamaWilayah;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;

/**
 * Import penduduk dari Excel (.xlsx) dengan pratinjau sebelum eksekusi.
 *
 * Aturan pokok: tambah atau perbarui berdasarkan NIK, tidak pernah
 * menghapus data yang hilang dari berkas, duplikat NIK mengikuti pilihan
 * eksplisit lewati atau timpa, wilayah dan kategori dicocokkan dari nama
 * ternormalisasi dan yang tidak dikenal menjadi galat baris kecuali opsi
 * buat dipilih, keluarga dikelompokkan dari nomor KK dengan kepala dari
 * hubungan keluarga. Eksekusi berjalan per potongan, satu transaksi per
 * potongan, dengan laporan hasil pada import_jobs.
 */
class ImportPendudukService
{
    /**
     * Kolom template resmi: field => [judul kolom, wajib ada].
     * Urutan dan judul sama dengan berkas dummy pengguna.
     *
     * @var array<string, array{string, bool}>
     */
    public const KOLOM = [
        'nik' => ['NIK', true],
        'nomor_kk' => ['Nomor KK', false],
        'nama' => ['Nama', true],
        'jenis_kelamin' => ['Jenis Kelamin', true],
        'tempat_lahir' => ['Tempat Lahir', true],
        'tanggal_lahir' => ['Tanggal Lahir', true],
        'agama' => ['Agama', true],
        'pendidikan' => ['Pendidikan', true],
        'pekerjaan' => ['Pekerjaan', true],
        'status_perkawinan' => ['Status Perkawinan', true],
        'hubungan_keluarga' => ['Hubungan Keluarga', true],
        'status_domisili' => ['Status Domisili', true],
        'golongan_darah' => ['Golongan Darah', false],
        'disabilitas' => ['Disabilitas', false],
        'dusun' => ['Dusun', true],
        'rw' => ['RW', true],
        'rt' => ['RT', true],
        'alamat' => ['Alamat', false],
        'domisili_luar' => ['Domisili Luar', false],
        'punya_ktp' => ['Punya KTP', false],
        'punya_kk' => ['Punya KK', false],
        'nama_ayah' => ['Nama Ayah', false],
        'nama_ibu' => ['Nama Ibu', false],
        'telepon' => ['Telepon', false],
    ];

    /** Jenis kategori wajib: field => jenis kategori referensi. */
    private const KATEGORI_WAJIB = [
        'agama', 'pendidikan', 'pekerjaan', 'status_perkawinan',
        'hubungan_keluarga', 'status_domisili',
    ];

    private const KATEGORI_OPSIONAL = ['golongan_darah', 'disabilitas'];

    /**
     * Pratinjau berkas tanpa menulis data apa pun.
     *
     * @param  array{mode_duplikat?: string, buat_wilayah?: bool, buat_kategori?: bool}  $opsi
     */
    public function pratinjau(string $path, array $opsi = []): HasilPratinjauImport
    {
        return $this->analisis($path, $opsi)['hasil'];
    }

    /**
     * Pratinjau beserta baris tervalidasi untuk cache eksekusi, agar
     * tiap potongan tidak menganalisis ulang seluruh berkas.
     *
     * @param  array{mode_duplikat?: string, buat_wilayah?: bool, buat_kategori?: bool}  $opsi
     * @return array{hasil: HasilPratinjauImport, baris: array<int, array<string, mixed>|null>}
     */
    public function pratinjauLengkap(string $path, array $opsi = []): array
    {
        return $this->analisis($path, $opsi);
    }

    /**
     * Simpan ringkasan pratinjau dan cache baris tervalidasi di disk
     * privat di samping berkas unggahan; keduanya dibersihkan bersama.
     *
     * @param  array<int, array<string, mixed>|null>|null  $baris
     */
    public function simpanPratinjau(
        ImportJob $job, HasilPratinjauImport $hasil, ?array $baris = null,
    ): void {
        $job->update([
            'status' => 'pratinjau',
            'total_baris' => $hasil->total,
            'baris_terakhir' => $hasil->barisTerakhir,
            'baru' => $hasil->baru,
            'perbarui' => $hasil->perbarui,
            'dilewati' => $hasil->dilewati,
            'gagal' => $hasil->gagal,
            'keluarga_baru' => $hasil->keluargaBaru,
            'pemetaan' => $hasil->pemetaan,
            // Laporan galat disimpan terbatas agar baris import_jobs
            // tetap ringan; jumlah gagal utuh ada pada kolom gagal.
            'kesalahan' => array_slice($hasil->kesalahan, 0, 200),
            'wilayah_baru' => $hasil->wilayahBaru,
            'kategori_baru' => $hasil->kategoriBaru,
            'peringatan' => $hasil->peringatan,
        ]);
        if ($baris !== null && $job->path !== null) {
            Storage::disk('privat')->put(
                $this->pathCache($job->path),
                json_encode($baris, JSON_UNESCAPED_UNICODE),
            );
        }
    }

    /**
     * Mulai eksekusi tanpa queue worker: status berubah atomik menjadi
     * menunggu, lalu UI memanggil endpoint potongan berantai per indeks.
     */
    public function mulai(ImportJob $job): void
    {
        DB::transaction(function () use ($job): void {
            $terkunci = ImportJob::query()->whereKey($job->id)
                ->lockForUpdate()->firstOrFail();
            if ($terkunci->status !== 'pratinjau' || $terkunci->path === null) {
                throw new InvalidArgumentException('Import ini tidak dalam keadaan pratinjau.');
            }
            $ukuran = max(1, (int) config('import_penduduk.ukuran_potongan', 200));
            $jumlah = $terkunci->baris_terakhir < 2 ? 0
                : (int) ceil(($terkunci->baris_terakhir - 1) / $ukuran);
            if ($jumlah === 0) {
                $this->tandaiSelesai($terkunci);

                return;
            }
            $terkunci->update([
                'status' => 'menunggu',
                'jumlah_potongan' => $jumlah,
                'potongan_selesai' => [],
                'hasil_baru' => 0, 'hasil_perbarui' => 0,
                'hasil_dilewati' => 0, 'hasil_gagal' => 0,
                'hasil_keluarga_baru' => 0,
            ]);
        });
    }

    /**
     * Batalkan import pratinjau, menunggu, atau berjalan secara atomik;
     * potongan yang sedang berjalan terserialisasi lewat kunci baris
     * yang sama, hasil yang sudah masuk tetap terlapor.
     */
    public function batalkan(ImportJob $job, ?User $oleh = null): bool
    {
        $path = null;
        $berhasil = DB::transaction(function () use ($job, $oleh, &$path): bool {
            $terkunci = ImportJob::query()->whereKey($job->id)
                ->lockForUpdate()->firstOrFail();
            if (! in_array($terkunci->status, ['pratinjau', 'menunggu', 'berjalan'], true)) {
                return false;
            }
            $path = $terkunci->path;
            $terkunci->update(['status' => 'dibatalkan', 'path' => null]);
            Audit::catat($oleh ?? $terkunci->user, 'penduduk_import_dibatalkan', $terkunci, [
                'berkas' => $terkunci->nama_berkas,
                'hasil_baru' => $terkunci->hasil_baru,
                'hasil_perbarui' => $terkunci->hasil_perbarui,
                'hasil_gagal' => $terkunci->hasil_gagal,
            ]);

            return true;
        });
        if ($berhasil && $path !== null) {
            $this->hapusBerkas($path);
        }

        return $berhasil;
    }

    /**
     * Proses satu potongan baris dalam satu transaksi dari cache
     * validasi pratinjau. Idempoten per indeks: potongan yang sudah
     * tercatat selesai atau import yang sudah berakhir dilewati.
     */
    public function prosesPotongan(
        ImportJob $job, int $indeks, int $mulai, int $akhir, bool $terakhir,
    ): void {
        if ($job->path === null) {
            return;
        }

        DB::transaction(function () use ($job, $indeks, $mulai, $akhir): void {
            $terkunci = ImportJob::query()->whereKey($job->id)->lockForUpdate()->firstOrFail();
            $selesai = $terkunci->potongan_selesai ?? [];
            // Ulang indeks selesai idempoten; import yang sudah berakhir
            // (termasuk dibatalkan) tidak dihidupkan lagi.
            if (in_array($indeks, $selesai, true)
                || ! in_array($terkunci->status, ['menunggu', 'berjalan'], true)) {
                return;
            }
            // Gerbang urutan: hanya indeks berikutnya yang boleh jalan,
            // lompat ditolak tanpa efek agar finalisasi tidak mendahului
            // potongan lain dan berkas tidak terhapus lebih dulu.
            $berikutnya = 0;
            while (in_array($berikutnya, $selesai, true)) {
                $berikutnya++;
            }
            if ($indeks !== $berikutnya) {
                throw new InvalidArgumentException(
                    'Potongan harus diproses berurutan. '
                    .'Potongan berikutnya adalah potongan '.($berikutnya + 1)
                    .' dari '.$terkunci->jumlah_potongan.'.',
                );
            }

            // Cache dibaca di bawah kunci yang sama dengan perubahan
            // status, agar batal dan potongan tidak balapan.
            $barisSemua = $this->barisTervalidasi($terkunci);
            $terkunci->status = 'berjalan';

            foreach ($barisSemua as $baris => $data) {
                if ($baris < $mulai || $baris > $akhir) {
                    continue;
                }
                if ($data === null) {
                    $terkunci->hasil_gagal++;

                    continue;
                }
                $this->terapkanBaris($terkunci, $data);
            }

            $selesai[] = $indeks;
            sort($selesai);
            $terkunci->potongan_selesai = $selesai;
            $terkunci->save();

            // Finalisasi hanya setelah semua potongan selesai, tidak
            // bergantung pada penanda terakhir dari pemanggil.
            if (count($selesai) >= $terkunci->jumlah_potongan) {
                $this->rapikanKepala($barisSemua);
                $this->tandaiSelesai($terkunci);
            }
        });
    }

    /**
     * Tandai gagal dengan pesan generik untuk UI; detail teknis hanya
     * ke log setelah nomor 16 digit disamarkan. Berkas dibersihkan dan
     * hasil potongan yang sudah masuk tetap terlapor.
     */
    public function tandaiGagal(ImportJob $job, string $pesan): void
    {
        $path = null;
        $ditandai = DB::transaction(function () use ($job, &$path): bool {
            $terkunci = ImportJob::query()->whereKey($job->id)
                ->lockForUpdate()->firstOrFail();
            if (in_array($terkunci->status, [
                'selesai', 'selesai_dengan_galat', 'dibatalkan', 'kedaluwarsa', 'gagal',
            ], true)) {
                return false;
            }
            $path = $terkunci->path;
            $terkunci->update([
                'status' => 'gagal', 'path' => null,
                'pesan_gagal' => 'Import gagal diproses. Periksa laporan hasil, lalu unggah ulang berkasnya bila perlu.',
                'selesai_pada' => now(),
            ]);
            Audit::catat($terkunci->user, 'penduduk_import_gagal', $terkunci, [
                'berkas' => $terkunci->nama_berkas,
                'hasil_baru' => $terkunci->hasil_baru,
                'hasil_perbarui' => $terkunci->hasil_perbarui,
                'hasil_gagal' => $terkunci->hasil_gagal,
            ]);

            return true;
        });
        if (! $ditandai) {
            return;
        }
        Log::error('Import penduduk gagal', [
            'import_job_id' => $job->id,
            'detail' => Str::limit(
                preg_replace('/\d{16}/', '****************', $pesan) ?? '',
                1000,
            ),
        ]);
        if ($path !== null) {
            $this->hapusBerkas($path);
        }
    }

    /**
     * Bersihkan berkas unggahan yang melewati masa retensi; pekerjaan
     * ditandai kedaluwarsa agar riwayatnya tetap terlihat.
     */
    public function bersihkanKedaluwarsa(): int
    {
        $batas = now()->subHours(max(1, (int) config('import_penduduk.retensi_jam', 24)));
        $kandidat = ImportJob::query()
            ->whereIn('status', ['pratinjau', 'menunggu', 'berjalan'])
            ->where('created_at', '<', $batas)
            ->pluck('id');
        $jumlah = 0;
        foreach ($kandidat as $id) {
            $path = null;
            $berhasil = DB::transaction(function () use ($id, $batas, &$path): bool {
                $terkunci = ImportJob::query()->whereKey($id)
                    ->lockForUpdate()->first();
                if ($terkunci === null
                    || ! in_array($terkunci->status, ['pratinjau', 'menunggu', 'berjalan'], true)
                    || $terkunci->created_at->gte($batas)) {
                    return false;
                }
                $path = $terkunci->path;
                $terkunci->update(['status' => 'kedaluwarsa', 'path' => null]);

                return true;
            });
            if ($berhasil) {
                $jumlah++;
                if ($path !== null) {
                    $this->hapusBerkas($path);
                }
            }
        }

        return $jumlah;
    }

    private function pathCache(string $path): string
    {
        return $path.'.json';
    }

    /** Hapus berkas unggahan beserta cache validasinya. */
    private function hapusBerkas(string $path): void
    {
        Storage::disk('privat')->delete([$path, $this->pathCache($path)]);
    }

    /**
     * Baris tervalidasi dari cache pratinjau; bila cache tidak ada
     * (pekerjaan lama), analisis sekali lalu simpan sebagai cache.
     *
     * @return array<int, array<string, mixed>|null>
     */
    private function barisTervalidasi(ImportJob $job): array
    {
        $cache = $this->pathCache($job->path);
        if (Storage::disk('privat')->exists($cache)) {
            $terbaca = json_decode(
                (string) Storage::disk('privat')->get($cache), true,
            );
            if (is_array($terbaca)) {
                $baris = [];
                foreach ($terbaca as $nomor => $data) {
                    $baris[(int) $nomor] = $data;
                }

                return $baris;
            }
        }
        $analisis = $this->analisis(
            Storage::disk('privat')->path($job->path), $this->opsi($job),
        );
        Storage::disk('privat')->put(
            $cache, json_encode($analisis['baris'], JSON_UNESCAPED_UNICODE),
        );

        return $analisis['baris'];
    }

    /**
     * Bangkitkan template .xlsx resmi: lembar Penduduk berisi kolom,
     * lembar Petunjuk berisi cara isi, contoh baris, dan daftar kategori.
     */
    public function buatTemplate(string $path): void
    {
        $writer = new Writer;
        $writer->openToFile($path);
        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Penduduk');
        $gayaHeader = (new Style)->setFontBold();
        $writer->addRow(Row::fromValues(
            array_map(fn (array $k): string => $k[0], array_values(self::KOLOM)),
            $gayaHeader,
        ));
        foreach (array_keys(self::KOLOM) as $i => $field) {
            $sheet->setColumnWidth(in_array($field, ['nik', 'nomor_kk'], true) ? 20 : 16, $i + 1);
        }

        $petunjuk = $writer->addNewSheetAndMakeItCurrent();
        $petunjuk->setName('Petunjuk');
        $petunjuk->setColumnWidth(110, 1);
        $maksBaris = (int) config('import_penduduk.maks_baris', 5000);
        $barisPetunjuk = [
            'Petunjuk import penduduk AwanDesa',
            'Isi data pada lembar Penduduk, satu baris untuk satu penduduk. Jangan mengubah judul kolom pada baris pertama.',
            'NIK dan Nomor KK wajib disimpan sebagai Teks (format sel: Text) berisi 16 digit angka. Bila tersimpan sebagai angka, Excel mengubahnya menjadi notasi ilmiah dan digitnya rusak; baris seperti itu ditolak saat import.',
            'Tanggal Lahir memakai format YYYY-MM-DD, contoh 1985-03-14. Format DD/MM/YYYY juga diterima.',
            'Jenis Kelamin diisi L atau P (Laki-laki dan Perempuan juga diterima). Kolom Ya/Tidak diisi Ya atau Tidak.',
            'Dusun, RW, dan RT diisi namanya persis seperti data wilayah, contoh Dusun Krajan, RW 001, RT 002.',
            'Penduduk dengan Nomor KK yang sama dikelompokkan menjadi satu keluarga. Kepala keluarga ditentukan dari Hubungan Keluarga berisi Kepala Keluarga, satu untuk tiap KK.',
            'Kolom Agama, Pendidikan, Pekerjaan, Status Perkawinan, Hubungan Keluarga, dan Status Domisili wajib diisi dari daftar kategori di bawah. Golongan Darah dan Disabilitas boleh kosong.',
            "Satu berkas maksimal {$maksBaris} baris data. Setelah unggah, periksa pratinjau dan laporan galat per baris sebelum menjalankan import.",
            '',
            'CONTOH baris (jangan ikut diimport, hanya acuan pengisian):',
            implode(' | ', array_map(fn (array $k): string => $k[0], array_values(self::KOLOM))),
            'CONTOH: 3201010101800001 | 3201010101809001 | Budi Santoso | L | Bogor | 1980-01-01 | Islam | SLTA/Sederajat | Petani/Pekebun | Kawin | Kepala Keluarga | Tetap | O | Tidak Ada | Krajan | 001 | 001 | Jl. Melati No. 1 | Tidak | Ya | Ya | Slamet | Painem | 081234567890',
            'CONTOH: 3201014102850002 | 3201010101809001 | Sari Wulandari | P | Bogor | 1985-02-01 | Islam | SLTA/Sederajat | Mengurus Rumah Tangga | Kawin | Istri | Tetap | A | Tidak Ada | Krajan | 001 | 001 | Jl. Melati No. 1 | Tidak | Ya | Ya | | | 081234567891',
            '',
            'Daftar kategori yang dikenal:',
        ];
        foreach (KategoriReferensi::BAKU as $jenis => $daftarBaku) {
            try {
                $nama = Kategori::query()->where('jenis', $jenis)->where('aktif', true)
                    ->orderBy('urutan')->orderBy('nama')->pluck('nama')->all();
            } catch (\Throwable) {
                // Template tetap dapat dibangkitkan sebelum database siap.
                $nama = [];
            }
            $label = self::KOLOM[$jenis][0] ?? $jenis;
            $barisPetunjuk[] = $label.': '.implode(', ', $nama === [] ? $daftarBaku : $nama);
        }
        foreach ($barisPetunjuk as $teks) {
            $writer->addRow(Row::fromValues([$teks]));
        }
        $writer->close();
    }

    /** @return array{mode_duplikat: string, buat_wilayah: bool, buat_kategori: bool} */
    private function opsi(ImportJob $job): array
    {
        return [
            'mode_duplikat' => $job->mode_duplikat,
            'buat_wilayah' => $job->buat_wilayah,
            'buat_kategori' => $job->buat_kategori,
        ];
    }

    /** Status akhir, audit ringkasan tanpa NIK, dan bersihkan berkas sementara. */
    private function tandaiSelesai(ImportJob $job): void
    {
        $path = $job->path;
        $job->status = $job->hasil_gagal > 0 ? 'selesai_dengan_galat' : 'selesai';
        $job->path = null;
        $job->selesai_pada = now();
        $job->save();
        Audit::catat($job->user, 'penduduk_diimport', $job, [
            'berkas' => $job->nama_berkas,
            'mode_duplikat' => $job->mode_duplikat,
            'total_baris' => $job->total_baris,
            'baru' => $job->hasil_baru,
            'perbarui' => $job->hasil_perbarui,
            'dilewati' => $job->hasil_dilewati,
            'gagal' => $job->hasil_gagal,
            'keluarga_baru' => $job->hasil_keluarga_baru,
        ]);
        if ($path !== null) {
            DB::afterCommit(fn () => $this->hapusBerkas($path));
        }
    }

    /**
     * Baca dan validasi seluruh berkas.
     *
     * @param  array{mode_duplikat?: string, buat_wilayah?: bool, buat_kategori?: bool}  $opsi
     * @return array{hasil: HasilPratinjauImport, baris: array<int, array<string, mixed>|null>}
     */
    private function analisis(string $path, array $opsi): array
    {
        $mode = ($opsi['mode_duplikat'] ?? 'lewati') === 'timpa' ? 'timpa' : 'lewati';
        $buatWilayah = (bool) ($opsi['buat_wilayah'] ?? false);
        $buatKategori = (bool) ($opsi['buat_kategori'] ?? false);
        $maksBaris = max(1, (int) config('import_penduduk.maks_baris', 5000));

        [$pemetaan, $mentah, $galatStruktur] = $this->baca($path);
        $hasil = new HasilPratinjauImport(pemetaan: $pemetaan);
        $barisData = [];
        $nikTerlihat = [];

        // Peta data lama untuk penentuan baru, perbarui, atau dilewati.
        $nikSemua = [];
        $kkSemua = [];
        foreach ($mentah as $nilai) {
            if (is_string($nilai['nik'] ?? null) && preg_match('/^\d{16}$/', trim($nilai['nik']))) {
                $nikSemua[] = trim($nilai['nik']);
            }
            if (is_string($nilai['nomor_kk'] ?? null) && preg_match('/^\d{16}$/', trim($nilai['nomor_kk']))) {
                $kkSemua[] = trim($nilai['nomor_kk']);
            }
        }
        $pendudukLama = Penduduk::query()->whereIn('nik', array_unique($nikSemua))
            ->get(['id', 'nik', 'status_aktif'])->keyBy('nik');
        $kkLama = Keluarga::query()->whereIn('nomor_kk', array_unique($kkSemua))
            ->with('kepalaKeluarga:id,nik')
            ->get(['id', 'nomor_kk', 'kepala_keluarga_id'])
            ->keyBy('nomor_kk');

        $kategoriPeta = $this->petaKategori();
        $wilayahPeta = $this->petaWilayah();
        $barisKosongTimpa = 0;
        $kolomKosongTimpa = [];
        $nonaktifTimpa = 0;

        foreach ($mentah as $nomor => $nilai) {
            $hasil->total++;
            $hasil->barisTerakhir = max($hasil->barisTerakhir, $nomor);
            if ($galatStruktur !== null) {
                $barisData[$nomor] = null;
                $hasil->gagal++;

                continue;
            }
            if ($hasil->total > $maksBaris) {
                $barisData[$nomor] = null;
                $hasil->gagal++;
                if ($hasil->total === $maksBaris + 1) {
                    $hasil->kesalahan[] = [
                        'baris' => $nomor,
                        'pesan' => "Berkas melebihi maksimal {$maksBaris} baris data; baris selebihnya tidak diproses.",
                    ];
                }

                continue;
            }

            [$data, $galat] = $this->validasiBaris(
                $nilai, $kategoriPeta, $wilayahPeta, $buatWilayah, $buatKategori, $hasil,
            );
            if ($data !== null && isset($nikTerlihat[$data['nik']])) {
                $galat[] = "NIK sama dengan baris {$nikTerlihat[$data['nik']]} dalam berkas ini.";
                $data = null;
            }
            if ($data !== null) {
                $nikTerlihat[$data['nik']] = $nomor;
                $lama = $pendudukLama->get($data['nik']);
                $data['penduduk_id'] = $lama?->id;
                $data['aksi'] = $lama === null ? 'baru' : ($mode === 'timpa' ? 'perbarui' : 'dilewati');
                if ($data['aksi'] === 'perbarui') {
                    if (($data['kosong'] ?? []) !== []) {
                        $barisKosongTimpa++;
                        foreach ($data['kosong'] as $fieldKosong) {
                            $kolomKosongTimpa[self::KOLOM[$fieldKosong][0]] = true;
                        }
                    }
                    if ($lama !== null && $lama->status_aktif !== 'aktif') {
                        $nonaktifTimpa++;
                    }
                }
            }
            foreach ($galat as $pesan) {
                $hasil->kesalahan[] = ['baris' => $nomor, 'pesan' => $pesan];
            }
            $barisData[$nomor] = $data;
            if ($data === null) {
                $hasil->gagal++;
            } elseif ($data['aksi'] === 'baru') {
                $hasil->baru++;
            } elseif ($data['aksi'] === 'perbarui') {
                $hasil->perbarui++;
            } else {
                $hasil->dilewati++;
            }
        }

        if ($galatStruktur !== null) {
            $hasil->kesalahan[] = ['baris' => 1, 'pesan' => $galatStruktur];
            $hasil->gagal = max($hasil->gagal, 1);
        }

        // Satu KK hanya boleh punya satu kepala di antara baris valid.
        $kepalaPerKk = [];
        foreach ($barisData as $nomor => $data) {
            if ($data === null || $data['nomor_kk'] === null || ! $data['kepala']) {
                continue;
            }
            if (isset($kepalaPerKk[$data['nomor_kk']])) {
                $hasil->kesalahan[] = [
                    'baris' => $nomor,
                    'pesan' => "Nomor KK ini sudah punya Kepala Keluarga pada baris {$kepalaPerKk[$data['nomor_kk']]}.",
                ];
                $hasil->{$data['aksi'] === 'baru' ? 'baru' : ($data['aksi'] === 'perbarui' ? 'perbarui' : 'dilewati')}--;
                $hasil->gagal++;
                $barisData[$nomor] = null;
            } else {
                $kepalaPerKk[$data['nomor_kk']] = $nomor;
            }
        }

        $kkBaru = [];
        foreach ($barisData as $data) {
            // KK yang semua barisnya dilewati tidak akan dibuat.
            if ($data !== null && $data['nomor_kk'] !== null
                && $data['aksi'] !== 'dilewati'
                && ! $kkLama->has($data['nomor_kk'])) {
                $kkBaru[$data['nomor_kk']] = true;
            }
        }
        $hasil->keluargaBaru = count($kkBaru);

        if ($barisKosongTimpa > 0) {
            $hasil->peringatan[] = "{$barisKosongTimpa} baris timpa memiliki kolom kosong ("
                .implode(', ', array_keys($kolomKosongTimpa))
                .'); kolom kosong atau tidak ada di berkas tidak mengubah data lama.';
        }
        if ($nonaktifTimpa > 0) {
            $hasil->peringatan[] = "{$nonaktifTimpa} penduduk tidak aktif (meninggal atau pindah) "
                .'akan diperbarui datanya; status aktifnya tidak berubah.';
        }
        foreach ($barisData as $data) {
            if ($data === null || ! $data['kepala'] || $data['nomor_kk'] === null
                || $data['aksi'] === 'dilewati') {
                continue;
            }
            $keluargaLama = $kkLama->get($data['nomor_kk']);
            if ($keluargaLama !== null
                && $keluargaLama->kepala_keluarga_id !== null
                && $keluargaLama->kepalaKeluarga?->nik !== $data['nik']) {
                $hasil->peringatan[] = 'Kepala keluarga KK '
                    .Penduduk::samarkan($data['nomor_kk'])
                    .' akan diganti; hubungan kepala lama diturunkan menjadi Famili Lain.';
            }
        }
        $hasil->wilayahBaru = array_values(array_unique($hasil->wilayahBaru));
        $hasil->kategoriBaru = array_values(array_unique($hasil->kategoriBaru));
        usort($hasil->kesalahan, fn (array $a, array $b): int => $a['baris'] <=> $b['baris']);

        return ['hasil' => $hasil, 'baris' => $barisData];
    }

    /**
     * Baca lembar Penduduk (atau lembar pertama) menjadi baris mentah
     * per nomor baris spreadsheet.
     *
     * @return array{array<string, string|null>, array<int, array<string, mixed>>, string|null}
     */
    private function baca(string $path): array
    {
        if (! is_file($path)) {
            throw new RuntimeException('Berkas import tidak ditemukan.');
        }
        $this->periksaZip($path);
        $galatSparse = $this->periksaSparse($path);
        if ($galatSparse !== null) {
            return [
                array_fill_keys(array_keys(self::KOLOM), null), [], $galatSparse,
            ];
        }
        $namaLembar = [];
        $reader = new Reader;
        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                $namaLembar[] = $sheet->getName();
            }
            $reader->close();
        } catch (\Throwable $e) {
            throw new RuntimeException('Berkas tidak dapat dibaca sebagai Excel (.xlsx).', 0, $e);
        }
        $target = in_array('Penduduk', $namaLembar, true) ? 'Penduduk' : ($namaLembar[0] ?? null);
        if ($target === null) {
            throw new RuntimeException('Berkas Excel tidak memiliki lembar data.');
        }

        $pemetaan = array_fill_keys(array_keys(self::KOLOM), null);
        $indeksField = [];
        $mentah = [];
        $galatStruktur = null;

        $reader = new Reader;
        $reader->open($path);
        foreach ($reader->getSheetIterator() as $sheet) {
            if ($sheet->getName() !== $target) {
                continue;
            }
            $maksBaris = max(1, (int) config('import_penduduk.maks_baris', 5000));
            $maksKolom = max(1, (int) config('import_penduduk.maks_kolom', 64));
            $maksSel = max(1, (int) config('import_penduduk.maks_panjang_sel', 1000));
            $nomor = 0;
            foreach ($sheet->getRowIterator() as $row) {
                $nomor++;
                // Baris sparse jauh: iterator streaming dihentikan
                // sebelum memuat apa pun lebih lanjut.
                if ($nomor > $maksBaris + 1002) {
                    $galatStruktur = 'Baris data terlalu jauh dari baris pertama (baris kosong atau sparse berlebihan). Rapikan berkas lalu unggah ulang.';
                    break;
                }
                $sel = array_map(fn ($cell): mixed => $cell->getValue(), $row->getCells());
                if (count($sel) > $maksKolom
                    || ($sel !== [] && max(array_keys($sel)) >= $maksKolom)) {
                    $galatStruktur = "Berkas memiliki kolom melebihi maksimal {$maksKolom} kolom. Gunakan template resmi.";
                    break;
                }
                if ($nomor === 1) {
                    foreach ($sel as $i => $judul) {
                        $field = $this->fieldDariJudul((string) ($judul ?? ''));
                        if ($field === null) {
                            continue;
                        }
                        if (isset($indeksField[$field])) {
                            $galatStruktur = 'Kolom '.self::KOLOM[$field][0].' muncul lebih dari sekali.';
                        }
                        $indeksField[$field] = $i;
                        $pemetaan[$field] = trim((string) $judul);
                    }
                    $hilang = [];
                    foreach (self::KOLOM as $field => [$judul, $wajib]) {
                        if ($wajib && ! isset($indeksField[$field])) {
                            $hilang[] = $judul;
                        }
                    }
                    if ($hilang !== []) {
                        $galatStruktur = 'Kolom wajib tidak ditemukan: '.implode(', ', $hilang).'. Gunakan template resmi.';
                    }

                    continue;
                }
                if (collect($sel)->every(fn (mixed $v): bool => $v === null || (is_string($v) && trim($v) === ''))) {
                    continue;
                }
                $nilai = [];
                foreach ($indeksField as $field => $i) {
                    $nilai[$field] = $sel[$i] ?? null;
                }
                foreach ($sel as $isiSel) {
                    if (is_string($isiSel) && mb_strlen($isiSel) > $maksSel) {
                        $nilai['_galat'] = "Isi sel melebihi maksimal {$maksSel} karakter.";
                        break;
                    }
                }
                $mentah[$nomor] = $nilai;
            }
            break;
        }
        $reader->close();

        return [$pemetaan, $mentah, $galatStruktur];
    }

    /**
     * Tolak zip bomb sebelum OpenSpout membaca: jumlah entri, total
     * ukuran dekompresi, rasio kompresi, dan bagian wajib xlsx.
     */
    private function periksaZip(string $path): void
    {
        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Berkas tidak dapat dibaca sebagai Excel (.xlsx).');
        }
        try {
            $maksEntri = max(1, (int) config('import_penduduk.maks_entri_zip', 200));
            $maksByte = max(1, (int) config('import_penduduk.maks_dekompresi_mb', 32))
                * 1024 * 1024;
            if ($zip->numFiles > $maksEntri) {
                throw new RuntimeException('Berkas Excel terlalu besar atau tidak wajar (terlalu banyak bagian).');
            }
            $total = 0;
            $adaKonten = false;
            $adaWorkbook = false;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if ($stat === false) {
                    throw new RuntimeException('Berkas tidak dapat dibaca sebagai Excel (.xlsx).');
                }
                $adaKonten = $adaKonten || $stat['name'] === '[Content_Types].xml';
                $adaWorkbook = $adaWorkbook || $stat['name'] === 'xl/workbook.xml';
                $total += $stat['size'];
                $rasio = $stat['comp_size'] > 0
                    ? $stat['size'] / $stat['comp_size'] : 0;
                if ($total > $maksByte || $stat['size'] > $maksByte
                    || ($stat['size'] > 1024 * 1024 && $rasio > 200)) {
                    throw new RuntimeException('Berkas Excel terlalu besar setelah dibuka. Kecilkan berkas atau bagi menjadi beberapa berkas.');
                }
            }
            if (! $adaKonten || ! $adaWorkbook) {
                throw new RuntimeException('Berkas tidak dapat dibaca sebagai Excel (.xlsx).');
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * Pindai XML lembar secara streaming untuk nomor baris dan kolom
     * sebenarnya; iterator OpenSpout melompati baris sparse sehingga
     * batas harus ditegakkan dari referensi selnya langsung.
     */
    private function periksaSparse(string $path): ?string
    {
        $maksBaris = max(1, (int) config('import_penduduk.maks_baris', 5000));
        $maksKolom = max(1, (int) config('import_penduduk.maks_kolom', 64));
        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) {
            return null;
        }
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $nama = $zip->getNameIndex($i);
                if (! preg_match('#^xl/worksheets/[^/]+\.xml$#', $nama)) {
                    continue;
                }
                $aliran = $zip->getStream($nama);
                if ($aliran === false) {
                    continue;
                }
                $sisa = '';
                while (! feof($aliran)) {
                    $potong = $sisa.fread($aliran, 65536);
                    if (preg_match_all('/<row[^>]*\br="(\d+)"/', $potong, $cocok)) {
                        foreach ($cocok[1] as $nomorBaris) {
                            if ((int) $nomorBaris > $maksBaris + 1002) {
                                fclose($aliran);

                                return 'Baris data terlalu jauh dari baris pertama (baris kosong atau sparse berlebihan). Rapikan berkas lalu unggah ulang.';
                            }
                        }
                    }
                    if (preg_match_all('/<c r="([A-Z]+)\d+"/', $potong, $cocok)) {
                        foreach ($cocok[1] as $hurufKolom) {
                            $kolom = 0;
                            foreach (str_split($hurufKolom) as $huruf) {
                                $kolom = $kolom * 26 + (ord($huruf) - 64);
                            }
                            if ($kolom > $maksKolom) {
                                fclose($aliran);

                                return "Berkas memiliki kolom melebihi maksimal {$maksKolom} kolom. Gunakan template resmi.";
                            }
                        }
                    }
                    $sisa = substr($potong, -64);
                }
                fclose($aliran);
            }
        } finally {
            $zip->close();
        }

        return null;
    }

    private function fieldDariJudul(string $judul): ?string
    {
        $kunci = $this->kunciNama($judul);
        $alias = [
            'nik' => 'nik', 'nomorkk' => 'nomor_kk', 'nokk' => 'nomor_kk', 'kk' => 'nomor_kk',
            'nama' => 'nama', 'namalengkap' => 'nama',
            'jeniskelamin' => 'jenis_kelamin', 'jk' => 'jenis_kelamin',
            'tempatlahir' => 'tempat_lahir',
            'tanggallahir' => 'tanggal_lahir', 'tgllahir' => 'tanggal_lahir',
            'agama' => 'agama', 'pendidikan' => 'pendidikan', 'pekerjaan' => 'pekerjaan',
            'statusperkawinan' => 'status_perkawinan',
            'hubungankeluarga' => 'hubungan_keluarga', 'hubungan' => 'hubungan_keluarga',
            'statusdomisili' => 'status_domisili',
            'golongandarah' => 'golongan_darah', 'goldarah' => 'golongan_darah',
            'disabilitas' => 'disabilitas', 'dusun' => 'dusun', 'rw' => 'rw', 'rt' => 'rt',
            'alamat' => 'alamat', 'domisililuar' => 'domisili_luar',
            'punyaktp' => 'punya_ktp', 'punyakk' => 'punya_kk',
            'namaayah' => 'nama_ayah', 'namaibu' => 'nama_ibu',
            'telepon' => 'telepon', 'nohp' => 'telepon', 'hp' => 'telepon',
        ];

        return $alias[$kunci] ?? null;
    }

    /** Kunci pencocokan nama: huruf kecil, hanya alfanumerik. */
    private function kunciNama(string $nama): string
    {
        // Tanda +/- di akhir (golongan darah) membedakan kunci;
        // tanpa ini "A+", "A-", dan "A" dianggap sama.
        $nama = preg_replace('/\+\s*$/', 'plus', trim($nama)) ?? $nama;
        $nama = preg_replace('/-\s*$/', 'minus', $nama) ?? $nama;

        return preg_replace('/[^a-z0-9]/', '', mb_strtolower($nama)) ?? '';
    }

    /**
     * Peta kategori per jenis: kunci nama => model. Kategori nonaktif
     * tetap dipetakan agar galatnya jelas, bukan "tidak dikenal".
     *
     * @return array<string, array<string, Kategori>>
     */
    private function petaKategori(): array
    {
        $peta = [];
        foreach (Kategori::query()->get() as $kategori) {
            $peta[$kategori->jenis][$this->kunciNama($kategori->nama)] = $kategori;
            $peta[$kategori->jenis][$this->kunciNama($kategori->kode)] ??= $kategori;
        }

        return $peta;
    }

    /**
     * Peta wilayah berjenjang berdasarkan nama ternormalisasi.
     *
     * @return array{dusun: array<string, Dusun>, rw: array<string, Rw>, rt: array<string, Rt>}
     */
    private function petaWilayah(): array
    {
        $peta = ['dusun' => [], 'rw' => [], 'rt' => []];
        foreach (Dusun::query()->get() as $dusun) {
            // Data lama berawalan "Dusun ..." tetap ketemu dari nama polos.
            $peta['dusun'][$this->kunciNama(
                NamaWilayah::normalisasi('dusun', $dusun->nama)
            )] = $dusun;
        }
        foreach (Rw::query()->get() as $rw) {
            $peta['rw'][$rw->dusun_id.'|'.$this->kunciWilayahNomor($rw->nama)] = $rw;
        }
        foreach (Rt::query()->get() as $rt) {
            $peta['rt'][$rt->rw_id.'|'.$this->kunciWilayahNomor($rt->nama)] = $rt;
        }

        return $peta;
    }

    /** RW/RT "001", "1", dan "RW 001" dianggap sama. */
    private function kunciWilayahNomor(string $nama): string
    {
        $kunci = $this->kunciNama(preg_replace('/^(rw|rt)\s*/i', '', trim($nama)) ?? $nama);
        if (ctype_digit($kunci)) {
            $kunci = ltrim($kunci, '0');
            $kunci = $kunci === '' ? '0' : $kunci;
        }

        return $kunci;
    }

    /**
     * Validasi satu baris menjadi data ternormalisasi.
     *
     * @param  array<string, mixed>  $nilai
     * @param  array<string, array<string, Kategori>>  $kategoriPeta
     * @param  array{dusun: array<string, Dusun>, rw: array<string, Rw>, rt: array<string, Rt>}  $wilayahPeta
     * @return array{array<string, mixed>|null, list<string>}
     */
    private function validasiBaris(
        array $nilai, array $kategoriPeta, array &$wilayahPeta,
        bool $buatWilayah, bool $buatKategori, HasilPratinjauImport $hasil,
    ): array {
        $galat = [];
        $data = [];
        if (isset($nilai['_galat'])) {
            $galat[] = $nilai['_galat'];
        }

        $data['nik'] = $this->nomor16($nilai['nik'] ?? null, 'NIK', true, $galat);
        $data['nomor_kk'] = $this->nomor16($nilai['nomor_kk'] ?? null, 'Nomor KK', false, $galat);

        $data['nama'] = $this->teks($nilai['nama'] ?? null);
        if ($data['nama'] === null || $data['nama'] === '') {
            $galat[] = 'Nama wajib diisi.';
        } elseif (mb_strlen($data['nama']) > 100) {
            $galat[] = 'Nama maksimal 100 karakter.';
        }

        $jk = $this->kunciNama($this->teks($nilai['jenis_kelamin'] ?? null) ?? '');
        $data['jenis_kelamin'] = match ($jk) {
            'l', 'lakilaki', 'pria' => 'L',
            'p', 'perempuan', 'wanita' => 'P',
            default => null,
        };
        if ($data['jenis_kelamin'] === null) {
            $galat[] = 'Jenis Kelamin harus L atau P.';
        }

        $data['tempat_lahir'] = $this->teks($nilai['tempat_lahir'] ?? null);
        if ($data['tempat_lahir'] === null || $data['tempat_lahir'] === '') {
            $galat[] = 'Tempat Lahir wajib diisi.';
        } elseif (mb_strlen($data['tempat_lahir']) > 100) {
            $galat[] = 'Tempat Lahir maksimal 100 karakter.';
        }

        $data['tanggal_lahir'] = $this->tanggal($nilai['tanggal_lahir'] ?? null, $galat);

        foreach ([...self::KATEGORI_WAJIB, ...self::KATEGORI_OPSIONAL] as $field) {
            $wajib = in_array($field, self::KATEGORI_WAJIB, true);
            $label = self::KOLOM[$field][0];
            $nama = $this->teks($nilai[$field] ?? null);
            $data[$field.'_id'] = null;
            $data[$field.'_nama'] = $nama;
            if ($nama === null || $nama === '') {
                if ($wajib) {
                    $galat[] = "{$label} wajib diisi.";
                }

                continue;
            }
            $kategori = $kategoriPeta[$field][$this->kunciNama($nama)] ?? null;
            if ($kategori === null) {
                if ($buatKategori) {
                    $hasil->kategoriBaru[] = "{$label}: {$nama}";
                } else {
                    $galat[] = "{$label} \"{$nama}\" tidak dikenal. Periksa daftar kategori pada template atau pilih opsi buat kategori baru.";
                }
            } elseif (! $kategori->aktif) {
                $galat[] = "{$label} \"{$nama}\" sudah tidak aktif. Pilih kategori lain.";
            } else {
                $data[$field.'_id'] = $kategori->id;
                $data[$field.'_nama'] = $kategori->nama;
            }
        }
        $data['kepala'] = $this->kunciNama($data['hubungan_keluarga_nama'] ?? '') === 'kepalakeluarga';

        // Wilayah berjenjang: RW dicari di dalam dusun, RT di dalam RW.
        $namaDusunMentah = $this->teks($nilai['dusun'] ?? null);
        $namaDusun = $namaDusunMentah === null
            ? null
            : NamaWilayah::normalisasi('dusun', $namaDusunMentah);
        $namaRw = $this->namaWilayahNomor($nilai['rw'] ?? null);
        $namaRt = $this->namaWilayahNomor($nilai['rt'] ?? null);
        $data['dusun_nama'] = $namaDusun;
        $data['rw_nama'] = $namaRw;
        $data['rt_nama'] = $namaRt;
        $data['dusun_id'] = $data['rw_id'] = $data['rt_id'] = null;
        if ($namaDusun === null || $namaDusun === '' || $namaRw === null || $namaRt === null) {
            $galat[] = 'Dusun, RW, dan RT wajib diisi.';
        } else {
            $dusun = $wilayahPeta['dusun'][$this->kunciNama($namaDusun)] ?? null;
            if ($dusun === null && ! $buatWilayah) {
                $galat[] = "Dusun \"{$namaDusun}\" tidak dikenal. Periksa data wilayah atau pilih opsi buat wilayah baru.";
            } else {
                if ($dusun === null) {
                    $hasil->wilayahBaru[] = "Dusun {$namaDusun}";
                }
                $data['dusun_id'] = $dusun?->id;
                $rw = $dusun === null ? null
                    : ($wilayahPeta['rw'][$dusun->id.'|'.$this->kunciWilayahNomor($namaRw)] ?? null);
                if ($rw === null && ! $buatWilayah) {
                    $galat[] = "RW \"{$namaRw}\" tidak dikenal di Dusun {$namaDusun}.";
                } else {
                    if ($rw === null) {
                        $hasil->wilayahBaru[] = "RW {$namaRw} (Dusun {$namaDusun})";
                    }
                    $data['rw_id'] = $rw?->id;
                    $rt = $rw === null ? null
                        : ($wilayahPeta['rt'][$rw->id.'|'.$this->kunciWilayahNomor($namaRt)] ?? null);
                    if ($rt === null && ! $buatWilayah) {
                        $galat[] = "RT \"{$namaRt}\" tidak dikenal di RW {$namaRw}, Dusun {$namaDusun}.";
                    } else {
                        if ($rt === null) {
                            $hasil->wilayahBaru[] = "RT {$namaRt} (RW {$namaRw}, Dusun {$namaDusun})";
                        }
                        $data['rt_id'] = $rt?->id;
                    }
                }
            }
        }

        $data['alamat'] = $this->teks($nilai['alamat'] ?? null);
        if ($data['alamat'] !== null && mb_strlen($data['alamat']) > 500) {
            $galat[] = 'Alamat maksimal 500 karakter.';
        }
        foreach (['nama_ayah', 'nama_ibu'] as $field) {
            $data[$field] = $this->teks($nilai[$field] ?? null);
            if ($data[$field] !== null && mb_strlen($data[$field]) > 100) {
                $galat[] = self::KOLOM[$field][0].' maksimal 100 karakter.';
            }
        }
        foreach (['domisili_luar', 'punya_ktp', 'punya_kk'] as $field) {
            $data[$field] = $this->yaTidak($nilai[$field] ?? null, self::KOLOM[$field][0], $galat);
        }

        $teleponMentah = $nilai['telepon'] ?? null;
        if (is_int($teleponMentah) || is_float($teleponMentah)) {
            $galat[] = 'Telepon terbaca sebagai angka sehingga angka 0 di depan hilang. Simpan kolom Telepon sebagai Teks.';
            $data['telepon'] = null;
        } else {
            $data['telepon'] = $this->teks($teleponMentah);
            if ($data['telepon'] !== null && $data['telepon'] !== ''
                && ! preg_match('/^[0-9+\-\s()]{6,20}$/', $data['telepon'])) {
                $galat[] = 'Telepon hanya boleh berisi angka dan tanda + - ( ), maksimal 20 karakter.';
            }
            if ($data['telepon'] === '') {
                $data['telepon'] = null;
            }
        }

        // Kolom opsional kosong atau absen: pada mode timpa nilai lama
        // dipertahankan, pada data baru dianggap kosong atau Tidak.
        $data['kosong'] = [];
        foreach ([
            'nomor_kk', 'golongan_darah', 'disabilitas', 'alamat',
            'nama_ayah', 'nama_ibu', 'telepon', 'domisili_luar',
            'punya_ktp', 'punya_kk',
        ] as $field) {
            $nilaiField = $field === 'golongan_darah' || $field === 'disabilitas'
                ? ($data[$field.'_nama'] ?? null)
                : ($data[$field] ?? null);
            if ($nilaiField === null || $nilaiField === '') {
                $data['kosong'][] = $field;
            }
        }
        foreach (['alamat', 'nama_ayah', 'nama_ibu'] as $field) {
            if ($data[$field] === '') {
                $data[$field] = null;
            }
        }

        return [$galat === [] ? $data : null, $galat];
    }

    /** NIK dan nomor KK: 16 digit teks; angka dan notasi ilmiah ditolak. */
    private function nomor16(mixed $nilai, string $label, bool $wajib, array &$galat): ?string
    {
        if ($nilai === null || (is_string($nilai) && trim($nilai) === '')) {
            if ($wajib) {
                $galat[] = "{$label} wajib diisi.";
            }

            return null;
        }
        if (is_int($nilai) || is_float($nilai)) {
            $galat[] = "{$label} terbaca sebagai angka, bukan teks, sehingga digitnya dapat rusak atau berubah menjadi notasi ilmiah. Format kolom {$label} sebagai Teks lalu isi ulang 16 digitnya.";

            return null;
        }
        $teks = trim((string) $nilai);
        $teks = ltrim($teks, "'");
        if (preg_match('/[eE.]/', $teks)) {
            $galat[] = "{$label} rusak karena notasi ilmiah Excel. Format kolom {$label} sebagai Teks lalu isi ulang 16 digitnya.";

            return null;
        }
        $teks = str_replace([' ', '-'], '', $teks);
        if (! preg_match('/^\d{16}$/', $teks)) {
            $galat[] = "{$label} harus 16 digit angka.";

            return null;
        }

        return $teks;
    }

    private function teks(mixed $nilai): ?string
    {
        if ($nilai === null) {
            return null;
        }
        if ($nilai instanceof DateTimeInterface) {
            return $nilai->format('Y-m-d');
        }
        if (is_bool($nilai)) {
            return $nilai ? 'Ya' : 'Tidak';
        }

        return trim((string) $nilai);
    }

    /** Nama RW/RT dari sel teks atau angka (1 menjadi 001). */
    private function namaWilayahNomor(mixed $nilai): ?string
    {
        if (is_int($nilai) || (is_float($nilai) && floor($nilai) === $nilai)) {
            return str_pad((string) (int) $nilai, 3, '0', STR_PAD_LEFT);
        }
        $teks = $this->teks($nilai);
        if ($teks === null || $teks === '') {
            return null;
        }
        $bersih = trim(preg_replace('/^(rw|rt)\s*/i', '', $teks) ?? $teks);
        if (ctype_digit($bersih)) {
            return str_pad($bersih, 3, '0', STR_PAD_LEFT);
        }

        return $bersih;
    }

    private function tanggal(mixed $nilai, array &$galat): ?string
    {
        if ($nilai instanceof DateTimeInterface) {
            $tanggal = Carbon::instance(\DateTime::createFromInterface($nilai));
        } elseif ((is_int($nilai) || is_float($nilai))
            && floor((float) $nilai) === (float) $nilai
            && $nilai >= 10000 && $nilai <= 80000) {
            // Sel tanggal Excel tanpa gaya tanggal terbaca sebagai nomor
            // seri (hari sejak 1899-12-30); rentang dibatasi tahun
            // kelahiran yang masuk akal, angka lain tetap ditolak.
            $tanggal = Carbon::create(1899, 12, 30)->addDays((int) $nilai);
        } elseif (is_string($nilai) && trim($nilai) !== '') {
            $tanggal = null;
            foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y'] as $format) {
                try {
                    $calon = Carbon::createFromFormat('!'.$format, trim($nilai));
                    if ($calon !== false && $calon->format($format) === trim($nilai)) {
                        $tanggal = $calon;
                        break;
                    }
                } catch (\Throwable) {
                    // Coba format berikutnya.
                }
            }
            if ($tanggal === null) {
                $galat[] = 'Tanggal Lahir tidak dikenal. Gunakan format YYYY-MM-DD.';

                return null;
            }
        } else {
            $galat[] = 'Tanggal Lahir wajib diisi dengan format YYYY-MM-DD.';

            return null;
        }
        if ($tanggal->isFuture()) {
            $galat[] = 'Tanggal Lahir tidak boleh di masa depan.';

            return null;
        }
        if ($tanggal->year < 1900) {
            $galat[] = 'Tanggal Lahir tidak masuk akal (sebelum tahun 1900).';

            return null;
        }

        return $tanggal->format('Y-m-d');
    }

    private function yaTidak(mixed $nilai, string $label, array &$galat): ?bool
    {
        if ($nilai === null || (is_string($nilai) && trim($nilai) === '')) {
            return null;
        }
        if (is_bool($nilai)) {
            return $nilai;
        }
        $kunci = $this->kunciNama((string) $nilai);
        if (in_array($kunci, ['ya', 'y', 'true', '1', 'sudah'], true)) {
            return true;
        }
        if (in_array($kunci, ['tidak', 't', 'false', '0', 'belum'], true)) {
            return false;
        }
        $galat[] = "{$label} harus diisi Ya atau Tidak.";

        return false;
    }

    /**
     * Terapkan satu baris valid di dalam transaksi potongan. Id wilayah
     * dan kategori dari analisis pratinjau dipakai apa adanya; pembuatan
     * baru hanya bila id kosong dan opsi buat dipilih pada pekerjaan ini.
     *
     * @param  array<string, mixed>  $data
     */
    private function terapkanBaris(ImportJob $job, array $data): void
    {
        if ($data['aksi'] === 'dilewati') {
            $job->hasil_dilewati++;

            return;
        }

        // Data dapat berubah sejak pratinjau: NIK yang kini sudah ada
        // mengikuti mode duplikat, catatan yang hilang dibuat baru.
        $pendudukLama = Penduduk::query()->where('nik', $data['nik'])
            ->lockForUpdate()->first();
        if ($data['aksi'] === 'baru' && $pendudukLama !== null) {
            if ($job->mode_duplikat !== 'timpa') {
                $job->hasil_dilewati++;

                return;
            }
            $data['aksi'] = 'perbarui';
            $data['penduduk_id'] = $pendudukLama->id;
        }
        if ($data['aksi'] === 'perbarui' && $pendudukLama === null) {
            $data['aksi'] = 'baru';
        }

        $dusun = $this->wilayahDariAnalisis(
            $data['dusun_id'], fn (): Dusun => Dusun::query()->get()
                ->first(fn (Dusun $d): bool => $this->kunciNama(
                    NamaWilayah::normalisasi('dusun', $d->nama)
                ) === $this->kunciNama($data['dusun_nama']))
                ?? Dusun::create(['nama' => $data['dusun_nama']]),
            $job->buat_wilayah, 'Dusun '.$data['dusun_nama'],
        );
        $rw = $this->wilayahDariAnalisis(
            $data['rw_id'], fn (): Rw => Rw::query()->where('dusun_id', $dusun->id)->get()
                ->first(fn (Rw $r): bool => $this->kunciWilayahNomor($r->nama) === $this->kunciWilayahNomor($data['rw_nama']))
                ?? Rw::create(['dusun_id' => $dusun->id, 'nama' => $data['rw_nama']]),
            $job->buat_wilayah, 'RW '.$data['rw_nama'],
            fn (Rw $r): bool => $r->dusun_id === $dusun->id,
        );
        $rt = $this->wilayahDariAnalisis(
            $data['rt_id'], fn (): Rt => Rt::query()->where('rw_id', $rw->id)->get()
                ->first(fn (Rt $r): bool => $this->kunciWilayahNomor($r->nama) === $this->kunciWilayahNomor($data['rt_nama']))
                ?? Rt::create(['rw_id' => $rw->id, 'nama' => $data['rt_nama']]),
            $job->buat_wilayah, 'RT '.$data['rt_nama'],
            fn (Rt $r): bool => $r->rw_id === $rw->id,
        );

        $kategoriId = [];
        foreach ([...self::KATEGORI_WAJIB, ...self::KATEGORI_OPSIONAL] as $field) {
            if ($data[$field.'_id'] !== null) {
                $kategori = Kategori::query()->whereKey($data[$field.'_id'])
                    ->where('jenis', $field)->first();
                if ($kategori === null) {
                    throw new RuntimeException('Kategori pada pratinjau sudah tidak tersedia.');
                }
                $kategoriId[$field] = $kategori->id;
            } elseif ($data[$field.'_nama'] !== null && $data[$field.'_nama'] !== '') {
                if (! $job->buat_kategori) {
                    throw new RuntimeException('Kategori baru tidak diizinkan pada import ini.');
                }
                $kategoriId[$field] = Kategori::firstOrCreate(
                    ['jenis' => $field, 'kode' => KategoriReferensi::kode($data[$field.'_nama'])],
                    ['nama' => $data[$field.'_nama'], 'urutan' => 99, 'aktif' => true],
                )->id;
            } else {
                $kategoriId[$field] = null;
            }
        }

        $keluarga = null;
        if ($data['nomor_kk'] !== null) {
            $keluarga = Keluarga::query()->where('nomor_kk', $data['nomor_kk'])
                ->lockForUpdate()->first();
            if ($keluarga === null) {
                $keluarga = Keluarga::create([
                    'nomor_kk' => $data['nomor_kk'],
                    'alamat' => $data['alamat'],
                    'dusun_id' => $dusun->id, 'rw_id' => $rw->id, 'rt_id' => $rt->id,
                    'domisili_luar' => $data['domisili_luar'] ?? false,
                    'tanpa_kepala_sejak' => now()->toDateString(),
                    'versi' => 1,
                ]);
                $job->hasil_keluarga_baru++;
            } elseif ($data['kepala'] && $job->mode_duplikat === 'timpa') {
                $ubahKeluarga = [
                    'dusun_id' => $dusun->id, 'rw_id' => $rw->id, 'rt_id' => $rt->id,
                    'versi' => $keluarga->versi + 1,
                ];
                if ($data['alamat'] !== null) {
                    $ubahKeluarga['alamat'] = $data['alamat'];
                }
                if ($data['domisili_luar'] !== null) {
                    $ubahKeluarga['domisili_luar'] = $data['domisili_luar'];
                }
                $keluarga->update($ubahKeluarga);
            }
        }

        $isian = [
            'keluarga_id' => $keluarga?->id,
            'nik' => $data['nik'],
            'nama' => $data['nama'],
            'jenis_kelamin' => $data['jenis_kelamin'],
            'tempat_lahir' => $data['tempat_lahir'],
            'tanggal_lahir' => $data['tanggal_lahir'],
            'agama_id' => $kategoriId['agama'],
            'pendidikan_id' => $kategoriId['pendidikan'],
            'pekerjaan_id' => $kategoriId['pekerjaan'],
            'status_perkawinan_id' => $kategoriId['status_perkawinan'],
            'hubungan_keluarga_id' => $kategoriId['hubungan_keluarga'],
            'status_domisili_id' => $kategoriId['status_domisili'],
            'golongan_darah_id' => $kategoriId['golongan_darah'],
            'disabilitas_id' => $kategoriId['disabilitas'],
            'dusun_id' => $dusun->id, 'rw_id' => $rw->id, 'rt_id' => $rt->id,
            'alamat' => $data['alamat'],
            'domisili_luar' => $data['domisili_luar'] ?? false,
            'punya_ktp' => $data['punya_ktp'] ?? false,
            'punya_kk' => $data['punya_kk'] ?? false,
            'nama_ayah' => $data['nama_ayah'],
            'nama_ibu' => $data['nama_ibu'],
            'telepon' => $data['telepon'],
        ];

        if ($data['aksi'] === 'baru') {
            $penduduk = Penduduk::create([...$isian, 'status_aktif' => 'aktif', 'versi' => 1]);
            $job->hasil_baru++;
        } else {
            $penduduk = $pendudukLama;
            $keluargaLamaId = $penduduk->keluarga_id;
            // Kolom opsional kosong atau absen tidak mengubah data lama.
            foreach ($data['kosong'] ?? [] as $fieldKosong) {
                $kolom = match ($fieldKosong) {
                    'nomor_kk' => 'keluarga_id',
                    'golongan_darah' => 'golongan_darah_id',
                    'disabilitas' => 'disabilitas_id',
                    default => $fieldKosong,
                };
                unset($isian[$kolom]);
            }
            // Status aktif tidak diubah import: meninggal atau pindah
            // hanya berubah lewat peristiwa penduduk.
            $penduduk->update([...$isian, 'versi' => $penduduk->versi + 1]);
            $keluargaBaruId = $isian['keluarga_id'] ?? $keluargaLamaId;
            if ($keluargaLamaId !== null && $keluargaLamaId !== $keluargaBaruId) {
                $keluargaLama = Keluarga::query()->whereKey($keluargaLamaId)
                    ->lockForUpdate()->first();
                if ($keluargaLama !== null
                    && $keluargaLama->kepala_keluarga_id === $penduduk->id) {
                    $keluargaLama->update([
                        'kepala_keluarga_id' => null,
                        'tanpa_kepala_sejak' => now()->toDateString(),
                    ]);
                    $this->turunkanKepala($penduduk);
                }
            }
            if ($keluarga === null && $keluargaBaruId !== null) {
                $keluarga = Keluarga::find($keluargaBaruId);
            }
            $job->hasil_perbarui++;
        }

        if ($keluarga !== null && $data['kepala'] && $penduduk->status_aktif === 'aktif'
            && $penduduk->keluarga_id === $keluarga->id) {
            $this->pasangKepala($keluarga, $penduduk);
        }
    }

    /**
     * Wilayah dari id analisis; pembuatan hanya dengan opsi eksplisit.
     *
     * @template T of Dusun|Rw|Rt
     *
     * @param  callable(): T  $buat
     * @param  callable(T): bool|null  $hierarki
     * @return T
     */
    private function wilayahDariAnalisis(
        ?int $id, callable $buat, bool $bolehBuat, string $label,
        ?callable $hierarki = null,
    ): Dusun|Rw|Rt {
        if ($id === null) {
            if (! $bolehBuat) {
                throw new RuntimeException("{$label} belum ada dan opsi buat wilayah tidak dipilih.");
            }

            return $buat();
        }
        $model = match (true) {
            str_starts_with($label, 'Dusun') => Dusun::find($id),
            str_starts_with($label, 'RW') => Rw::find($id),
            default => Rt::find($id),
        };
        if ($model === null || ($hierarki !== null && ! $hierarki($model))) {
            throw new RuntimeException("{$label} pada pratinjau sudah tidak tersedia.");
        }

        return $model;
    }

    /** Pasang kepala baru dan turunkan hubungan kepala lama. */
    private function pasangKepala(Keluarga $keluarga, Penduduk $penduduk): void
    {
        if ($keluarga->kepala_keluarga_id !== null
            && $keluarga->kepala_keluarga_id !== $penduduk->id) {
            $kepalaLama = Penduduk::find($keluarga->kepala_keluarga_id);
            if ($kepalaLama !== null) {
                $this->turunkanKepala($kepalaLama);
            }
        }
        $keluarga->update([
            'kepala_keluarga_id' => $penduduk->id,
            'tanpa_kepala_sejak' => null,
        ]);
    }

    /** Hubungan Kepala Keluarga lama menjadi Famili Lain. */
    private function turunkanKepala(Penduduk $penduduk): void
    {
        $kepala = Kategori::query()->where('jenis', 'hubungan_keluarga')
            ->where('kode', KategoriReferensi::kode('Kepala Keluarga'))->first();
        if ($kepala === null || $penduduk->hubungan_keluarga_id !== $kepala->id) {
            return;
        }
        $famili = Kategori::query()->where('jenis', 'hubungan_keluarga')
            ->where('kode', KategoriReferensi::kode('Famili Lain'))->first();
        if ($famili !== null) {
            $penduduk->update(['hubungan_keluarga_id' => $famili->id]);
        }
    }

    /**
     * Pastikan kepala tiap KK pada berkas terpasang setelah potongan
     * terakhir, termasuk bila baris kepala berada di potongan lain.
     *
     * @param  array<int, array<string, mixed>|null>  $baris
     */
    private function rapikanKepala(array $baris): void
    {
        foreach ($baris as $data) {
            if ($data === null || ! $data['kepala'] || $data['nomor_kk'] === null
                || $data['aksi'] === 'dilewati') {
                continue;
            }
            $keluarga = Keluarga::query()->where('nomor_kk', $data['nomor_kk'])->first();
            $penduduk = Penduduk::query()->where('nik', $data['nik'])->first();
            if ($keluarga !== null && $penduduk !== null
                && $penduduk->keluarga_id === $keluarga->id
                && $penduduk->status_aktif === 'aktif'
                && $keluarga->kepala_keluarga_id !== $penduduk->id) {
                $this->pasangKepala($keluarga, $penduduk);
            }
        }
    }
}
