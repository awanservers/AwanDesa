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
        $masukan = $this->layanan->validasiMasukanCatat($request);
        $peristiwa = $this->layanan->catat(
            $penduduk, $masukan['jenis'],
            Carbon::parse($masukan['tanggal']), $masukan['data'],
        );

        return redirect()->route('penduduk.peristiwa', $penduduk->id)
            ->with('status', 'Peristiwa '.strtolower(PeristiwaPenduduk::LABEL[$peristiwa->jenis]).' berhasil dicatat.');
    }

    public function koreksi(
        Request $request, Penduduk $penduduk, PeristiwaPenduduk $peristiwa,
    ): RedirectResponse {
        abort_unless($peristiwa->penduduk_id === $penduduk->id, 404);
        $masukan = $this->layanan->validasiMasukanKoreksi($request);
        $this->layanan->koreksi(
            $peristiwa, $masukan['data'], $masukan['alasan'],
            $request->user(),
        );

        return redirect()->route('penduduk.peristiwa', $penduduk->id)
            ->with('status', 'Koreksi riwayat berhasil disimpan dan tercatat di audit log.');
    }
}
