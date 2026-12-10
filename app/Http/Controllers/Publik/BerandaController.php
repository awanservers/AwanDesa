<?php

namespace App\Http\Controllers\Publik;

use App\Models\Agenda;
use App\Models\Artikel;
use App\Models\Dusun;
use App\Models\Galeri;
use App\Models\Keluarga;
use App\Models\Penduduk;
use App\Models\Pengumuman;
use App\Models\Rt;
use App\Models\Rw;
use App\Support\FotoKonten;
use App\Support\SeoPublik;
use App\Support\WaktuKonten;
use App\Support\WaktuSurat;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Beranda publik di akar (fase 3 task 5), tanpa login: sampul,
 * sambutan kepala desa, statistik ringkas gabungan, artikel
 * terbaru, agenda terdekat, pengumuman aktif, galeri pilihan.
 *
 * Privasi: statistik hanya hitungan agregat (COUNT/GROUP BY),
 * baris penduduk tidak pernah dimuat. Konten hanya lewat scope
 * publik model (terbit/aktif/mendatang) sehingga draf, terjadwal,
 * dan kedaluwarsa tidak tampil. Waktu konten ditampilkan lewat
 * WaktuKonten::tampil() (jam Jakarta dari kolom UTC).
 */
class BerandaController extends KontrolerPublik
{
    public function __invoke(): View
    {
        $layout = $this->dataLayout('beranda');
        $desa = $layout['desa'];
        // Beranda tanpa breadcrumb; data terstrukturnya WebSite +
        // GovernmentOrganization pemerintah desa.
        $layout['json_ld'][] = SeoPublik::situs($desa, $layout['logo_url']);

        $perJenisKelamin = Penduduk::aktif()
            ->groupBy('jenis_kelamin')
            ->selectRaw('jenis_kelamin, COUNT(*) as jumlah')
            ->pluck('jumlah', 'jenis_kelamin');

        return view('publik.beranda', [
            ...$layout,
            'sampul_url' => FotoKonten::url($desa?->foto_sampul_beranda_path),
            'statistik' => [
                'total_penduduk' => (int) $perJenisKelamin->sum(),
                'laki_laki' => (int) ($perJenisKelamin['L'] ?? 0),
                'perempuan' => (int) ($perJenisKelamin['P'] ?? 0),
                'total_keluarga' => Keluarga::query()->count(),
                'jumlah_dusun' => Dusun::query()->count(),
                'jumlah_rw' => Rw::query()->count(),
                'jumlah_rt' => Rt::query()->count(),
            ],
            'artikel' => Artikel::terbit()
                ->with('kategori')
                ->orderByDesc('diterbitkan_pada')
                ->orderByDesc('id')
                ->limit(4)
                ->get()
                ->map(fn (Artikel $a): array => [
                    'judul' => $a->judul,
                    'slug' => $a->slug,
                    'kategori' => $a->kategori?->nama,
                    // Ringkasan tampil polos: penanda penekanan
                    // (**tebal**, *miring*) tidak ikut bocor.
                    'ringkasan' => $a->ringkasan !== null && trim($a->ringkasan) !== ''
                        ? trim(str_replace('*', '', $a->ringkasan))
                        : Str::limit(
                            trim(str_replace(
                                '*',
                                '',
                                strip_tags((string) $a->isi),
                            )),
                            160,
                        ),
                    'foto_url' => FotoKonten::url($a->foto_sampul_path),
                    'terbit' => WaktuKonten::tampil($a->diterbitkan_pada),
                    'terbit_iso' => $a->diterbitkan_pada === null
                        ? null
                        : WaktuSurat::keJakarta($a->diterbitkan_pada)->toIso8601String(),
                ])->all(),
            'agenda' => Agenda::mendatang()
                ->orderBy('mulai_pada')
                ->orderBy('id')
                ->limit(4)
                ->get()
                ->map(fn (Agenda $a): array => [
                    'judul' => $a->judul,
                    'lokasi' => $a->lokasi,
                    'keterangan' => $a->keterangan,
                    'mulai' => WaktuKonten::tampil($a->mulai_pada),
                    'mulai_iso' => WaktuSurat::keJakarta($a->mulai_pada)->toIso8601String(),
                    'selesai' => WaktuKonten::tampil($a->selesai_pada),
                    'lencana' => WaktuKonten::lencana($a->mulai_pada),
                ])->all(),
            'pengumuman' => Pengumuman::aktif()
                ->orderByDesc('mulai_tampil_pada')
                ->orderByDesc('id')
                ->limit(3)
                ->get()
                ->map(fn (Pengumuman $p): array => [
                    'judul' => $p->judul,
                    // Sama seperti ringkasan: penanda ** tidak bocor.
                    'isi' => Str::limit(
                        trim(str_replace('*', '', (string) $p->isi)),
                        220,
                    ),
                    'mulai' => WaktuKonten::tampil($p->mulai_tampil_pada),
                    'berakhir' => WaktuKonten::tampil($p->berakhir_tampil_pada),
                    // Lencana dari tanggal mulai tampil; pengumuman
                    // tanpa tanggal memakai ikon di tampilan.
                    'lencana' => WaktuKonten::lencana($p->mulai_tampil_pada),
                ])->all(),
            'galeri' => Galeri::query()
                ->orderBy('urutan')
                ->orderByDesc('id')
                ->limit(6)
                ->get()
                ->map(fn (Galeri $g): array => [
                    'foto_url' => FotoKonten::url($g->foto_path),
                    'keterangan' => $g->keterangan,
                ])->all(),
        ]);
    }
}
