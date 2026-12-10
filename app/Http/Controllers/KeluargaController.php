<?php

namespace App\Http\Controllers;

use App\Models\Dusun;
use App\Models\Keluarga;
use App\Models\Penduduk;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;
use App\Support\Audit;
use App\Support\CetakDaftar;
use App\Support\OpsiWilayah;
use App\Support\PelanggaranUnik;
use App\Support\PolaCari;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Data keluarga. Nomor KK boleh kosong dan satu alamat boleh memuat
 * beberapa KK; kepala keluarga harus anggota aktif keluarga ini;
 * nomor KK tersamar di daftar, utuh hanya di detail berizin.
 */
class KeluargaController extends Controller
{
    private const KOLOM = [
        'nomor_kk', 'kepala_keluarga_id', 'alamat', 'dusun_id', 'rw_id',
        'rt_id', 'domisili_luar',
    ];

    public function index(Request $request): Response
    {
        $filter = $this->filter($request);
        $halaman = $this->kueriDaftar($filter)
            ->paginate(25)->withQueryString();
        $user = $request->user();

        return Inertia::render('Keluarga/Index', [
            'keluarga' => [
                'data' => collect($halaman->items())
                    ->map(fn (Keluarga $k): array => $this->barisDaftar($k))->all(),
                'links' => $halaman->linkCollection()->all(),
                'total' => $halaman->total(),
                'per_page' => $halaman->perPage(),
                'current_page' => $halaman->currentPage(),
                'last_page' => $halaman->lastPage(),
            ],
            'filter' => $filter,
            'wilayah' => OpsiWilayah::daftar(),
            'izin' => [
                'tambah' => $user->can('keluarga.tambah'),
                'ubah' => $user->can('keluarga.ubah'),
                'hapus' => $user->can('keluarga.hapus'),
            ],
        ]);
    }

    /**
     * Cetak daftar keluarga hasil filter yang sama dengan daftar:
     * kop desa, kertas terang A4/F4, nomor KK hanya tersamar.
     */
    public function cetak(Request $request): Response
    {
        $filter = $this->filter($request);
        $keluarga = $this->kueriDaftar($filter)->get();
        CetakDaftar::audit($request, 'keluarga_dicetak', $keluarga->count(), $filter);

        $saring = [];
        if ($filter['q'] !== '') {
            $saring[] = 'Kata cari: '.$filter['q'];
        }
        foreach ([
            ['dusun_id', Dusun::class, 'Dusun'],
            ['rw_id', Rw::class, 'RW'],
            ['rt_id', Rt::class, 'RT'],
        ] as [$kunci, $model, $label]) {
            if ($filter[$kunci] !== '' && ctype_digit($filter[$kunci])) {
                $nama = $model::query()->whereKey((int) $filter[$kunci])->value('nama');
                if ($nama !== null) {
                    $saring[] = $label.': '.$nama;
                }
            }
        }

        return CetakDaftar::halaman([
            'judul' => 'Daftar Keluarga',
            'kembali_href' => '/admin/keluarga',
            'kembali_label' => 'Kembali ke daftar keluarga',
            'orientasi' => 'mendatar',
            'saring' => $saring,
            'keterangan_jumlah' => $keluarga->count().' keluarga · '
                .$keluarga->sum('anggota_count').' anggota',
            'kolom' => [
                ['kunci' => 'kepala', 'label' => 'Kepala Keluarga'],
                ['kunci' => 'nomor_kk', 'label' => 'Nomor KK (tersamar)'],
                ['kunci' => 'anggota', 'label' => 'Anggota', 'rata' => 'tengah'],
                ['kunci' => 'alamat', 'label' => 'Alamat'],
                ['kunci' => 'wilayah', 'label' => 'Dusun / RW / RT'],
            ],
            'baris' => $keluarga->map(fn (Keluarga $k): array => [
                'kepala' => $k->kepalaKeluarga?->nama ?? 'Belum ada kepala keluarga',
                'nomor_kk' => Penduduk::samarkan($k->nomor_kk) ?? '-',
                'anggota' => (int) $k->anggota_count,
                'alamat' => $k->alamat ?: '-',
                'wilayah' => collect([$k->dusun?->nama, $k->rw?->nama, $k->rt?->nama])
                    ->filter()->implode(' / ') ?: '-',
            ])->all(),
        ]);
    }

    /** @return array{q: string, dusun_id: string, rw_id: string, rt_id: string} */
    private function filter(Request $request): array
    {
        return [
            'q' => trim((string) $request->query('q', '')),
            'dusun_id' => (string) $request->query('dusun_id', ''),
            'rw_id' => (string) $request->query('rw_id', ''),
            'rt_id' => (string) $request->query('rt_id', ''),
        ];
    }

    /**
     * @param  array{q: string, dusun_id: string, rw_id: string, rt_id: string}  $filter
     * @return Builder<Keluarga>
     */
    private function kueriDaftar(array $filter): Builder
    {
        $query = Keluarga::query()
            ->with(['kepalaKeluarga:id,nama', 'dusun', 'rw', 'rt'])
            ->withCount('anggota');
        if ($filter['q'] !== '') {
            // Alamat dan nama kepala boleh sebagian; nomor KK hanya
            // cocok persis 16 digit agar tidak menjadi oracle tebakan.
            $cari = $filter['q'];
            $kkPersis = preg_match('/^\d{16}$/', $filter['q']) === 1;
            $query->where(function (Builder $q) use ($cari, $filter, $kkPersis): void {
                PolaCari::cocok($q, 'alamat', $cari);
                $q->orWhereHas('kepalaKeluarga', fn (Builder $k) => PolaCari::cocok($k, 'nama', $cari));
                if ($kkPersis) {
                    $q->orWhere('nomor_kk', $filter['q']);
                }
            });
        }
        foreach (['dusun_id', 'rw_id', 'rt_id'] as $kolom) {
            if ($filter[$kolom] !== '' && ctype_digit($filter[$kolom])) {
                $query->where($kolom, (int) $filter[$kolom]);
            }
        }

        return $query->orderBy('id');
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Keluarga/Form', $this->propsForm(null, $request->user()));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validasi($request->all(), null);
        $anggotaIds = $this->validasiAnggota($request);
        $this->pastikanKepalaAnggota($data['kepala_keluarga_id'], $anggotaIds);

        try {
            $keluarga = DB::transaction(function () use ($request, $data, $anggotaIds): Keluarga {
                // Urutan kunci: penduduk (urut id), lalu keluarga.
                $terkunci = $this->kunciPenduduk($anggotaIds);
                $this->validasiUlangCalon($request->user(), $terkunci, $anggotaIds, null);
                $this->pastikanBukanKepalaLain(
                    $this->kunciKeluargaTerkait($anggotaIds, null), null,
                );
                $keluarga = Keluarga::create([
                    ...$data, 'kepala_keluarga_id' => null, 'versi' => 1,
                ]);
                $this->sinkronAnggota($request->user(), $keluarga, $anggotaIds, $terkunci);
                if ($data['kepala_keluarga_id'] !== null) {
                    $keluarga->update(['kepala_keluarga_id' => $data['kepala_keluarga_id']]);
                }
                Audit::catat($request->user(), 'keluarga_dibuat', $keluarga, [
                    ...$this->perubahanAudit([], $keluarga->getAttributes()),
                    'anggota_ids' => [[], $anggotaIds],
                ]);

                return $keluarga;
            }, 3);
        } catch (QueryException $e) {
            throw $this->terjemahkanUnik($e);
        }

        return redirect()->route('keluarga.index')
            ->with('status', 'Keluarga berhasil ditambahkan.');
    }

    public function show(Request $request, Keluarga $keluarga): Response
    {
        $keluarga->load([
            'kepalaKeluarga:id,nama', 'dusun', 'rw', 'rt',
            // Kepala keluarga selalu baris pertama, sisanya urut nama.
            'anggota' => fn ($q) => $q
                ->orderByRaw(
                    'CASE WHEN id = ? THEN 0 ELSE 1 END',
                    [$keluarga->kepala_keluarga_id ?? 0],
                )
                ->orderBy('nama')
                ->with('hubunganKeluarga:id,nama'),
        ]);
        Audit::catat($request->user(), 'keluarga_dilihat', $keluarga, []);
        // NIK tersamar hanya untuk pemegang penduduk.lihat, sama
        // seperti autocomplete; keluarga.lihat saja tidak cukup.
        $bolehNik = $request->user()->can('penduduk.lihat');

        return Inertia::render('Keluarga/Detail', [
            'keluarga' => [
                ...$this->barisDaftar($keluarga),
                'nomor_kk' => $keluarga->nomor_kk,
                'kepala_keluarga_id' => $keluarga->kepala_keluarga_id,
                'anggota' => $keluarga->anggota->map(fn (Penduduk $p): array => [
                    'id' => $p->id,
                    'nama' => $p->nama,
                    'nik_masked' => $bolehNik ? $p->nikMasked() : null,
                    'hubungan_keluarga' => $p->hubunganKeluarga?->nama,
                    'status_aktif' => $p->status_aktif,
                    'kepala' => $p->id === $keluarga->kepala_keluarga_id,
                ])->all(),
            ],
            'izin' => [
                'ubah' => $request->user()->can('keluarga.ubah'),
                'hapus' => $request->user()->can('keluarga.hapus'),
                'penduduk_lihat' => $bolehNik,
            ],
        ]);
    }

    public function edit(Request $request, Keluarga $keluarga): Response
    {
        Audit::catat($request->user(), 'keluarga_dilihat', $keluarga, []);

        return Inertia::render('Keluarga/Form', $this->propsForm($keluarga, $request->user()));
    }

    /**
     * Autocomplete calon anggota: penduduk aktif yang belum berkeluarga
     * atau anggota keluarga yang sedang diubah. Sama seperti perangkat
     * desa: NIK tersamar dan pencarian NIK persis 16 digit hanya untuk
     * pemegang penduduk.lihat; tanpa izin itu pencarian hanya nama
     * agar tidak menjadi oracle tebakan NIK. Maksimal 20 hasil.
     */
    public function cariAnggota(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()->can('keluarga.tambah')
                || $request->user()->can('keluarga.ubah'),
            403,
        );
        $bolehNik = $request->user()->can('penduduk.lihat');
        $q = trim((string) $request->query('q', ''));
        $keluargaId = $request->query('keluarga_id');
        $query = Penduduk::query()->where('status_aktif', 'aktif')
            ->where(function (Builder $sub) use ($keluargaId): void {
                $sub->whereNull('keluarga_id');
                if (is_numeric($keluargaId)) {
                    $sub->orWhere('keluarga_id', (int) $keluargaId);
                }
            });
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
                ->get(['id', 'nama', 'nik', 'keluarga_id'])
                ->map(fn (Penduduk $p): array => [
                    'id' => $p->id,
                    'nama' => $p->nama,
                    'nik_masked' => $bolehNik ? $p->nikMasked() : null,
                    'anggota' => $p->keluarga_id !== null,
                ])->all(),
        );
    }

    public function update(Request $request, Keluarga $keluarga): RedirectResponse
    {
        $versi = $request->validate([
            'versi' => ['required', 'integer'],
        ], ['versi.required' => 'Versi data wajib disertakan.'])['versi'];
        $adaAnggota = $request->has('anggota_ids');
        $anggotaIds = $adaAnggota ? $this->validasiAnggota($request) : null;

        try {
            DB::transaction(function () use ($request, $keluarga, $versi, $anggotaIds): void {
                // Urutan kunci konsisten di semua jalur: baris penduduk
                // (urut id) dahulu, lalu baris keluarga. Calon kunci
                // mencakup anggota sekarang, anggota terpilih, dan
                // kepala lama/baru.
                $anggotaSekarang = $keluarga->anggota()->pluck('id')
                    ->map(fn ($id): int => (int) $id)->all();
                $calonKunci = array_merge(
                    $anggotaSekarang,
                    $anggotaIds ?? [],
                    array_filter([
                        $keluarga->kepala_keluarga_id,
                        $request->input('kepala_keluarga_id'),
                    ], fn ($id): bool => is_numeric($id)),
                );
                $pendudukTerkunci = $this->kunciPenduduk(
                    array_map('intval', $calonKunci),
                );

                // Semua baris keluarga terkait (keluarga ini dan
                // keluarga yang kepalanya calon anggota baru) dikunci
                // sekaligus urut id, setelah penduduk dan sebelum
                // sinkron; tidak ada kunci baru di tengah sinkron.
                $ditambah = array_values(array_diff(
                    $anggotaIds ?? [], $anggotaSekarang,
                ));
                $keluargaTerkunci = $this->kunciKeluargaTerkait(
                    $ditambah, $keluarga->id,
                );
                $terkunci = $keluargaTerkunci->get($keluarga->id)
                    ?? Keluarga::query()->whereKey($keluarga->getKey())
                        ->lockForUpdate()->firstOrFail();
                if ((int) $versi !== $terkunci->versi) {
                    throw ValidationException::withMessages([
                        'versi' => 'Data ini sudah diubah pengguna lain. Muat ulang halaman untuk melihat data terbaru.',
                    ]);
                }
                $data = $this->validasi(array_merge(
                    $terkunci->only(self::KOLOM),
                    $request->only(self::KOLOM),
                ), $terkunci);

                $anggotaSebelum = $terkunci->anggota()->pluck('id')
                    ->map(fn ($id): int => (int) $id)->all();
                // Anggota berubah bersamaan sebelum kunci keluarga
                // didapat: tolak sebagai konflik, jangan mengeluarkan
                // penduduk yang barisnya tidak ikut terkunci.
                $sebelumUrut = $anggotaSebelum;
                $sekarangUrut = $anggotaSekarang;
                sort($sebelumUrut);
                sort($sekarangUrut);
                if ($sebelumUrut !== $sekarangUrut) {
                    throw ValidationException::withMessages([
                        'versi' => 'Data ini sudah diubah pengguna lain. Muat ulang halaman untuk melihat data terbaru.',
                    ]);
                }
                $anggotaAkhir = $anggotaIds ?? $anggotaSebelum;
                if ($anggotaIds !== null
                    && $data['kepala_keluarga_id'] !== null
                    && ! in_array($data['kepala_keluarga_id'], $anggotaIds, true)) {
                    throw ValidationException::withMessages([
                        'anggota_ids' => 'Kepala keluarga tidak boleh dikeluarkan dari anggota. Ganti kepala keluarga terlebih dahulu.',
                    ]);
                }
                $this->pastikanKepalaAnggota($data['kepala_keluarga_id'], $anggotaAkhir);
                // Validasi ulang setelah kunci hanya untuk daftar
                // anggota yang memang dikirim; ubah tanpa anggota_ids
                // tidak memaksa anggota lama tetap aktif.
                if ($anggotaIds !== null) {
                    $this->validasiUlangCalon(
                        $request->user(), $pendudukTerkunci, $anggotaIds,
                        $terkunci->id, $anggotaSebelum,
                    );
                    $this->pastikanBukanKepalaLain(
                        $keluargaTerkunci, $terkunci->id,
                    );
                }
                if ($data['kepala_keluarga_id'] !== null) {
                    $kepala = $pendudukTerkunci->get($data['kepala_keluarga_id']);
                    if ($kepala === null || $kepala->status_aktif !== 'aktif') {
                        throw ValidationException::withMessages([
                            'kepala_keluarga_id' => 'Kepala keluarga harus anggota aktif keluarga ini.',
                        ]);
                    }
                }

                $sebelum = $terkunci->getAttributes();
                if ($anggotaIds !== null) {
                    $this->sinkronAnggota(
                        $request->user(), $terkunci, $anggotaIds,
                        $pendudukTerkunci,
                    );
                }
                $terkunci->fill($data);
                if ($terkunci->kepala_keluarga_id !== null) {
                    // Kepala baru ditunjuk: tanda tanpa kepala selesai.
                    $terkunci->tanpa_kepala_sejak = null;
                }
                $terkunci->versi = $terkunci->versi + 1;
                $terkunci->save();

                $perubahan = $this->perubahanAudit($sebelum, $terkunci->getAttributes());
                if ($anggotaIds !== null && $anggotaSebelum !== $anggotaIds) {
                    $perubahan['anggota_ids'] = [$anggotaSebelum, $anggotaIds];
                }
                if ($perubahan !== []) {
                    Audit::catat($request->user(), 'keluarga_diubah', $terkunci, $perubahan);
                }
            }, 3);
        } catch (QueryException $e) {
            throw $this->terjemahkanUnik($e);
        }

        return redirect()->route('keluarga.index')
            ->with('status', 'Data keluarga berhasil diperbarui.');
    }

    public function destroy(Request $request, Keluarga $keluarga): RedirectResponse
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

        DB::transaction(function () use ($request, $keluarga, $alasan, $versi): void {
            $this->kunciPenduduk($keluarga->anggota()->pluck('id')
                ->map(fn ($id): int => (int) $id)->all());
            $terkunci = Keluarga::query()->whereKey($keluarga->getKey())
                ->lockForUpdate()->firstOrFail();
            if ($versi !== null && (int) $versi !== $terkunci->versi) {
                throw ValidationException::withMessages([
                    'versi' => 'Data ini sudah diubah pengguna lain. Muat ulang halaman untuk melihat data terbaru.',
                ]);
            }
            if ($terkunci->anggota()->exists()) {
                throw ValidationException::withMessages([
                    'keluarga' => 'Keluarga ini masih memiliki anggota. Pindahkan anggotanya terlebih dahulu.',
                ]);
            }
            $terkunci->alasan_hapus = $alasan;
            $terkunci->versi = $terkunci->versi + 1;
            $terkunci->save();
            $terkunci->delete();
            Audit::catat($request->user(), 'keluarga_dihapus', $terkunci, [
                'nomor_kk' => [Penduduk::samarkan($terkunci->nomor_kk), null],
                'alamat' => [$terkunci->alamat, null],
                'alasan_hapus' => [null, $alasan],
            ]);
        }, 3);

        return redirect()->route('keluarga.index')
            ->with('status', 'Data keluarga berhasil dihapus.');
    }

    /** @return array<string, mixed> */
    private function barisDaftar(Keluarga $k): array
    {
        return [
            'id' => $k->id,
            'nomor_kk_masked' => Penduduk::samarkan($k->nomor_kk),
            'kepala' => $k->kepalaKeluarga?->nama,
            'alamat' => $k->alamat,
            'jumlah_anggota' => $k->anggota_count ?? $k->anggota()->count(),
            'domisili_luar' => $k->domisili_luar,
            'dusun' => $k->dusun?->nama,
            'rw' => $k->rw?->nama,
            'rt' => $k->rt?->nama,
            'dusun_id' => $k->dusun_id,
            'rw_id' => $k->rw_id,
            'rt_id' => $k->rt_id,
            'tanpa_kepala_sejak' => $k->tanpa_kepala_sejak?->format('Y-m-d'),
            'versi' => $k->versi,
        ];
    }

    /** @return array<string, mixed> */
    private function propsForm(?Keluarga $keluarga, User $user): array
    {
        $anggota = $keluarga === null
            ? collect()
            : $keluarga->anggota()
                ->orderByRaw(
                    'CASE WHEN id = ? THEN 0 ELSE 1 END',
                    [$keluarga->kepala_keluarga_id ?? 0],
                )
                ->orderBy('nama')->get();
        $anggotaIds = $anggota->pluck('id')
            ->map(fn ($id): int => (int) $id)->all();
        $bolehNik = $user->can('penduduk.lihat');

        return [
            'keluarga' => $keluarga === null ? null : [
                ...$keluarga->only(self::KOLOM),
                'id' => $keluarga->id,
                'versi' => $keluarga->versi,
                'anggota_ids' => $anggotaIds,
            ],
            'wilayah' => OpsiWilayah::daftar(),
            // Anggota terpilih selalu dikirim agar tetap tampil;
            // calon lain lewat autocomplete pencarian server.
            'anggota_terpilih' => $anggota
                ->map(fn (Penduduk $p): array => [
                    'id' => $p->id,
                    'nama' => $p->nama,
                    'nik_masked' => $bolehNik ? $p->nikMasked() : null,
                    'anggota' => true,
                ])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $masukan
     * @return array<string, mixed>
     */
    private function validasi(array $masukan, ?Keluarga $abaikan): array
    {
        $data = Validator::make($masukan, [
            'nomor_kk' => ['nullable', 'string', 'regex:/^\d{16}$/'],
            'kepala_keluarga_id' => ['nullable', 'integer',
                Rule::exists('penduduk', 'id')->whereNull('deleted_at')
                    ->where('status_aktif', 'aktif')],
            'alamat' => ['required', 'string', 'max:500'],
            'dusun_id' => ['nullable', 'integer', 'exists:dusun,id'],
            'rw_id' => ['nullable', 'integer', 'exists:rw,id'],
            'rt_id' => ['nullable', 'integer', 'exists:rt,id'],
            'domisili_luar' => ['nullable', 'boolean'],
        ], [
            'nomor_kk.regex' => 'Nomor KK harus 16 digit angka.',
            'kepala_keluarga_id.exists' => 'Kepala keluarga harus penduduk aktif yang terdaftar.',
            'alamat.required' => 'Alamat wajib diisi.',
        ])->validate();

        OpsiWilayah::pastikanHierarki(
            isset($data['dusun_id']) ? (int) $data['dusun_id'] : null,
            isset($data['rw_id']) ? (int) $data['rw_id'] : null,
            isset($data['rt_id']) ? (int) $data['rt_id'] : null,
            false,
        );

        if (($data['nomor_kk'] ?? null) !== null && Keluarga::query()
            ->where('nomor_kk', $data['nomor_kk'])
            ->when($abaikan !== null, fn ($q) => $q->whereKeyNot($abaikan->id))
            ->exists()) {
            throw ValidationException::withMessages([
                'nomor_kk' => 'Nomor KK tersebut sudah terdaftar pada keluarga lain.',
            ]);
        }

        $data['alamat'] = trim($data['alamat']);
        if ($data['alamat'] === '') {
            throw ValidationException::withMessages(['alamat' => 'Alamat wajib diisi.']);
        }
        $data['nomor_kk'] = ($data['nomor_kk'] ?? '') === '' ? null : $data['nomor_kk'];
        $data['kepala_keluarga_id'] = $data['kepala_keluarga_id'] ?? null;
        $data['dusun_id'] = $data['dusun_id'] ?? null;
        $data['rw_id'] = $data['rw_id'] ?? null;
        $data['rt_id'] = $data['rt_id'] ?? null;
        $data['domisili_luar'] = (bool) ($data['domisili_luar'] ?? false);

        return $data;
    }

    /** @return list<int> */
    private function validasiAnggota(Request $request): array
    {
        if (! $request->has('anggota_ids')) {
            return [];
        }
        $data = $request->validate([
            'anggota_ids' => ['nullable', 'array', 'max:100'],
            'anggota_ids.*' => ['integer',
                Rule::exists('penduduk', 'id')->whereNull('deleted_at')
                    ->where('status_aktif', 'aktif')],
        ], [
            'anggota_ids.*.exists' => 'Anggota harus penduduk aktif yang terdaftar.',
        ]);

        return array_values(array_unique(array_map(
            'intval', $data['anggota_ids'] ?? [],
        )));
    }

    /** @param list<int> $anggotaIds */
    private function pastikanKepalaAnggota(?int $kepalaId, array $anggotaIds): void
    {
        if ($kepalaId !== null && ! in_array($kepalaId, $anggotaIds, true)) {
            throw ValidationException::withMessages([
                'kepala_keluarga_id' => 'Kepala keluarga harus anggota aktif keluarga ini.',
            ]);
        }
    }

    /**
     * Kunci baris penduduk urut id agar urutan kunci konsisten di
     * semua jalur dan tidak saling menunggu (deadlock).
     *
     * @param  list<int>  $ids
     * @return Collection<int, Penduduk> terindeks id penduduk
     */
    private function kunciPenduduk(array $ids): Collection
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);
        if ($ids === []) {
            return new Collection;
        }

        return Penduduk::query()->whereIn('id', $ids)
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    /**
     * Validasi ulang calon anggota setelah barisnya terkunci: harus
     * masih ada dan aktif; memindahkan penduduk dari keluarga lain
     * hanya boleh dengan izin penduduk.ubah.
     *
     * @param  Collection<int, Penduduk>  $terkunci
     * @param  list<int>  $anggotaIds
     * @param  list<int>  $anggotaSebelum
     */
    private function validasiUlangCalon(
        User $user,
        Collection $terkunci,
        array $anggotaIds,
        ?int $keluargaId,
        array $anggotaSebelum = [],
    ): void {
        foreach ($anggotaIds as $id) {
            $penduduk = $terkunci->get($id);
            if ($penduduk === null || $penduduk->status_aktif !== 'aktif') {
                throw ValidationException::withMessages([
                    'anggota_ids' => 'Anggota harus penduduk aktif yang terdaftar.',
                ]);
            }
            $pindahDariLain = $penduduk->keluarga_id !== null
                && $penduduk->keluarga_id !== $keluargaId
                && ! in_array($id, $anggotaSebelum, true);
            if ($pindahDariLain && ! $user->can('penduduk.ubah')) {
                throw ValidationException::withMessages([
                    'anggota_ids' => 'Memindahkan penduduk dari keluarga lain memerlukan izin ubah penduduk.',
                ]);
            }
        }
    }

    /**
     * Kunci semua baris keluarga terkait sekaligus urut id: keluarga
     * tujuan dan keluarga yang kepalanya termasuk calon anggota baru.
     * Dipanggil setelah baris penduduk terkunci dan sebelum sinkron,
     * sehingga tidak ada kunci keluarga lain setelah keluarga sendiri.
     * Penunjukan kepala untuk calon tersebut tidak dapat berubah
     * bersamaan karena jalur lain harus mengunci penduduknya dahulu.
     *
     * @param  list<int>  $calonDitambah
     * @return Collection<int, Keluarga> terindeks id keluarga
     */
    private function kunciKeluargaTerkait(
        array $calonDitambah,
        ?int $keluargaId,
    ): Collection {
        $query = Keluarga::query()->where(function (Builder $sub) use ($calonDitambah, $keluargaId): void {
            if ($keluargaId !== null) {
                $sub->whereKey($keluargaId);
            }
            if ($calonDitambah !== []) {
                $sub->orWhereIn('kepala_keluarga_id', $calonDitambah);
            }
        });
        if ($keluargaId === null && $calonDitambah === []) {
            return new Collection;
        }

        return $query->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    /**
     * @param  Collection<int, Keluarga>  $keluargaTerkunci
     */
    private function pastikanBukanKepalaLain(
        Collection $keluargaTerkunci,
        ?int $keluargaId,
    ): void {
        $kepalaLain = $keluargaTerkunci->contains(
            fn (Keluarga $k): bool => $k->id !== $keluargaId,
        );
        if ($kepalaLain) {
            throw ValidationException::withMessages([
                'anggota_ids' => 'Salah satu calon anggota adalah kepala keluarga lain. Ganti kepala keluarga tersebut terlebih dahulu.',
            ]);
        }
    }

    /**
     * Samakan anggota keluarga dengan daftar terpilih memakai baris
     * penduduk yang sudah terkunci; tidak mengambil kunci baru di
     * sini. Setiap penduduk yang berpindah tercatat auditnya sendiri.
     *
     * @param  list<int>  $anggotaIds
     * @param  Collection<int, Penduduk>  $terkunci
     */
    private function sinkronAnggota(
        User $user,
        Keluarga $keluarga,
        array $anggotaIds,
        Collection $terkunci,
    ): void {
        $sekarang = $keluarga->anggota()->pluck('id')
            ->map(fn ($id): int => (int) $id)->all();
        if (array_diff($sekarang, $terkunci->keys()->all()) !== []) {
            throw ValidationException::withMessages([
                'versi' => 'Data ini sudah diubah pengguna lain. Muat ulang halaman untuk melihat data terbaru.',
            ]);
        }

        $ditambah = array_diff($anggotaIds, $sekarang);

        foreach (array_diff($sekarang, $anggotaIds) as $id) {
            $penduduk = $terkunci->get($id);
            if ($penduduk === null) {
                continue;
            }
            $penduduk->keluarga_id = null;
            $penduduk->versi = $penduduk->versi + 1;
            $penduduk->save();
            Audit::catat($user, 'penduduk_pindah_keluarga', $penduduk, [
                'keluarga_id' => [$keluarga->id, null],
            ]);
        }
        foreach ($ditambah as $id) {
            $penduduk = $terkunci->get($id);
            $keluargaLama = $penduduk->keluarga_id;
            $penduduk->keluarga_id = $keluarga->id;
            $penduduk->versi = $penduduk->versi + 1;
            $penduduk->save();
            Audit::catat($user, 'penduduk_pindah_keluarga', $penduduk, [
                'keluarga_id' => [$keluargaLama, $keluarga->id],
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $sebelum
     * @param  array<string, mixed>  $sesudah
     * @return array<string, array{mixed, mixed}>
     */
    private function perubahanAudit(array $sebelum, array $sesudah): array
    {
        $perubahan = [];
        foreach ([...self::KOLOM, 'tanpa_kepala_sejak'] as $kolom) {
            $lama = $sebelum[$kolom] ?? null;
            $baru = $sesudah[$kolom] ?? null;
            if ((string) ($lama ?? '') === (string) ($baru ?? '')) {
                continue;
            }
            if ($kolom === 'nomor_kk') {
                $lama = Penduduk::samarkan($lama);
                $baru = Penduduk::samarkan($baru);
            }
            $perubahan[$kolom] = [$lama, $baru];
        }

        return $perubahan;
    }

    private function terjemahkanUnik(QueryException $e): ValidationException|QueryException
    {
        if (PelanggaranUnik::adalah($e)) {
            return ValidationException::withMessages([
                'nomor_kk' => 'Nomor KK tersebut sudah terdaftar pada keluarga lain.',
            ]);
        }

        return $e;
    }
}
