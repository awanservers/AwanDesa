<?php

namespace App\Http\Controllers;

use App\Models\Pengaduan;
use App\Support\Audit;
use App\Support\CetakDaftar;
use App\Support\FotoPenduduk;
use App\Support\PathFoto;
use App\Support\PolaCari;
use App\Support\RenderSurat;
use App\Support\WaktuSurat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Panel pengaduan warga (v0.4.0 task 4): daftar dan detail berizin
 * pengaduan.lihat, ubah status dan catatan internal berizin
 * pengaduan.ubah. Data pengadu (nama, HP) tidak pernah tampil
 * publik; foto lampiran di disk privat hanya disajikan lewat rute
 * berizin ini. Perubahan status dan catatan tercatat di audit log
 * tanpa menyalin isi catatan internal ke log.
 */
class PengaduanController extends Controller
{
    /**
     * Daftar pengaduan: yang berstatus baru didahulukan (perlu
     * ditangani), lalu terbaru. Nomor HP dan isi pengaduan tidak
     * dikirim ke daftar, hanya ada di detail.
     */
    public function index(Request $request): Response
    {
        $filter = $this->filter($request);
        $halaman = $this->kueri($filter)
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('Pengaduan/Index', [
            'pengaduan' => [
                'data' => collect($halaman->items())
                    ->map(fn (Pengaduan $p): array => [
                        'id' => $p->id,
                        'judul' => $p->judul,
                        'nama' => $p->nama,
                        'kategori' => $p->kategori,
                        'kategori_label' => $p->labelKategori(),
                        'status' => $p->status,
                        'status_label' => $p->labelStatus(),
                        'ada_foto' => $p->foto_path !== null,
                        'created_at' => $p->created_at?->toIso8601String(),
                    ])->all(),
                'links' => $halaman->linkCollection()->all(),
                'total' => $halaman->total(),
                'per_page' => $halaman->perPage(),
                'current_page' => $halaman->currentPage(),
                'last_page' => $halaman->lastPage(),
            ],
            'filter' => $filter,
            'kategori' => $this->pilihan(Pengaduan::KATEGORI),
            'status' => $this->pilihan(Pengaduan::STATUS),
            'jumlah' => [
                'baru' => Pengaduan::baru()->count(),
                'diproses' => Pengaduan::query()
                    ->where('status', Pengaduan::STATUS_DIPROSES)->count(),
                'selesai' => Pengaduan::query()
                    ->where('status', Pengaduan::STATUS_SELESAI)->count(),
            ],
            'izin' => [
                'ubah' => $request->user()->can('pengaduan.ubah'),
            ],
        ]);
    }

    /**
     * Cetak daftar pengaduan hasil filter yang sama dengan daftar:
     * kop desa, kertas terang A4/F4. Nomor HP, isi pengaduan, dan
     * catatan internal tidak ikut tercetak.
     */
    public function cetak(Request $request): Response
    {
        $filter = $this->filter($request);
        $pengaduan = $this->kueri($filter)->get();
        CetakDaftar::audit($request, 'pengaduan_dicetak', $pengaduan->count(), $filter);

        $saring = [];
        if ($filter['q'] !== '') {
            $saring[] = 'Kata cari: '.$filter['q'];
        }
        if ($filter['status'] !== '') {
            $saring[] = 'Status: '.Pengaduan::STATUS[$filter['status']];
        }
        if ($filter['kategori'] !== '') {
            $saring[] = 'Kategori: '.Pengaduan::KATEGORI[$filter['kategori']];
        }

        return CetakDaftar::halaman([
            'judul' => 'Daftar Pengaduan Warga',
            'kembali_href' => '/admin/pengaduan',
            'kembali_label' => 'Kembali ke daftar pengaduan',
            'orientasi' => 'mendatar',
            'saring' => $saring,
            'keterangan_jumlah' => $pengaduan->count().' pengaduan',
            'kolom' => [
                ['kunci' => 'tanggal', 'label' => 'Tanggal Masuk'],
                ['kunci' => 'nama', 'label' => 'Pengadu'],
                ['kunci' => 'kategori', 'label' => 'Kategori'],
                ['kunci' => 'judul', 'label' => 'Judul'],
                ['kunci' => 'status', 'label' => 'Status'],
            ],
            'baris' => $pengaduan->map(fn (Pengaduan $p): array => [
                'tanggal' => $p->created_at === null ? '-'
                    : RenderSurat::formatTanggalIndonesia(
                        WaktuSurat::keJakarta($p->created_at),
                    ),
                'nama' => $p->nama,
                'kategori' => $p->labelKategori(),
                'judul' => $p->judul,
                'status' => $p->labelStatus(),
            ])->all(),
        ]);
    }

    /**
     * Detail pengaduan: isi lengkap, nama dan HP pengadu dengan
     * tautan hubungi balik (telepon dan WhatsApp), foto lampiran
     * lewat rute berizin, status, dan catatan internal.
     */
    public function show(Request $request, Pengaduan $pengaduan): Response
    {
        return Inertia::render('Pengaduan/Detail', [
            'pengaduan' => [
                'id' => $pengaduan->id,
                'nama' => $pengaduan->nama,
                'hp' => $pengaduan->hp,
                'tautan_tel' => 'tel:'.$pengaduan->hp,
                // wa.me memakai nomor internasional tanpa tanda +.
                'tautan_wa' => 'https://wa.me/'
                    .ltrim($pengaduan->hp, '+'),
                'kategori' => $pengaduan->kategori,
                'kategori_label' => $pengaduan->labelKategori(),
                'judul' => $pengaduan->judul,
                'isi' => $pengaduan->isi,
                'status' => $pengaduan->status,
                'status_label' => $pengaduan->labelStatus(),
                'catatan_internal' => $pengaduan->catatan_internal,
                'foto_url' => $pengaduan->foto_path !== null
                    ? "/admin/pengaduan/{$pengaduan->id}/foto"
                    : null,
                'created_at' => $pengaduan->created_at?->toIso8601String(),
                'updated_at' => $pengaduan->updated_at?->toIso8601String(),
            ],
            'status' => $this->pilihan(Pengaduan::STATUS),
            'izin' => [
                'ubah' => $request->user()->can('pengaduan.ubah'),
                'hapus' => $request->user()->can('pengaduan.hapus'),
            ],
        ]);
    }

    /**
     * Foto lampiran dari disk privat. Path harus berprefix
     * pengaduan/foto dan bersih dari traversal (PathFoto); tanpa
     * foto, berkas hilang, atau path rusak semua 404 yang sama.
     */
    public function foto(Pengaduan $pengaduan): StreamedResponse
    {
        if (! PathFoto::sah($pengaduan->foto_path, 'pengaduan/foto/')
            || ! FotoPenduduk::pastikanPrivat($pengaduan->foto_path)) {
            abort(404);
        }

        return Storage::disk('privat')->response($pengaduan->foto_path);
    }

    /**
     * Ubah status (baru/diproses/selesai, boleh kembali) dan
     * catatan tindak lanjut internal. Hanya perubahan nyata yang
     * ditulis dan diaudit; isi catatan tidak disalin ke audit log.
     */
    public function update(
        Request $request,
        Pengaduan $pengaduan,
    ): RedirectResponse {
        $data = $request->validate([
            'status' => [
                'required', Rule::in(array_keys(Pengaduan::STATUS)),
            ],
            'catatan_internal' => ['nullable', 'string', 'max:5000'],
        ], [
            'status.required' => 'Status pengaduan wajib dipilih.',
            'status.in' => 'Status pengaduan tidak dikenal.',
            'catatan_internal.string' => 'Catatan internal harus berupa teks.',
            'catatan_internal.max' => 'Catatan internal paling banyak 5000 karakter.',
        ]);

        $catatan = trim((string) ($data['catatan_internal'] ?? ''));
        $catatan = $catatan === '' ? null : $catatan;

        $statusLama = $pengaduan->status;
        $catatanLama = $pengaduan->catatan_internal;
        $statusBerubah = $data['status'] !== $statusLama;
        $catatanBerubah = $catatan !== $catatanLama;

        if ($statusBerubah || $catatanBerubah) {
            $pengaduan->update([
                'status' => $data['status'],
                'catatan_internal' => $catatan,
            ]);

            $perubahan = [];
            if ($statusBerubah) {
                $perubahan['status'] = [$statusLama, $data['status']];
            }
            if ($catatanBerubah) {
                // Cukup buktikan catatan berubah; isinya urusan
                // internal panel, bukan audit log.
                $perubahan['catatan_internal'] = [
                    $catatanLama === null ? null : '[terisi]',
                    $catatan === null ? null : '[terisi]',
                ];
            }
            Audit::catat(
                $request->user(),
                $statusBerubah
                    ? 'pengaduan_status_diubah'
                    : 'pengaduan_catatan_diubah',
                $pengaduan,
                $perubahan,
            );
        }

        // Detail wajib pengaduan.lihat; pengubah tanpa izin itu
        // diarahkan ke beranda, bukan halaman yang menolaknya.
        $tujuan = $request->user()->can('pengaduan.lihat')
            ? redirect()->route('pengaduan.show', $pengaduan)
            : redirect()->route('beranda');

        return $tujuan->with(
            'status',
            $statusBerubah || $catatanBerubah
                ? 'Pengaduan berhasil diperbarui.'
                : 'Tidak ada perubahan pada pengaduan ini.',
        );
    }

    /**
     * Hapus pengaduan (mis. spam) beserta foto lampirannya.
     * Berizin pengaduan.hapus dan tercatat di audit log tanpa
     * menyalin nama, HP, atau isi pengaduan ke log.
     */
    public function destroy(
        Request $request,
        Pengaduan $pengaduan,
    ): RedirectResponse {
        Audit::catat($request->user(), 'pengaduan_dihapus', $pengaduan, [
            'kategori' => [$pengaduan->kategori, null],
            'status' => [$pengaduan->status, null],
            'ada_foto' => [$pengaduan->foto_path !== null, null],
        ]);

        if (PathFoto::sah($pengaduan->foto_path, 'pengaduan/foto/')) {
            FotoPenduduk::hapus($pengaduan->foto_path);
        }
        $pengaduan->delete();

        return redirect()->route('pengaduan.index')
            ->with('status', 'Pengaduan berhasil dihapus.');
    }

    /**
     * Filter daftar dari query string. Nilai status/kategori yang
     * tidak dikenal dibuang menjadi kosong, bukan error.
     *
     * @return array{q: string, status: string, kategori: string}
     */
    private function filter(Request $request): array
    {
        $teks = fn (string $kunci): string => is_string($request->query($kunci))
            ? trim($request->query($kunci)) : '';
        $status = $teks('status');
        $kategori = $teks('kategori');

        return [
            'q' => mb_substr($teks('q'), 0, 100),
            'status' => array_key_exists($status, Pengaduan::STATUS)
                ? $status : '',
            'kategori' => array_key_exists($kategori, Pengaduan::KATEGORI)
                ? $kategori : '',
        ];
    }

    /**
     * @param  array{q: string, status: string, kategori: string}  $filter
     * @return Builder<Pengaduan>
     */
    private function kueri(array $filter): Builder
    {
        $query = Pengaduan::query()
            ->select([
                'id', 'nama', 'kategori', 'judul', 'foto_path',
                'status', 'created_at',
            ])
            // Baru dulu agar yang belum ditangani terlihat lebih
            // dulu, sisanya urut status lalu terbaru.
            ->orderByRaw(
                "CASE status WHEN 'baru' THEN 0 "
                ."WHEN 'diproses' THEN 1 ELSE 2 END",
            )
            ->latest()
            ->latest('id');

        if ($filter['status'] !== '') {
            $query->where('status', $filter['status']);
        }
        if ($filter['kategori'] !== '') {
            $query->where('kategori', $filter['kategori']);
        }
        if ($filter['q'] !== '') {
            $cari = $filter['q'];
            $query->where(function (Builder $dalam) use ($cari): void {
                PolaCari::cocok($dalam, 'nama', $cari);
                PolaCari::cocok($dalam, 'judul', $cari, 'or');
                PolaCari::cocok($dalam, 'isi', $cari, 'or');
                PolaCari::cocok($dalam, 'hp', $cari, 'or');
            });
        }

        return $query;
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
