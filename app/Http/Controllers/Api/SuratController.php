<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\JenisSurat;
use App\Models\Surat;
use App\Services\SuratService;
use App\Support\CetakSurat;
use App\Support\IzinApi;
use App\Support\RenderSurat;
use App\Support\ResponsApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Buat surat aplikasi Android (kontrak §5.5): data formulir,
 * autocomplete penduduk, pratinjau, dan penerbitan. Semua aturan
 * memakai SuratService yang sama dengan panel (validasi masukan,
 * render redaksi, penomoran melewati arsip dobel, penandatangan
 * kedaluwarsa ditolak); izin dicek middleware izin.api di rute.
 * Mengelola jenis/template surat tetap panel web saja, tidak ada
 * endpoint tulisnya di sini. Arsip (daftar, detail snapshot,
 * batal, ekspor, cetak PDF) memakai SuratService yang sama.
 */
class SuratController extends Controller
{
    public function __construct(private SuratService $layanan) {}

    /**
     * Data halaman buat surat panel: jenis aktif + definisi
     * field, penandatangan layak (belum kedaluwarsa), pola
     * nomor, kop, tanggal hari ini.
     */
    public function formulir(Request $request): JsonResponse
    {
        return ResponsApi::sukses(
            $this->layanan->dataFormulir($request->user()),
        );
    }

    /**
     * Autocomplete penduduk sumber tercatat: NIK tersamar,
     * pencarian NIK hanya persis 16 digit, anti-oracle panel.
     */
    public function cariPenduduk(Request $request): JsonResponse
    {
        return ResponsApi::sukses($this->layanan->cariPenduduk(
            $request->user(), $request->input('q'),
        ));
    }

    /**
     * Pratinjau render redaksi tanpa menyimpan dan tanpa
     * membakar nomor; semua field template muncul, baris field
     * tidak wajib yang kosong hilang bersih (invarian §8
     * nomor 3).
     */
    public function pratinjau(Request $request): JsonResponse
    {
        return ResponsApi::sukses($this->layanan->pratinjauTampil(
            $this->layanan->pratinjau(
                $this->layanan->validasiMasukan($request),
            ),
        ));
    }

    /**
     * Terbitkan surat: nomor ditentukan server melewati arsip
     * dobel lama, snapshot arsip sama panel. Balasan ringkas
     * arsipnya; isi surat dibaca lewat detail/cetak arsip.
     */
    public function store(Request $request): JsonResponse
    {
        $surat = $this->layanan->terbitkan(
            $this->layanan->validasiMasukan($request),
            $request->user(),
        );
        $snapshot = $surat->snapshot ?? [];

        return ResponsApi::sukses([
            'id' => $surat->id,
            'nomor_lengkap' => $surat->nomorLengkapBeku(),
            'jenis' => $snapshot['jenis'] ?? null,
            'nama_warga' => $snapshot['warga']['nama'] ?? null,
            'sumber_manual' => (bool) $surat->sumber_manual,
            'keperluan' => $surat->keperluan,
            'tanggal_surat' => $snapshot['tanggal_surat'] ?? null,
            'tanggal_label' => isset($snapshot['tanggal_surat'])
                ? RenderSurat::formatTanggalIndonesia(
                    $snapshot['tanggal_surat'],
                )
                : null,
            'penandatangan' => $snapshot['penandatangan'] ?? null,
            'status' => $surat->status,
        ], "{$snapshot['jenis']['nama']} nomor "
            ."{$surat->nomorLengkapBeku()} berhasil diterbitkan.", 201);
    }

    /**
     * Arsip layanan: daftar surat terbit/dibatalkan sesuai
     * filter panel, berpaginasi; snapshot utuh, NIK, dan kode
     * verifikasi tidak dikirim ke daftar.
     */
    public function index(Request $request): JsonResponse
    {
        $filter = $this->layanan->filterArsip($request);
        $perHalaman = ResponsApi::parameterPaginasi($request);
        $halaman = $this->layanan->kueriArsip($filter)
            ->paginate($perHalaman['per_halaman'], ['*'], 'page', $perHalaman['halaman']);

        $respons = ResponsApi::daftar(
            $halaman,
            fn (Surat $s): array => $this->layanan->barisArsip($s),
        );
        $isi = $respons->getData(true);
        $isi['filter'] = $filter;
        // Semua jenis termasuk nonaktif, sama panel: surat lama
        // dari jenis nonaktif tetap dapat difilter.
        $isi['jenis'] = JenisSurat::query()
            ->orderBy('urutan')->orderBy('nama')->get(['id', 'nama'])
            ->map(fn (JenisSurat $j): array => [
                'id' => $j->id, 'nama' => $j->nama,
            ])->all();

        return response()->json($isi);
    }

    /** Detail arsip snapshot isi persis saat terbit. */
    public function show(Surat $surat): JsonResponse
    {
        return ResponsApi::sukses($this->layanan->detailArsip($surat));
    }

    /**
     * Batalkan surat terbit dengan alasan wajib; nomor tidak
     * dipakai ulang (penghitung hanya naik, invarian §8 nomor 4).
     */
    public function batal(Request $request, Surat $surat): JsonResponse
    {
        $data = $request->validate([
            'alasan_batal' => ['required', 'string', 'max:1000'],
        ], [
            'alasan_batal.required' => 'Alasan pembatalan wajib diisi.',
            'alasan_batal.string' => 'Alasan pembatalan harus berupa teks.',
            'alasan_batal.max' => 'Alasan pembatalan paling banyak 1000 karakter.',
        ]);

        $this->layanan->batalkan($surat, $data['alasan_batal'], $request->user());

        // Balasan batal tidak membocorkan snapshot isi surat
        // (ber-NIK) ke akun ubah-saja tanpa surat.lihat.
        $surat->refresh();
        $data = IzinApi::punya($request->user(), 'surat.lihat')
            ? $this->layanan->detailArsip($surat)
            : [
                'id' => $surat->id,
                'nomor_lengkap' => $surat->nomorLengkapBeku(),
                'status' => $surat->status,
            ];

        return ResponsApi::sukses(
            $data,
            "Surat nomor {$surat->nomorLengkapBeku()} berhasil dibatalkan. "
            .'Nomor tersebut tidak dipakai ulang.',
        );
    }

    /** Ekspor CSV arsip sesuai filter, audit sama panel. */
    public function ekspor(Request $request): StreamedResponse
    {
        return $this->layanan->eksporCsv(
            $request, $this->layanan->filterArsip($request),
        );
    }

    /**
     * Cetak PDF surat dari snapshot beku, A4/F4 satu halaman
     * untuk surat baku (kontrak §7). Pilihan kertas mengikuti
     * panel: ?kertas=A4|F4, bawaan A4.
     */
    public function cetak(Request $request, Surat $surat): HttpResponse
    {
        $data = $request->validate([
            'kertas' => ['nullable', 'in:A4,F4'],
        ], [
            'kertas.in' => 'Kertas harus A4 atau F4.',
        ]);

        return CetakSurat::pdf(
            $surat,
            $data['kertas'] ?? 'A4',
            'surat-'.str_replace('/', '-', (string) $surat->nomorLengkapBeku()).'.pdf',
        );
    }
}
