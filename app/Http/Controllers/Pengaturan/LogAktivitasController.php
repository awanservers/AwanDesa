<?php

namespace App\Http\Controllers\Pengaturan;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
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
                        'pengguna' => $log->username ?? '-',
                        'aksi' => $log->aksi,
                        'aksi_label' => $this->labelAksi($log->aksi),
                        'modul' => $this->modulDariAksi($log->aksi),
                        'modul_label' => $this->labelModul(
                            $this->modulDariAksi($log->aksi),
                        ),
                        'data' => $this->labelData($log),
                        'bidang' => array_keys(
                            is_array($log->perubahan) ? $log->perubahan : [],
                        ),
                        'perubahan' => $this->samarkan(
                            is_array($log->perubahan) ? $log->perubahan : [],
                        ),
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
        $modul = explode('_', $aksi)[0];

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
            'update' => 'Update Aplikasi',
            default => ucwords(str_replace('_', ' ', $modul)),
        };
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
