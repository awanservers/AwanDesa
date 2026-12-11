<?php

namespace App\Support;

use App\Models\Agenda;
use App\Models\Artikel;
use App\Models\AsetDesa;
use App\Models\Dusun;
use App\Models\Keluarga;
use App\Models\PeminjamanAset;
use App\Models\Penduduk;
use App\Models\Pengaduan;
use App\Models\Pengumuman;
use App\Models\PerangkatDesa;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\Surat;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

/**
 * Ringkasan modul Beranda, dipakai bersama panel web
 * (DashboardController) dan API Android (kontrak §5.1) agar
 * angka di HP dan panel tidak pernah menyimpang. Hanya modul
 * yang izin lihatnya dipegang pengguna yang dihitung; modul
 * lain null dan tidak dibocorkan. Tabel dicek dulu agar
 * beranda tidak error sesudah update berkas sebelum migrasi
 * modul berjalan.
 */
class RingkasanBeranda
{
    /** @return array<string, ?array<string, int>> */
    public static function modul(User $user): array
    {
        $modul = [
            'penduduk' => null, 'keluarga' => null, 'perangkat' => null,
            'surat' => null, 'konten' => null, 'wilayah' => null,
            'pengaduan' => null, 'inventaris' => null,
        ];

        if ($user->can('penduduk.lihat') && Schema::hasTable('penduduk')) {
            $aktif = Penduduk::aktif();
            $modul['penduduk'] = [
                'aktif' => (clone $aktif)->count(),
                'laki_laki' => (clone $aktif)->where('jenis_kelamin', 'L')->count(),
                'perempuan' => (clone $aktif)->where('jenis_kelamin', 'P')->count(),
            ];
        }
        if ($user->can('keluarga.lihat') && Schema::hasTable('keluarga')) {
            $modul['keluarga'] = [
                'total' => Keluarga::query()->count(),
                'tanpa_kepala' => Keluarga::query()
                    ->whereNull('kepala_keluarga_id')->count(),
            ];
        }
        if ($user->can('perangkat.lihat') && Schema::hasTable('perangkat_desa')) {
            // Aktif di Beranda berarti masih menjabat hari ini
            // Jakarta; yang masa jabatannya lewat dihitung
            // terpisah agar tidak terbaca sebagai perangkat aktif.
            $modul['perangkat'] = [
                'aktif' => PerangkatDesa::query()->masihMenjabat()->count(),
                'masa_lewat' => PerangkatDesa::query()->masaJabatanLewat()->count(),
                'total' => PerangkatDesa::query()->count(),
            ];
        }
        if ($user->can('surat.lihat') && Schema::hasTable('surat')) {
            $awalBulan = WaktuSurat::sekarang()->startOfMonth()->format('Y-m-d');
            $awalBulanBerikut = WaktuSurat::sekarang()->startOfMonth()
                ->addMonth()->format('Y-m-d');
            $modul['surat'] = [
                'terbit_bulan_ini' => Surat::query()
                    ->where('status', Surat::STATUS_TERBIT)
                    ->where('diterbitkan_pada', '>=', WaktuSurat::awalHariUtc($awalBulan))
                    ->where('diterbitkan_pada', '<', WaktuSurat::awalHariUtc($awalBulanBerikut))
                    ->count(),
                'total_terbit' => Surat::query()
                    ->where('status', Surat::STATUS_TERBIT)->count(),
                'dibatalkan' => Surat::query()
                    ->where('status', Surat::STATUS_DIBATALKAN)->count(),
            ];
        }
        if ($user->can('konten.lihat') && Schema::hasTable('artikel')) {
            $modul['konten'] = [
                'artikel_terbit' => Artikel::terbit()->count(),
                'artikel_draf' => Artikel::query()
                    ->where('status', Artikel::STATUS_DRAF)->count(),
                'agenda_mendatang' => Schema::hasTable('agenda')
                    ? Agenda::mendatang()->count() : 0,
                'pengumuman_aktif' => Schema::hasTable('pengumuman')
                    ? Pengumuman::aktif()->count() : 0,
            ];
        }
        if ($user->can('wilayah.lihat') && Schema::hasTable('dusun')) {
            $modul['wilayah'] = [
                'dusun' => Dusun::query()->count(),
                'rw' => Schema::hasTable('rw') ? Rw::query()->count() : 0,
                'rt' => Schema::hasTable('rt') ? Rt::query()->count() : 0,
            ];
        }
        if ($user->can('pengaduan.lihat') && Schema::hasTable('pengaduan')) {
            $modul['pengaduan'] = [
                'baru' => Pengaduan::where('status', Pengaduan::STATUS_BARU)->count(),
                'diproses' => Pengaduan::query()
                    ->where('status', Pengaduan::STATUS_DIPROSES)->count(),
                'selesai' => Pengaduan::query()
                    ->where('status', Pengaduan::STATUS_SELESAI)->count(),
            ];
        }
        if ($user->can('inventaris.lihat') && Schema::hasTable('aset_desa')) {
            $aktif = AsetDesa::aktif();
            $inventaris = [
                'total_aset' => (clone $aktif)->count(),
                'total_unit' => (int) (clone $aktif)->sum('jumlah'),
                'dipinjam' => 0,
                'terlambat' => 0,
            ];
            if (Schema::hasTable('peminjaman_aset')) {
                $pinjam = PeminjamanAset::aktif();
                $inventaris['dipinjam'] = (int) (clone $pinjam)->sum('jumlah');
                $inventaris['terlambat'] = (clone $pinjam)
                    ->whereDate('tanggal_rencana_kembali', '<', now('Asia/Jakarta')->toDateString())
                    ->count();
            }
            $modul['inventaris'] = $inventaris;
        }

        return $modul;
    }
}
