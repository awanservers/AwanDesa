<?php

namespace App\Http\Controllers;

use App\Models\JenisSurat;
use App\Models\Surat;
use App\Services\SuratService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Buat surat layanan operator (fase 2): halaman formulir, pencarian
 * penduduk anti-oracle, pratinjau tanpa nomor, penerbitan, cetak
 * dari snapshot beku, dan arsip layanan (daftar, detail snapshot,
 * pembatalan, ekspor CSV). Aksi buat berizin surat.tambah, arsip
 * dan cetak berizin surat.lihat, batal berizin surat.ubah, ekspor
 * berizin surat.ekspor; kelola jenis tetap surat.ubah.
 *
 * Controller menutup tipe masukan yang longgar di SuratService:
 * id harus bilangan bulat (bukan float, bool, array, atau teks
 * berawalan angka), teks harus string, nilai isian harus skalar
 * bukan bool/array, kunci isian di luar definisi ditolak, dan
 * sumber tercatat/manual tidak boleh tercampur. Tanggal surat
 * tidak pernah dibaca dari request: selalu hari terbit (service).
 *
 * Sumber tercatat juga wajib penduduk.lihat, di pratinjau maupun
 * store: surat.tambah saja tidak boleh memanen NIK/biodata dengan
 * menebak penduduk_id. Sumber manual tetap cukup surat.tambah,
 * dan pesan penolakan manual ber-NIK dibuat generik dan identik
 * untuk penduduk aktif maupun nonaktif bagi yang tidak memegang
 * penduduk.lihat (lihat SuratService).
 */
class SuratController extends Controller
{
    /**
     * Arsip layanan: daftar surat terbit/dibatalkan, terbaru dulu.
     * Nama warga dan nama jenis dibaca dari snapshot (arsip tidak
     * berubah walau data penduduk/jenis berubah); snapshot utuh,
     * NIK, dan kode verifikasi tidak dikirim ke daftar.
     */
    public function index(Request $request, SuratService $service): Response
    {
        $filter = $service->filterArsip($request);
        $halaman = $service->kueriArsip($filter)
            ->paginate(25)
            ->withQueryString();
        $user = $request->user();

        return Inertia::render('Surat/Index', [
            'surat' => [
                'data' => collect($halaman->items())
                    ->map(fn (Surat $s): array => $service->barisArsip($s))
                    ->all(),
                'links' => $halaman->linkCollection()->all(),
                'total' => $halaman->total(),
                'per_page' => $halaman->perPage(),
                'current_page' => $halaman->currentPage(),
                'last_page' => $halaman->lastPage(),
            ],
            'filter' => $filter,
            // Semua jenis termasuk nonaktif: surat lama dari jenis
            // yang kini nonaktif tetap harus dapat difilter.
            'jenis' => JenisSurat::query()
                ->orderBy('urutan')->orderBy('nama')->get(['id', 'nama'])
                ->map(fn (JenisSurat $j): array => [
                    'id' => $j->id, 'nama' => $j->nama,
                ])->all(),
            'izin' => [
                'tambah' => $user->can('surat.tambah'),
                'ubah' => $user->can('surat.ubah'),
                'ekspor' => $user->can('surat.ekspor'),
            ],
        ]);
    }

    /**
     * Detail arsip: snapshot isi persis saat terbit (kop, isi
     * render, penandatangan, keperluan, isian tambahan). Data
     * warga mentah tidak dikirim terpisah dari isi surat; NIK
     * hanya ada di isi_html sesuai redaksi, sama seperti cetak.
     */
    public function show(
        Request $request,
        Surat $surat,
        SuratService $service,
    ): Response {
        return Inertia::render('Surat/Detail', [
            'surat' => $service->detailArsip($surat),
            'izin' => [
                'tambah' => $request->user()->can('surat.tambah'),
                'ubah' => $request->user()->can('surat.ubah'),
            ],
        ]);
    }

    /**
     * Batalkan surat terbit dengan alasan wajib (surat.ubah).
     * Snapshot tetap utuh dan nomor tidak dipakai ulang; aturan
     * dan auditnya ditegakkan SuratService::batalkan.
     */
    public function batal(
        Request $request,
        Surat $surat,
        SuratService $service,
    ): RedirectResponse {
        $data = $request->validate([
            'alasan_batal' => ['required', 'string', 'max:1000'],
        ], [
            'alasan_batal.required' => 'Alasan pembatalan wajib diisi.',
            'alasan_batal.string' => 'Alasan pembatalan harus berupa teks.',
            'alasan_batal.max' => 'Alasan pembatalan paling banyak 1000 karakter.',
        ]);

        $service->batalkan($surat, $data['alasan_batal'], $request->user());

        // Detail arsip wajib surat.lihat; pengubah tanpa izin itu
        // diarahkan ke daftar jenis (sama-sama surat.ubah), bukan
        // ke halaman yang akan menolaknya dengan 403.
        $tujuan = $request->user()->can('surat.lihat')
            ? redirect()->route('surat.show', $surat)
            : redirect()->route('surat.jenis.index');

        return $tujuan->with(
            'status',
            "Surat nomor {$surat->nomorLengkapBeku()} berhasil dibatalkan. "
            .'Nomor tersebut tidak dipakai ulang.',
        );
    }

    /**
     * Ekspor daftar arsip terfilter ke CSV (surat.ekspor), pola
     * ekspor penduduk fase 1: tercatat audit, sel diamankan dari
     * injeksi rumus. Tanpa NIK dan tanpa kode verifikasi.
     */
    public function ekspor(
        Request $request,
        SuratService $service,
    ): StreamedResponse {
        return $service->eksporCsv($request, $service->filterArsip($request));
    }

    public function create(Request $request, SuratService $service): Response
    {
        $data = $service->dataFormulir($request->user());
        // Pola nomor hanya untuk app Android; props panel tetap
        // persis seperti sebelumnya.
        unset($data['pola_nomor']);

        return Inertia::render('Surat/Buat', $data);
    }

    /**
     * Pencarian penduduk untuk surat, anti-oracle seperti fase 1
     * (logika bersama SuratService::cariPenduduk).
     */
    public function cariPenduduk(Request $request, SuratService $service): JsonResponse
    {
        return response()->json(
            $service->cariPenduduk($request->user(), $request->input('q')),
        );
    }

    /** Pratinjau render utuh; tidak menyimpan dan tidak membakar nomor. */
    public function pratinjau(Request $request, SuratService $service): JsonResponse
    {
        return response()->json($service->pratinjauTampil(
            $service->pratinjau($service->validasiMasukan($request)),
        ));
    }

    public function store(Request $request, SuratService $service): RedirectResponse
    {
        $surat = $service->terbitkan($service->validasiMasukan($request), $request->user());

        // Nama jenis baku sudah diawali "Surat ..." (mis. Surat
        // Keterangan Domisili); jangan ditambah awalan lagi agar
        // tidak menjadi "Surat Surat Keterangan ...".
        $status = "{$surat->snapshot['jenis']['nama']} nomor "
            ."{$surat->nomorLengkapBeku()} berhasil diterbitkan.";

        // Langsung ke halaman cetak bila penerbit boleh melihatnya;
        // tanpa surat.lihat kembali ke formulir, bukan ke 403.
        if ($request->user()->can('surat.lihat')) {
            return redirect()->route('surat.cetak', $surat)
                ->with('status', $status);
        }

        return redirect()->route('surat.buat')->with('status', $status);
    }

    /**
     * Cetak (ulang) surat persis dari snapshot beku: kop termasuk
     * salinan logo logo/<hash>, isi render, dan penandatangan saat
     * terbit. Data penduduk, template, pengaturan desa, dan
     * perangkat yang berubah sesudahnya tidak pernah dibaca di
     * sini. Data warga mentah tidak dikirim terpisah; NIK penuh
     * hanya ada di isi_html sesuai template. Kode dan URL
     * verifikasi tidak memuat NIK; QR dibuat lokal di browser dari
     * URL /verifikasi/{kode} (halaman publiknya Task 9).
     * Surat dibatalkan dicetak dengan tanda DIBATALKAN jelas di
     * lembar cetak (watermark + stempel beserta alasan, dirender
     * halaman Cetak dari status/alasan ini), bukan hanya banner
     * layar, agar cetakan ulangnya tidak beredar sebagai surat sah.
     * Cetak ulang dari arsip (?dari=arsip) ditandai sebagai
     * cetakan arsip di layar saja, kertas tidak diubah.
     */
    public function cetak(
        Request $request,
        Surat $surat,
        SuratService $service,
    ): Response {
        return Inertia::render('Surat/Cetak', [
            ...$service->dataCetak($surat),
            'dari_arsip' => $request->query('dari') === 'arsip',
            'boleh_buat' => $request->user()->can('surat.tambah'),
        ]);
    }
}
