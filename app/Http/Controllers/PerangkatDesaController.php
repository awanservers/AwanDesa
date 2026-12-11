<?php

namespace App\Http\Controllers;

use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\PerangkatDesa;
use App\Models\User;
use App\Support\Audit;
use App\Support\CariNomor;
use App\Support\CetakDaftar;
use App\Support\FotoPenduduk;
use App\Support\PathFoto;
use App\Support\PelanggaranUnik;
use App\Support\PolaCari;
use App\Support\RenderSurat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Perangkat desa. Izin perangkat.* dicek per aksi pada rute; jabatan
 * dapat disesuaikan, jabatan tunggal hanya satu yang aktif, riwayat
 * nonaktif tetap tersimpan, tautan penduduk dan akun opsional, foto di
 * disk privat, dan semua mutasi atomik bersama auditnya dengan kunci
 * optimistis versi.
 */
class PerangkatDesaController extends Controller
{
    private const KOLOM = [
        'jabatan', 'jabatan_tunggal', 'nama', 'mulai', 'selesai',
        'status', 'urutan', 'penduduk_id', 'user_id',
    ];

    public function index(Request $request): Response
    {
        $filter = $this->filter($request);
        $user = $request->user();
        $dapatKelola = $user->can('perangkat.tambah') || $user->can('perangkat.ubah');

        return Inertia::render('Perangkat/Index', [
            'perangkat' => $this->kueriDaftar($filter)
                ->get()
                ->map(fn (PerangkatDesa $p): array => $this->baris($p))
                ->all(),
            'filter' => $filter,
            // Peringatan masa lewat dihitung dari semua data, bukan
            // hasil filter, agar tidak tersembunyi filter status.
            'jumlah_masa_lewat' => PerangkatDesa::query()
                ->masaJabatanLewat()->count(),
            'saran_jabatan' => PerangkatDesa::SARAN_JABATAN,
            // Daftar akun hanya untuk yang dapat menautkannya.
            'akun' => $dapatKelola
                ? User::query()->orderBy('name')
                    ->get(['id', 'name', 'username', 'aktif'])
                    ->map(fn (User $u): array => [
                        'id' => $u->id,
                        'name' => $u->name,
                        'username' => $u->username,
                        'aktif' => (bool) $u->aktif,
                    ])->all()
                : [],
            'izin' => [
                'tambah' => $user->can('perangkat.tambah'),
                'ubah' => $user->can('perangkat.ubah'),
                'hapus' => $user->can('perangkat.hapus'),
                // Menentukan placeholder pencarian penduduk jujur:
                // NIK lengkap hanya dicari pemegang izin ini.
                'penduduk_lihat' => $user->can('penduduk.lihat'),
            ],
        ]);
    }

    /**
     * Cetak daftar perangkat hasil filter yang sama dengan daftar:
     * kop desa, kertas terang A4/F4.
     */
    public function cetak(Request $request): Response
    {
        $filter = $this->filter($request);
        $perangkat = $this->kueriDaftar($filter)->get();
        CetakDaftar::audit($request, 'perangkat_dicetak', $perangkat->count(), $filter);

        $saring = [];
        if ($filter['q'] !== '') {
            $saring[] = 'Kata cari: '.$filter['q'];
        }
        if ($filter['status'] !== '') {
            $saring[] = 'Status: '.ucfirst($filter['status']);
        }

        return CetakDaftar::halaman([
            'judul' => 'Daftar Perangkat Desa',
            'kembali_href' => '/admin/perangkat',
            'kembali_label' => 'Kembali ke daftar perangkat',
            'orientasi' => 'tegak',
            'saring' => $saring,
            'keterangan_jumlah' => $perangkat->count().' perangkat',
            'kolom' => [
                ['kunci' => 'jabatan', 'label' => 'Jabatan'],
                ['kunci' => 'nama', 'label' => 'Nama'],
                ['kunci' => 'masa_tugas', 'label' => 'Masa Tugas'],
                ['kunci' => 'status', 'label' => 'Status'],
            ],
            'baris' => $perangkat->map(fn (PerangkatDesa $p): array => [
                'jabatan' => $p->jabatan,
                'nama' => $p->nama,
                'masa_tugas' => ($p->mulai === null ? '-'
                        : RenderSurat::formatTanggalIndonesia($p->mulai))
                    .' – '.($p->selesai === null ? 'sekarang'
                        : RenderSurat::formatTanggalIndonesia($p->selesai)),
                'status' => ucfirst($p->status)
                    .($p->masaJabatanLewat() ? ' (masa jabatan lewat)' : ''),
            ])->all(),
        ]);
    }

    /** @return array{q: string, status: string} */
    private function filter(Request $request): array
    {
        return [
            'q' => trim(CariNomor::teks($request->query('q'))),
            'status' => in_array($request->query('status'), PerangkatDesa::STATUS, true)
                ? (string) $request->query('status') : '',
        ];
    }

    /**
     * @param  array{q: string, status: string}  $filter
     * @return Builder<PerangkatDesa>
     */
    private function kueriDaftar(array $filter): Builder
    {
        $query = PerangkatDesa::query()
            ->with(['penduduk:id,nama', 'user:id,name,username']);
        if ($filter['status'] !== '') {
            $query->where('status', $filter['status']);
        }
        if ($filter['q'] !== '') {
            $cari = $filter['q'];
            $query->where(function (Builder $sub) use ($cari): void {
                PolaCari::cocok($sub, 'nama', $cari);
                PolaCari::cocok($sub, 'jabatan', $cari, 'or');
            });
        }

        return $query
            ->orderByRaw("CASE WHEN status = 'aktif' THEN 0 ELSE 1 END")
            ->orderBy('urutan')->orderBy('jabatan')->orderBy('nama');
    }

    /**
     * Autocomplete penduduk aktif untuk tautan opsional. NIK tersamar
     * dan pencarian NIK persis 16 digit hanya untuk pemegang izin
     * penduduk.lihat; tanpa izin itu pencarian hanya berdasarkan
     * nama dan NIK tidak ditampilkan.
     */
    public function cariPenduduk(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()->can('perangkat.tambah')
                || $request->user()->can('perangkat.ubah'),
            403,
        );
        $bolehNik = $request->user()->can('penduduk.lihat');
        // q dari badan POST agar NIK lengkap tidak masuk URL.
        $q = trim(CariNomor::teks($request->input('q')));
        $query = Penduduk::query()->aktif();
        if ($q !== '') {
            $cari = $q;
            $nikPersis = $bolehNik && preg_match('/^\d{16}$/', $q) === 1;
            $query->where(function (Builder $sub) use ($cari, $q, $nikPersis): void {
                PolaCari::cocok($sub, 'nama', $cari);
                if ($nikPersis) {
                    $sub->orWhere('nik', $q);
                }
            });
        }

        return response()->json(
            $query->orderBy('nama')->limit(20)
                ->get(['id', 'nama', 'nik'])
                ->map(fn (Penduduk $p): array => [
                    'id' => $p->id,
                    'nama' => $p->nama,
                    'nik_masked' => $bolehNik ? $p->nikMasked() : null,
                ])->all(),
        );
    }

    /** Sajikan foto dari disk privat; izin perangkat.lihat di rute. */
    public function foto(PerangkatDesa $perangkat): BinaryFileResponse|StreamedResponse
    {
        if (! PathFoto::sah($perangkat->foto, 'perangkat/foto/')
            || ! FotoPenduduk::pastikanPrivat($perangkat->foto)) {
            abort(404);
        }

        return Storage::disk('privat')->response($perangkat->foto);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validasi($request->only(self::KOLOM));
        $foto = $this->simpanFoto($request);

        try {
            $perangkat = DB::transaction(function () use ($request, $data, $foto): PerangkatDesa {
                $this->kunciJabatan([
                    PerangkatDesa::normalisasi($data['jabatan']),
                ]);
                $this->pastikanTautanLayak($data);
                $this->pastikanTidakBentrok($data, null);
                $perangkat = PerangkatDesa::create([
                    ...$data, 'foto' => $foto, 'versi' => 1,
                ]);
                Audit::catat($request->user(), 'perangkat_dibuat', $perangkat,
                    $this->perubahanAudit([], $perangkat));
                $this->sinkronNamaKepalaDesa(
                    $request->user(),
                    $perangkat->status === 'aktif'
                        && $perangkat->jabatan_normalisasi === 'kepala desa',
                );

                return $perangkat;
            }, 3);
        } catch (QueryException $e) {
            FotoPenduduk::hapus($foto);
            throw $this->terjemahkanQuery($e);
        } catch (\Throwable $e) {
            FotoPenduduk::hapus($foto);
            throw $e;
        }

        return redirect()->route('perangkat.index')
            ->with('status', "Perangkat {$perangkat->nama} berhasil ditambahkan.");
    }

    public function update(Request $request, PerangkatDesa $perangkat): RedirectResponse
    {
        $versi = $request->validate([
            'versi' => ['required', 'integer'],
        ], ['versi.required' => 'Versi data wajib disertakan.'])['versi'];

        $fotoBaru = $this->simpanFoto($request);
        try {
            DB::transaction(function () use ($request, $perangkat, $versi, $fotoBaru): void {
                $terkunci = PerangkatDesa::query()->whereKey($perangkat->getKey())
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
                $gabungan['mulai'] = $request->has('mulai')
                    ? $request->input('mulai')
                    : $terkunci->mulai?->format('Y-m-d');
                $gabungan['selesai'] = $request->has('selesai')
                    ? $request->input('selesai')
                    : $terkunci->selesai?->format('Y-m-d');
                $data = $this->validasi($gabungan);

                $sebelum = clone $terkunci;
                // Kunci registri jabatan lama dan baru (urut nama agar
                // dua mutasi yang bertukar jabatan tidak deadlock).
                $this->kunciJabatan([
                    $terkunci->jabatan_normalisasi,
                    PerangkatDesa::normalisasi($data['jabatan']),
                ]);
                $this->pastikanTautanLayak($data);
                $this->pastikanTidakBentrok($data, $terkunci->id);

                $terkunci->fill($data);
                if ($fotoBaru !== null) {
                    $terkunci->foto = $fotoBaru;
                } elseif ($request->boolean('hapus_foto')) {
                    $terkunci->foto = null;
                }

                $perubahan = $this->perubahanAudit(
                    $this->ringkas($sebelum),
                    $terkunci,
                );
                // Simpan tanpa perubahan tidak menaikkan versi dan
                // tidak menulis audit.
                if ($perubahan !== []) {
                    $terkunci->versi = $terkunci->versi + 1;
                    $terkunci->save();
                    Audit::catat($request->user(), 'perangkat_diubah', $terkunci, $perubahan);
                }
                $this->sinkronNamaKepalaDesa(
                    $request->user(),
                    ($sebelum->status === 'aktif'
                        && $sebelum->jabatan_normalisasi === 'kepala desa')
                        || ($terkunci->status === 'aktif'
                            && $terkunci->jabatan_normalisasi === 'kepala desa'),
                );
                if (($fotoBaru !== null || $request->boolean('hapus_foto'))
                    && $sebelum->foto !== null) {
                    $fotoLama = $sebelum->foto;
                    DB::afterCommit(fn () => FotoPenduduk::hapus($fotoLama));
                }
            }, 3);
        } catch (QueryException $e) {
            FotoPenduduk::hapus($fotoBaru);
            throw $this->terjemahkanQuery($e);
        } catch (\Throwable $e) {
            FotoPenduduk::hapus($fotoBaru);
            throw $e;
        }

        return redirect()->route('perangkat.index')
            ->with('status', 'Data perangkat berhasil diperbarui.');
    }

    public function destroy(Request $request, PerangkatDesa $perangkat): RedirectResponse
    {
        $valid = $request->validate([
            'alasan_hapus' => ['required', 'string', 'min:3', 'max:255'],
            'versi' => ['required', 'integer'],
        ], [
            'alasan_hapus.required' => 'Alasan penghapusan wajib diisi.',
            'alasan_hapus.min' => 'Alasan penghapusan minimal 3 karakter.',
            'versi.required' => 'Versi data wajib disertakan.',
        ]);
        $alasan = trim((string) $valid['alasan_hapus']);
        $versi = $valid['versi'];

        $nama = DB::transaction(function () use ($request, $perangkat, $alasan, $versi): string {
            $terkunci = PerangkatDesa::query()->whereKey($perangkat->getKey())
                ->lockForUpdate()->firstOrFail();
            if ((int) $versi !== $terkunci->versi) {
                throw ValidationException::withMessages([
                    'versi' => 'Data ini sudah diubah pengguna lain. Muat ulang halaman untuk melihat data terbaru.',
                ]);
            }
            $this->kunciJabatan([$terkunci->jabatan_normalisasi]);
            $adalahKepala = $terkunci->status === 'aktif'
                && $terkunci->jabatan_normalisasi === 'kepala desa';
            $fotoLama = $terkunci->foto;
            $terkunci->alasan_hapus = $alasan;
            $terkunci->foto = null;
            $terkunci->versi = $terkunci->versi + 1;
            $terkunci->save();
            $terkunci->delete();
            Audit::catat($request->user(), 'perangkat_dihapus', $terkunci, [
                'nama' => [$terkunci->nama, null],
                'jabatan' => [$terkunci->jabatan, null],
                'foto' => [self::penandaFoto($fotoLama), null],
                'alasan_hapus' => [null, $alasan],
            ]);
            $this->sinkronNamaKepalaDesa($request->user(), $adalahKepala);
            if ($fotoLama !== null) {
                // Berkas foto dibersihkan setelah hapus lunak commit.
                DB::afterCommit(fn () => FotoPenduduk::hapus($fotoLama));
            }

            return $terkunci->nama;
        }, 3);

        return redirect()->route('perangkat.index')
            ->with('status', "Perangkat {$nama} berhasil dihapus.");
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function validasi(array $input): array
    {
        $validated = Validator::make($input, [
            'jabatan' => ['required', 'string', 'max:100'],
            'jabatan_tunggal' => ['nullable', 'boolean'],
            'nama' => ['required', 'string', 'max:100'],
            'mulai' => ['required', 'date'],
            'selesai' => ['nullable', 'date', 'after_or_equal:mulai'],
            'status' => ['nullable', Rule::in(PerangkatDesa::STATUS)],
            'urutan' => ['nullable', 'integer', 'min:0', 'max:999'],
            'penduduk_id' => ['nullable', 'integer', 'exists:penduduk,id'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
        ], [
            'jabatan.required' => 'Jabatan wajib diisi.',
            'jabatan.max' => 'Jabatan maksimal 100 karakter.',
            'nama.required' => 'Nama wajib diisi.',
            'nama.max' => 'Nama maksimal 100 karakter.',
            'mulai.required' => 'Tanggal mulai masa jabatan wajib diisi.',
            'mulai.date' => 'Tanggal mulai masa jabatan tidak valid.',
            'selesai.date' => 'Tanggal selesai masa jabatan tidak valid.',
            'selesai.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
            'status.in' => 'Status harus aktif atau nonaktif.',
            'urutan.integer' => 'Urutan tampil harus berupa angka.',
            'penduduk_id.exists' => 'Penduduk yang dipilih tidak ditemukan.',
            'user_id.exists' => 'Akun yang dipilih tidak ditemukan.',
        ])->validate();

        $jabatan = PerangkatDesa::rapikan((string) $validated['jabatan']);
        $nama = PerangkatDesa::rapikan((string) $validated['nama']);
        if ($jabatan === '') {
            throw ValidationException::withMessages(['jabatan' => 'Jabatan wajib diisi.']);
        }
        if ($nama === '') {
            throw ValidationException::withMessages(['nama' => 'Nama wajib diisi.']);
        }

        $tunggal = array_key_exists('jabatan_tunggal', $validated)
            && $validated['jabatan_tunggal'] !== null
            ? (bool) $validated['jabatan_tunggal']
            : true;
        if (in_array(PerangkatDesa::normalisasi($jabatan), PerangkatDesa::JABATAN_TUNGGAL_WAJIB, true)) {
            $tunggal = true;
        }

        return [
            'jabatan' => $jabatan,
            'jabatan_tunggal' => $tunggal,
            'nama' => $nama,
            'mulai' => $validated['mulai'],
            'selesai' => $validated['selesai'] ?? null,
            'status' => $validated['status'] ?? 'aktif',
            'urutan' => (int) ($validated['urutan'] ?? 0),
            'penduduk_id' => isset($validated['penduduk_id'])
                ? (int) $validated['penduduk_id'] : null,
            'user_id' => isset($validated['user_id'])
                ? (int) $validated['user_id'] : null,
        ];
    }

    /**
     * Tautan diperiksa ulang di dalam transaksi dengan baris terkunci:
     * perangkat aktif hanya tertaut ke penduduk aktif dan akun aktif.
     * Riwayat nonaktif boleh menunjuk penduduk atau akun yang sudah
     * tidak aktif, karena itu keadaan masa lalunya.
     *
     * @param  array<string, mixed>  $data
     */
    private function pastikanTautanLayak(array $data): void
    {
        if ($data['penduduk_id'] !== null) {
            $penduduk = Penduduk::query()->whereKey($data['penduduk_id'])
                ->lockForUpdate()->first();
            if ($penduduk === null) {
                throw ValidationException::withMessages([
                    'penduduk_id' => 'Penduduk yang dipilih sudah tidak ada. Muat ulang halaman lalu coba lagi.',
                ]);
            }
            if ($data['status'] === 'aktif' && $penduduk->status_aktif !== 'aktif') {
                throw ValidationException::withMessages([
                    'penduduk_id' => 'Penduduk yang dipilih sudah tidak aktif. Lepaskan tautan atau pilih penduduk lain.',
                ]);
            }
        }
        if ($data['user_id'] !== null) {
            $akun = User::query()->whereKey($data['user_id'])
                ->lockForUpdate()->first();
            if ($akun === null) {
                throw ValidationException::withMessages([
                    'user_id' => 'Akun yang dipilih sudah tidak ada. Muat ulang halaman lalu coba lagi.',
                ]);
            }
            if ($data['status'] === 'aktif' && ! $akun->aktif) {
                throw ValidationException::withMessages([
                    'user_id' => 'Akun yang dipilih sudah nonaktif. Aktifkan akunnya atau lepaskan tautan.',
                ]);
            }
        }
    }

    /**
     * Jabatan tunggal aktif tidak boleh ganda: bentrok bila jabatan
     * sama sedang aktif dan salah satu pihaknya tunggal. Satu akun
     * juga hanya untuk satu perangkat aktif.
     *
     * @param  array<string, mixed>  $data
     */
    private function pastikanTidakBentrok(array $data, ?int $abaikanId): void
    {
        if ($data['status'] !== 'aktif') {
            return;
        }

        $query = PerangkatDesa::query()->aktif()
            ->where('jabatan_normalisasi', PerangkatDesa::normalisasi($data['jabatan']))
            ->when($abaikanId !== null, fn (Builder $q) => $q->whereKeyNot($abaikanId));
        if (! $data['jabatan_tunggal']) {
            $query->where('jabatan_tunggal', true);
        }
        $pemegang = $query->lockForUpdate()->first();
        if ($pemegang !== null) {
            throw ValidationException::withMessages([
                'jabatan' => $pemegang->masaJabatanLewat()
                    ? "Jabatan {$data['jabatan']} masih tercatat atas nama {$pemegang->nama} yang masa jabatannya sudah lewat. Perpanjang masa jabatan orang yang sama lewat Ubah, atau nonaktifkan data itu terlebih dahulu sebelum mencatat penggantinya."
                    : "Jabatan {$data['jabatan']} sudah dipegang perangkat aktif lain. Nonaktifkan pemegang sebelumnya terlebih dahulu, atau tandai jabatan ini boleh dipegang banyak orang bila memang begitu.",
            ]);
        }

        if ($data['user_id'] !== null) {
            $akunDipakai = PerangkatDesa::query()->aktif()
                ->where('user_id', $data['user_id'])
                ->when($abaikanId !== null, fn (Builder $q) => $q->whereKeyNot($abaikanId))
                ->lockForUpdate()->exists();
            if ($akunDipakai) {
                throw ValidationException::withMessages([
                    'user_id' => 'Akun tersebut sudah tertaut ke perangkat aktif lain.',
                ]);
            }
        }
    }

    /**
     * Serialisasi mutasi per jabatan ternormalisasi lewat registri
     * kunci: baris jabatan dibuat bila belum ada lalu dikunci
     * FOR UPDATE sampai transaksi selesai. Ini menutup race asimetris
     * jabatan tunggal melawan boleh-banyak, yang tidak tertangkap
     * indeks unik jabatan_aktif_unik karena baris boleh-banyak
     * bernilai NULL di kolom itu. Urutan kunci selalu urut nama.
     *
     * @param  list<string>  $normalisasi
     */
    private function kunciJabatan(array $normalisasi): void
    {
        $daftar = array_values(array_unique($normalisasi));
        sort($daftar);
        foreach ($daftar as $jabatan) {
            DB::table('jabatan_perangkat_kunci')->insertOrIgnore([
                'jabatan_normalisasi' => $jabatan,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('jabatan_perangkat_kunci')
                ->where('jabatan_normalisasi', $jabatan)
                ->lockForUpdate()
                ->first();
        }
    }

    /**
     * Nama penandatangan pada pengaturan desa mengikuti kepala desa
     * aktif, hanya bila mutasi ini menyangkut jabatan kepala desa
     * agar nama isian manual tidak terhapus mutasi perangkat lain.
     * Baris pengaturan dibuat bila belum ada.
     */
    private function sinkronNamaKepalaDesa(User $actor, bool $terlibatKepala): void
    {
        if (! $terlibatKepala) {
            return;
        }
        PengaturanDesa::current();
        $pengaturan = PengaturanDesa::query()->lockForUpdate()->firstOrFail();
        // Kepala tercatat aktif yang masa jabatannya lewat tetap
        // menjaga nama di pengaturan/kop; nama baru terhapus bila
        // kepala dinonaktifkan atau dihapus, bukan karena tanggal
        // selesai terlewati.
        $nama = PerangkatDesa::kepalaDesaTercatatAktif()?->nama;
        if ($pengaturan->nama_kepala_desa === $nama) {
            return;
        }
        $lama = $pengaturan->nama_kepala_desa;
        $pengaturan->forceFill([
            'nama_kepala_desa' => $nama,
            'versi' => (int) $pengaturan->versi + 1,
        ])->save();
        Audit::catat($actor, 'pengaturan_desa_diubah', $pengaturan, [
            'nama_kepala_desa' => [$lama, $nama],
        ]);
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
            'foto.mimes' => 'Foto harus berformat JPG, PNG, atau WebP.',
            'foto.max' => 'Foto maksimal 2 MB.',
        ]);

        return FotoPenduduk::simpan($request->file('foto'), 'perangkat/foto');
    }

    /** Terjemahkan tabrakan database menjadi galat kolom yang tepat. */
    private function terjemahkanQuery(QueryException $e): ValidationException
    {
        if (PelanggaranUnik::adalah($e)) {
            if (str_contains(strtolower($e->getMessage()), 'akun_aktif')) {
                return ValidationException::withMessages([
                    'user_id' => 'Akun tersebut sudah tertaut ke perangkat aktif lain.',
                ]);
            }

            return ValidationException::withMessages([
                'jabatan' => 'Jabatan tersebut sudah dipegang perangkat aktif lain. Muat ulang halaman untuk melihat data terbaru.',
            ]);
        }
        if ((string) $e->getCode() === '23000') {
            return ValidationException::withMessages([
                'perangkat' => 'Data tautan sudah tidak ada. Muat ulang halaman lalu coba lagi.',
            ]);
        }
        throw $e;
    }

    /** @return array<string, mixed> */
    private function baris(PerangkatDesa $p): array
    {
        return [
            'id' => $p->id,
            'jabatan' => $p->jabatan,
            'jabatan_tunggal' => (bool) $p->jabatan_tunggal,
            'nama' => $p->nama,
            'mulai' => $p->mulai?->format('Y-m-d'),
            'selesai' => $p->selesai?->format('Y-m-d'),
            'status' => $p->status,
            'masa_lewat' => $p->masaJabatanLewat(),
            'urutan' => $p->urutan,
            'penduduk' => $p->penduduk === null ? null : [
                'id' => $p->penduduk->id,
                'nama' => $p->penduduk->nama,
            ],
            'akun' => $p->user === null ? null : [
                'id' => $p->user->id,
                'name' => $p->user->name,
                'username' => $p->user->username,
            ],
            'foto_url' => PathFoto::sah($p->foto, 'perangkat/foto/')
                ? route('perangkat.foto', $p->id) : null,
            'versi' => $p->versi,
        ];
    }

    /**
     * Penanda foto untuk audit: hash pendek dari path, cukup untuk
     * membedakan foto lama dan baru tanpa membocorkan path berkas.
     */
    private static function penandaFoto(?string $foto): ?string
    {
        return $foto === null
            ? null
            : 'foto:'.substr(hash('sha256', $foto), 0, 16);
    }

    /**
     * Nilai ringkas untuk audit: tautan ditulis namanya, foto berupa
     * penanda hash tanpa path berkas.
     *
     * @return array<string, mixed>
     */
    private function ringkas(PerangkatDesa $p): array
    {
        return [
            'jabatan' => $p->jabatan,
            'jabatan_tunggal' => (bool) $p->jabatan_tunggal,
            'nama' => $p->nama,
            'mulai' => $p->mulai?->format('Y-m-d'),
            'selesai' => $p->selesai?->format('Y-m-d'),
            'status' => $p->status,
            'urutan' => $p->urutan,
            'penduduk' => $p->penduduk_id === null ? null
                : Penduduk::withTrashed()->whereKey($p->penduduk_id)->value('nama'),
            'akun' => $p->user_id === null ? null
                : User::whereKey($p->user_id)->value('username'),
            'foto' => self::penandaFoto($p->foto),
        ];
    }

    /**
     * @param  array<string, mixed>  $sebelum
     * @return array<string, array{mixed, mixed}>
     */
    private function perubahanAudit(array $sebelum, PerangkatDesa $sesudah): array
    {
        $perubahan = [];
        foreach ($this->ringkas($sesudah) as $kolom => $nilai) {
            $lama = $sebelum[$kolom] ?? null;
            if ($lama !== $nilai) {
                $perubahan[$kolom] = [$lama, $nilai];
            }
        }

        return $perubahan;
    }
}
