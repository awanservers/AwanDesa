<?php

namespace App\Http\Controllers\Pengaturan;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\PolaCari;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Log aktivitas panel dari audit_log: hanya administrator (rute di
 * grup admin), hanya baca. Tidak ada rute ubah/hapus, dan model
 * AuditLog sendiri menolak diubah/dihapus dari aplikasi.
 *
 * Nilai sensitif disamarkan ulang saat dibaca sebagai lapis kedua,
 * selain penyamaran saat Audit::catat menulisnya.
 */
class LogAktivitasController extends Controller
{
    /** Kunci perubahan yang nilainya tidak pernah ditampilkan. */
    private const KUNCI_SENSITIF = '/(password|kata[_-]?sandi|token|secret|rahasia|api[_-]?key|private|remember|session|cookie|credential|kunci|nik|nomor[_-]?kk|telepon|hp|email)/i';

    public function index(Request $request): Response
    {
        $filter = $this->filter($request);
        $halaman = $this->kueri($filter)
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('Pengaturan/LogAktivitas', [
            'log' => [
                'data' => collect($halaman->items())
                    ->map(fn (AuditLog $log): array => [
                        'id' => $log->id,
                        'waktu' => $log->created_at?->toIso8601String(),
                        // Satu kalimat bahasa manusia untuk daftar;
                        // rincian teknis hanya di detail yang dibuka.
                        'ringkasan' => $this->ringkasan($log),
                        'perubahan' => $this->labelBidang($this->samarkan(
                            is_array($log->perubahan) ? $log->perubahan : [],
                        )),
                        'teknis' => $this->labelData($log),
                        'ip' => $log->ip,
                    ])->all(),
                'links' => $halaman->linkCollection()->all(),
                'total' => $halaman->total(),
                'per_page' => $halaman->perPage(),
                'current_page' => $halaman->currentPage(),
                'last_page' => $halaman->lastPage(),
            ],
            'filter' => $filter,
            'pengguna' => AuditLog::query()
                ->whereNotNull('username')
                ->distinct()
                ->orderBy('username')
                ->pluck('username')
                ->all(),
            'modul' => $this->daftarModul(),
        ]);
    }

    /**
     * @return array{q: string, pengguna: string, modul: string, dari: string, sampai: string}
     */
    private function filter(Request $request): array
    {
        $teks = fn (string $kunci): string => is_string($request->query($kunci))
            ? trim($request->query($kunci)) : '';
        $tanggal = fn (string $kunci): string => preg_match(
            '/^\d{4}-\d{2}-\d{2}$/', $teks($kunci),
        ) === 1 ? $teks($kunci) : '';
        $modul = $teks('modul');

        return [
            'q' => mb_substr($teks('q'), 0, 100),
            'pengguna' => mb_substr($teks('pengguna'), 0, 100),
            'modul' => array_key_exists($modul, $this->petaModul())
                ? $modul : '',
            'dari' => $tanggal('dari'),
            'sampai' => $tanggal('sampai'),
        ];
    }

    /**
     * @param  array{q: string, pengguna: string, modul: string, dari: string, sampai: string}  $filter
     * @return Builder<AuditLog>
     */
    private function kueri(array $filter): Builder
    {
        $query = AuditLog::query()
            ->latest('created_at')
            ->latest('id');

        if ($filter['q'] !== '') {
            $query->where(function (Builder $dalam) use ($filter): void {
                PolaCari::cocok($dalam, 'username', $filter['q']);
                PolaCari::cocok($dalam, 'aksi', $filter['q'], 'or');
                PolaCari::cocok($dalam, 'model_type', $filter['q'], 'or');
            });
        }
        if ($filter['pengguna'] !== '') {
            $query->where('username', $filter['pengguna']);
        }
        if ($filter['modul'] !== '') {
            $query->whereIn('aksi', $this->petaModul()[$filter['modul']]);
        }
        // Rentang tanggal menurut jam Jakarta, tersimpan UTC.
        if ($filter['dari'] !== '') {
            $query->where('created_at', '>=', CarbonImmutable::parse(
                $filter['dari'], 'Asia/Jakarta',
            )->startOfDay()->utc());
        }
        if ($filter['sampai'] !== '') {
            $query->where('created_at', '<=', CarbonImmutable::parse(
                $filter['sampai'], 'Asia/Jakarta',
            )->endOfDay()->utc());
        }

        return $query;
    }

    /** Modul dari awalan aksi, mis. penduduk_diubah -> penduduk. */
    private function modulDariAksi(string $aksi): string
    {
        // Aksi lama memakai titik (Backup.buat), baru garis bawah.
        $modul = strtolower(preg_split('/[._]/', $aksi)[0]);

        return match ($modul) {
            'dusun', 'rw', 'rt' => 'wilayah',
            'artikel', 'galeri', 'agenda', 'pengumuman', 'sambutan',
            'kategori' => 'konten',
            'jenis' => 'surat',
            default => $modul,
        };
    }

    private function labelModul(string $modul): string
    {
        return match ($modul) {
            'penduduk' => 'Penduduk',
            'keluarga' => 'Keluarga',
            'perangkat' => 'Perangkat Desa',
            'surat' => 'Layanan Surat',
            'konten' => 'Konten Website',
            'pengaduan' => 'Pengaduan Warga',
            'pengaturan' => 'Pengaturan Desa',
            'akun' => 'Akun Pengguna',
            'wilayah' => 'Wilayah',
            'backup' => 'Backup & Restore',
            'inventaris' => 'Inventaris Aset',
            'restore' => 'Backup & Restore',
            'update' => 'Update Aplikasi',
            default => ucwords(str_replace('_', ' ', $modul)),
        };
    }

    /**
     * Kalimat ringkas bahasa manusia, mis. "Andrew mengembalikan
     * Genset Balai Desa". Tanpa nama model, kolom teknis, atau
     * pengulangan tindakan dan modul.
     */
    private function ringkasan(AuditLog $log): string
    {
        $siapa = $this->namaPengguna($log);
        $objek = $this->namaObjek($log);
        $perubahan = is_array($log->perubahan) ? $log->perubahan : [];
        $nilaiBaru = fn (string $kunci): ?string => isset($perubahan[$kunci]) && is_array($perubahan[$kunci])
            && is_string($perubahan[$kunci][1] ?? null)
                ? $perubahan[$kunci][1] : null;

        $khusus = match ($log->aksi) {
            'inventaris_dipinjamkan' => 'meminjamkan '.($objek ?? 'aset')
                .($nilaiBaru('nama_peminjam')
                    ? ' kepada '.$nilaiBaru('nama_peminjam') : ''),
            'inventaris_dikembalikan' => 'mengembalikan '.($objek ?? 'aset'),
            'inventaris_dihapuskan' => 'menghapuskan '.($objek ?? 'aset'),
            'inventaris_dihapus_permanen' => 'menghapus permanen '.($objek ?? 'aset'),
            'inventaris_diekspor' => 'mengekspor daftar inventaris',
            'inventaris_dicetak' => 'mencetak laporan inventaris',
            'backup.buat' => 'membuat backup',
            'backup.unduh' => 'mengunduh berkas backup',
            'backup.hapus' => 'menghapus berkas backup',
            'backup.pulihkan', 'backup.restore' => 'memulihkan backup',
            'update.terpasang' => 'memasang update aplikasi',
            'pengaturan_desa_diubah' => 'mengubah pengaturan desa',
            'sambutan_diubah' => 'mengubah sambutan kepala desa',
            'pengaduan_status_diubah' => 'mengubah status pengaduan'.($objek ? " {$objek}" : ''),
            'pengaduan_catatan_diubah' => 'menambah catatan pengaduan'.($objek ? " {$objek}" : ''),
            'penduduk_pindah_keluarga' => 'memindahkan '.($objek ?? 'penduduk').' ke keluarga lain',
            'penduduk_diimport' => 'mengimpor data penduduk',
            'penduduk_import_diunggah' => 'mengunggah berkas import penduduk',
            'penduduk_import_dibatalkan' => 'membatalkan import penduduk',
            'penduduk_import_gagal' => 'import penduduknya gagal',
            'penduduk_diekspor' => 'mengekspor data penduduk',
            'penduduk_dicetak' => 'mencetak daftar penduduk',
            'keluarga_dicetak' => 'mencetak daftar keluarga',
            'perangkat_dicetak' => 'mencetak daftar perangkat desa',
            'pengaduan_dicetak' => 'mencetak daftar pengaduan',
            'peristiwa_dicatat' => 'mencatat peristiwa penduduk'
                .($objek ? " {$objek}" : ''),
            'peristiwa_dikoreksi' => 'mengoreksi peristiwa penduduk'
                .($objek ? " {$objek}" : ''),
            'peristiwa_disesuaikan' => 'menyesuaikan peristiwa penduduk'
                .($objek ? " {$objek}" : ''),
            'surat_diterbitkan' => 'menerbitkan surat'.($objek ? " {$objek}" : ''),
            'surat_dibatalkan' => 'membatalkan surat'.($objek ? " {$objek}" : ''),
            'surat_diekspor' => 'mengekspor arsip surat',
            'pemulihan_admin' => 'memulihkan akun admin',
            default => null,
        };
        if ($khusus !== null) {
            return "{$siapa} {$khusus}";
        }

        // Pola umum <benda>_<kerja>: penduduk_dibuat, artikel_diubah.
        $bagian = explode('_', $log->aksi);
        $kerja = array_pop($bagian);
        $benda = implode('_', $bagian);
        $kataKerja = match ($kerja) {
            'dibuat' => 'menambah',
            'diubah' => 'mengubah',
            'dihapus' => 'menghapus',
            'dilihat' => 'melihat',
            default => str_replace('_', ' ', $log->aksi),
        };
        $namaBenda = match ($benda) {
            'penduduk' => 'data penduduk',
            'keluarga' => 'data keluarga',
            'perangkat' => 'perangkat desa',
            'jenis_surat' => 'jenis surat',
            'kategori_artikel' => 'kategori artikel',
            'kategori' => 'kategori',
            'inventaris' => 'aset',
            'akun' => 'akun pengguna',
            'dusun' => 'dusun',
            'rw' => 'RW',
            'rt' => 'RT',
            default => str_replace('_', ' ', $benda),
        };

        return $objek !== null
            ? "{$siapa} {$kataKerja} {$objek}"
            : "{$siapa} {$kataKerja} {$namaBenda}";
    }

    private function namaPengguna(AuditLog $log): string
    {
        static $peta = [];
        $kunci = $log->user_id ?? $log->username ?? '-';
        if (! array_key_exists($kunci, $peta)) {
            $pengguna = $log->user_id !== null
                ? User::query()->find($log->user_id)
                : User::query()->where('username', $log->username)->first();
            $nama = $pengguna?->name;
            $peta[$kunci] = is_string($nama) && trim($nama) !== ''
                ? trim($nama)
                : ucfirst((string) ($log->username ?? 'Pengguna'));
        }

        return $peta[$kunci];
    }

    /**
     * Nama manusiawi objek dari catatan perubahan atau modelnya;
     * null bila tidak dikenal (kalimat memakai nama bendanya).
     */
    private function namaObjek(AuditLog $log): ?string
    {
        $perubahan = is_array($log->perubahan) ? $log->perubahan : [];
        foreach (['nama', 'judul'] as $kunci) {
            $nilai = $perubahan[$kunci] ?? null;
            if (is_array($nilai)) {
                foreach ([$nilai[1] ?? null, $nilai[0] ?? null] as $calon) {
                    if (is_string($calon) && trim($calon) !== ''
                        && $calon !== '[terisi]') {
                        return trim($calon);
                    }
                }
            }
        }
        $kelas = $log->model_type;
        if (is_string($kelas) && $log->model_id !== null
            && str_starts_with($kelas, 'App\\Models\\')
            && class_exists($kelas)) {
            try {
                $kueri = $kelas::query();
                if (method_exists($kelas, 'bootSoftDeletes')) {
                    $kueri->withTrashed();
                }
                $model = $kueri->find($log->model_id);
                foreach (['nama', 'judul'] as $atribut) {
                    $nilai = $model?->getAttribute($atribut);
                    if (is_string($nilai) && trim($nilai) !== '') {
                        return trim($nilai);
                    }
                }
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    /**
     * Label bidang detail dalam bahasa manusia; nilai lama-baru
     * tetap apa adanya (sudah disamarkan).
     *
     * @param  array<string, mixed>  $perubahan
     * @return array<string, mixed>
     */
    private function labelBidang(array $perubahan): array
    {
        $hasil = [];
        foreach ($perubahan as $kunci => $nilai) {
            $label = match ((string) $kunci) {
                'nama_peminjam' => 'Nama peminjam',
                'jumlah_dipinjam' => 'Jumlah dipinjam',
                'tanggal_pinjam' => 'Tanggal pinjam',
                'tanggal_rencana_kembali' => 'Rencana kembali',
                'tanggal_kembali' => 'Tanggal kembali',
                'kondisi_kembali' => 'Kondisi saat kembali',
                'kode' => 'Kode aset',
                'peminjaman_id' => 'Nomor peminjaman',
                default => ucfirst(str_replace('_', ' ', (string) $kunci)),
            };
            $hasil[$label] = $nilai;
        }

        return $hasil;
    }

    private function labelAksi(string $aksi): string
    {
        return ucwords(str_replace('_', ' ', $aksi));
    }

    private function labelData(AuditLog $log): string
    {
        if ($log->model_type === null) {
            return '-';
        }
        $nama = class_basename($log->model_type);

        return $log->model_id !== null ? "{$nama} #{$log->model_id}" : $nama;
    }

    /**
     * Peta modul -> daftar aksi yang benar-benar pernah tercatat.
     *
     * @return array<string, list<string>>
     */
    private function petaModul(): array
    {
        $peta = [];
        foreach (AuditLog::query()->distinct()->pluck('aksi') as $aksi) {
            $peta[$this->modulDariAksi($aksi)][] = $aksi;
        }

        return $peta;
    }

    /** @return list<array{nilai: string, label: string}> */
    private function daftarModul(): array
    {
        return collect(array_keys($this->petaModul()))
            ->sort()
            ->map(fn (string $modul): array => [
                'nilai' => $modul,
                'label' => $this->labelModul($modul),
            ])
            ->values()
            ->all();
    }

    /**
     * Samarkan nilai kunci sensitif di tingkat mana pun.
     *
     * @param  array<string, mixed>  $perubahan
     * @return array<string, mixed>
     */
    private function samarkan(array $perubahan): array
    {
        foreach ($perubahan as $kunci => $nilai) {
            if (is_string($kunci)
                && preg_match(self::KUNCI_SENSITIF, $kunci) === 1) {
                $perubahan[$kunci] = '[disamarkan]';
            } elseif (is_array($nilai)) {
                $perubahan[$kunci] = $this->samarkan($nilai);
            }
        }

        return $perubahan;
    }
}
