<?php

namespace App\Http\Controllers;

use App\Models\Keluarga;
use App\Models\Penduduk;
use App\Models\PeristiwaPenduduk;
use App\Services\PeristiwaService;
use App\Support\Audit;
use App\Support\KategoriReferensi;
use App\Support\OpsiWilayah;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Riwayat dan pencatatan peristiwa satu penduduk. Melihat riwayat
 * memakai izin penduduk.lihat; mencatat dan mengoreksi memakai
 * penduduk.ubah. Aturan status, kronologi, dan kepala keluarga ada
 * di PeristiwaService.
 */
class PeristiwaController extends Controller
{
    public function __construct(private PeristiwaService $layanan) {}

    public function index(Request $request, Penduduk $penduduk): Response
    {
        // Riwayat memuat keterangan pribadi; setiap lihat tercatat.
        Audit::catat($request->user(), 'peristiwa_dilihat', $penduduk, []);
        $riwayat = $penduduk->peristiwa()->with('pencatat:id,name')->get();
        $adalahKepala = Keluarga::query()
            ->where('kepala_keluarga_id', $penduduk->id)->exists();
        $calonPengganti = $adalahKepala && $penduduk->keluarga_id !== null
            ? Penduduk::query()->aktif()
                ->where('keluarga_id', $penduduk->keluarga_id)
                ->whereKeyNot($penduduk->id)->orderBy('nama')
                ->get(['id', 'nama'])
                ->map(fn (Penduduk $p): array => ['id' => $p->id, 'nama' => $p->nama])
                ->all()
            : [];

        return Inertia::render('Penduduk/Peristiwa', [
            'penduduk' => [
                'id' => $penduduk->id,
                'nama' => $penduduk->nama,
                'status_aktif' => $penduduk->status_aktif,
                'tanggal_lahir' => $penduduk->tanggal_lahir?->format('Y-m-d'),
                'keluarga_id' => $penduduk->keluarga_id,
                'versi' => $penduduk->versi,
            ],
            'riwayat' => $riwayat->map(fn (PeristiwaPenduduk $p): array => $p->ringkas())->all(),
            // Kelahiran hanya sekali: jangan tawarkan lagi bila
            // peristiwa lahir yang berlaku sudah tercatat.
            'sudah_lahir' => $riwayat->contains(
                fn (PeristiwaPenduduk $p): bool => $p->jenis === 'lahir'
                    && $p->dibatalkan_pada === null,
            ),
            'adalah_kepala' => $adalahKepala,
            'calon_pengganti' => $calonPengganti,
            'wilayah' => OpsiWilayah::daftar(),
            'kategori' => KategoriReferensi::pilihan(),
            'izin' => ['ubah' => $request->user()->can('penduduk.ubah')],
        ]);
    }

    public function store(Request $request, Penduduk $penduduk): RedirectResponse
    {
        $valid = $request->validate([
            'jenis' => ['required', Rule::in(PeristiwaPenduduk::JENIS)],
            'tanggal' => ['required', 'date'],
            'versi' => ['required', 'integer'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'tujuan' => ['nullable', 'string', 'max:255'],
            'asal' => ['nullable', 'string', 'max:255'],
            'sebab' => ['nullable', 'string', 'max:255'],
            'kepala_pengganti_id' => ['nullable', 'integer'],
            'keluarga_id' => ['nullable', 'integer'],
            'dusun_id' => ['nullable', 'integer'],
            'rw_id' => ['nullable', 'integer'],
            'rt_id' => ['nullable', 'integer'],
            'alamat' => ['nullable', 'string', 'max:500'],
            'domisili_luar' => ['nullable', 'boolean'],
            'perubahan' => ['nullable', 'array'],
            'perubahan_kolom' => ['nullable', 'string', 'max:40'],
            'perubahan_nilai' => ['nullable', 'string', 'max:500'],
        ], [
            'jenis.required' => 'Jenis peristiwa wajib dipilih.',
            'tanggal.required' => 'Tanggal peristiwa wajib diisi.',
            'versi.required' => 'Versi data wajib disertakan.',
        ]);

        $data = $this->saring($valid);
        unset($data['jenis'], $data['tanggal']);
        // Formulir perubahan data mengirim satu kolom dan nilai baru.
        if (! empty($valid['perubahan_kolom'])) {
            $data['perubahan'] = [
                $valid['perubahan_kolom'] => $valid['perubahan_nilai'] ?? '',
            ];
        }
        unset($data['perubahan_kolom'], $data['perubahan_nilai']);
        $data['user'] = $request->user();

        $peristiwa = $this->layanan->catat(
            $penduduk, $valid['jenis'], Carbon::parse($valid['tanggal']), $data,
        );

        return redirect()->route('penduduk.peristiwa', $penduduk->id)
            ->with('status', 'Peristiwa '.strtolower(PeristiwaPenduduk::LABEL[$peristiwa->jenis]).' berhasil dicatat.');
    }

    public function koreksi(
        Request $request, Penduduk $penduduk, PeristiwaPenduduk $peristiwa,
    ): RedirectResponse {
        abort_unless($peristiwa->penduduk_id === $penduduk->id, 404);
        $valid = $request->validate([
            'alasan_koreksi' => ['required', 'string', 'min:3', 'max:255'],
            'tanggal' => ['nullable', 'date'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'dibatalkan' => ['nullable', 'boolean'],
            'versi' => ['required', 'integer'],
        ], [
            'versi.required' => 'Versi riwayat wajib disertakan.',
            'alasan_koreksi.required' => 'Alasan koreksi wajib diisi.',
            'alasan_koreksi.min' => 'Alasan koreksi minimal 3 karakter.',
        ]);

        $this->layanan->koreksi(
            $peristiwa,
            $this->saring($valid),
            $valid['alasan_koreksi'],
            $request->user(),
        );

        return redirect()->route('penduduk.peristiwa', $penduduk->id)
            ->with('status', 'Koreksi riwayat berhasil disimpan dan tercatat di audit log.');
    }

    /**
     * Buang nilai kosong tanpa membuang false (mis. dibatalkan=false
     * atau domisili_luar=false harus tetap sampai ke layanan).
     *
     * @param  array<string, mixed>  $valid
     * @return array<string, mixed>
     */
    private function saring(array $valid): array
    {
        return array_filter(
            array_map(fn ($nilai) => $nilai === '' ? null : $nilai, $valid),
            fn ($nilai) => $nilai !== null,
        );
    }
}
