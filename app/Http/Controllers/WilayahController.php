<?php

namespace App\Http\Controllers;

use App\Models\Dusun;
use App\Models\Rt;
use App\Models\Rw;
use App\Support\Audit;
use App\Support\NamaWilayah;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Wilayah berjenjang dusun, RW, RT. Izin wilayah.* dicek per aksi pada
 * rute; nama unik dalam induknya; penghapusan ditolak bila masih ada
 * data di bawahnya. Semua perubahan tercatat di audit log.
 */
class WilayahController extends Controller
{
    public function index(Request $request): Response
    {
        $dusun = Dusun::query()
            ->with(['rw' => fn ($query) => $query->orderBy('nama')->with([
                'rt' => fn ($query) => $query->orderBy('nama'),
            ])])
            ->orderBy('nama')
            ->get()
            ->map(fn (Dusun $dusun): array => [
                'id' => $dusun->id,
                'nama' => $dusun->nama,
                'rw' => $dusun->rw->map(fn (Rw $rw): array => [
                    'id' => $rw->id,
                    'dusun_id' => $rw->dusun_id,
                    'nama' => NamaWilayah::normalisasi('rw', $rw->nama),
                    'rt' => $rw->rt->map(fn (Rt $rt): array => [
                        'id' => $rt->id,
                        'rw_id' => $rt->rw_id,
                        'nama' => NamaWilayah::normalisasi('rt', $rt->nama),
                    ])->all(),
                ])->all(),
            ])
            ->all();

        $user = $request->user();

        return Inertia::render('Wilayah/Index', [
            'tab' => in_array($request->query('tab'), ['rw', 'rt'], true)
                ? $request->query('tab')
                : 'dusun',
            'dusun' => $dusun,
            'izin' => [
                'tambah' => $user->can('wilayah.tambah'),
                'ubah' => $user->can('wilayah.ubah'),
                'hapus' => $user->can('wilayah.hapus'),
            ],
        ]);
    }

    public function storeDusun(Request $request): RedirectResponse
    {
        $nama = $this->validasiNama($request, 100);
        $this->pastikanNamaUnik(Dusun::class, 'dusun', null, null, $nama, null);

        $dusun = DB::transaction(function () use ($request, $nama): Dusun {
            $dusun = $this->simpan(fn (): Dusun => Dusun::create(['nama' => $nama]), jenis: 'dusun');
            Audit::catat($request->user(), 'dusun_dibuat', $dusun, [
                'nama' => [null, $dusun->nama],
            ]);

            return $dusun;
        });

        return $this->kembali("Dusun {$dusun->nama} berhasil ditambahkan.");
    }

    public function updateDusun(Request $request, Dusun $dusun): RedirectResponse
    {
        $nama = $this->validasiNama($request, 100);
        $this->pastikanNamaUnik(Dusun::class, 'dusun', null, null, $nama, $dusun->id);

        DB::transaction(function () use ($request, $dusun, $nama): void {
            $terkunci = Dusun::query()->whereKey($dusun->getKey())
                ->lockForUpdate()->firstOrFail();
            $lama = $terkunci->nama;
            $this->simpan(fn (): bool => $terkunci->update(['nama' => $nama]), jenis: 'dusun');
            if ($lama !== $nama) {
                Audit::catat($request->user(), 'dusun_diubah', $terkunci, [
                    'nama' => [$lama, $nama],
                ]);
            }
        });

        return $this->kembali("Dusun {$nama} berhasil diperbarui.");
    }

    public function destroyDusun(Request $request, Dusun $dusun): RedirectResponse
    {
        $nama = DB::transaction(function () use ($request, $dusun): string {
            $terkunci = Dusun::query()->whereKey($dusun->getKey())
                ->lockForUpdate()->firstOrFail();
            if ($terkunci->rw()->exists()) {
                throw ValidationException::withMessages([
                    'wilayah' => "Dusun {$terkunci->nama} tidak dapat dihapus karena masih memiliki RW.",
                ]);
            }
            $this->pastikanTidakDipakaiPenduduk('dusun_id', $terkunci->id, "Dusun {$terkunci->nama}");

            $nama = $terkunci->nama;
            $this->hapus(fn (): ?bool => $terkunci->delete(), "Dusun {$nama}");
            Audit::catat($request->user(), 'dusun_dihapus', $terkunci, [
                'nama' => [$nama, null],
            ]);

            return $nama;
        });

        return $this->kembali("Dusun {$nama} berhasil dihapus.");
    }

    public function storeRw(Request $request): RedirectResponse
    {
        [$dusunId, $nama] = $this->validasiAnak($request, 'dusun_id', 'dusun', 'Dusun');
        $this->pastikanNamaUnik(Rw::class, 'rw', 'dusun_id', $dusunId, $nama, null);

        $rw = DB::transaction(function () use ($request, $dusunId, $nama): Rw {
            $rw = $this->simpan(
                fn (): Rw => Rw::create(['dusun_id' => $dusunId, 'nama' => $nama]),
                'dusun_id',
                'Dusun',
                'rw',
            );
            Audit::catat($request->user(), 'rw_dibuat', $rw, [
                'nama' => [null, $rw->nama],
                'dusun' => [null, $rw->dusun->nama],
            ]);

            return $rw;
        });

        return $this->kembali("RW {$rw->nama} berhasil ditambahkan.");
    }

    public function updateRw(Request $request, Rw $rw): RedirectResponse
    {
        [$dusunId, $nama] = $this->validasiAnak($request, 'dusun_id', 'dusun', 'Dusun');
        $this->pastikanNamaUnik(Rw::class, 'rw', 'dusun_id', $dusunId, $nama, $rw->id);

        DB::transaction(function () use ($request, $rw, $dusunId, $nama): void {
            $terkunci = Rw::query()->whereKey($rw->getKey())
                ->lockForUpdate()->firstOrFail();
            $sebelum = ['nama' => $terkunci->nama, 'dusun' => $terkunci->dusun->nama];
            $this->simpan(
                fn (): bool => $terkunci->update(['dusun_id' => $dusunId, 'nama' => $nama]),
                'dusun_id',
                'Dusun',
                'rw',
            );
            $terkunci->load('dusun');
            $perubahan = $this->selisih($sebelum, [
                'nama' => $terkunci->nama,
                'dusun' => $terkunci->dusun->nama,
            ]);
            if ($perubahan !== []) {
                Audit::catat($request->user(), 'rw_diubah', $terkunci, $perubahan);
            }
        });

        return $this->kembali("RW {$nama} berhasil diperbarui.");
    }

    public function destroyRw(Request $request, Rw $rw): RedirectResponse
    {
        $nama = DB::transaction(function () use ($request, $rw): string {
            $terkunci = Rw::query()->whereKey($rw->getKey())
                ->lockForUpdate()->firstOrFail();
            if ($terkunci->rt()->exists()) {
                throw ValidationException::withMessages([
                    'wilayah' => "RW {$terkunci->nama} tidak dapat dihapus karena masih memiliki RT.",
                ]);
            }
            $this->pastikanTidakDipakaiPenduduk('rw_id', $terkunci->id, "RW {$terkunci->nama}");

            $sebelum = ['nama' => $terkunci->nama, 'dusun' => $terkunci->dusun->nama];
            $this->hapus(fn (): ?bool => $terkunci->delete(), "RW {$sebelum['nama']}");
            Audit::catat($request->user(), 'rw_dihapus', $terkunci, [
                'nama' => [$sebelum['nama'], null],
                'dusun' => [$sebelum['dusun'], null],
            ]);

            return $sebelum['nama'];
        });

        return $this->kembali("RW {$nama} berhasil dihapus.");
    }

    public function storeRt(Request $request): RedirectResponse
    {
        [$rwId, $nama] = $this->validasiAnak($request, 'rw_id', 'rw', 'RW');
        $this->pastikanNamaUnik(Rt::class, 'rt', 'rw_id', $rwId, $nama, null);

        $rt = DB::transaction(function () use ($request, $rwId, $nama): Rt {
            $rt = $this->simpan(
                fn (): Rt => Rt::create(['rw_id' => $rwId, 'nama' => $nama]),
                'rw_id',
                'RW',
                'rt',
            );
            Audit::catat($request->user(), 'rt_dibuat', $rt, [
                'nama' => [null, $rt->nama],
                'rw' => [null, $rt->rw->nama],
                'dusun' => [null, $rt->rw->dusun->nama],
            ]);

            return $rt;
        });

        return $this->kembali("RT {$rt->nama} berhasil ditambahkan.");
    }

    public function updateRt(Request $request, Rt $rt): RedirectResponse
    {
        [$rwId, $nama] = $this->validasiAnak($request, 'rw_id', 'rw', 'RW');
        $this->pastikanNamaUnik(Rt::class, 'rt', 'rw_id', $rwId, $nama, $rt->id);

        DB::transaction(function () use ($request, $rt, $rwId, $nama): void {
            $terkunci = Rt::query()->whereKey($rt->getKey())
                ->lockForUpdate()->firstOrFail();
            $sebelum = [
                'nama' => $terkunci->nama,
                'rw' => $terkunci->rw->nama,
                'dusun' => $terkunci->rw->dusun->nama,
            ];
            $this->simpan(
                fn (): bool => $terkunci->update(['rw_id' => $rwId, 'nama' => $nama]),
                'rw_id',
                'RW',
                'rt',
            );
            $terkunci->load('rw.dusun');
            $perubahan = $this->selisih($sebelum, [
                'nama' => $terkunci->nama,
                'rw' => $terkunci->rw->nama,
                'dusun' => $terkunci->rw->dusun->nama,
            ]);
            if ($perubahan !== []) {
                Audit::catat($request->user(), 'rt_diubah', $terkunci, $perubahan);
            }
        });

        return $this->kembali("RT {$nama} berhasil diperbarui.");
    }

    public function destroyRt(Request $request, Rt $rt): RedirectResponse
    {
        $nama = DB::transaction(function () use ($request, $rt): string {
            $terkunci = Rt::query()->whereKey($rt->getKey())
                ->lockForUpdate()->firstOrFail();
            $this->pastikanTidakDipakaiPenduduk('rt_id', $terkunci->id, "RT {$terkunci->nama}");

            $sebelum = [
                'nama' => $terkunci->nama,
                'rw' => $terkunci->rw->nama,
                'dusun' => $terkunci->rw->dusun->nama,
            ];
            $this->hapus(fn (): ?bool => $terkunci->delete(), "RT {$sebelum['nama']}");
            Audit::catat($request->user(), 'rt_dihapus', $terkunci, [
                'nama' => [$sebelum['nama'], null],
                'rw' => [$sebelum['rw'], null],
                'dusun' => [$sebelum['dusun'], null],
            ]);

            return $sebelum['nama'];
        });

        return $this->kembali("RT {$nama} berhasil dihapus.");
    }

    private function validasiNama(Request $request, int $maks): string
    {
        $validated = $request->validate([
            'nama' => ['required', 'string', "max:{$maks}"],
        ], [
            'nama.required' => 'Nama wajib diisi.',
            'nama.max' => "Nama maksimal {$maks} karakter.",
        ]);

        // "Dusun Krajan" tersimpan "Krajan" agar tidak tampil dobel.
        $nama = NamaWilayah::normalisasi('dusun', $validated['nama']);
        if ($nama === '') {
            throw ValidationException::withMessages([
                'nama' => 'Nama wajib diisi.',
            ]);
        }

        return $nama;
    }

    /**
     * @return array{int, string} id induk dan nama ternormalisasi
     */
    private function validasiAnak(
        Request $request,
        string $kolomInduk,
        string $tabelInduk,
        string $labelInduk,
    ): array {
        $validated = $request->validate([
            $kolomInduk => ['required', 'integer', "exists:{$tabelInduk},id"],
            'nama' => ['required', 'string', 'max:50'],
        ], [
            "{$kolomInduk}.required" => "{$labelInduk} wajib dipilih.",
            "{$kolomInduk}.exists" => "{$labelInduk} yang dipilih tidak ditemukan.",
            'nama.required' => 'Nama wajib diisi.',
            'nama.max' => 'Nama maksimal 50 karakter.',
        ]);

        // Anak dusun adalah RW, anak RW adalah RT; awalan jenisnya
        // ("RW 001", "RT 099") tidak ikut tersimpan.
        $nama = NamaWilayah::normalisasi(
            $tabelInduk === 'dusun' ? 'rw' : 'rt',
            $validated['nama'],
        );
        if ($nama === '') {
            throw ValidationException::withMessages([
                'nama' => 'Nama wajib diisi.',
            ]);
        }

        return [(int) $validated[$kolomInduk], $nama];
    }

    /**
     * Nama unik dalam induknya, dibandingkan setelah trim dan tanpa
     * membedakan huruf besar-kecil. Perbandingan dilakukan eksplisit
     * agar hasilnya sama di MySQL (collation tidak peka huruf) dan
     * SQLite (peka huruf).
     *
     * @param  class-string<Model>  $model
     */
    private function pastikanNamaUnik(
        string $model,
        string $jenis,
        ?string $kolomInduk,
        ?int $indukId,
        string $nama,
        ?int $abaikanId,
    ): void {
        $query = $model::query();
        if ($kolomInduk !== null) {
            $query->where($kolomInduk, $indukId);
        }
        if ($abaikanId !== null) {
            $query->whereKeyNot($abaikanId);
        }

        // Bandingkan bentuk kanonis agar data lama "1" tetap
        // dianggap sama dengan "001" (dan beda huruf/spasi tepi).
        $kanonis = NamaWilayah::kanonis($jenis, $nama);
        $bentrok = $query->pluck('nama')->contains(
            fn ($tersimpan): bool => NamaWilayah::kanonis(
                $jenis, (string) $tersimpan) === $kanonis,
        );

        if ($bentrok) {
            throw ValidationException::withMessages([
                'nama' => $this->pesanNamaDipakai($jenis),
            ]);
        }
    }

    /**
     * Simpan dengan menerjemahkan tabrakan unik database (dua
     * penyimpanan bersamaan) menjadi galat validasi yang sama.
     *
     * @template T
     *
     * @param  callable(): T  $aksi
     * @return T
     */
    private function simpan(
        callable $aksi,
        ?string $kolomInduk = null,
        ?string $labelInduk = null,
        ?string $jenis = null,
    ): mixed {
        try {
            return $aksi();
        } catch (QueryException $e) {
            if ($this->pelanggaranUnik($e)) {
                throw ValidationException::withMessages([
                    'nama' => $this->pesanNamaDipakai($jenis),
                ]);
            }
            // Induk dihapus bersamaan setelah validasi exists lolos.
            if ($kolomInduk !== null && $this->pelanggaranForeignKey($e)) {
                throw ValidationException::withMessages([
                    $kolomInduk => "{$labelInduk} yang dipilih sudah tidak ada. Muat ulang halaman lalu coba lagi.",
                ]);
            }
            throw $e;
        }
    }

    /**
     * Pesan nama dobel per jenis: dusun bernama, bukan bernomor,
     * jadi tidak menyebut nomor 1 dan 001.
     */
    private function pesanNamaDipakai(?string $jenis): string
    {
        return $jenis === 'dusun'
            ? 'Nama dusun tersebut sudah dipakai.'
            : 'Nama atau nomor tersebut sudah dipakai pada induk yang sama. Nomor 1 dan 001 dianggap sama.';
    }

    private function pelanggaranForeignKey(QueryException $e): bool
    {
        return (string) $e->getCode() === '23000'
            && str_contains(strtolower($e->getMessage()), 'foreign key');
    }

    /**
     * Hapus dengan menerjemahkan penolakan foreign key (anak atau
     * penduduk ditambahkan bersamaan setelah pemeriksaan) menjadi
     * galat validasi, bukan galat server.
     */
    private function hapus(callable $aksi, string $label): void
    {
        try {
            $aksi();
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000') {
                throw ValidationException::withMessages([
                    'wilayah' => "{$label} tidak dapat dihapus karena masih dipakai data lain.",
                ]);
            }
            throw $e;
        }
    }

    private function pelanggaranUnik(QueryException $e): bool
    {
        // MySQL 1062, SQLite 19 (SQLSTATE 23000 untuk keduanya).
        return in_array((string) $e->getCode(), ['23000', '19'], true)
            && str_contains(strtolower($e->getMessage()), 'unique');
    }

    /**
     * Wilayah yang masih dipakai penduduk tidak boleh dihapus, termasuk
     * penduduk yang sudah dihapus lunak (foreign key restrict menjadi
     * pengaman kedua di database).
     */
    private function pastikanTidakDipakaiPenduduk(
        string $kolom,
        int $id,
        string $label,
    ): void {
        if (! Schema::hasTable('penduduk') || ! Schema::hasColumn('penduduk', $kolom)) {
            return;
        }

        if (DB::table('penduduk')->where($kolom, $id)->exists()) {
            throw ValidationException::withMessages([
                'wilayah' => "{$label} tidak dapat dihapus karena masih ada penduduk yang terdaftar di wilayah ini.",
            ]);
        }
    }

    /**
     * @param  array<string, string>  $sebelum
     * @param  array<string, string>  $sesudah
     * @return array<string, array{string, string}>
     */
    private function selisih(array $sebelum, array $sesudah): array
    {
        $perubahan = [];
        foreach ($sesudah as $kolom => $nilai) {
            if ($sebelum[$kolom] !== $nilai) {
                $perubahan[$kolom] = [$sebelum[$kolom], $nilai];
            }
        }

        return $perubahan;
    }

    private function kembali(string $status): RedirectResponse
    {
        return redirect()->route('wilayah.index')->with('status', $status);
    }
}
