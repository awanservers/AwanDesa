<?php

namespace App\Http\Controllers;

use App\Models\AsetDesa;
use App\Models\PeminjamanAset;
use App\Services\InventarisService;
use App\Support\InventarisMassalKeSatuan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Panel inventaris aset desa (v0.5.0). Aturan bersama panel dan
 * API Android ada di InventarisService; controller ini hanya
 * balasan Inertia/redirect, termasuk pinjam/kembali dan
 * label QR. Inventaris panel saja, tidak ada
 * rute publik dan nilai aset tidak diiklankan ke warga.
 */
class InventarisController extends Controller
{
    public function __construct(private InventarisService $layanan) {}

    public function index(Request $request): Response
    {
        $filter = $this->layanan->filter($request);
        $halaman = $this->layanan->kueri($filter)
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('Inventaris/Index', [
            'aset' => [
                'data' => collect($halaman->items())
                    ->map(fn (AsetDesa $a): array => $this->layanan->baris($a))
                    ->all(),
                'links' => $halaman->linkCollection()->all(),
                'total' => $halaman->total(),
                'per_page' => $halaman->perPage(),
                'current_page' => $halaman->currentPage(),
                'last_page' => $halaman->lastPage(),
            ],
            'filter' => $filter,
            'kategori' => $this->layanan->pilihan(AsetDesa::KATEGORI),
            'kondisi' => $this->layanan->pilihan(AsetDesa::KONDISI),
            'status' => $this->layanan->pilihan([
                ...AsetDesa::STATUS,
                'dipinjam' => 'Dipinjam',
            ]),
            'lokasi' => $this->layanan->lokasiPilihan(),
            'ringkasan' => $this->layanan->ringkasan(),
            'izin' => $this->izin($request),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Inventaris/Form', [
            'aset' => null,
            'kategori' => $this->layanan->pilihan(AsetDesa::KATEGORI),
            'pencatatan' => $this->layanan->pilihan(AsetDesa::PENCATATAN),
            'kondisi' => $this->layanan->pilihan(AsetDesa::KONDISI),
            'izin' => $this->izin($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $aset = $this->layanan->buat($request);

        return $this->tujuanDetail($request, $aset)
            ->with('status', "Aset {$aset->kode} {$aset->nama} berhasil ditambahkan.");
    }

    public function show(Request $request, AsetDesa $aset): Response
    {
        return Inertia::render('Inventaris/Detail', [
            'aset' => $this->layanan->detail($aset),
            'kondisi' => $this->layanan->pilihan(AsetDesa::KONDISI),
            'izin' => $this->izin($request),
        ]);
    }

    public function edit(Request $request, AsetDesa $aset): Response
    {
        $detail = $this->layanan->detail($aset);
        if (! $request->user()->can('inventaris.lihat')) {
            $detail['foto_url'] = null;
        }

        return Inertia::render('Inventaris/Form', [
            'aset' => $detail,
            'kategori' => $this->layanan->pilihan(AsetDesa::KATEGORI),
            'pencatatan' => $this->layanan->pilihan(AsetDesa::PENCATATAN),
            'kondisi' => $this->layanan->pilihan(AsetDesa::KONDISI),
            'izin' => $this->izin($request),
        ]);
    }

    public function update(Request $request, AsetDesa $aset): RedirectResponse
    {
        try {
            $berubah = $this->layanan->perbarui($request, $aset);
        } catch (InventarisMassalKeSatuan $e) {
            throw ValidationException::withMessages([
                'pencatatan' => $e->getMessage(),
            ]);
        }

        return $this->tujuanDetail($request, $aset)->with(
            'status',
            $berubah
                ? 'Data aset berhasil diperbarui.'
                : 'Tidak ada perubahan pada aset ini.',
        );
    }

    public function hapuskan(Request $request, AsetDesa $aset): RedirectResponse
    {
        $this->layanan->hapuskan($request, $aset);

        return $this->tujuanDetail($request, $aset)
            ->with('status', "Aset {$aset->kode} berhasil dihapuskan dari daftar aktif.");
    }

    public function pulihkan(Request $request, AsetDesa $aset): RedirectResponse
    {
        $this->layanan->pulihkan($request, $aset);

        return $this->tujuanDetail($request, $aset)
            ->with('status', "Aset {$aset->kode} berhasil dipulihkan ke daftar aktif.");
    }

    public function pinjamkan(Request $request, AsetDesa $aset): RedirectResponse
    {
        $pinjam = $this->layanan->pinjamkan($request, $aset);

        return $this->tujuanDetail($request, $aset)->with(
            'status',
            "Aset {$aset->kode} dipinjamkan ke {$pinjam->nama_peminjam}.",
        );
    }

    public function kembalikan(
        Request $request,
        AsetDesa $aset,
        PeminjamanAset $peminjaman,
    ): RedirectResponse {
        $this->layanan->kembalikan($request, $aset, $peminjaman);

        return $this->tujuanDetail($request, $aset)->with(
            'status',
            "Pengembalian aset {$aset->kode} berhasil dicatat.",
        );
    }

    public function destroy(Request $request, AsetDesa $aset): RedirectResponse
    {
        $this->layanan->hapusPermanen($request, $aset);

        $tujuan = $request->user()->can('inventaris.lihat')
            ? redirect()->route('inventaris.index')
            : redirect()->route('beranda');

        return $tujuan->with('status', 'Aset berhasil dihapus permanen.');
    }

    public function foto(AsetDesa $aset): StreamedResponse
    {
        return $this->layanan->foto($aset);
    }

    public function ekspor(Request $request): StreamedResponse
    {
        return $this->layanan->ekspor(
            $request, $this->layanan->filter($request),
        );
    }

    public function cetak(Request $request): Response
    {
        $data = $this->layanan->dataCetak(
            $this->layanan->filter($request),
        );
        $this->layanan->auditSaring(
            $request, 'inventaris_dicetak',
            $data['total']['jumlah_aset'], $data['filter'],
        );

        return Inertia::render('Inventaris/Cetak', $data);
    }

    /**
     * Label QR banyak aset aktif hasil saring, satu lembar.
     * QR hanya berisi URL detail panel; membukanya tetap wajib
     * login berizin inventaris.lihat dan nilai aset tidak ikut.
     */
    public function label(Request $request): Response
    {
        $filter = $this->layanan->filter($request);
        $filter['status'] = AsetDesa::STATUS_AKTIF;

        return $this->halamanLabel($this->layanan->kueri($filter)->get());
    }

    public function labelSatu(AsetDesa $aset): Response
    {
        return $this->halamanLabel(collect([$aset]));
    }

    private function halamanLabel($aset): Response
    {
        return Inertia::render(
            'Inventaris/Label',
            $this->layanan->dataLabel($aset),
        );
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
}
