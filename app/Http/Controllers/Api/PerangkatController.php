<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PerangkatDesa;
use App\Support\CariNomor;
use App\Support\FotoPenduduk;
use App\Support\PathFoto;
use App\Support\PolaCari;
use App\Support\ResponsApi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Perangkat Desa aplikasi Android (kontrak §5.4): info saja.
 * Daftar, detail, dan foto untuk pemegang perangkat.lihat;
 * tambah/ubah/hapus/unggah foto tidak ada endpoint-nya di API
 * dan hanya bisa lewat panel web. Perangkat yang masa
 * jabatannya lewat ditandai masa_lewat agar app menampilkannya
 * jelas dan tidak menawarkannya sebagai penandatangan (§8
 * invarian 5).
 */
class PerangkatController extends Controller
{
    /**
     * Daftar info dengan filter panel (q nama/jabatan, status)
     * dan urutan panel: aktif dulu, lalu urutan/jabatan/nama.
     */
    public function index(Request $request): JsonResponse
    {
        $q = trim(CariNomor::teks($request->query('q')));
        $status = in_array($request->query('status'), PerangkatDesa::STATUS, true)
            ? (string) $request->query('status') : '';

        $query = PerangkatDesa::query();
        if ($status !== '') {
            $query->where('status', $status);
        }
        if ($q !== '') {
            $query->where(function (Builder $sub) use ($q): void {
                PolaCari::cocok($sub, 'nama', $q);
                PolaCari::cocok($sub, 'jabatan', $q, 'or');
            });
        }

        ['halaman' => $halaman, 'per_halaman' => $perHalaman] =
            ResponsApi::parameterPaginasi($request);

        $paginator = $query
            ->orderByRaw("CASE WHEN status = 'aktif' THEN 0 ELSE 1 END")
            ->orderBy('urutan')->orderBy('jabatan')->orderBy('nama')
            ->paginate($perHalaman, ['*'], 'halaman', $halaman);

        return ResponsApi::daftar(
            $paginator,
            fn (PerangkatDesa $p): array => $this->info($p),
        );
    }

    /** Detail info satu perangkat (baru, panel memuatnya di daftar). */
    public function show(PerangkatDesa $perangkat): JsonResponse
    {
        return ResponsApi::sukses($this->info($perangkat));
    }

    /** Foto perangkat dari disk privat, sama seperti panel. */
    public function foto(PerangkatDesa $perangkat): BinaryFileResponse|StreamedResponse
    {
        if (! PathFoto::sah($perangkat->foto, 'perangkat/foto/')
            || ! FotoPenduduk::pastikanPrivat($perangkat->foto)) {
            abort(404);
        }

        return Storage::disk('privat')->response($perangkat->foto);
    }

    /**
     * Info yang diterima app: tanpa tautan akun/penduduk dan
     * tanpa path berkas foto (hanya URL endpoint berizin).
     *
     * @return array<string, mixed>
     */
    private function info(PerangkatDesa $p): array
    {
        return [
            'id' => $p->id,
            'nama' => $p->nama,
            'jabatan' => $p->jabatan,
            'mulai' => $p->mulai?->format('Y-m-d'),
            'selesai' => $p->selesai?->format('Y-m-d'),
            'status' => $p->status,
            'masa_lewat' => $p->masaJabatanLewat(),
            'masih_menjabat' => $p->masihMenjabat(),
            'urutan' => $p->urutan,
            'foto_url' => PathFoto::sah($p->foto, 'perangkat/foto/')
                ? route('api.v1.perangkat.foto', $p->id) : null,
        ];
    }
}
