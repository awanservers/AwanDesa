<?php

namespace App\Http\Controllers\Publik;

use App\Models\PerangkatDesa;
use App\Support\FotoPenduduk;
use App\Support\PathFoto;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Profil publik desa (fase 3 task 6): identitas desa dan perangkat
 * desa yang masih menjabat. Hanya nama, jabatan, dan foto perangkat yang diteruskan
 * ke view; relasi penduduk tidak pernah dimuat sehingga NIK, telepon
 * pribadi, dan alamat rumah tidak dapat bocor ke halaman ini.
 *
 * Foto perangkat tersimpan di disk privat (sama seperti foto
 * penduduk), jadi disajikan lewat rute publik khusus yang hanya
 * melayani perangkat yang masih menjabat. Perangkat nonaktif,
 * yang masa jabatannya sudah lewat, tanpa
 * foto, atau tidak dikenal menjawab 404.
 */
class ProfilController extends KontrolerPublik
{
    public function __invoke(): View
    {
        $perangkat = PerangkatDesa::query()->masihMenjabat()
            ->orderBy('urutan')->orderBy('jabatan')->orderBy('nama')
            ->get(['id', 'nama', 'jabatan', 'jabatan_normalisasi', 'foto'])
            ->map(fn (PerangkatDesa $p): array => [
                'nama' => $p->nama,
                'jabatan' => $p->jabatan,
                'kepala_desa' => $p->jabatan_normalisasi === 'kepala desa',
                // Hanya foto di direktori perangkat yang ditautkan;
                // path menyimpang (mis. menunjuk foto penduduk,
                // termasuk lewat traversal ..) diperlakukan seperti
                // tanpa foto.
                'foto_url' => PathFoto::sah($p->foto, 'perangkat/foto/')
                    ? route('publik.profil.foto-perangkat', $p->id)
                    : null,
            ])->all();

        // Sambutan dan atribusi kepala masa jabatan lewat sudah
        // disembunyikan terpusat di KontrolerPublik::dataLayout().
        $layout = $this->dataLayout('profil');

        return view('publik.profil', [
            ...$layout,
            'kepala_desa' => collect($perangkat)
                ->firstWhere('kepala_desa', true),
            'perangkat_lain' => collect($perangkat)
                ->reject(fn (array $p): bool => $p['kepala_desa'])
                ->values()->all(),
            'ada_perangkat' => $perangkat !== [],
        ]);
    }

    /**
     * Sajikan foto perangkat aktif dari disk privat. Path berkas
     * tidak pernah tampil di halaman publik; yang tampil hanya URL
     * rute ini.
     */
    public function fotoPerangkat(int $perangkat): Response|BinaryFileResponse|StreamedResponse
    {
        $baris = PerangkatDesa::query()->masihMenjabat()
            ->whereKey($perangkat)
            ->first(['id', 'foto']);

        // Path wajib sah di perangkat/foto/: baris perangkat yang
        // path fotonya menunjuk berkas lain di disk privat (mis.
        // foto penduduk, termasuk lewat traversal ..) tidak boleh
        // membuka berkas itu ke publik.
        if ($baris === null
            || ! PathFoto::sah($baris->foto, 'perangkat/foto/')
            || ! FotoPenduduk::pastikanPrivat($baris->foto)) {
            abort(404);
        }

        // Cache pendek saja: foto perangkat yang diganti atau
        // perangkat yang dinonaktifkan tidak lama tertahan di
        // peramban pengunjung.
        $respons = Storage::disk('privat')->response($baris->foto);
        $respons->headers->set('Cache-Control', 'public, max-age=300');
        $respons->headers->set('X-Content-Type-Options', 'nosniff');

        return $respons;
    }
}
