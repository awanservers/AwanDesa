<?php

namespace App\Http\Controllers;

use App\Models\AsetDesa;
use App\Models\PeminjamanAset;
use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\PerangkatDesa;
use App\Support\Audit;
use App\Support\FotoPenduduk;
use App\Support\PathFoto;
use App\Support\PelanggaranUnik;
use App\Support\PolaCari;
use App\Support\RenderSurat;
use App\Support\WaktuSurat;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Panel inventaris aset desa (v0.5.0): daftar, detail, foto, dan
 * cetak laporan berizin inventaris.lihat; tambah berizin tambah;
 * ubah dan menghapuskan berizin ubah; hapus permanen berizin
 * hapus; ekspor CSV hasil saring berizin inventaris.ekspor.
 * Inventaris panel saja, tidak ada rute publik dan nilai aset
 * tidak diiklankan ke warga. Foto aset di disk privat, di-encode
 * ulang saat unggah (EXIF hilang), hanya disajikan lewat rute
 * berizin anti-traversal. Semua perubahan tercatat audit log;
 * nilai perolehan dan isi keterangan tidak disalin apa adanya.
 */
class InventarisController extends Controller
{
    /** Kolom isian form tambah/ubah (status diatur hapuskan). */
    private const KOLOM = [
        'kode', 'nama', 'kategori', 'pencatatan', 'jumlah', 'satuan', 'kondisi',
        'lokasi', 'penanggung_jawab', 'tahun_perolehan',
        'sumber_perolehan', 'nilai_perolehan', 'keterangan',
    ];

    private const DIREKTORI_FOTO = 'inventaris/foto';

    /**
     * Daftar aset: bawaan hanya aset aktif (yang dihapuskan keluar
     * dari daftar aktif), cari kode/nama, saring kategori, kondisi,
     * lokasi, dan status, urut terbaru/kode/nama, paginasi 25.
     * Ringkasan statistik jumlah aset dan unit per kategori dan
     * per kondisi dihitung dari aset aktif saja, tidak mengikuti
     * filter daftar. Nominal nilai perolehan sengaja tidak ada
     * di daftar/ringkasan; uang tampil di detail, ekspor, cetak.
     */
    public function index(Request $request): Response
    {
        $filter = $this->filter($request);
        $halaman = $this->kueri($filter)
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('Inventaris/Index', [
            'aset' => [
                'data' => collect($halaman->items())
                    ->map(fn (AsetDesa $a): array => $this->baris($a))
                    ->all(),
                'links' => $halaman->linkCollection()->all(),
                'total' => $halaman->total(),
                'per_page' => $halaman->perPage(),
                'current_page' => $halaman->currentPage(),
                'last_page' => $halaman->lastPage(),
            ],
            'filter' => $filter,
            'kategori' => $this->pilihan(AsetDesa::KATEGORI),
            'kondisi' => $this->pilihan(AsetDesa::KONDISI),
            // Dipinjam bukan status tersimpan melainkan aset
            // aktif yang sedang dipinjam warga (v0.7.0).
            'status' => $this->pilihan([
                ...AsetDesa::STATUS,
                'dipinjam' => 'Dipinjam',
            ]),
            'lokasi' => AsetDesa::query()
                ->whereNotNull('lokasi')
                ->where('lokasi', '!=', '')
                ->distinct()
                ->orderBy('lokasi')
                ->pluck('lokasi')
                ->all(),
            'ringkasan' => $this->ringkasan(),
            'izin' => $this->izin($request),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Inventaris/Form', [
            'aset' => null,
            'kategori' => $this->pilihan(AsetDesa::KATEGORI),
            'pencatatan' => $this->pilihan(AsetDesa::PENCATATAN),
            'kondisi' => $this->pilihan(AsetDesa::KONDISI),
            'izin' => $this->izin($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validasi($request->only(self::KOLOM), null);
        $foto = $this->simpanFoto($request);

        try {
            $aset = DB::transaction(function () use ($request, $data, $foto): AsetDesa {
                $aset = AsetDesa::create([...$data, 'foto_path' => $foto]);
                Audit::catat($request->user(), 'inventaris_dibuat', $aset,
                    $this->perubahanAudit([], $aset));

                return $aset;
            });
        } catch (QueryException $e) {
            FotoPenduduk::hapus($foto);
            throw $this->terjemahkanQuery($e, $data['kode']);
        } catch (\Throwable $e) {
            FotoPenduduk::hapus($foto);
            throw $e;
        }

        return $this->tujuanDetail($request, $aset)
            ->with('status', "Aset {$aset->kode} {$aset->nama} berhasil ditambahkan.");
    }

    public function show(Request $request, AsetDesa $aset): Response
    {
        return Inertia::render('Inventaris/Detail', [
            'aset' => $this->detail($aset),
            'kondisi' => $this->pilihan(AsetDesa::KONDISI),
            'izin' => $this->izin($request),
        ]);
    }

    public function edit(Request $request, AsetDesa $aset): Response
    {
        $detail = $this->detail($aset);
        // Pratinjau foto hanya untuk pemegang izin lihat: rute
        // foto berizin lihat, jadi pengubah tanpa izin itu tidak
        // boleh menerima URL-nya (gambar rusak/403). Keberadaan
        // foto tetap dibawa lewat ada_foto agar kotak hapus foto
        // tetap bisa tampil.
        if (! $request->user()->can('inventaris.lihat')) {
            $detail['foto_url'] = null;
        }

        return Inertia::render('Inventaris/Form', [
            'aset' => $detail,
            'kategori' => $this->pilihan(AsetDesa::KATEGORI),
            'pencatatan' => $this->pilihan(AsetDesa::PENCATATAN),
            'kondisi' => $this->pilihan(AsetDesa::KONDISI),
            'izin' => $this->izin($request),
        ]);
    }

    public function update(Request $request, AsetDesa $aset): RedirectResponse
    {
        // Massal berjumlah lebih dari 1 tidak boleh berubah
        // menjadi satuan: jumlahnya akan hilang diam-diam.
        // Pemeriksaan awal ini memberi pesan menyebut jumlah
        // sekarang; pemeriksaan di dalam transaksi terkunci di
        // bawah yang menentukan saat ada ubah bersamaan.
        $this->pastikanTidakMassalKeSatuan(
            $aset,
            (string) $request->input('kategori', $aset->kategori),
            (string) $request->input('pencatatan', $aset->pencatatan),
        );
        // Gabung data lama dengan isian yang dikirim agar ubah
        // sebagian tidak mengosongkan kolom lain.
        $gabungan = array_merge(
            $aset->only(self::KOLOM),
            $request->only(self::KOLOM),
        );
        $data = $this->validasi($gabungan, $aset->id);
        $fotoBaru = $this->simpanFoto($request);

        try {
            $berubah = DB::transaction(
                function () use ($request, $aset, $data, $fotoBaru): bool {
                    $terkunci = AsetDesa::query()
                        ->whereKey($aset->getKey())
                        ->lockForUpdate()->firstOrFail();
                    $sebelum = $this->ringkas($terkunci);
                    $this->pastikanTidakMassalKeSatuan(
                        $terkunci, $data['kategori'], $data['pencatatan'],
                    );
                    $fotoLamaPath = $terkunci->foto_path;
                    // Jumlah tidak boleh turun di bawah unit yang
                    // sedang dipinjam warga.
                    $sedangDipinjam = $terkunci->jumlahDipinjam();
                    if ((int) $data['jumlah'] < $sedangDipinjam) {
                        throw ValidationException::withMessages([
                            'jumlah' => "Jumlah tidak boleh kurang dari {$sedangDipinjam} {$terkunci->satuan} yang sedang dipinjam warga.",
                        ]);
                    }

                    $terkunci->fill($data);
                    if ($fotoBaru !== null) {
                        $terkunci->foto_path = $fotoBaru;
                    } elseif ($request->boolean('hapus_foto')) {
                        $terkunci->foto_path = null;
                    }

                    $perubahan = $this->perubahanAudit($sebelum, $terkunci);
                    if ($perubahan === []) {
                        return false;
                    }
                    $fotoLama = $fotoLamaPath !== null
                        && ($fotoBaru !== null || $request->boolean('hapus_foto'))
                        ? $fotoLamaPath : null;
                    $terkunci->save();
                    Audit::catat($request->user(), 'inventaris_diubah',
                        $terkunci, $perubahan);
                    if ($fotoLama !== null) {
                        DB::afterCommit(
                            fn () => FotoPenduduk::hapus($fotoLama),
                        );
                    }

                    return true;
                },
            );
        } catch (QueryException $e) {
            FotoPenduduk::hapus($fotoBaru);
            throw $this->terjemahkanQuery($e, $data['kode']);
        } catch (\Throwable $e) {
            FotoPenduduk::hapus($fotoBaru);
            throw $e;
        }

        // Foto baru yang ternyata tidak mengubah apa pun (tidak
        // mungkin: path baru selalu beda) tetap dibersihkan bila
        // transaksi memutuskan tidak ada perubahan.
        if (! $berubah && $fotoBaru !== null) {
            FotoPenduduk::hapus($fotoBaru);
        }

        return $this->tujuanDetail($request, $aset)->with(
            'status',
            $berubah
                ? 'Data aset berhasil diperbarui.'
                : 'Tidak ada perubahan pada aset ini.',
        );
    }

    /**
     * Menghapuskan aset: keluar dari daftar aktif dengan alasan
     * dan tanggal penghapusan, catatan tetap ada untuk audit.
     * Berizin inventaris.ubah (paket operator inventaris).
     */
    public function hapuskan(Request $request, AsetDesa $aset): RedirectResponse
    {
        $valid = $request->validate([
            'alasan_penghapusan' => ['required', 'string', 'min:3', 'max:1000'],
            'tanggal_penghapusan' => [
                'required', 'date_format:Y-m-d',
                'before_or_equal:'.WaktuSurat::sekarang()->format('Y-m-d'),
            ],
        ], [
            'alasan_penghapusan.required' => 'Alasan penghapusan wajib diisi.',
            'alasan_penghapusan.min' => 'Alasan penghapusan minimal 3 karakter.',
            'alasan_penghapusan.max' => 'Alasan penghapusan paling banyak 1000 karakter.',
            'tanggal_penghapusan.required' => 'Tanggal penghapusan wajib diisi.',
            'tanggal_penghapusan.date_format' => 'Tanggal penghapusan harus berupa tanggal yang valid.',
            'tanggal_penghapusan.before_or_equal' => 'Tanggal penghapusan tidak boleh di masa depan.',
        ]);
        $alasan = trim((string) $valid['alasan_penghapusan']);
        if (mb_strlen($alasan) < 3) {
            throw ValidationException::withMessages([
                'alasan_penghapusan' => 'Alasan penghapusan minimal 3 karakter.',
            ]);
        }

        DB::transaction(function () use ($request, $aset, $alasan, $valid): void {
            $terkunci = AsetDesa::query()->whereKey($aset->getKey())
                ->lockForUpdate()->firstOrFail();
            if ($terkunci->status === AsetDesa::STATUS_DIHAPUSKAN) {
                throw ValidationException::withMessages([
                    'alasan_penghapusan' => 'Aset ini sudah dihapuskan sebelumnya.',
                ]);
            }
            if ($terkunci->peminjamanAktif()->exists()) {
                throw ValidationException::withMessages([
                    'alasan_penghapusan' => 'Aset ini sedang dipinjam warga. Catat pengembaliannya dulu sebelum menghapuskan.',
                ]);
            }
            // Aset tidak mungkin dihapuskan sebelum diperoleh:
            // bila tahun perolehan terisi, tanggal penghapusan
            // tidak boleh mendahului tahun tersebut.
            if ($terkunci->tahun_perolehan !== null
                && (int) substr($valid['tanggal_penghapusan'], 0, 4)
                    < $terkunci->tahun_perolehan) {
                throw ValidationException::withMessages([
                    'tanggal_penghapusan' => 'Tanggal penghapusan tidak boleh sebelum tahun perolehan ('
                        .$terkunci->tahun_perolehan.').',
                ]);
            }
            $terkunci->update([
                'status' => AsetDesa::STATUS_DIHAPUSKAN,
                'alasan_penghapusan' => $alasan,
                'tanggal_penghapusan' => $valid['tanggal_penghapusan'],
            ]);
            Audit::catat($request->user(), 'inventaris_dihapuskan', $terkunci, [
                'kode' => [$terkunci->kode, $terkunci->kode],
                'status' => [AsetDesa::STATUS_AKTIF, AsetDesa::STATUS_DIHAPUSKAN],
                'alasan_penghapusan' => [null, $alasan],
                'tanggal_penghapusan' => [null, $valid['tanggal_penghapusan']],
            ]);
        });

        return $this->tujuanDetail($request, $aset)
            ->with('status', "Aset {$aset->kode} berhasil dihapuskan dari daftar aktif.");
    }

    /**
     * Pulihkan aset yang sudah dihapuskan menjadi aktif lagi.
     * Berizin inventaris.ubah, sama seperti menghapuskan. Alasan
     * dan tanggal penghapusan lama dibersihkan dari catatan aktif
     * tetapi tetap tercatat pada audit pemulihan. Aset yang
     * sedang dipinjam (keadaan aneh data lama) tidak dipulihkan
     * sebelum pengembaliannya dicatat.
     */
    public function pulihkan(Request $request, AsetDesa $aset): RedirectResponse
    {
        DB::transaction(function () use ($request, $aset): void {
            $terkunci = AsetDesa::query()->whereKey($aset->getKey())
                ->lockForUpdate()->firstOrFail();
            if ($terkunci->status !== AsetDesa::STATUS_DIHAPUSKAN) {
                throw ValidationException::withMessages([
                    'aset' => 'Aset ini tidak sedang dihapuskan, jadi tidak perlu dipulihkan.',
                ]);
            }
            if ($terkunci->peminjamanAktif()->exists()) {
                throw ValidationException::withMessages([
                    'aset' => 'Aset ini tercatat dihapuskan tetapi masih dipinjam warga. Catat pengembaliannya dulu sebelum memulihkan.',
                ]);
            }
            $alasanLama = $terkunci->alasan_penghapusan;
            $tanggalLama = $terkunci->tanggal_penghapusan?->format('Y-m-d');
            $terkunci->update([
                'status' => AsetDesa::STATUS_AKTIF,
                'alasan_penghapusan' => null,
                'tanggal_penghapusan' => null,
            ]);
            Audit::catat($request->user(), 'inventaris_dipulihkan', $terkunci, [
                'kode' => [$terkunci->kode, $terkunci->kode],
                'status' => [AsetDesa::STATUS_DIHAPUSKAN, AsetDesa::STATUS_AKTIF],
                'alasan_penghapusan' => [$alasanLama, null],
                'tanggal_penghapusan' => [$tanggalLama, null],
            ]);
        });

        return $this->tujuanDetail($request, $aset)
            ->with('status', "Aset {$aset->kode} berhasil dipulihkan ke daftar aktif.");
    }

    /**
     * Pinjamkan aset aktif ke warga (v0.7.0), berizin
     * inventaris.ubah. Satuan terkunci 1 dan tidak bisa dipinjam
     * dobel; massal tidak melebihi unit yang tersedia. Baris aset
     * dikunci selama transaksi agar dua petugas tidak meminjamkan
     * unit yang sama bersamaan. Nomor HP tidak disalin ke audit.
     */
    public function pinjamkan(Request $request, AsetDesa $aset): RedirectResponse
    {
        $hariIni = WaktuSurat::sekarang()->format('Y-m-d');
        $valid = $request->validate([
            'nama_peminjam' => ['required', 'string', 'min:3', 'max:100'],
            'nomor_hp' => [
                'nullable', 'string', 'max:20',
                'regex:/^[+0-9][0-9 .-]{5,19}$/',
            ],
            'jumlah' => ['required', 'integer', 'min:1', 'max:1000000'],
            'tanggal_pinjam' => [
                'required', 'date_format:Y-m-d',
                'before_or_equal:'.$hariIni,
            ],
            'tanggal_rencana_kembali' => [
                'required', 'date_format:Y-m-d',
                'after_or_equal:tanggal_pinjam',
            ],
            'keperluan' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'nama_peminjam.required' => 'Nama peminjam wajib diisi.',
            'nama_peminjam.min' => 'Nama peminjam minimal 3 karakter.',
            'nomor_hp.regex' => 'Nomor HP peminjam tidak valid.',
            'jumlah.required' => 'Jumlah yang dipinjam wajib diisi.',
            'jumlah.min' => 'Jumlah yang dipinjam minimal 1.',
            'tanggal_pinjam.required' => 'Tanggal pinjam wajib diisi.',
            'tanggal_pinjam.before_or_equal' => 'Tanggal pinjam tidak boleh di masa depan.',
            'tanggal_rencana_kembali.required' => 'Tanggal rencana kembali wajib diisi.',
            'tanggal_rencana_kembali.after_or_equal' => 'Tanggal rencana kembali tidak boleh sebelum tanggal pinjam.',
            'keperluan.required' => 'Keperluan peminjaman wajib diisi.',
            'keperluan.min' => 'Keperluan peminjaman minimal 3 karakter.',
        ]);

        DB::transaction(function () use ($request, $aset, $valid): void {
            $terkunci = AsetDesa::query()->whereKey($aset->getKey())
                ->lockForUpdate()->firstOrFail();
            if ($terkunci->status !== AsetDesa::STATUS_AKTIF) {
                throw ValidationException::withMessages([
                    'nama_peminjam' => 'Aset yang sudah dihapuskan tidak dapat dipinjamkan.',
                ]);
            }
            $satuan = AsetDesa::satuan(
                $terkunci->kategori, $terkunci->pencatatan,
            );
            $jumlah = (int) $valid['jumlah'];
            if ($satuan && $jumlah !== 1) {
                throw ValidationException::withMessages([
                    'jumlah' => 'Aset satuan hanya dapat dipinjam 1 unit.',
                ]);
            }
            $tersedia = $terkunci->jumlahTersedia();
            if ($jumlah > $tersedia) {
                throw ValidationException::withMessages([
                    'jumlah' => $tersedia === 0
                        ? 'Aset ini sedang dipinjam dan belum kembali, jadi tidak dapat dipinjam lagi.'
                        : "Jumlah melebihi yang tersedia: sisa {$tersedia} {$terkunci->satuan} dari {$terkunci->jumlah} {$terkunci->satuan}.",
                ]);
            }
            $pinjam = $terkunci->peminjaman()->create([
                'nama_peminjam' => trim($valid['nama_peminjam']),
                'nomor_hp' => isset($valid['nomor_hp'])
                    && trim((string) $valid['nomor_hp']) !== ''
                    ? trim((string) $valid['nomor_hp']) : null,
                'jumlah' => $jumlah,
                'tanggal_pinjam' => $valid['tanggal_pinjam'],
                'tanggal_rencana_kembali' => $valid['tanggal_rencana_kembali'],
                'keperluan' => trim($valid['keperluan']),
            ]);
            Audit::catat($request->user(), 'inventaris_dipinjamkan',
                $terkunci, [
                    'kode' => [$terkunci->kode, $terkunci->kode],
                    'peminjaman_id' => [null, $pinjam->id],
                    'nama_peminjam' => [null, $pinjam->nama_peminjam],
                    'nomor_hp' => [null,
                        $pinjam->nomor_hp === null ? null : '[terisi]'],
                    'jumlah_dipinjam' => [null, $jumlah],
                    'tanggal_pinjam' => [null, $valid['tanggal_pinjam']],
                    'tanggal_rencana_kembali' => [
                        null, $valid['tanggal_rencana_kembali'],
                    ],
                    'keperluan' => [null, '[terisi]'],
                ]);
        });

        return $this->tujuanDetail($request, $aset)->with(
            'status',
            "Aset {$aset->kode} dipinjamkan ke ".trim($valid['nama_peminjam']).'.',
        );
    }

    /**
     * Catat pengembalian peminjaman (v0.7.0), berizin
     * inventaris.ubah. Kondisi saat kembali tercatat pada
     * peminjaman; untuk aset satuan kondisi aset ikut diperbarui,
     * untuk massal sebagian kondisi keseluruhan tidak ditebak.
     */
    public function kembalikan(
        Request $request,
        AsetDesa $aset,
        PeminjamanAset $peminjaman,
    ): RedirectResponse {
        if ($peminjaman->aset_desa_id !== $aset->id) {
            abort(404);
        }
        $hariIni = WaktuSurat::sekarang()->format('Y-m-d');
        $valid = $request->validate([
            'tanggal_kembali' => [
                'required', 'date_format:Y-m-d',
                'before_or_equal:'.$hariIni,
            ],
            'kondisi_kembali' => [
                'required', Rule::in(array_keys(AsetDesa::KONDISI)),
            ],
            'catatan_kembali' => ['nullable', 'string', 'max:500'],
        ], [
            'tanggal_kembali.required' => 'Tanggal kembali wajib diisi.',
            'tanggal_kembali.before_or_equal' => 'Tanggal kembali tidak boleh di masa depan.',
            'kondisi_kembali.required' => 'Kondisi saat kembali wajib dipilih.',
            'kondisi_kembali.in' => 'Kondisi saat kembali tidak dikenal.',
        ]);

        DB::transaction(function () use ($request, $aset, $peminjaman, $valid): void {
            $terkunci = AsetDesa::query()->whereKey($aset->getKey())
                ->lockForUpdate()->firstOrFail();
            $pinjam = PeminjamanAset::query()
                ->whereKey($peminjaman->getKey())
                ->where('aset_desa_id', $terkunci->id)
                ->lockForUpdate()->firstOrFail();
            if (! $pinjam->masihDipinjam()) {
                throw ValidationException::withMessages([
                    'tanggal_kembali' => 'Peminjaman ini sudah dicatat kembali sebelumnya.',
                ]);
            }
            if ($valid['tanggal_kembali']
                < $pinjam->tanggal_pinjam->format('Y-m-d')) {
                throw ValidationException::withMessages([
                    'tanggal_kembali' => 'Tanggal kembali tidak boleh sebelum tanggal pinjam ('
                        .$pinjam->tanggal_pinjam->format('Y-m-d').').',
                ]);
            }
            $kondisiLama = $terkunci->kondisi;
            $pinjam->update([
                'tanggal_kembali' => $valid['tanggal_kembali'],
                'kondisi_kembali' => $valid['kondisi_kembali'],
                'catatan_kembali' => isset($valid['catatan_kembali'])
                    && trim((string) $valid['catatan_kembali']) !== ''
                    ? trim((string) $valid['catatan_kembali']) : null,
            ]);
            if (AsetDesa::satuan(
                $terkunci->kategori, $terkunci->pencatatan,
            )) {
                $terkunci->update(['kondisi' => $valid['kondisi_kembali']]);
            }
            Audit::catat($request->user(), 'inventaris_dikembalikan',
                $terkunci, [
                    'kode' => [$terkunci->kode, $terkunci->kode],
                    'peminjaman_id' => [$pinjam->id, $pinjam->id],
                    'nama_peminjam' => [
                        $pinjam->nama_peminjam, $pinjam->nama_peminjam,
                    ],
                    'jumlah_dipinjam' => [$pinjam->jumlah, $pinjam->jumlah],
                    'tanggal_kembali' => [null, $valid['tanggal_kembali']],
                    'kondisi_kembali' => [null, $valid['kondisi_kembali']],
                    'kondisi' => [$kondisiLama, $terkunci->kondisi],
                ]);
        });

        return $this->tujuanDetail($request, $aset)->with(
            'status',
            "Pengembalian aset {$aset->kode} berhasil dicatat.",
        );
    }

    /**
     * Hapus permanen beserta fotonya. Berizin inventaris.hapus
     * (tidak masuk paket operator, tetap admin/izin manual) dan
     * tercatat audit log tanpa nilai aset dan tanpa path foto.
     * Wajib lewat hapuskan beralasan dulu: aset aktif tidak bisa
     * dihapus permanen langsung.
     */
    public function destroy(Request $request, AsetDesa $aset): RedirectResponse
    {
        DB::transaction(function () use ($request, $aset): void {
            $terkunci = AsetDesa::query()->whereKey($aset->getKey())
                ->lockForUpdate()->firstOrFail();
            if ($terkunci->peminjamanAktif()->exists()) {
                throw ValidationException::withMessages([
                    'aset' => 'Aset ini sedang dipinjam warga. Catat pengembaliannya dulu sebelum menghapus permanen.',
                ]);
            }
            if ($terkunci->status !== AsetDesa::STATUS_DIHAPUSKAN) {
                throw ValidationException::withMessages([
                    'aset' => 'Aset aktif tidak bisa dihapus permanen langsung. Hapuskan dulu dengan alasan dan tanggal penghapusan, baru hapus permanen dari catatan yang sudah dihapuskan.',
                ]);
            }
            $fotoLama = $terkunci->foto_path;
            Audit::catat($request->user(), 'inventaris_dihapus_permanen',
                $terkunci, [
                    'kode' => [$terkunci->kode, null],
                    'nama' => [$terkunci->nama, null],
                    'kategori' => [$terkunci->kategori, null],
                    'status' => [$terkunci->status, null],
                    // Alasan hapuskan ikut di baris permanen agar
                    // satu baris log ini tetap bermakna penuh.
                    'alasan_penghapusan' => [$terkunci->alasan_penghapusan, null],
                    'tanggal_penghapusan' => [
                        $terkunci->tanggal_penghapusan?->format('Y-m-d'), null,
                    ],
                    'foto' => [self::penandaFoto($fotoLama), null],
                ]);
            $terkunci->delete();
            if ($fotoLama !== null) {
                DB::afterCommit(fn () => FotoPenduduk::hapus($fotoLama));
            }
        });

        $tujuan = $request->user()->can('inventaris.lihat')
            ? redirect()->route('inventaris.index')
            : redirect()->route('beranda');

        return $tujuan->with('status', 'Aset berhasil dihapus permanen.');
    }

    /**
     * Foto aset dari disk privat. Path harus berprefix
     * inventaris/foto dan bersih dari traversal (PathFoto); tanpa
     * foto, berkas hilang, atau path rusak semua 404 yang sama.
     */
    public function foto(AsetDesa $aset): StreamedResponse
    {
        if (! PathFoto::sah($aset->foto_path, self::DIREKTORI_FOTO.'/')
            || ! FotoPenduduk::pastikanPrivat($aset->foto_path)) {
            abort(404);
        }

        return Storage::disk('privat')->response($aset->foto_path);
    }

    /**
     * Ekspor CSV hasil saring yang sama persis dengan daftar
     * (filter dan kueri yang sama, tanpa paginasi), berizin
     * inventaris.ekspor. Pola ekspor surat/penduduk: tercatat
     * audit, sel diamankan dari injeksi rumus, escape fputcsv
     * kosong agar kutip digandakan sesuai RFC 4180. Kolom lengkap
     * aset termasuk status dan penghapusan; tanpa path foto.
     */
    public function ekspor(Request $request): StreamedResponse
    {
        $filter = $this->filter($request);
        $jumlah = $this->kueri($filter)->count();
        Audit::catat($request->user(), 'inventaris_diekspor',
            $request->user(), [
                'jumlah_baris' => [null, $jumlah],
                'filter' => [null, $this->filterAudit($filter)],
            ]);

        $namaBerkas = 'inventaris-aset-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($filter): void {
            $keluar = fopen('php://output', 'w');
            fwrite($keluar, "\xEF\xBB\xBF");
            fputcsv($keluar, [
                'Kode', 'Nama', 'Kategori', 'Pencatatan', 'Jumlah', 'Satuan',
                'Kondisi', 'Lokasi', 'Penanggung Jawab',
                'Tahun Perolehan', 'Sumber Perolehan',
                'Nilai Perolehan', 'Status', 'Alasan Penghapusan',
                'Tanggal Penghapusan', 'Keterangan',
            ], ',', '"', '');
            // Streaming per potongan agar hemat memori di shared
            // hosting, urutan sama dengan daftar.
            $this->kueri($filter)
                ->chunk(500, function ($baris) use ($keluar): void {
                    foreach ($baris as $a) {
                        fputcsv($keluar, array_map(
                            fn ($nilai): string => $this->amanCsv(
                                (string) ($nilai ?? ''),
                            ),
                            [
                                $a->kode,
                                $a->nama,
                                $a->labelKategori(),
                                $a->labelPencatatan(),
                                $a->jumlah,
                                $a->satuan,
                                $a->labelKondisi(),
                                $a->lokasi,
                                $a->penanggung_jawab,
                                $a->tahun_perolehan,
                                $a->sumber_perolehan,
                                $a->nilai_perolehan,
                                $a->labelStatus(),
                                $a->alasan_penghapusan,
                                $a->tanggal_penghapusan
                                    ?->format('Y-m-d'),
                                $a->keterangan,
                            ],
                        ), ',', '"', '');
                    }
                });
            fclose($keluar);
        }, $namaBerkas, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Cetak laporan inventaris terang kop desa (pola cetak
     * surat), berizin inventaris.lihat. Tabelnya aset AKTIF hasil
     * saring yang sama dengan daftar (status query apa pun
     * dipaksa aktif: laporan resmi tidak mencampur aset yang
     * sudah dihapuskan), lengkap total nilai dan ruang tanda
     * tangan kepala desa. Tercatat audit inventaris_dicetak
     * seperti ekspor, sesuai janji panduan operator.
     */
    public function cetak(Request $request): Response
    {
        $filter = $this->filter($request);
        $filter['status'] = AsetDesa::STATUS_AKTIF;
        $aset = $this->kueri($filter)->get();
        Audit::catat($request->user(), 'inventaris_dicetak',
            $request->user(), [
                'jumlah_baris' => [null, $aset->count()],
                'filter' => [null, $this->filterAudit($filter)],
            ]);
        $pengaturan = PengaturanDesa::current();

        return Inertia::render('Inventaris/Cetak', [
            'kop' => $this->kop($pengaturan),
            'aset' => $aset->map(fn (AsetDesa $a): array => [
                'id' => $a->id,
                'kode' => $a->kode,
                'nama' => $a->nama,
                'kategori_label' => $a->labelKategori(),
                'pencatatan' => $a->pencatatan,
                'pencatatan_label' => $a->labelPencatatan(),
                'jumlah' => $a->jumlah,
                'satuan' => $a->satuan,
                'kondisi_label' => $a->labelKondisi(),
                'lokasi' => $a->lokasi,
                'penanggung_jawab' => $a->penanggung_jawab,
                'tahun_perolehan' => $a->tahun_perolehan,
                'sumber_perolehan' => $a->sumber_perolehan,
                'nilai_perolehan' => $a->nilai_perolehan,
            ])->all(),
            'total' => [
                'jumlah_aset' => $aset->count(),
                'total_unit' => (int) $aset->sum('jumlah'),
                'total_nilai' => (int) $aset->sum('nilai_perolehan'),
            ],
            'filter' => $filter,
            'saring' => $this->keteranganSaring($filter),
            'tanggal_label' => RenderSurat::formatTanggalIndonesia(
                WaktuSurat::sekarang(),
            ),
            'penandatangan' => [
                // Kepala masa lewat tidak dipakai; fallback manual
                // nama pengaturan berbeda tetap dihormati.
                'nama' => PerangkatDesa::namaKepalaDesaSah(
                    $pengaturan->nama_kepala_desa,
                ),
                'jabatan' => 'Kepala Desa',
            ],
        ]);
    }

    /**
     * Label QR banyak aset aktif hasil saring, satu lembar.
     * QR hanya berisi URL detail panel; membukanya tetap wajib
     * login berizin inventaris.lihat dan nilai aset tidak ikut.
     */
    public function label(Request $request): Response
    {
        $filter = $this->filter($request);
        $filter['status'] = AsetDesa::STATUS_AKTIF;

        return $this->halamanLabel($this->kueri($filter)->get());
    }

    /** Label QR satu barang (barang massal: label kelompok). */
    public function labelSatu(AsetDesa $aset): Response
    {
        return $this->halamanLabel(collect([$aset]));
    }

    /** @param  Collection<int, AsetDesa>  $aset */
    private function halamanLabel($aset): Response
    {
        $pengaturan = PengaturanDesa::current();

        return Inertia::render('Inventaris/Label', [
            'nama_desa' => 'Desa '.trim((string) $pengaturan->nama_desa),
            'aset' => $aset->map(fn (AsetDesa $a): array => [
                'id' => $a->id,
                'kode' => $a->kode,
                'nama' => $a->nama,
                'kategori_label' => $a->labelKategori(),
                'pencatatan' => $a->pencatatan,
                'pencatatan_label' => $a->labelPencatatan(),
                'jumlah' => $a->jumlah,
                'satuan' => $a->satuan,
                'url_detail' => route('inventaris.show', $a->id),
            ])->all(),
        ]);
    }

    /**
     * Keterangan saring yang benar-benar diterapkan laporan
     * cetak, untuk dicetak di bawah judul agar kertasnya jujur
     * soal cakupan tabel. Kosong berarti semua aset aktif.
     *
     * @param  array{q: string, kategori: string, kondisi: string,
     *               lokasi: string, status: string, urut: string}  $filter
     * @return list<string>
     */
    private function keteranganSaring(array $filter): array
    {
        $saring = [];
        if ($filter['q'] !== '') {
            $saring[] = 'Kata cari: '.$filter['q'];
        }
        if ($filter['kategori'] !== '') {
            $saring[] = 'Kategori: '.AsetDesa::KATEGORI[$filter['kategori']];
        }
        if ($filter['kondisi'] !== '') {
            $saring[] = 'Kondisi: '.AsetDesa::KONDISI[$filter['kondisi']];
        }
        if ($filter['lokasi'] !== '') {
            $saring[] = 'Lokasi: '.$filter['lokasi'];
        }

        return $saring;
    }

    /**
     * Filter untuk audit ekspor/cetak: teks bebas (kata cari dan
     * lokasi) berupa deretan digit panjang, mis. NIK yang salah
     * ketik, tidak boleh tersimpan utuh di audit log, sama
     * seperti ekspor surat.
     *
     * @param  array{q: string, kategori: string, kondisi: string,
     *               lokasi: string, status: string, urut: string}  $filter
     * @return array{q: string, kategori: string, kondisi: string,
     *               lokasi: string, status: string, urut: string}
     */
    private function filterAudit(array $filter): array
    {
        $samarkanDigit = fn (string $teks): string => (string) preg_replace_callback(
            '/\d{6,}/',
            fn (array $cocok): string => strlen($cocok[0]) === 16
                ? Penduduk::samarkan($cocok[0]) : '***',
            $teks,
        );
        $filter['q'] = $samarkanDigit($filter['q']);
        $filter['lokasi'] = $samarkanDigit($filter['lokasi']);

        return $filter;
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
     * URL logo kop hanya untuk berkas logo yang dikenal
     * bentuknya, pola yang sama dengan cetak surat.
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

    /** Cegah injeksi rumus saat CSV dibuka di aplikasi spreadsheet. */
    private function amanCsv(string $nilai): string
    {
        $tanpaSpasiDepan = ltrim($nilai, " \t\r\n");

        return preg_match('/^[=+\-@]/', $tanpaSpasiDepan) === 1
            ? "'".$tanpaSpasiDepan : $nilai;
    }

    /**
     * Filter daftar dari query string. Nilai kategori/kondisi/urut
     * yang tidak dikenal dibuang ke bawaan, bukan error; status
     * bawaan aktif, "semua" menampilkan aktif dan dihapuskan.
     *
     * @return array{q: string, kategori: string, kondisi: string,
     *               lokasi: string, status: string, urut: string}
     */
    private function filter(Request $request): array
    {
        $teks = fn (string $kunci): string => is_string($request->query($kunci))
            ? trim($request->query($kunci)) : '';
        $kategori = $teks('kategori');
        $kondisi = $teks('kondisi');
        $status = $teks('status');
        $urut = $teks('urut');

        return [
            'q' => mb_substr($teks('q'), 0, 100),
            'kategori' => array_key_exists($kategori, AsetDesa::KATEGORI)
                ? $kategori : '',
            'kondisi' => array_key_exists($kondisi, AsetDesa::KONDISI)
                ? $kondisi : '',
            'lokasi' => mb_substr($teks('lokasi'), 0, 200),
            'status' => in_array($status, [
                AsetDesa::STATUS_AKTIF, AsetDesa::STATUS_DIHAPUSKAN,
                'dipinjam', 'semua',
            ], true) ? $status : AsetDesa::STATUS_AKTIF,
            'urut' => in_array($urut, ['terbaru', 'kode', 'nama'], true)
                ? $urut : 'terbaru',
        ];
    }

    /**
     * @param  array{q: string, kategori: string, kondisi: string,
     *               lokasi: string, status: string, urut: string}  $filter
     * @return Builder<AsetDesa>
     */
    private function kueri(array $filter): Builder
    {
        $query = AsetDesa::query()
            // Jumlah unit sedang dipinjam untuk badge daftar,
            // tanpa kueri per baris.
            ->withSum('peminjamanAktif as jumlah_dipinjam', 'jumlah')
            ->with(['peminjamanAktif' => fn ($q) => $q
                ->orderBy('tanggal_rencana_kembali')->orderBy('id')]);

        if ($filter['status'] === 'dipinjam') {
            $query->where('status', AsetDesa::STATUS_AKTIF)
                ->whereHas('peminjamanAktif');
        } elseif ($filter['status'] !== 'semua') {
            $query->where('status', $filter['status']);
        }
        if ($filter['kategori'] !== '') {
            $query->where('kategori', $filter['kategori']);
        }
        if ($filter['kondisi'] !== '') {
            $query->where('kondisi', $filter['kondisi']);
        }
        if ($filter['lokasi'] !== '') {
            $query->where('lokasi', $filter['lokasi']);
        }
        if ($filter['q'] !== '') {
            $cari = $filter['q'];
            // Kode tersimpan ternormalisasi huruf besar, jadi kata
            // kunci kode dinormalisasi yang sama sebelum dicocokkan.
            $cariKode = AsetDesa::normalisasiKode($cari);
            $query->where(function (Builder $dalam) use ($cari, $cariKode): void {
                PolaCari::cocok($dalam, 'kode', $cariKode);
                PolaCari::cocok($dalam, 'nama', $cari, 'or');
            });
        }

        match ($filter['urut']) {
            'kode' => $query->orderBy('kode')->orderBy('id'),
            'nama' => $query->orderBy('nama')->orderBy('kode'),
            default => $query->latest()->latest('id'),
        };

        return $query;
    }

    /**
     * Ringkasan aset aktif per kategori dan per kondisi: jumlah
     * catatan aset dan total unit saja, tanpa nominal rupiah.
     * Semua slug katalog selalu tampil, nol bila belum ada.
     *
     * @return array<string, mixed>
     */
    private function ringkasan(): array
    {
        $per = function (string $kolom, array $katalog): array {
            $baris = AsetDesa::query()->aktif()
                ->selectRaw(
                    "{$kolom} as slug, COUNT(*) as jumlah_aset, "
                    .'COALESCE(SUM(jumlah), 0) as total_unit',
                )
                ->groupBy($kolom)
                ->get()
                ->keyBy('slug');

            return collect($katalog)
                ->map(fn (string $label, string $slug): array => [
                    'nilai' => $slug,
                    'label' => $label,
                    'jumlah_aset' => (int) ($baris[$slug]->jumlah_aset ?? 0),
                    'total_unit' => (int) ($baris[$slug]->total_unit ?? 0),
                ])->values()->all();
        };

        $kategori = $per('kategori', AsetDesa::KATEGORI);
        $kondisi = $per('kondisi', AsetDesa::KONDISI);

        $hariIni = WaktuSurat::sekarang()->format('Y-m-d');
        $pinjamAktif = PeminjamanAset::query()->aktif()
            ->whereHas('aset', fn (Builder $q) => $q->aktif());

        return [
            'kategori' => $kategori,
            'kondisi' => $kondisi,
            'total' => [
                'jumlah_aset' => array_sum(array_column($kategori, 'jumlah_aset')),
                'total_unit' => array_sum(array_column($kategori, 'total_unit')),
            ],
            'dipinjam' => [
                'jumlah_aset' => (clone $pinjamAktif)
                    ->distinct()->count('aset_desa_id'),
                'total_unit' => (int) (clone $pinjamAktif)->sum('jumlah'),
                'terlambat' => (clone $pinjamAktif)
                    ->where('tanggal_rencana_kembali', '<', $hariIni)
                    ->count(),
            ],
        ];
    }

    /**
     * Blokir ubah pencatatan massal berjumlah lebih dari 1 menjadi
     * satuan (termasuk lewat kategori terkunci satuan), agar
     * jumlah tidak hilang diam-diam. Jalan sahnya: kurangi jumlah
     * menjadi 1 dulu selagi massal, atau catat unit lain sebagai
     * data tersendiri.
     */
    private function pastikanTidakMassalKeSatuan(
        AsetDesa $aset,
        string $kategoriBaru,
        string $pencatatanBaru,
    ): void {
        if ($aset->pencatatan === AsetDesa::PENCATATAN_MASSAL
            && $aset->jumlah > 1
            && AsetDesa::satuan($kategoriBaru, $pencatatanBaru)) {
            throw ValidationException::withMessages([
                'pencatatan' => "Pencatatan massal aset ini berjumlah {$aset->jumlah} {$aset->satuan}, jadi tidak bisa diubah menjadi satuan karena {$aset->jumlah} {$aset->satuan} itu akan hilang dari catatan. Kurangi jumlahnya menjadi 1 dulu selagi tetap massal bila memang tinggal satu, atau catat unit lainnya sebagai data tersendiri berkode sendiri.",
            ]);
        }
    }

    /**
     * Validasi ketat form tambah/ubah. Kode dinormalisasi (spasi
     * tepi dibuang, huruf besar) sebelum cek format dan keunikan,
     * jadi "ast-001" bertabrakan dengan "AST-001" dan pesannya
     * menyebut kode ternormalisasi yang sudah dipakai. Angka
     * harus bilangan bulat murni, slug kategori/kondisi daftar
     * putih katalog, tahun wajar, nilai tidak negatif.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function validasi(array $input, ?int $abaikanId): array
    {
        foreach (self::KOLOM as $kolom) {
            if (isset($input[$kolom]) && is_string($input[$kolom])) {
                $input[$kolom] = trim($input[$kolom]);
            }
        }
        if (isset($input['kode']) && is_string($input['kode'])) {
            $input['kode'] = AsetDesa::normalisasiKode($input['kode']);
        }
        foreach (['lokasi', 'penanggung_jawab', 'tahun_perolehan',
            'sumber_perolehan', 'keterangan'] as $opsional) {
            if (($input[$opsional] ?? null) === '') {
                $input[$opsional] = null;
            }
        }
        if (($input['nilai_perolehan'] ?? null) === ''
            || ($input['nilai_perolehan'] ?? null) === null) {
            $input['nilai_perolehan'] = 0;
        }
        // Kategori terkunci satuan (tanah, gedung dan bangunan,
        // jalan/irigasi/jaringan, konstruksi dalam pengerjaan)
        // tidak pernah massal: normalisasi diam-diam agar ubah
        // sebagian data lama tetap ramah, bukan ditolak.
        if (in_array(
            (string) ($input['kategori'] ?? ''),
            AsetDesa::KATEGORI_TERKUNCI_SATUAN,
            true,
        )) {
            $input['pencatatan'] = AsetDesa::PENCATATAN_SATUAN;
        }

        $bilanganBulat = function (string $label): Closure {
            return function (string $atribut, mixed $nilai, Closure $gagal) use ($label): void {
                $sah = is_int($nilai)
                    || (is_string($nilai) && preg_match('/^-?\d+$/', $nilai) === 1);
                if (! $sah) {
                    $gagal("{$label} harus berupa bilangan bulat.");
                }
            };
        };
        $tahunMaks = (int) date('Y') + 1;

        $data = Validator::make($input, [
            'kode' => [
                'required', 'string', 'max:50',
                'regex:/^[A-Z0-9][A-Z0-9.\/_-]*$/',
                Rule::unique('aset_desa', 'kode')->ignore($abaikanId),
            ],
            'nama' => ['required', 'string', 'max:200'],
            'kategori' => [
                'required', Rule::in(array_keys(AsetDesa::KATEGORI)),
            ],
            'pencatatan' => [
                'required', Rule::in(array_keys(AsetDesa::PENCATATAN)),
            ],
            'jumlah' => [
                'required', $bilanganBulat('Jumlah'),
                'integer', 'min:1', 'max:1000000',
                function (string $atribut, mixed $nilai, Closure $gagal) use ($input): void {
                    $kategori = (string) ($input['kategori'] ?? '');
                    $pencatatan = (string) ($input['pencatatan'] ?? '');
                    if (AsetDesa::satuan($kategori, $pencatatan)
                        && (int) $nilai !== 1) {
                        $gagal('Pencatatan satuan berarti satu data satu barang dengan kode inventaris sendiri, jadi jumlahnya harus 1: elektronik, kendaraan, dan mesin bernomor seri selalu satuan, begitu juga tanah, gedung dan bangunan, jalan/irigasi/jaringan, dan konstruksi dalam pengerjaan. Pencatatan massal hanya untuk barang semerk tanpa nomor seri seperti kursi atau meja.');
                    }
                },
            ],
            'satuan' => ['required', 'string', 'max:30'],
            'kondisi' => [
                'required', Rule::in(array_keys(AsetDesa::KONDISI)),
            ],
            'lokasi' => ['nullable', 'string', 'max:200'],
            'penanggung_jawab' => ['nullable', 'string', 'max:100'],
            'tahun_perolehan' => [
                'nullable', $bilanganBulat('Tahun perolehan'),
                'integer', 'between:1900,'.$tahunMaks,
            ],
            'sumber_perolehan' => ['nullable', 'string', 'max:100'],
            'nilai_perolehan' => [
                'required', $bilanganBulat('Nilai perolehan'),
                'integer', 'min:0', 'max:999999999999999',
            ],
            'keterangan' => ['nullable', 'string', 'max:5000'],
        ], [
            'kode.required' => 'Kode aset wajib diisi.',
            'kode.max' => 'Kode aset paling banyak 50 karakter.',
            'kode.regex' => 'Kode aset hanya boleh berisi huruf, angka, titik, garis miring, garis bawah, dan tanda hubung, diawali huruf atau angka.',
            'kode.unique' => 'Kode aset :input sudah dipakai aset lain. Gunakan kode yang berbeda.',
            'nama.required' => 'Nama aset wajib diisi.',
            'nama.max' => 'Nama aset paling banyak 200 karakter.',
            'kategori.required' => 'Kategori aset wajib dipilih.',
            'kategori.in' => 'Kategori aset tidak dikenal.',
            'pencatatan.required' => 'Pencatatan aset wajib dipilih: satuan atau massal.',
            'pencatatan.in' => 'Pencatatan aset tidak dikenal, pilih satuan atau massal.',
            'jumlah.required' => 'Jumlah aset wajib diisi.',
            'jumlah.min' => 'Jumlah aset minimal 1.',
            'jumlah.max' => 'Jumlah aset terlalu besar.',
            'satuan.required' => 'Satuan aset wajib diisi, misalnya unit atau bidang.',
            'satuan.max' => 'Satuan aset paling banyak 30 karakter.',
            'kondisi.required' => 'Kondisi aset wajib dipilih.',
            'kondisi.in' => 'Kondisi aset tidak dikenal.',
            'lokasi.max' => 'Lokasi paling banyak 200 karakter.',
            'penanggung_jawab.max' => 'Penanggung jawab paling banyak 100 karakter.',
            'tahun_perolehan.between' => "Tahun perolehan harus antara 1900 dan {$tahunMaks}.",
            'sumber_perolehan.max' => 'Sumber perolehan paling banyak 100 karakter.',
            'nilai_perolehan.min' => 'Nilai perolehan tidak boleh negatif.',
            'nilai_perolehan.max' => 'Nilai perolehan terlalu besar.',
            'keterangan.max' => 'Keterangan paling banyak 5000 karakter.',
        ])->validate();

        return [
            'kode' => $data['kode'],
            'nama' => $data['nama'],
            'kategori' => $data['kategori'],
            'pencatatan' => $data['pencatatan'],
            'jumlah' => (int) $data['jumlah'],
            'satuan' => $data['satuan'],
            'kondisi' => $data['kondisi'],
            'lokasi' => $data['lokasi'] ?? null,
            'penanggung_jawab' => $data['penanggung_jawab'] ?? null,
            'tahun_perolehan' => isset($data['tahun_perolehan'])
                ? (int) $data['tahun_perolehan'] : null,
            'sumber_perolehan' => $data['sumber_perolehan'] ?? null,
            'nilai_perolehan' => (int) $data['nilai_perolehan'],
            'keterangan' => $data['keterangan'] ?? null,
        ];
    }

    /**
     * Simpan foto opsional ke disk privat folder inventaris,
     * di-encode ulang pola FotoPenduduk sehingga EXIF hilang.
     */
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

        return FotoPenduduk::simpan($request->file('foto'), self::DIREKTORI_FOTO);
    }

    /** Tabrakan unik balapan menjadi galat kode yang ramah. */
    private function terjemahkanQuery(
        QueryException $e,
        string $kode,
    ): ValidationException {
        if (PelanggaranUnik::adalah($e)) {
            return ValidationException::withMessages([
                'kode' => "Kode aset {$kode} sudah dipakai aset lain. Gunakan kode yang berbeda.",
            ]);
        }
        throw $e;
    }

    /**
     * Detail wajib inventaris.lihat; penambah/pengubah tanpa izin
     * itu diarahkan ke beranda, bukan halaman yang menolaknya.
     */
    private function tujuanDetail(Request $request, AsetDesa $aset): RedirectResponse
    {
        return $request->user()->can('inventaris.lihat')
            ? redirect()->route('inventaris.show', $aset)
            : redirect()->route('beranda');
    }

    /** @return array<string, bool> */
    private function izin(Request $request): array
    {
        $user = $request->user();

        return [
            'lihat' => $user->can('inventaris.lihat'),
            'tambah' => $user->can('inventaris.tambah'),
            'ubah' => $user->can('inventaris.ubah'),
            'hapus' => $user->can('inventaris.hapus'),
            'ekspor' => $user->can('inventaris.ekspor'),
        ];
    }

    /** @return array<string, mixed> */
    private function baris(AsetDesa $aset): array
    {
        // Daftar membawa jumlah_dipinjam dari withSum kueri();
        // detail/form menghitung langsung dari relasi.
        $jumlahDipinjam = $aset->getAttribute('jumlah_dipinjam') !== null
            ? (int) $aset->getAttribute('jumlah_dipinjam')
            : $aset->jumlahDipinjam();
        $aktif = $aset->relationLoaded('peminjamanAktif')
            ? $aset->peminjamanAktif
            : $aset->peminjamanAktif()
                ->orderBy('tanggal_rencana_kembali')->orderBy('id')->get();

        return [
            'id' => $aset->id,
            'kode' => $aset->kode,
            'nama' => $aset->nama,
            'kategori' => $aset->kategori,
            'kategori_label' => $aset->labelKategori(),
            'pencatatan' => $aset->pencatatan,
            'pencatatan_label' => $aset->labelPencatatan(),
            'jumlah' => $aset->jumlah,
            'satuan' => $aset->satuan,
            'kondisi' => $aset->kondisi,
            'kondisi_label' => $aset->labelKondisi(),
            'lokasi' => $aset->lokasi,
            'status' => $aset->status,
            'status_label' => $aset->labelStatus(),
            'dipinjam' => $jumlahDipinjam > 0,
            'jumlah_dipinjam' => $jumlahDipinjam,
            'jumlah_tersedia' => max(0, $aset->jumlah - $jumlahDipinjam),
            'peminjam_aktif' => $aktif
                ->map(fn (PeminjamanAset $p): string => $p->nama_peminjam)
                ->all(),
            'pinjam_terlambat' => $aktif
                ->contains(fn (PeminjamanAset $p): bool => $p->terlambat()),
            'ada_foto' => PathFoto::sah(
                $aset->foto_path, self::DIREKTORI_FOTO.'/',
            ),
            // Thumbnail daftar memakai rute foto berizin yang
            // sama dengan detail; null bila tanpa foto/path rusak.
            'foto_url' => PathFoto::sah(
                $aset->foto_path, self::DIREKTORI_FOTO.'/',
            ) ? "/admin/inventaris/{$aset->id}/foto" : null,
        ];
    }

    /** @return array<string, mixed> */
    private function detail(AsetDesa $aset): array
    {
        return [
            ...$this->baris($aset),
            'nilai_perolehan' => $aset->nilai_perolehan,
            'penanggung_jawab' => $aset->penanggung_jawab,
            'tahun_perolehan' => $aset->tahun_perolehan,
            'sumber_perolehan' => $aset->sumber_perolehan,
            'keterangan' => $aset->keterangan,
            'alasan_penghapusan' => $aset->alasan_penghapusan,
            'tanggal_penghapusan' => $aset->tanggal_penghapusan
                ?->format('Y-m-d'),
            'created_at' => $aset->created_at?->toIso8601String(),
            'updated_at' => $aset->updated_at?->toIso8601String(),
            // Riwayat peminjaman terbaru dulu; yang masih
            // dipinjam membawa tombol Kembalikan di detail.
            'peminjaman' => $aset->peminjaman()
                ->orderByDesc('tanggal_pinjam')->orderByDesc('id')
                ->get()
                ->map(fn (PeminjamanAset $p): array => [
                    'id' => $p->id,
                    'nama_peminjam' => $p->nama_peminjam,
                    'nomor_hp' => $p->nomor_hp,
                    'jumlah' => $p->jumlah,
                    'tanggal_pinjam' => $p->tanggal_pinjam->format('Y-m-d'),
                    'tanggal_rencana_kembali' => $p->tanggal_rencana_kembali->format('Y-m-d'),
                    'tanggal_kembali' => $p->tanggal_kembali?->format('Y-m-d'),
                    'kondisi_kembali' => $p->kondisi_kembali,
                    'kondisi_kembali_label' => $p->labelKondisiKembali(),
                    'keperluan' => $p->keperluan,
                    'catatan_kembali' => $p->catatan_kembali,
                    'masih_dipinjam' => $p->masihDipinjam(),
                    'terlambat' => $p->terlambat(),
                ])->all(),
        ];
    }

    /**
     * Nilai mentah untuk membandingkan perubahan; penyamaran
     * nilai sensitif dilakukan saat menulis audit di
     * perubahanAudit, bukan di sini, agar perubahan nilai saja
     * tetap terdeteksi sebagai perubahan.
     *
     * @return array<string, mixed>
     */
    private function ringkas(AsetDesa $aset): array
    {
        return [
            'kode' => $aset->kode,
            'nama' => $aset->nama,
            'kategori' => $aset->kategori,
            'pencatatan' => $aset->pencatatan,
            'jumlah' => $aset->jumlah,
            'satuan' => $aset->satuan,
            'kondisi' => $aset->kondisi,
            'lokasi' => $aset->lokasi,
            'penanggung_jawab' => $aset->penanggung_jawab,
            'tahun_perolehan' => $aset->tahun_perolehan,
            'sumber_perolehan' => $aset->sumber_perolehan,
            'nilai_perolehan' => $aset->nilai_perolehan,
            'keterangan' => $aset->keterangan,
            'foto' => $aset->foto_path,
        ];
    }

    /**
     * @param  array<string, mixed>  $sebelum
     * @return array<string, array{mixed, mixed}>
     */
    private function perubahanAudit(array $sebelum, AsetDesa $sesudah): array
    {
        // Samarkan saat menulis audit: nilai perolehan sensitif
        // dan isi keterangan cukup dibuktikan berubah, foto
        // berupa penanda hash tanpa path berkas.
        $samarkan = fn (string $kolom, mixed $nilai): mixed => match ($kolom) {
            'nilai_perolehan' => $nilai === 0 ? 0 : '[terisi]',
            'keterangan' => $nilai === null ? null : '[terisi]',
            'foto' => self::penandaFoto($nilai),
            default => $nilai,
        };
        $perubahan = [];
        foreach ($this->ringkas($sesudah) as $kolom => $nilai) {
            $lama = $sebelum[$kolom] ?? null;
            if ($lama !== $nilai) {
                $perubahan[$kolom] = [
                    $samarkan($kolom, $lama), $samarkan($kolom, $nilai),
                ];
            }
        }

        return $perubahan;
    }

    /** Penanda foto audit: hash pendek path, tanpa membocorkannya. */
    private static function penandaFoto(?string $foto): ?string
    {
        return $foto === null
            ? null
            : 'foto:'.substr(hash('sha256', $foto), 0, 16);
    }

    /**
     * @param  array<string, string>  $peta
     * @return list<array{nilai: string, label: string}>
     */
    private function pilihan(array $peta): array
    {
        return collect($peta)
            ->map(fn (string $label, string $nilai): array => [
                'nilai' => $nilai, 'label' => $label,
            ])->values()->all();
    }
}
