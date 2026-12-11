<?php

namespace App\Support;

use App\Models\PeminjamanAset;
use App\Models\Pengaduan;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/**
 * Isi lonceng notifikasi bar atas panel: hanya hal yang perlu
 * ditindaklanjuti dan hanya sesuai izin pengguna — pengaduan
 * baru, aset terlambat kembali, dan update aplikasi tersedia
 * bila terdeteksi dari rilis resmi (dicek ter-cache, gagal cek
 * berarti tidak tampil, tidak pernah mengganggu halaman).
 */
class NotifikasiPanel
{
    /**
     * $sertakanUpdate false untuk API Android: Update Aplikasi
     * menu web-saja, app tidak menampilkan "update tersedia"
     * (kontrak §5.1).
     *
     * @return array{total: int, items: list<array{jenis: string, judul: string, keterangan: string, href: string}>}
     */
    public static function untuk(?User $user, bool $sertakanUpdate = true): array
    {
        if ($user === null) {
            return ['total' => 0, 'items' => []];
        }
        $items = [];
        $total = 0;

        if ($user->punyaIzin('pengaduan.lihat') && Schema::hasTable('pengaduan')) {
            $baru = Pengaduan::baru()->count();
            if ($baru > 0) {
                $total += $baru;
                $items[] = [
                    'jenis' => 'pengaduan',
                    'judul' => "{$baru} pengaduan baru",
                    'keterangan' => 'Menunggu ditindaklanjuti operator.',
                    'href' => '/admin/pengaduan',
                ];
            }
        }

        if ($user->punyaIzin('inventaris.lihat') && Schema::hasTable('peminjaman_aset')) {
            $terlambat = PeminjamanAset::query()
                ->whereNull('tanggal_kembali')
                ->whereDate('tanggal_rencana_kembali', '<', now('Asia/Jakarta')->toDateString())
                ->count();
            if ($terlambat > 0) {
                $total += $terlambat;
                $items[] = [
                    'jenis' => 'aset-terlambat',
                    'judul' => "{$terlambat} aset terlambat kembali",
                    'keterangan' => 'Peminjaman melewati tanggal rencana kembali.',
                    'href' => '/admin/inventaris',
                ];
            }
        }

        if ($sertakanUpdate && $user->punyaIzin('update.lihat')) {
            $terbaru = self::versiTerbaru();
            if ($terbaru !== null
                && version_compare($terbaru, VersiApp::terpasang(), '>')) {
                $total += 1;
                $items[] = [
                    'jenis' => 'update',
                    'judul' => "Update AwanDesa v{$terbaru} tersedia",
                    'keterangan' => 'Unduh paket update resmi lalu pasang di menu Update Aplikasi.',
                    'href' => '/admin/pengaturan/update',
                ];
            }
        }

        return ['total' => $total, 'items' => $items];
    }

    /**
     * Versi rilis resmi terbaru, ter-cache 6 jam. Di lingkungan
     * tes tidak menembak jaringan kecuali dipaksa config.
     */
    private static function versiTerbaru(): ?string
    {
        if (app()->environment('testing')
            && ! config('awandesa.update_cek_paksa')) {
            return null;
        }

        return Cache::remember('awandesa.versi-terbaru', now()->addHours(6), function (): ?string {
            try {
                $respons = Http::timeout(2)
                    ->acceptJson()
                    ->get((string) config(
                        'awandesa.update_cek_url',
                        'https://api.github.com/repos/awanservers/AwanDesa/releases/latest',
                    ));
                $tag = $respons->successful() ? $respons->json('tag_name') : null;

                return is_string($tag) && preg_match('/^v?(\d+\.\d+\.\d+)$/', $tag, $m) === 1
                    ? $m[1]
                    : null;
            } catch (\Throwable) {
                return null;
            }
        });
    }
}
