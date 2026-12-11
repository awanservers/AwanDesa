<?php

namespace App\Http\Controllers\Pengaturan;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\PolaCari;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Log aktivitas panel dari audit_log: hanya administrator (rute di
 * grup admin), hanya baca. Tidak ada rute ubah/hapus, dan model
 * AuditLog sendiri menolak diubah/dihapus dari aplikasi.
 *
 * Nilai sensitif disamarkan ulang saat dibaca sebagai lapis kedua,
 * selain penyamaran saat Audit::catat menulisnya.
 */
class LogAktivitasController extends Controller
{
    /** Kunci perubahan yang nilainya tidak pernah ditampilkan. */
    /** @var array<string, string> cache nama subjek per permintaan */
    private array $petaPengguna = [];

    /** @var list<string>|null cache daftar aksi per permintaan */
    private ?array $daftarAksiCache = null;

    /** @var list<string>|null cache daftar jenis model per permintaan */
    private ?array $daftarModelCache = null;

    /** @var array<string, list<string>>|null cache peta modul per permintaan */
    private ?array $petaModulCache = null;

    /**
     * Kata penghubung/khusus kalimat tampil (kepada/dari/ke/lain);
     * dicocokkan presisi, bukan LIKE bebas.
     */
    private const KATA_PENGHUBUNG = ['kepada', 'dari', 'ke', 'lain'];

    /** Batas kata isi pencarian; kata penghubung tidak ikut dihitung. */
    private const MAKS_KATA_CARI = 8;

    /**
     * Kata kerja persis kalimat tampil. Untuk kata ini jalur JSON
     * nama objek dan exists model tidak perlu dijalankan: frasa
     * aksinya yang dicocokkan. Nama objek tetap dicari lewat kata
     * lain dalam kalimat yang sama.
     */
    private const KATA_KERJA_CARI = [
        'menambah', 'mengubah', 'menghapus', 'menghapuskan', 'melihat',
        'mengaktifkan', 'menonaktifkan', 'meminjamkan', 'mengembalikan',
        'memulihkan', 'mengekspor', 'mencetak', 'membuat', 'mengunduh',
        'memasang', 'gagal', 'mengimpor', 'mengunggah', 'membatalkan',
        'menerbitkan', 'mencatat', 'mengoreksi', 'menyesuaikan',
        'mengeluarkan', 'memasukkan', 'memindahkan',
    ];

    private const KUNCI_SENSITIF = '/(password|kata[_-]?sandi|token|secret|rahasia|api[_-]?key|private|remember|session|cookie|credential|kunci|nik|nomor[_-]?kk|telepon|hp|email)/i';

    public function index(Request $request): Response
    {
        $filter = $this->filter($request);
        $halaman = $this->kueri($filter)
            ->paginate(25)
            ->withQueryString();
        $detailGabungan = $this->detailGabunganHapuskan($halaman->items());

        return Inertia::render('Pengaturan/LogAktivitas', [
            'log' => [
                'data' => collect($halaman->items())
                    ->map(fn (AuditLog $log): array => [
                        'id' => $log->id,
                        'waktu' => $log->created_at?->toIso8601String(),
                        // Satu kalimat bahasa manusia untuk daftar;
                        // rincian teknis hanya di detail yang dibuka.
                        'ringkasan' => $this->ringkasan($log),
                        'perubahan' => $this->labelBidang($this->samarkan(
                            $detailGabungan[$log->id]
                                ?? (is_array($log->perubahan) ? $log->perubahan : []),
                        )),
                        'teknis' => $this->labelData($log),
                        'ip' => $log->ip,
                    ])->all(),
                'links' => $halaman->linkCollection()->all(),
                'total' => $halaman->total(),
                'per_page' => $halaman->perPage(),
                'current_page' => $halaman->currentPage(),
                'last_page' => $halaman->lastPage(),
            ],
            'filter' => $filter,
            'catatan_pencarian' => $this->catatanPencarian($filter['q']),
            'pengguna' => AuditLog::query()
                ->whereNotNull('username')
                ->distinct()
                ->orderBy('username')
                ->pluck('username')
                ->all(),
            'modul' => $this->daftarModul(),
        ]);
    }

    /**
     * @return array{q: string, pengguna: string, modul: string, dari: string, sampai: string}
     */
    private function filter(Request $request): array
    {
        $teks = fn (string $kunci): string => is_string($request->query($kunci))
            ? trim($request->query($kunci)) : '';
        $tanggal = fn (string $kunci): string => preg_match(
            '/^\d{4}-\d{2}-\d{2}$/', $teks($kunci),
        ) === 1 ? $teks($kunci) : '';
        $modul = $teks('modul');

        return [
            'q' => mb_substr($teks('q'), 0, 100),
            'pengguna' => mb_substr($teks('pengguna'), 0, 100),
            'modul' => array_key_exists($modul, $this->petaModul())
                ? $modul : '',
            'dari' => $tanggal('dari'),
            'sampai' => $tanggal('sampai'),
        ];
    }

    /**
     * Kata pencarian yang dipakai dan yang diabaikan karena batas.
     * Kata berulang dibuang; kata penghubung kalimat (kepada/dari/ke)
     * selalu dipakai dan tidak memakan jatah kata isi, agar kalimat
     * tampil utuh tetap bisa dicari.
     *
     * @return array{dipakai: list<string>, diabaikan: list<string>}
     */
    private function kataCari(string $q): array
    {
        $dipakai = [];
        $diabaikan = [];
        $terlihat = [];
        $kataIsi = 0;
        foreach (preg_split('/\s+/u', trim($q)) ?: [] as $kata) {
            if ($kata === '') {
                continue;
            }
            $kunci = mb_strtolower($kata);
            if (isset($terlihat[$kunci])) {
                continue;
            }
            $terlihat[$kunci] = true;
            if (in_array($kunci, self::KATA_PENGHUBUNG, true)) {
                $dipakai[] = $kata;
            } elseif ($kataIsi < self::MAKS_KATA_CARI) {
                $kataIsi++;
                $dipakai[] = $kata;
            } else {
                $diabaikan[] = $kata;
            }
        }

        return ['dipakai' => $dipakai, 'diabaikan' => $diabaikan];
    }

    /** Keterangan bila ada kata pencarian yang tidak dipakai. */
    private function catatanPencarian(string $q): ?string
    {
        $diabaikan = $this->kataCari($q)['diabaikan'];
        if ($diabaikan === []) {
            return null;
        }
        $daftar = collect($diabaikan)
            ->map(fn (string $kata): string => '"'.$kata.'"')
            ->implode(', ');

        return 'Pencarian memakai paling banyak '.self::MAKS_KATA_CARI
            .' kata isi; kata berikut tidak dipakai: '.$daftar
            .'. Persingkat pencarian agar semua kata ikut dicari.';
    }

    /**
     * Daftar aksi yang benar-benar pernah tercatat, diambil sekali
     * per permintaan (sebelumnya di-pluck ulang per kata pencarian
     * dan per pemanggilan peta modul).
     *
     * @return list<string>
     */
    private function daftarAksi(): array
    {
        return $this->daftarAksiCache ??= AuditLog::query()
            ->distinct()->pluck('aksi')
            ->map(fn ($aksi): string => (string) $aksi)->all();
    }

    /**
     * Jenis model yang benar-benar pernah tercatat, sekali per
     * permintaan; jalur exists nama model hanya untuk jenis ini.
     *
     * @return list<string>
     */
    private function daftarModelType(): array
    {
        return $this->daftarModelCache ??= AuditLog::query()
            ->whereNotNull('model_type')
            ->distinct()->pluck('model_type')
            ->map(fn ($model): string => (string) $model)->all();
    }

    /**
     * Detail baris hapus permanen digabung detail baris hapuskan
     * sebelumnya (tanpa pulih di antaranya) untuk kunci yang belum
     * ada/kosong di baris permanen, agar alasan penghapusan baris
     * lama tidak hilang dari UI saat baris hapuskannya diringkas.
     * Audit asli tidak diubah. Satu kueri untuk sehalaman baris.
     *
     * @param  list<AuditLog>  $items
     * @return array<int, array<string, mixed>> id permanen => perubahan gabungan
     */
    private function detailGabunganHapuskan(array $items): array
    {
        $permanen = collect($items)
            ->filter(fn (AuditLog $log): bool => $log->aksi === 'inventaris_dihapus_permanen'
                && $log->model_id !== null);
        if ($permanen->isEmpty()) {
            return [];
        }

        $terkait = AuditLog::query()
            ->whereIn('aksi', ['inventaris_dihapuskan', 'inventaris_dipulihkan'])
            ->whereIn('model_id', $permanen->pluck('model_id')->unique()->all())
            ->where('id', '<', $permanen->max('id'))
            ->orderBy('id')
            ->get(['id', 'aksi', 'model_type', 'model_id', 'perubahan']);

        $hasil = [];
        foreach ($permanen as $log) {
            $sejenis = $terkait->filter(
                fn (AuditLog $lain): bool => $lain->model_type === $log->model_type
                    && (int) $lain->model_id === (int) $log->model_id
                    && $lain->id < $log->id,
            );
            $hapuskan = $sejenis
                ->where('aksi', 'inventaris_dihapuskan')
                ->filter(fn (AuditLog $calon): bool => ! $sejenis->contains(
                    fn (AuditLog $lain): bool => $lain->aksi === 'inventaris_dipulihkan'
                        && $lain->id > $calon->id && $lain->id < $log->id,
                ))
                ->last();
            if ($hapuskan === null || ! is_array($hapuskan->perubahan)) {
                continue;
            }
            $gabungan = is_array($log->perubahan) ? $log->perubahan : [];
            foreach ($hapuskan->perubahan as $kunci => $nilai) {
                $ada = $gabungan[$kunci] ?? null;
                if ($ada === null || $ada === [null, null]) {
                    $gabungan[$kunci] = $nilai;
                }
            }
            $hasil[$log->id] = $gabungan;
        }

        return $hasil;
    }

    /**
     * @param  array{q: string, pengguna: string, modul: string, dari: string, sampai: string}  $filter
     * @return Builder<AuditLog>
     */
    private function kueri(array $filter): Builder
    {
        $query = AuditLog::query()
            ->latest('created_at')
            ->latest('id');

        // Hapuskan inventaris yang sudah dilanjutkan hapus permanen
        // (tanpa dipulihkan di antaranya) diringkas jadi satu baris
        // hapus permanennya; baris audit aslinya tetap tersimpan.
        $query->where(function (Builder $dalam): void {
            $dalam->where('aksi', '!=', 'inventaris_dihapuskan')
                ->orWhereNotExists(function ($permanen): void {
                    $permanen->selectRaw('1')
                        ->from('audit_log as permanen')
                        ->where('permanen.aksi', 'inventaris_dihapus_permanen')
                        ->whereColumn('permanen.model_type', 'audit_log.model_type')
                        ->whereColumn('permanen.model_id', 'audit_log.model_id')
                        ->whereColumn('permanen.id', '>', 'audit_log.id')
                        ->whereNotExists(function ($pulih): void {
                            $pulih->selectRaw('1')
                                ->from('audit_log as pulih')
                                ->where('pulih.aksi', 'inventaris_dipulihkan')
                                ->whereColumn('pulih.model_type', 'audit_log.model_type')
                                ->whereColumn('pulih.model_id', 'audit_log.model_id')
                                ->whereColumn('pulih.id', '>', 'audit_log.id')
                                ->whereColumn('pulih.id', '<', 'permanen.id');
                        });
                });
        });
        if ($filter['q'] !== '') {
            // Tiap kata ketikan harus cocok di kalimat yang tampil
            // (nama subjek, kata kerja/frasa, nama objek), sehingga
            // "QA menghapus Budi" dan "memasang" ketemu. Nilai
            // sensitif tidak pernah ikut dicari: hanya kunci nama
            // objek yang daftar putih yang disentuh di perubahan.
            foreach ($this->kataCari($filter['q'])['dipakai'] as $satu) {
                $query->where(
                    fn (Builder $dalam) => $this->cocokKata($dalam, $satu));
            }
        }
        if ($filter['pengguna'] !== '') {
            $query->where('username', $filter['pengguna']);
        }
        if ($filter['modul'] !== '') {
            $query->whereIn('aksi', $this->petaModul()[$filter['modul']]);
        }
        // Rentang tanggal menurut jam Jakarta, tersimpan UTC.
        if ($filter['dari'] !== '') {
            $query->where('created_at', '>=', CarbonImmutable::parse(
                $filter['dari'], 'Asia/Jakarta',
            )->startOfDay()->utc());
        }
        if ($filter['sampai'] !== '') {
            $query->where('created_at', '<=', CarbonImmutable::parse(
                $filter['sampai'], 'Asia/Jakarta',
            )->endOfDay()->utc());
        }

        return $query;
    }

    /**
     * Satu kata pencarian cocok bila muncul di nama subjek tampil,
     * frasa kata kerja kalimat, nama objek tampil, atau kata
     * templat aksi/username lama.
     *
     * @param  Builder<AuditLog>  $dalam
     */
    private function cocokKata(Builder $dalam, string $kata): void
    {
        // Kata penghubung kalimat tampil dicocokkan presisi ke
        // kalimat yang benar-benar memuatnya, bukan LIKE bebas ke
        // semua kolom (yang membuat "ke" cocok di mana-mana) dan
        // bukan pula tanpa cabang sama sekali (yang membuat kalimat
        // utuh hasilnya 0).
        if (in_array(mb_strtolower($kata), self::KATA_PENGHUBUNG, true)) {
            $this->cocokPenghubung($dalam, mb_strtolower($kata));

            return;
        }

        PolaCari::cocok($dalam, 'username', $kata);
        PolaCari::cocok($dalam, 'aksi', $kata, 'or');
        PolaCari::cocok($dalam, 'model_type', $kata, 'or');

        // Nama subjek yang tampil (nama akun, bukan hanya username).
        $dalam->orWhereExists(function ($pengguna) use ($kata): void {
            $pengguna->selectRaw('1')->from('users')
                ->where(function ($sama): void {
                    $sama->whereColumn('users.id', 'audit_log.user_id')
                        ->orWhereColumn('users.username', 'audit_log.username');
                });
            $nama = DB::connection()->getQueryGrammar()->wrap('users.name');
            $pengguna->whereRaw(
                "{$nama} LIKE ? ESCAPE ?",
                [PolaCari::mengandung($kata), '\\'],
            );
        });

        // Frasa kalimat per aksi yang benar-benar pernah tercatat:
        // "memasang" cocok aksi update.terpasang, "menghapus"
        // cocok semua aksi berfrasa menghapus/menghapuskan.
        $aksiCocok = [];
        foreach ($this->daftarAksi() as $aksi) {
            if (str_contains(
                mb_strtolower($this->frasaCari($aksi)),
                mb_strtolower($kata),
            )) {
                $aksiCocok[] = $aksi;
            }
        }
        if ($aksiCocok !== []) {
            $dalam->orWhereIn('aksi', $aksiCocok);
        }

        // Varian kalimat pindah keluarga ditentukan keluarga_id
        // lama/baru, jadi kata kerjanya dicocokkan ke isi itu:
        // mengeluarkan = lama terisi baru kosong, dan seterusnya.
        $varian = [
            'mengeluarkan' => [false, true],
            'memasukkan' => [true, false],
            'memindahkan' => [false, false],
        ];
        foreach ($varian as $kerja => [$dariKosong, $keKosong]) {
            if (! str_contains($kerja, mb_strtolower($kata))) {
                continue;
            }
            $dalam->orWhere(fn (Builder $pindah) => $this->syaratPindah(
                $pindah, $dariKosong, $keKosong));
        }

        // Kata kerja persis cukup dicocokkan ke frasa aksi di atas;
        // jalur JSON nama objek dan exists model di bawah hanya
        // untuk kata yang mungkin nama subjek/objek.
        if (in_array(mb_strtolower($kata), self::KATA_KERJA_CARI, true)) {
            return;
        }

        // Nama objek dari perubahan: hanya kunci nama daftar putih,
        // nilai lama dan baru. Kunci sensitif (nik, telepon,
        // password, token, dan sebagainya) tidak pernah disentuh
        // pencarian sehingga tidak bisa ditebak lewat hasil cari.
        $grammar = DB::connection()->getQueryGrammar();
        // Kunci khusus hanya bila barisnya memang pernah tercatat:
        // name/username hanya perubahan akun, nama_peminjam hanya
        // peminjaman inventaris. Tanpa baris itu jalurnya dilewati.
        $kunciJson = ['nama' => null, 'judul' => null];
        if (in_array('App\\Models\\User', $this->daftarModelType(), true)) {
            $kunciJson['name'] = ['model_type', 'App\\Models\\User'];
            $kunciJson['username'] = ['model_type', 'App\\Models\\User'];
        }
        if (in_array('inventaris_dipinjamkan', $this->daftarAksi(), true)) {
            $kunciJson['nama_peminjam'] = ['aksi', 'inventaris_dipinjamkan'];
        }
        foreach ($kunciJson as $kunci => $syarat) {
            foreach ([0, 1] as $indeks) {
                $ungkapan = $this->ungkapanJson($kunci, $indeks);
                $dalam->orWhere(function (Builder $objek) use ($syarat, $ungkapan, $kata): void {
                    if ($syarat !== null) {
                        $objek->where($syarat[0], $syarat[1]);
                    }
                    $objek->whereRaw(
                        "({$ungkapan} LIKE ? ESCAPE ? AND {$ungkapan} NOT IN (?, ?))",
                        [PolaCari::mengandung($kata), '\\', '[terisi]', '[disamarkan]'],
                    );
                });
            }
        }

        // Nama objek dari modelnya bila perubahan tidak memuat nama
        // (mis. penduduk_dilihat): hanya tabel/kolom nama yang
        // memang tampil di kalimat.
        $tabelNama = [
            'App\\Models\\Penduduk' => ['penduduk', ['nama']],
            'App\\Models\\PerangkatDesa' => ['perangkat_desa', ['nama']],
            'App\\Models\\AsetDesa' => ['aset_desa', ['nama']],
            'App\\Models\\Artikel' => ['artikel', ['judul']],
            'App\\Models\\Pengumuman' => ['pengumuman', ['judul']],
            'App\\Models\\Agenda' => ['agenda', ['judul']],
            'App\\Models\\Pengaduan' => ['pengaduan', ['nama', 'judul']],
            'App\\Models\\Dusun' => ['dusun', ['nama']],
            'App\\Models\\Rw' => ['rw', ['nama']],
            'App\\Models\\Rt' => ['rt', ['nama']],
            'App\\Models\\KategoriReferensi' => ['kategori_referensi', ['nama']],
            'App\\Models\\KategoriArtikel' => ['kategori_artikel', ['nama']],
            'App\\Models\\JenisSurat' => ['jenis_surat', ['nama']],
            'App\\Models\\User' => ['users', ['name']],
        ];
        foreach ($tabelNama as $kelas => [$tabel, $kolomNama]) {
            // Jenis model yang tidak pernah tercatat di audit tidak
            // perlu jalur exists-nya sama sekali.
            if (! in_array($kelas, $this->daftarModelType(), true)) {
                continue;
            }
            $dalam->orWhere(function (Builder $objek) use ($kelas, $tabel, $kolomNama, $kata, $grammar): void {
                $objek->where('model_type', $kelas)
                    ->whereExists(function ($model) use ($tabel, $kolomNama, $kata, $grammar): void {
                        $model->selectRaw('1')->from($tabel)
                            ->whereColumn("{$tabel}.id", 'audit_log.model_id')
                            ->where(function ($sama) use ($tabel, $kolomNama, $kata, $grammar): void {
                                foreach ($kolomNama as $nama) {
                                    $terbungkus = $grammar->wrap("{$tabel}.{$nama}");
                                    $sama->orWhereRaw(
                                        "{$terbungkus} LIKE ? ESCAPE ?",
                                        [PolaCari::mengandung($kata), '\\'],
                                    );
                                }
                            });
                    });
            });
        }
    }

    /**
     * Kata penghubung kalimat tampil: kepada hanya peminjaman yang
     * memuat nama peminjam, dari hanya anggota dikeluarkan, ke
     * hanya anggota dimasukkan/dipindahkan dan aset dipulihkan
     * ("ke daftar aktif").
     *
     * @param  Builder<AuditLog>  $dalam
     */
    private function cocokPenghubung(Builder $dalam, string $kata): void
    {
        if ($kata === 'kepada') {
            $ungkapan = $this->ungkapanJson('nama_peminjam', 1);
            $dalam->where('aksi', 'inventaris_dipinjamkan')
                ->whereRaw(
                    "({$ungkapan} IS NOT NULL AND {$ungkapan} <> ''"
                    ." AND {$ungkapan} NOT IN (?, ?))",
                    ['[terisi]', '[disamarkan]'],
                );
        } elseif ($kata === 'dari') {
            $this->syaratPindah($dalam, false, true);
        } elseif ($kata === 'lain') {
            // "ke keluarga lain" hanya varian dipindahkan.
            $this->syaratPindah($dalam, false, false);
        } else {
            $dalam->where(function (Builder $ke): void {
                $ke->where(fn (Builder $pindah) => $this->syaratPindah(
                    $pindah, null, false))
                    ->orWhere('aksi', 'inventaris_dipulihkan');
            });
        }
    }

    /**
     * Syarat varian pindah keluarga dari keluarga_id lama/baru;
     * null berarti sisi itu bebas.
     *
     * @param  Builder<AuditLog>  $query
     */
    private function syaratPindah(
        Builder $query,
        ?bool $dariKosong,
        ?bool $keKosong,
    ): void {
        $kolom = DB::connection()->getQueryGrammar()->wrap('perubahan');
        $mysql = DB::connection()->getDriverName() === 'mysql';
        $kosong = fn (int $i): string => $mysql
            ? "(JSON_EXTRACT({$kolom}, '$.keluarga_id[{$i}]') IS NULL"
                ." OR JSON_TYPE(JSON_EXTRACT({$kolom}, '$.keluarga_id[{$i}]')) = 'NULL')"
            : "json_extract({$kolom}, '$.keluarga_id[{$i}]') IS NULL";
        $query->where('aksi', 'penduduk_pindah_keluarga');
        if ($dariKosong !== null) {
            $query->whereRaw($dariKosong ? $kosong(0) : 'NOT '.$kosong(0));
        }
        if ($keKosong !== null) {
            $query->whereRaw($keKosong ? $kosong(1) : 'NOT '.$kosong(1));
        }
    }

    /** Ungkapan nilai perubahan JSON satu kunci/indeks, MySQL+SQLite. */
    private function ungkapanJson(string $kunci, int $indeks): string
    {
        $kolom = DB::connection()->getQueryGrammar()->wrap('perubahan');
        $jalur = "$.{$kunci}[{$indeks}]";

        return DB::connection()->getDriverName() === 'mysql'
            ? "JSON_UNQUOTE(JSON_EXTRACT({$kolom}, '{$jalur}'))"
            : "json_extract({$kolom}, '{$jalur}')";
    }

    /**
     * Frasa kalimat satu aksi tanpa nama objek, untuk pencarian
     * kata kerja dan kata benda yang tampil. Aksi pindah keluarga
     * memuat ketiga varian kalimatnya (dikeluarkan/dimasukkan/
     * dipindahkan) karena variannya ditentukan isi perubahan.
     */
    private function frasaCari(string $aksi): string
    {
        $frasa = $aksi === 'penduduk_pindah_keluarga'
            ? 'penduduk keluarga'
            : $this->frasaKhusus($aksi, null, fn (): ?string => null)
                ?? $this->frasaUmum($aksi);

        return $frasa.' '.$this->labelModul($this->modulDariAksi($aksi));
    }

    /** Modul dari awalan aksi, mis. penduduk_diubah -> penduduk. */
    private function modulDariAksi(string $aksi): string
    {
        // Aksi lama memakai titik (Backup.buat), baru garis bawah.
        $modul = strtolower(preg_split('/[._]/', $aksi)[0]);

        return match ($modul) {
            'dusun', 'rw', 'rt' => 'wilayah',
            'artikel', 'galeri', 'agenda', 'pengumuman', 'sambutan',
            'kategori' => 'konten',
            'jenis' => 'surat',
            default => $modul,
        };
    }

    private function labelModul(string $modul): string
    {
        return match ($modul) {
            'penduduk' => 'Penduduk',
            'keluarga' => 'Keluarga',
            'perangkat' => 'Perangkat Desa',
            'surat' => 'Layanan Surat',
            'konten' => 'Konten Website',
            'pengaduan' => 'Pengaduan Warga',
            'pengaturan' => 'Pengaturan Desa',
            'akun' => 'Akun Pengguna',
            'wilayah' => 'Wilayah',
            'backup' => 'Backup & Restore',
            'inventaris' => 'Inventaris Aset',
            'restore' => 'Backup & Restore',
            'update' => 'Update Aplikasi',
            default => ucwords(str_replace('_', ' ', $modul)),
        };
    }

    /**
     * Kalimat ringkas bahasa manusia, mis. "Andrew mengembalikan
     * Genset Balai Desa". Tanpa nama model, kolom teknis, atau
     * pengulangan tindakan dan modul.
     */
    private function ringkasan(AuditLog $log): string
    {
        $siapa = $this->namaPengguna($log);
        $objek = $this->namaObjek($log);
        $perubahan = is_array($log->perubahan) ? $log->perubahan : [];
        $nilaiBaru = fn (string $kunci): ?string => isset($perubahan[$kunci]) && is_array($perubahan[$kunci])
            && is_string($perubahan[$kunci][1] ?? null)
                ? $perubahan[$kunci][1] : null;

        $khusus = $this->frasaKhusus(
            $log->aksi, $objek, $nilaiBaru, $perubahan);
        if ($khusus !== null) {
            return "{$siapa} {$khusus}";
        }

        return $objek !== null
            ? "{$siapa} {$this->kataKerjaUmum($log->aksi)} {$objek}"
            : "{$siapa} {$this->frasaUmum($log->aksi)}";
    }

    /**
     * Frasa khusus per aksi; null bila aksi mengikuti pola umum.
     * Dipakai kalimat tampil dan pencarian agar keduanya sama.
     *
     * @param  \Closure(string): ?string  $nilaiBaru
     * @param  array<string, mixed>  $perubahan
     */
    private function frasaKhusus(
        string $aksi,
        ?string $objek,
        \Closure $nilaiBaru,
        array $perubahan = [],
    ): ?string {
        return match ($aksi) {
            'inventaris_dipinjamkan' => 'meminjamkan '.($objek ?? 'aset')
                .($nilaiBaru('nama_peminjam')
                    ? ' kepada '.$nilaiBaru('nama_peminjam') : ''),
            'inventaris_dikembalikan' => 'mengembalikan '.($objek ?? 'aset'),
            'inventaris_dihapuskan' => 'menghapuskan '.($objek ?? 'aset'),
            'inventaris_dipulihkan' => 'memulihkan '.($objek ?? 'aset').' ke daftar aktif',
            'inventaris_dihapus_permanen' => 'menghapus permanen '.($objek ?? 'aset'),
            'inventaris_diekspor' => 'mengekspor daftar inventaris',
            'inventaris_dicetak' => 'mencetak laporan inventaris',
            'backup.buat' => 'membuat backup',
            'backup.unduh' => 'mengunduh berkas backup',
            'backup.hapus' => 'menghapus berkas backup',
            'backup.pulihkan', 'backup.restore' => 'memulihkan backup',
            'update.terpasang' => 'memasang update aplikasi',
            // Percobaan gagal beda kalimat dari yang berhasil.
            'update.gagal' => 'gagal memasang update aplikasi',
            'pengaturan_desa_diubah' => 'mengubah pengaturan desa',
            'sambutan_diubah' => 'mengubah sambutan kepala desa',
            'pengaduan_status_diubah' => 'mengubah status pengaduan'.($objek ? " {$objek}" : ''),
            'pengaduan_catatan_diubah' => 'menambah catatan pengaduan'.($objek ? " {$objek}" : ''),
            'penduduk_pindah_keluarga' => $this->frasaPindahKeluarga(
                $objek, $perubahan),
            'penduduk_diimport' => 'mengimpor data penduduk',
            'penduduk_import_diunggah' => 'mengunggah berkas import penduduk',
            'penduduk_import_dibatalkan' => 'membatalkan import penduduk',
            'penduduk_import_gagal' => 'import penduduknya gagal',
            'penduduk_diekspor' => 'mengekspor data penduduk',
            'penduduk_dicetak' => 'mencetak daftar penduduk',
            'keluarga_dicetak' => 'mencetak daftar keluarga',
            'perangkat_dicetak' => 'mencetak daftar perangkat desa',
            'pengaduan_dicetak' => 'mencetak daftar pengaduan',
            'peristiwa_dicatat' => 'mencatat peristiwa penduduk'
                .($objek ? " {$objek}" : ''),
            'peristiwa_dikoreksi' => 'mengoreksi peristiwa penduduk'
                .($objek ? " {$objek}" : ''),
            'peristiwa_disesuaikan' => 'menyesuaikan peristiwa penduduk'
                .($objek ? " {$objek}" : ''),
            'surat_diterbitkan' => 'menerbitkan surat'.($objek ? " {$objek}" : ''),
            'surat_dibatalkan' => 'membatalkan surat'.($objek ? " {$objek}" : ''),
            'surat_diekspor' => 'mengekspor arsip surat',
            'pemulihan_admin' => 'memulihkan akun admin',
            default => null,
        };
    }

    /**
     * Anggota dikeluarkan dari keluarga bukan dipindahkan ke
     * keluarga lain: varian kalimat mengikuti keluarga_id lama
     * dan baru yang tercatat.
     *
     * @param  array<string, mixed>  $perubahan
     */
    private function frasaPindahKeluarga(?string $objek, array $perubahan): string
    {
        $nama = $objek ?? 'penduduk';
        $keluarga = $perubahan['keluarga_id'] ?? null;
        $dari = is_array($keluarga) ? ($keluarga[0] ?? null) : null;
        $ke = is_array($keluarga) ? ($keluarga[1] ?? null) : null;

        return match (true) {
            $dari !== null && $ke === null => "mengeluarkan {$nama} dari keluarga",
            $dari === null && $ke !== null => "memasukkan {$nama} ke keluarga",
            default => "memindahkan {$nama} ke keluarga lain",
        };
    }

    /** Pola umum <benda>_<kerja>: penduduk_dibuat, artikel_diubah. */
    private function kataKerjaUmum(string $aksi): string
    {
        $bagian = explode('_', $aksi);
        $kerja = array_pop($bagian);

        return match ($kerja) {
            'dibuat' => 'menambah',
            'diubah' => 'mengubah',
            'dihapus' => 'menghapus',
            'dilihat' => 'melihat',
            'diaktifkan' => 'mengaktifkan',
            'dinonaktifkan' => 'menonaktifkan',
            default => str_replace('_', ' ', $aksi),
        };
    }

    private function frasaUmum(string $aksi): string
    {
        $bagian = explode('_', $aksi);
        array_pop($bagian);
        $benda = implode('_', $bagian);
        $namaBenda = match ($benda) {
            'penduduk' => 'data penduduk',
            'keluarga' => 'data keluarga',
            'perangkat' => 'perangkat desa',
            'jenis_surat' => 'jenis surat',
            'kategori_artikel' => 'kategori artikel',
            'kategori' => 'kategori',
            'inventaris' => 'aset',
            'akun' => 'akun pengguna',
            'dusun' => 'dusun',
            'rw' => 'RW',
            'rt' => 'RT',
            default => str_replace('_', ' ', $benda),
        };

        return "{$this->kataKerjaUmum($aksi)} {$namaBenda}";
    }

    private function namaPengguna(AuditLog $log): string
    {
        $peta = &$this->petaPengguna;
        $kunci = $log->user_id ?? $log->username ?? '-';
        if (! array_key_exists($kunci, $peta)) {
            $pengguna = $log->user_id !== null
                ? User::query()->find($log->user_id)
                : User::query()->where('username', $log->username)->first();
            $nama = $pengguna?->name;
            $peta[$kunci] = is_string($nama) && trim($nama) !== ''
                ? trim($nama)
                : ucfirst((string) ($log->username ?? 'Pengguna'));
        }

        return $peta[$kunci];
    }

    /**
     * Nama manusiawi objek dari catatan perubahan atau modelnya;
     * null bila tidak dikenal (kalimat memakai nama bendanya).
     */
    private function namaObjek(AuditLog $log): ?string
    {
        $perubahan = is_array($log->perubahan) ? $log->perubahan : [];
        foreach (['nama', 'judul'] as $kunci) {
            $nilai = $perubahan[$kunci] ?? null;
            if (is_array($nilai)) {
                foreach ([$nilai[1] ?? null, $nilai[0] ?? null] as $calon) {
                    if (is_string($calon) && trim($calon) !== ''
                        && $calon !== '[terisi]') {
                        return trim($calon);
                    }
                }
            }
        }
        $kelas = $log->model_type;
        if (is_string($kelas) && $log->model_id !== null
            && str_starts_with($kelas, 'App\\Models\\')
            && class_exists($kelas)) {
            try {
                $kueri = $kelas::query();
                if (method_exists($kelas, 'bootSoftDeletes')) {
                    $kueri->withTrashed();
                }
                $model = $kueri->find($log->model_id);
                foreach (['nama', 'judul'] as $atribut) {
                    $nilai = $model?->getAttribute($atribut);
                    if (is_string($nilai) && trim($nilai) !== '') {
                        return trim($nilai);
                    }
                }
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    /**
     * Label bidang detail dalam bahasa manusia; nilai lama-baru
     * tetap apa adanya (sudah disamarkan).
     *
     * @param  array<string, mixed>  $perubahan
     * @return array<string, mixed>
     */
    private function labelBidang(array $perubahan): array
    {
        $hasil = [];
        foreach ($perubahan as $kunci => $nilai) {
            $label = match ((string) $kunci) {
                'nama_peminjam' => 'Nama peminjam',
                'jumlah_dipinjam' => 'Jumlah dipinjam',
                'tanggal_pinjam' => 'Tanggal pinjam',
                'tanggal_rencana_kembali' => 'Rencana kembali',
                'tanggal_kembali' => 'Tanggal kembali',
                'kondisi_kembali' => 'Kondisi saat kembali',
                'alasan_penghapusan' => 'Alasan penghapusan',
                'tanggal_penghapusan' => 'Tanggal penghapusan',
                'kode' => 'Kode aset',
                'peminjaman_id' => 'Nomor peminjaman',
                default => ucfirst(str_replace('_', ' ', (string) $kunci)),
            };
            $hasil[$label] = $nilai;
        }

        return $hasil;
    }

    private function labelAksi(string $aksi): string
    {
        return ucwords(str_replace('_', ' ', $aksi));
    }

    private function labelData(AuditLog $log): string
    {
        if ($log->model_type === null) {
            return '-';
        }
        $nama = class_basename($log->model_type);

        return $log->model_id !== null ? "{$nama} #{$log->model_id}" : $nama;
    }

    /**
     * Peta modul -> daftar aksi yang benar-benar pernah tercatat.
     *
     * @return array<string, list<string>>
     */
    private function petaModul(): array
    {
        if ($this->petaModulCache === null) {
            $peta = [];
            foreach ($this->daftarAksi() as $aksi) {
                $peta[$this->modulDariAksi($aksi)][] = $aksi;
            }
            $this->petaModulCache = $peta;
        }

        return $this->petaModulCache;
    }

    /** @return list<array{nilai: string, label: string}> */
    private function daftarModul(): array
    {
        return collect(array_keys($this->petaModul()))
            ->sort()
            ->map(fn (string $modul): array => [
                'nilai' => $modul,
                'label' => $this->labelModul($modul),
            ])
            ->values()
            ->all();
    }

    /**
     * Samarkan nilai kunci sensitif di tingkat mana pun.
     *
     * @param  array<string, mixed>  $perubahan
     * @return array<string, mixed>
     */
    private function samarkan(array $perubahan): array
    {
        foreach ($perubahan as $kunci => $nilai) {
            if (is_string($kunci)
                && preg_match(self::KUNCI_SENSITIF, $kunci) === 1) {
                $perubahan[$kunci] = '[disamarkan]';
            } elseif (is_array($nilai)) {
                $perubahan[$kunci] = $this->samarkan($nilai);
            }
        }

        return $perubahan;
    }
}
