<?php

namespace App\Http\Controllers;

use App\Jobs\ImportPendudukChunk;
use App\Models\ImportJob;
use App\Services\ImportPendudukService;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Import Excel penduduk berizin penduduk.import: unduh template,
 * unggah ke disk privat, periksa pratinjau, lalu jalankan per potongan.
 */
class ImportPendudukController extends Controller
{
    public function index(Request $request, ImportPendudukService $service): Response
    {
        $service->bersihkanKedaluwarsa();

        return Inertia::render('Penduduk/Import', $this->props($request, null));
    }

    public function show(Request $request, ImportJob $importJob): Response
    {
        $this->pastikanMilik($request, $importJob);

        return Inertia::render('Penduduk/Import', $this->props($request, $importJob));
    }

    /** Template dibangkitkan dari kode setiap kali diunduh. */
    public function template(ImportPendudukService $service): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'template-penduduk-').'.xlsx';
        $service->buatTemplate($path);

        return response()->download($path, 'template-penduduk.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    public function store(Request $request, ImportPendudukService $service): RedirectResponse
    {
        $maksKb = (int) config('import_penduduk.maks_kb', 5120);
        $data = $request->validate([
            'berkas' => ['required', 'file', 'mimes:xlsx', "max:{$maksKb}"],
            'mode_duplikat' => ['required', Rule::in(['lewati', 'timpa'])],
            'buat_wilayah' => ['nullable', 'boolean'],
            'buat_kategori' => ['nullable', 'boolean'],
        ], [
            'berkas.required' => 'Pilih berkas Excel (.xlsx) terlebih dahulu.',
            'berkas.mimes' => 'Berkas harus berformat Excel .xlsx.',
            'berkas.max' => 'Berkas maksimal '.round($maksKb / 1024, 1).' MB.',
            'mode_duplikat.required' => 'Pilih perlakuan untuk NIK yang sudah terdaftar.',
        ]);

        $service->bersihkanKedaluwarsa();
        $berkas = $request->file('berkas');
        $path = 'import/'.Str::uuid().'.xlsx';
        $job = null;
        try {
            Storage::disk('privat')->putFileAs('import', $berkas, basename($path));
            $analisis = $service->pratinjauLengkap(
                Storage::disk('privat')->path($path), [
                    'mode_duplikat' => $data['mode_duplikat'],
                    'buat_wilayah' => (bool) ($data['buat_wilayah'] ?? false),
                    'buat_kategori' => (bool) ($data['buat_kategori'] ?? false),
                ],
            );
            $job = ImportJob::create([
                'user_id' => $request->user()->id,
                'nama_berkas' => $berkas->getClientOriginalName(),
                'path' => $path,
                'mode_duplikat' => $data['mode_duplikat'],
                'buat_wilayah' => (bool) ($data['buat_wilayah'] ?? false),
                'buat_kategori' => (bool) ($data['buat_kategori'] ?? false),
                'status' => 'pratinjau',
            ]);
            $service->simpanPratinjau($job, $analisis['hasil'], $analisis['baris']);
            Audit::catat($request->user(), 'penduduk_import_diunggah', $job, [
                'berkas' => $job->nama_berkas,
                'mode_duplikat' => $job->mode_duplikat,
                'total_baris' => $job->total_baris,
                'baru' => $job->baru,
                'perbarui' => $job->perbarui,
                'dilewati' => $job->dilewati,
                'gagal' => $job->gagal,
            ]);
        } catch (\RuntimeException $e) {
            $job?->delete();
            Storage::disk('privat')->delete([$path, $path.'.json']);

            return redirect()->route('penduduk.import')->withErrors(['berkas' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $job?->delete();
            Storage::disk('privat')->delete([$path, $path.'.json']);
            report($e);

            return redirect()->route('penduduk.import')->withErrors([
                'berkas' => 'Berkas gagal diproses. Coba unggah ulang.',
            ]);
        }

        return redirect()->route('penduduk.import.show', $job)
            ->with('status', 'Pratinjau siap. Periksa ringkasan dan galat per baris sebelum menjalankan import.');
    }

    public function jalankan(
        Request $request, ImportJob $importJob, ImportPendudukService $service,
    ): RedirectResponse {
        $this->pastikanMilik($request, $importJob);
        try {
            $service->mulai($importJob);
        } catch (\InvalidArgumentException $e) {
            return redirect()->route('penduduk.import.show', $importJob)->withErrors(['jalankan' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $service->tandaiGagal($importJob->refresh(), $e->getMessage());

            return redirect()->route('penduduk.import.show', $importJob)
                ->withErrors(['jalankan' => 'Import gagal dijalankan. Periksa laporan hasil.']);
        }

        return redirect()->route('penduduk.import.show', $importJob)
            ->with('status', 'Import dimulai. Potongan diproses berurutan dari halaman ini, jangan tutup sebelum selesai.');
    }

    /**
     * Satu potongan baris, dipanggil berantai fetch oleh UI tanpa
     * queue worker. Idempoten per indeks dan aman diulang.
     *
     * Menjawab JSON progres, bukan redirect: pola yang sama dengan
     * potongan backup. Redirect bergantung skema URL yang terbaca
     * aplikasi; di belakang Cloudflare Tunnel URL http lama
     * diblokir browser (mixed content) dan rantai macet diam.
     * Kegagalan menjawab JSON berpesan jelas + status gagal,
     * tidak diam di persen yang sama.
     */
    public function potongan(
        Request $request, ImportJob $importJob, int $indeks,
        ImportPendudukService $service,
    ): JsonResponse {
        $this->pastikanMilik($request, $importJob);
        if ($indeks < 0 || $indeks >= max(1, $importJob->jumlah_potongan)) {
            abort(404);
        }
        if (in_array($importJob->status, ['menunggu', 'berjalan'], true)) {
            $ukuran = max(1, (int) config('import_penduduk.ukuran_potongan', 200));
            $mulai = 2 + $indeks * $ukuran;
            $akhir = min($mulai + $ukuran - 1, $importJob->baris_terakhir);
            try {
                (new ImportPendudukChunk(
                    $importJob->id, $indeks, $mulai, $akhir,
                    $indeks === $importJob->jumlah_potongan - 1,
                ))->handle($service);
            } catch (\InvalidArgumentException $e) {
                // Lompat urutan: ditolak jelas, tanpa efek dan tanpa
                // menandai import gagal.
                return response()->json([
                    'status' => $importJob->refresh()->status,
                    'pesan' => $e->getMessage(),
                ], 422);
            } catch (\Throwable $e) {
                $service->tandaiGagal($importJob->refresh(), $e->getMessage());

                return response()->json([
                    'status' => 'gagal',
                    'pesan' => 'Import gagal diproses. Periksa laporan hasil.',
                ], 500);
            }
        }

        $importJob->refresh();
        $selesaiPotongan = count($importJob->potongan_selesai ?? []);
        $totalPotongan = max(1, (int) $importJob->jumlah_potongan);

        return response()->json([
            'status' => $importJob->status,
            'potongan_selesai' => $selesaiPotongan,
            'jumlah_potongan' => $totalPotongan,
            'persen' => (int) floor($selesaiPotongan / $totalPotongan * 100),
            'selesai' => ! in_array($importJob->status, ['menunggu', 'berjalan'], true),
        ]);
    }

    public function destroy(
        Request $request, ImportJob $importJob, ImportPendudukService $service,
    ): RedirectResponse {
        $this->pastikanMilik($request, $importJob);
        if (! $service->batalkan($importJob, $request->user())) {
            return redirect()->route('penduduk.import.show', $importJob)->withErrors([
                'jalankan' => 'Import ini sudah berakhir dan tidak dapat dibatalkan.',
            ]);
        }

        return redirect()->route('penduduk.import')
            ->with('status', 'Import dibatalkan dan berkas unggahan dibersihkan. Hasil potongan yang sudah masuk tetap terlapor.');
    }

    private function pastikanMilik(Request $request, ImportJob $job): void
    {
        abort_unless($job->milikAtauAdmin($request->user()), 403);
    }

    /** @return array<string, mixed> */
    private function props(Request $request, ?ImportJob $job): array
    {
        $user = $request->user();
        $riwayat = ImportJob::query()
            ->when(! $user->isAdmin(), fn ($q) => $q->where('user_id', $user->id))
            ->latest('id')->limit(10)->get()
            ->map(fn (ImportJob $j): array => $this->ringkas($j))->all();

        return [
            'job' => $job === null ? null : [
                ...$this->ringkas($job),
                'pemetaan' => collect($job->pemetaan ?? [])
                    ->map(fn (?string $judul, string $field): array => [
                        'field' => $field,
                        'kolom' => ImportPendudukService::KOLOM[$field][0] ?? $field,
                        'judul_berkas' => $judul,
                    ])->values()->all(),
                'kesalahan' => $job->kesalahan ?? [],
                'wilayah_baru' => $job->wilayah_baru ?? [],
                'kategori_baru' => $job->kategori_baru ?? [],
                'peringatan' => $job->peringatan ?? [],
            ],
            'riwayat' => $riwayat,
            'batas' => [
                'maks_baris' => (int) config('import_penduduk.maks_baris', 5000),
                'maks_mb' => round(((int) config('import_penduduk.maks_kb', 5120)) / 1024, 1),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function ringkas(ImportJob $job): array
    {
        return [
            'id' => $job->id,
            'nama_berkas' => $job->nama_berkas,
            'mode_duplikat' => $job->mode_duplikat,
            'buat_wilayah' => $job->buat_wilayah,
            'buat_kategori' => $job->buat_kategori,
            'status' => $job->status,
            'total_baris' => $job->total_baris,
            'baru' => $job->baru,
            'perbarui' => $job->perbarui,
            'dilewati' => $job->dilewati,
            'gagal' => $job->gagal,
            'keluarga_baru' => $job->keluarga_baru,
            'hasil_baru' => $job->hasil_baru,
            'hasil_perbarui' => $job->hasil_perbarui,
            'hasil_dilewati' => $job->hasil_dilewati,
            'hasil_gagal' => $job->hasil_gagal,
            'hasil_keluarga_baru' => $job->hasil_keluarga_baru,
            'jumlah_potongan' => $job->jumlah_potongan,
            'potongan_selesai' => count($job->potongan_selesai ?? []),
            'pesan_gagal' => $job->pesan_gagal,
            'dibuat_pada' => $job->created_at?->format('d/m/Y H:i'),
            'selesai_pada' => $job->selesai_pada?->format('d/m/Y H:i'),
        ];
    }
}
