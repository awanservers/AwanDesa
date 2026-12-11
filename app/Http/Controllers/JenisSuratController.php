<?php

namespace App\Http\Controllers;

use App\Models\JenisSurat;
use App\Support\Audit;
use App\Support\KatalogJenisSurat;
use App\Support\RenderSurat;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Kelola jenis surat layanan operator (fase 2). Semua aksi berizin
 * surat.ubah, termasuk daftar: kelola jenis adalah wilayah pengelola,
 * operator penerbit cukup memilih jenis aktif saat membuat surat.
 *
 * Jenis baku (kunci_baku terisi) redaksi/kode/namanya boleh diubah
 * admin, tetapi kunci_baku dan izinkan_nonaktif terkunci di server —
 * aturan penduduk nonaktif per jenis baku dinyatakan aplikasi, bukan
 * pilihan admin. Jenis buatan desa bebas mengatur izinkan_nonaktif
 * dan flag itu dihormati SuratService (meninggal dan pindah).
 * Hapus keras hanya untuk jenis yang belum pernah dipakai surat;
 * jenis baku yang dihapus dicatat tombstone agar sinkronisasi
 * update/restore tidak menghidupkannya lagi, jenis terpakai hanya
 * dapat dinonaktifkan agar arsip lama tetap utuh.
 */
class JenisSuratController extends Controller
{
    /**
     * Batas form jenis surat. Cukup longgar untuk hasil
     * sinkronisasi katalog: desa yang sudah memakai 20 field
     * buatan sendiri dapat menerima sampai 13 field baku
     * kelahiran, dan redaksi yang hampir menyentuh batas lama
     * 20000 karakter menerima sisipan placeholder baku. Nilai
     * tersimpan yang sudah melewati batas ini tetap boleh
     * disimpan apa adanya (lihat validasi), agar sinkronisasi
     * tidak pernah mengunci admin dari formnya sendiri.
     */
    private const MAKS_FIELD_TAMBAHAN = 40;

    private const MAKS_REDAKSI = 30000;

    /** Label Indonesia placeholder daftar putih untuk editor redaksi. */
    private const LABEL_PLACEHOLDER = [
        'nama' => 'Nama warga',
        'nik' => 'NIK',
        'tempat_lahir' => 'Tempat lahir',
        'tanggal_lahir' => 'Tanggal lahir',
        'umur' => 'Umur (tahun)',
        'jenis_kelamin' => 'Jenis kelamin',
        'agama' => 'Agama',
        'pekerjaan' => 'Pekerjaan',
        'status_perkawinan' => 'Status perkawinan',
        'alamat' => 'Alamat',
        'dusun' => 'Dusun',
        'rw' => 'RW',
        'rt' => 'RT',
        'keperluan' => 'Keperluan surat',
        'nama_desa' => 'Nama desa',
        'kecamatan' => 'Kecamatan',
        'kabupaten' => 'Kabupaten',
        'tanggal_surat' => 'Tanggal surat',
        'nomor_surat' => 'Nomor surat',
        'nama_kepala_desa' => 'Nama kepala desa',
        'hari_meninggal' => 'Hari meninggal (dari tanggal meninggal)',
        'hari_lahir_bayi' => 'Hari lahir bayi (dari tanggal lahir bayi)',
        'pembuka_penandatangan' => 'Pembuka sesuai penandatangan (Kepala Desa / a.n. / Plt.)',
    ];

    public function index(): Response
    {
        $jenis = JenisSurat::query()
            ->withCount('surat')
            ->orderBy('urutan')->orderBy('nama')
            ->get()
            ->map(fn (JenisSurat $j): array => [
                'id' => $j->id,
                'nama' => $j->nama,
                'kode_klasifikasi' => $j->kode_klasifikasi,
                'baku' => $j->baku(),
                'izinkan_nonaktif' => (bool) $j->izinkan_nonaktif,
                'aktif' => (bool) $j->aktif,
                'urutan' => $j->urutan,
                'jumlah_field' => count($j->field_tambahan ?? []),
                'jumlah_surat' => $j->surat_count,
            ])->all();

        return Inertia::render('Surat/Jenis/Index', ['jenis' => $jenis]);
    }

    public function create(): Response
    {
        return Inertia::render('Surat/Jenis/Form', [
            'jenis' => null,
            'placeholder' => $this->daftarPlaceholder(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validasi($request, null);

        $jenis = JenisSurat::create([
            // Jenis buatan desa tidak pernah baku, apa pun kiriman
            // formulirnya; kunci_baku hanya milik katalog aplikasi.
            'kunci_baku' => null,
            ...$data,
        ]);
        Audit::catat($request->user(), 'jenis_surat_dibuat', $jenis, [
            'nama' => [null, $jenis->nama],
            'kode_klasifikasi' => [null, $jenis->kode_klasifikasi],
            'izinkan_nonaktif' => [null, (bool) $jenis->izinkan_nonaktif],
            'aktif' => [null, (bool) $jenis->aktif],
            'urutan' => [null, $jenis->urutan],
            'field_tambahan' => [null, $this->definisiField($jenis)],
        ]);

        return redirect()->route('surat.jenis.index')
            ->with('status', "Jenis surat {$jenis->nama} berhasil ditambahkan.");
    }

    public function edit(JenisSurat $jenis): Response
    {
        return Inertia::render('Surat/Jenis/Form', [
            'jenis' => [
                'id' => $jenis->id,
                'kunci_baku' => $jenis->kunci_baku,
                'baku' => $jenis->baku(),
                'nama' => $jenis->nama,
                'kode_klasifikasi' => $jenis->kode_klasifikasi,
                'template_redaksi' => $jenis->template_redaksi,
                'field_tambahan' => $jenis->field_tambahan ?? [],
                'izinkan_nonaktif' => (bool) $jenis->izinkan_nonaktif,
                'aktif' => (bool) $jenis->aktif,
                'urutan' => $jenis->urutan,
                'jumlah_surat' => $jenis->surat()->count(),
            ],
            'placeholder' => $this->daftarPlaceholder(),
        ]);
    }

    public function update(Request $request, JenisSurat $jenis): RedirectResponse
    {
        $data = $this->validasi($request, $jenis);
        if ($jenis->baku()) {
            // Terkunci untuk jenis baku, walau formulir memalsukannya.
            $data['izinkan_nonaktif'] = (bool) $jenis->izinkan_nonaktif;
        }

        $sebelum = [
            'nama' => $jenis->nama,
            'kode_klasifikasi' => $jenis->kode_klasifikasi,
            'izinkan_nonaktif' => (bool) $jenis->izinkan_nonaktif,
            'aktif' => (bool) $jenis->aktif,
            'urutan' => $jenis->urutan,
            'field_tambahan' => $this->definisiField($jenis),
            'template_redaksi' => $jenis->template_redaksi,
        ];
        $jenis->update($data);

        $perubahan = [];
        foreach (['nama', 'kode_klasifikasi', 'izinkan_nonaktif', 'aktif', 'urutan'] as $kolom) {
            if ($sebelum[$kolom] !== $data[$kolom]) {
                $perubahan[$kolom] = [$sebelum[$kolom], $data[$kolom]];
            }
        }
        // Bandingkan definisi field utuh (kunci, label, tipe, wajib),
        // bukan kuncinya saja: ganti label/tipe/wajib tanpa ganti
        // kunci tetap perubahan yang wajib tercatat audit.
        if ($sebelum['field_tambahan'] !== $data['field_tambahan']) {
            $perubahan['field_tambahan'] = [
                $sebelum['field_tambahan'], $data['field_tambahan'],
            ];
        }
        if ($sebelum['template_redaksi'] !== $data['template_redaksi']) {
            // Redaksi utuh tidak disalin ke audit; cukup buktikan
            // berubah, isi berlaku ada di baris jenis surat.
            $perubahan['template_redaksi'] = ['[redaksi lama]', '[redaksi baru]'];
        }
        if ($perubahan !== []) {
            Audit::catat($request->user(), 'jenis_surat_diubah', $jenis, $perubahan);
        }

        return redirect()->route('surat.jenis.index')
            ->with('status', "Jenis surat {$jenis->nama} berhasil diperbarui.");
    }

    public function nonaktifkan(Request $request, JenisSurat $jenis): RedirectResponse
    {
        return $this->ubahAktif($request, $jenis, false);
    }

    public function aktifkan(Request $request, JenisSurat $jenis): RedirectResponse
    {
        return $this->ubahAktif($request, $jenis, true);
    }

    public function destroy(Request $request, JenisSurat $jenis): RedirectResponse
    {
        $nama = $jenis->nama;
        try {
            // Atomik: tombstone, hapus, dan audit satu transaksi,
            // agar kegagalan di tengah tidak meninggalkan tombstone
            // untuk jenis yang masih ada atau audit tanpa penghapusan.
            DB::transaction(function () use ($request, $jenis, $nama): void {
                $terpakai = $jenis->surat()->count();
                if ($terpakai > 0) {
                    throw ValidationException::withMessages([
                        'jenis' => "Jenis surat {$nama} sudah dipakai {$terpakai} surat dan tidak dapat dihapus permanen. Nonaktifkan saja.",
                    ]);
                }
                $kunciBaku = $jenis->kunci_baku;
                // Jenis baku yang dihapus keras dicatat tombstone agar
                // sinkronisasi update/restore tidak menghidupkannya lagi.
                KatalogJenisSurat::catatTerhapus($jenis);
                $jenis->delete();
                Audit::catat($request->user(), 'jenis_surat_dihapus', $jenis, [
                    'nama' => [$nama, null],
                    'kunci_baku' => [$kunciBaku, null],
                ]);
            });
        } catch (QueryException $e) {
            // Balapan dengan penerbitan surat: FK restrict menolak
            // delete sesudah pemeriksaan jumlah lolos. Sampaikan
            // sebagai penolakan biasa, bukan galat server.
            if (! $this->pelanggaranKunciAsing($e)) {
                throw $e;
            }
            throw ValidationException::withMessages([
                'jenis' => "Jenis surat {$nama} sudah dipakai surat dan tidak dapat dihapus permanen. Nonaktifkan saja.",
            ]);
        }

        return redirect()->route('surat.jenis.index')
            ->with('status', "Jenis surat {$nama} berhasil dihapus.");
    }

    /** Apakah galat query adalah penolakan foreign key restrict. */
    private function pelanggaranKunciAsing(QueryException $e): bool
    {
        return (string) $e->getCode() === '23000'
            || str_contains(strtolower($e->getMessage()), 'foreign key');
    }

    private function ubahAktif(Request $request, JenisSurat $jenis, bool $aktif): RedirectResponse
    {
        if ((bool) $jenis->aktif !== $aktif) {
            $jenis->update(['aktif' => $aktif]);
            Audit::catat(
                $request->user(),
                $aktif ? 'jenis_surat_diaktifkan' : 'jenis_surat_dinonaktifkan',
                $jenis,
                ['aktif' => [! $aktif, $aktif]],
            );
        }

        return redirect()->route('surat.jenis.index')->with(
            'status',
            $aktif
                ? "Jenis surat {$jenis->nama} diaktifkan kembali."
                : "Jenis surat {$jenis->nama} dinonaktifkan dan tidak lagi ditawarkan saat membuat surat.",
        );
    }

    /**
     * Validasi isian jenis surat; hasil siap simpan (tanpa kunci_baku).
     *
     * @return array{nama: string, kode_klasifikasi: string, template_redaksi: string, field_tambahan: list<array{kunci: string, label: string, tipe: string, wajib: bool}>, izinkan_nonaktif: bool, aktif: bool, urutan: int}
     */
    private function validasi(Request $request, ?JenisSurat $jenis): array
    {
        // Hasil sinkronisasi katalog (field baku tambahan, sisipan
        // placeholder) dapat melewati batas form; nilai tersimpan
        // yang sudah sebesar itu tidak boleh membuat admin gagal
        // menyimpan perubahan lain, jadi batas update tidak pernah
        // lebih kecil dari yang sudah tersimpan.
        $maksField = max(
            self::MAKS_FIELD_TAMBAHAN,
            count($jenis?->field_tambahan ?? []),
        );
        $maksRedaksi = max(
            self::MAKS_REDAKSI,
            mb_strlen((string) ($jenis?->template_redaksi ?? '')),
        );
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'kode_klasifikasi' => ['required', 'string', 'max:20'],
            'template_redaksi' => ['required', 'string', "max:{$maksRedaksi}"],
            'field_tambahan' => ['nullable', 'array', "max:{$maksField}"],
            // Kunci field hanya [a-z0-9_]+: di luar itu placeholder
            // {{isian_<kunci>}} tidak akan pernah cocok grammar render.
            'field_tambahan.*.kunci' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9_]+$/'],
            'field_tambahan.*.label' => ['required', 'string', 'max:100'],
            'field_tambahan.*.tipe' => ['required', Rule::in(['teks', 'tanggal', 'angka', 'jam'])],
            'field_tambahan.*.wajib' => ['nullable', 'boolean'],
            'izinkan_nonaktif' => ['nullable', 'boolean'],
            'aktif' => ['nullable', 'boolean'],
            'urutan' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ], [
            'nama.required' => 'Nama jenis surat wajib diisi.',
            'nama.max' => 'Nama jenis surat maksimal 150 karakter.',
            'kode_klasifikasi.required' => 'Kode klasifikasi wajib diisi.',
            'kode_klasifikasi.max' => 'Kode klasifikasi maksimal 20 karakter.',
            'template_redaksi.required' => 'Redaksi surat wajib diisi.',
            'template_redaksi.max' => 'Redaksi surat terlalu panjang.',
            'field_tambahan.array' => 'Field tambahan tidak sah.',
            'field_tambahan.max' => "Field tambahan maksimal {$maksField} field.",
            'field_tambahan.*.kunci.required' => 'Kunci field tambahan wajib diisi.',
            'field_tambahan.*.kunci.regex' => 'Kunci field hanya boleh huruf kecil, angka, dan garis bawah, misalnya nama_usaha.',
            'field_tambahan.*.label.required' => 'Label field tambahan wajib diisi.',
            'field_tambahan.*.tipe.required' => 'Tipe field tambahan wajib dipilih.',
            'field_tambahan.*.tipe.in' => 'Tipe field tambahan harus teks, tanggal, angka, atau jam.',
            'urutan.integer' => 'Urutan harus berupa angka.',
        ]);

        // Kode klasifikasi wajib angka (segmen titik boleh, mis.
        // 474.1). Kode lama non-angka dari instalasi sebelum aturan
        // ini tidak mengunci admin: selama kodenya tidak diganti,
        // perubahan lain tetap bisa disimpan; kode baru atau yang
        // diganti harus angka.
        $kodeKlasifikasi = trim($data['kode_klasifikasi']);
        if (preg_match('/^\d+(\.\d+)*$/', $kodeKlasifikasi) !== 1
            && $kodeKlasifikasi !== trim((string) $jenis?->kode_klasifikasi)) {
            throw ValidationException::withMessages([
                'kode_klasifikasi' => 'Kode klasifikasi harus berupa angka, misalnya 470 atau 474.1.',
            ]);
        }

        $nama = trim($data['nama']);
        $bentrok = JenisSurat::query()
            ->when($jenis !== null, fn ($q) => $q->whereKeyNot($jenis->id))
            ->whereRaw('LOWER(nama) = ?', [mb_strtolower($nama)])
            ->exists();
        if ($bentrok) {
            throw ValidationException::withMessages([
                'nama' => 'Jenis surat dengan nama tersebut sudah ada.',
            ]);
        }

        $field = [];
        foreach ($data['field_tambahan'] ?? [] as $definisi) {
            $field[] = [
                'kunci' => $definisi['kunci'],
                'label' => trim($definisi['label']),
                'tipe' => $definisi['tipe'],
                'wajib' => (bool) ($definisi['wajib'] ?? false),
            ];
        }
        $kunci = array_column($field, 'kunci');
        if (count($kunci) !== count(array_unique($kunci))) {
            throw ValidationException::withMessages([
                'field_tambahan' => 'Kunci field tambahan tidak boleh ganda dalam satu jenis surat.',
            ]);
        }

        // Textarea browser mengirim CRLF; simpan LF agar
        // pencocokan redaksi lama dan sisipan sinkronisasi tidak
        // meleset hanya karena akhir baris.
        $template = trim(RenderSurat::normalisasiRedaksi($data['template_redaksi']));
        $asing = RenderSurat::placeholderTakDikenal($template, $field);
        if ($asing !== []) {
            throw ValidationException::withMessages([
                'template_redaksi' => 'Placeholder tidak dikenal: '
                    .implode(', ', array_map(
                        fn (string $nama): string => '{{'.$nama.'}}',
                        $asing,
                    ))
                    .'. Gunakan placeholder dari daftar yang tersedia, atau tambahkan field tambahannya dahulu.',
            ]);
        }

        // Field yang dirujuk redaksi selalu wajib, agar surat tidak
        // tercetak dengan lubang kosong. Kecuali penghasilan SKTM
        // dan jumlah pengikut pindah: keduanya opsional dan
        // barisnya dihapus saat render bila kosong.
        foreach ($field as $definisi) {
            if (! $definisi['wajib']
                && ! in_array($definisi['kunci'], ['penghasilan_per_bulan', 'jumlah_pengikut'], true)
                && preg_match('/\{\{[ \t]*isian_'.$definisi['kunci'].'[ \t]*\}\}/', $template)) {
                throw ValidationException::withMessages([
                    'field_tambahan' => "Field {$definisi['label']} dipakai di redaksi, jadi wajib diisi. Centang wajib pada field tersebut atau hapus placeholder-nya dari redaksi.",
                ]);
            }
        }

        return [
            'nama' => $nama,
            'kode_klasifikasi' => $kodeKlasifikasi,
            'template_redaksi' => $template,
            'field_tambahan' => $field,
            // Kolom yang tidak dikirim saat update mempertahankan
            // nilai saat ini; default hanya untuk jenis baru, agar
            // PUT parsial tidak mengaktifkan lagi jenis nonaktif
            // atau mematikan izin nonaktif jenis buatan.
            'izinkan_nonaktif' => (bool) ($data['izinkan_nonaktif']
                ?? $jenis?->izinkan_nonaktif ?? false),
            'aktif' => (bool) ($data['aktif'] ?? $jenis?->aktif ?? true),
            'urutan' => $data['urutan'] ?? ($jenis?->urutan
                ?? ((int) JenisSurat::query()->max('urutan') + 1)),
        ];
    }

    /** @return list<array{nama: string, label: string}> */
    private function daftarPlaceholder(): array
    {
        return array_map(
            fn (string $nama): array => [
                'nama' => $nama,
                'label' => self::LABEL_PLACEHOLDER[$nama] ?? $nama,
            ],
            RenderSurat::daftarPlaceholder(),
        );
    }

    /**
     * Definisi field tambahan ternormalisasi, bentuk yang sama dengan
     * hasil validasi agar perbandingan audit apel-ke-apel.
     *
     * @return list<array{kunci: string, label: string, tipe: string, wajib: bool}>
     */
    private function definisiField(JenisSurat $jenis): array
    {
        $hasil = [];
        foreach ($jenis->field_tambahan ?? [] as $definisi) {
            if (! is_array($definisi) || ! isset($definisi['kunci'])) {
                continue;
            }
            $hasil[] = [
                'kunci' => (string) $definisi['kunci'],
                'label' => (string) ($definisi['label'] ?? ''),
                'tipe' => (string) ($definisi['tipe'] ?? 'teks'),
                'wajib' => (bool) ($definisi['wajib'] ?? false),
            ];
        }

        return $hasil;
    }
}
