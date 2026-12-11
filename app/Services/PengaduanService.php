<?php

namespace App\Services;

use App\Models\Pengaduan;
use App\Models\User;
use App\Support\Audit;
use App\Support\FotoPenduduk;
use App\Support\PathFoto;
use App\Support\PolaCari;
use App\Support\RenderSurat;
use App\Support\WaktuSurat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Logika pengaduan warga yang dipakai bersama panel web dan API
 * Android (kontrak §5.7): filter/kueri daftar, data cetak,
 * detail, foto privat, ubah status/catatan, dan hapus beserta
 * foto + audit hanya ada di sini agar kedua jalur tidak
 * menyimpang. Izin per aksi tetap dicek pemanggil (rute panel
 * can:..., rute API izin.api:...). Pengaduan masuk tetap dari
 * form publik web; service ini tidak membuat pengaduan.
 */
class PengaduanService
{
    /**
     * Filter daftar dari query string. Nilai status/kategori yang
     * tidak dikenal dibuang menjadi kosong, bukan error.
     *
     * @return array{q: string, status: string, kategori: string}
     */
    public function filter(Request $request): array
    {
        $teks = fn (string $kunci): string => is_string($request->query($kunci))
            ? trim($request->query($kunci)) : '';
        $status = $teks('status');
        $kategori = $teks('kategori');

        return [
            'q' => mb_substr($teks('q'), 0, 100),
            'status' => array_key_exists($status, Pengaduan::STATUS)
                ? $status : '',
            'kategori' => array_key_exists($kategori, Pengaduan::KATEGORI)
                ? $kategori : '',
        ];
    }

    /**
     * Kueri daftar: yang berstatus baru didahulukan (perlu
     * ditangani), lalu terbaru. Nomor HP, isi, dan catatan
     * internal tidak dipilih, hanya ada di detail.
     *
     * @param  array{q: string, status: string, kategori: string}  $filter
     * @return Builder<Pengaduan>
     */
    public function kueri(array $filter): Builder
    {
        $query = Pengaduan::query()
            ->select([
                'id', 'nama', 'kategori', 'judul', 'foto_path',
                'status', 'created_at',
            ])
            // Baru dulu agar yang belum ditangani terlihat lebih
            // dulu, sisanya urut status lalu terbaru.
            ->orderByRaw(
                "CASE status WHEN 'baru' THEN 0 "
                ."WHEN 'diproses' THEN 1 ELSE 2 END",
            )
            ->latest()
            ->latest('id');

        if ($filter['status'] !== '') {
            $query->where('status', $filter['status']);
        }
        if ($filter['kategori'] !== '') {
            $query->where('kategori', $filter['kategori']);
        }
        if ($filter['q'] !== '') {
            $cari = $filter['q'];
            $query->where(function (Builder $dalam) use ($cari): void {
                PolaCari::cocok($dalam, 'nama', $cari);
                PolaCari::cocok($dalam, 'judul', $cari, 'or');
                PolaCari::cocok($dalam, 'isi', $cari, 'or');
                PolaCari::cocok($dalam, 'hp', $cari, 'or');
            });
        }

        return $query;
    }

    /**
     * Baris daftar siap kirim: tanpa nomor HP, isi pengaduan,
     * dan catatan internal, sama dengan daftar panel.
     *
     * @return array<string, mixed>
     */
    public function barisDaftar(Pengaduan $pengaduan): array
    {
        return [
            'id' => $pengaduan->id,
            'judul' => $pengaduan->judul,
            'nama' => $pengaduan->nama,
            'kategori' => $pengaduan->kategori,
            'kategori_label' => $pengaduan->labelKategori(),
            'status' => $pengaduan->status,
            'status_label' => $pengaduan->labelStatus(),
            'ada_foto' => $pengaduan->foto_path !== null,
            'created_at' => $pengaduan->created_at?->toIso8601String(),
        ];
    }

    /** @return array{baru: int, diproses: int, selesai: int} */
    public function jumlah(): array
    {
        return [
            'baru' => Pengaduan::baru()->count(),
            'diproses' => Pengaduan::query()
                ->where('status', Pengaduan::STATUS_DIPROSES)->count(),
            'selesai' => Pengaduan::query()
                ->where('status', Pengaduan::STATUS_SELESAI)->count(),
        ];
    }

    /**
     * Data lembar cetak daftar hasil filter: kop desa, kertas
     * terang A4/F4. Nomor HP, isi pengaduan, dan catatan
     * internal tidak ikut tercetak. Panel menambah kembali_href,
     * API merendernya menjadi PDF (CetakDaftar::pdf).
     *
     * @param  array{q: string, status: string, kategori: string}  $filter
     * @return array<string, mixed>
     */
    public function dataCetak(array $filter): array
    {
        $pengaduan = $this->kueri($filter)->get();

        $saring = [];
        if ($filter['q'] !== '') {
            $saring[] = 'Kata cari: '.$filter['q'];
        }
        if ($filter['status'] !== '') {
            $saring[] = 'Status: '.Pengaduan::STATUS[$filter['status']];
        }
        if ($filter['kategori'] !== '') {
            $saring[] = 'Kategori: '.Pengaduan::KATEGORI[$filter['kategori']];
        }

        return [
            'judul' => 'Daftar Pengaduan Warga',
            'orientasi' => 'mendatar',
            'saring' => $saring,
            'keterangan_jumlah' => $pengaduan->count().' pengaduan',
            'kolom' => [
                ['kunci' => 'tanggal', 'label' => 'Tanggal Masuk'],
                ['kunci' => 'nama', 'label' => 'Pengadu'],
                ['kunci' => 'kategori', 'label' => 'Kategori'],
                ['kunci' => 'judul', 'label' => 'Judul'],
                ['kunci' => 'status', 'label' => 'Status'],
            ],
            'baris' => $pengaduan->map(fn (Pengaduan $p): array => [
                'tanggal' => $p->created_at === null ? '-'
                    : RenderSurat::formatTanggalIndonesia(
                        WaktuSurat::keJakarta($p->created_at),
                    ),
                'nama' => $p->nama,
                'kategori' => $p->labelKategori(),
                'judul' => $p->judul,
                'status' => $p->labelStatus(),
            ])->all(),
        ];
    }

    /**
     * Detail pengaduan: isi lengkap, nama dan HP pengadu dengan
     * tautan hubungi balik (telepon dan WhatsApp), foto lampiran
     * lewat rute berizin pemanggil, status, dan catatan
     * internal. Path foto tidak pernah dikirim; $fotoUrl dibuat
     * pemanggil sesuai jalurnya (panel/API).
     *
     * @return array<string, mixed>
     */
    public function detail(Pengaduan $pengaduan, ?string $fotoUrl): array
    {
        return [
            'id' => $pengaduan->id,
            'nama' => $pengaduan->nama,
            'hp' => $pengaduan->hp,
            'tautan_tel' => 'tel:'.$pengaduan->hp,
            // wa.me memakai nomor internasional tanpa tanda +.
            'tautan_wa' => 'https://wa.me/'.ltrim($pengaduan->hp, '+'),
            'kategori' => $pengaduan->kategori,
            'kategori_label' => $pengaduan->labelKategori(),
            'judul' => $pengaduan->judul,
            'isi' => $pengaduan->isi,
            'status' => $pengaduan->status,
            'status_label' => $pengaduan->labelStatus(),
            'catatan_internal' => $pengaduan->catatan_internal,
            'ada_foto' => $pengaduan->foto_path !== null,
            'foto_url' => $pengaduan->foto_path !== null ? $fotoUrl : null,
            'created_at' => $pengaduan->created_at?->toIso8601String(),
            'updated_at' => $pengaduan->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Foto lampiran dari disk privat. Path harus berprefix
     * pengaduan/foto dan bersih dari traversal (PathFoto); tanpa
     * foto, berkas hilang, atau path rusak semua 404 yang sama.
     * Foto sudah dibuang data lokasinya saat unggah publik.
     */
    public function foto(Pengaduan $pengaduan): StreamedResponse
    {
        if (! PathFoto::sah($pengaduan->foto_path, 'pengaduan/foto/')
            || ! FotoPenduduk::pastikanPrivat($pengaduan->foto_path)) {
            abort(404);
        }

        return Storage::disk('privat')->response($pengaduan->foto_path);
    }

    /**
     * Ubah status (baru/diproses/selesai, boleh kembali) dan
     * catatan tindak lanjut internal. Hanya perubahan nyata yang
     * ditulis dan diaudit; isi catatan tidak disalin ke audit
     * log. Mengembalikan true bila ada perubahan.
     */
    public function perbarui(
        User $pengguna,
        Pengaduan $pengaduan,
        array $data,
    ): bool {
        $catatan = trim((string) ($data['catatan_internal'] ?? ''));
        $catatan = $catatan === '' ? null : $catatan;

        $statusLama = $pengaduan->status;
        $catatanLama = $pengaduan->catatan_internal;
        $statusBerubah = $data['status'] !== $statusLama;
        $catatanBerubah = $catatan !== $catatanLama;

        if (! $statusBerubah && ! $catatanBerubah) {
            return false;
        }

        $pengaduan->update([
            'status' => $data['status'],
            'catatan_internal' => $catatan,
        ]);

        $perubahan = [];
        if ($statusBerubah) {
            $perubahan['status'] = [$statusLama, $data['status']];
        }
        if ($catatanBerubah) {
            // Cukup buktikan catatan berubah; isinya urusan
            // internal panel, bukan audit log.
            $perubahan['catatan_internal'] = [
                $catatanLama === null ? null : '[terisi]',
                $catatan === null ? null : '[terisi]',
            ];
        }
        Audit::catat(
            $pengguna,
            $statusBerubah
                ? 'pengaduan_status_diubah'
                : 'pengaduan_catatan_diubah',
            $pengaduan,
            $perubahan,
        );

        return true;
    }

    /** @return array<string, mixed> Data tervalidasi ubah pengaduan. */
    public function validasiPerbarui(Request $request): array
    {
        return $request->validate([
            'status' => [
                'required', Rule::in(array_keys(Pengaduan::STATUS)),
            ],
            'catatan_internal' => ['nullable', 'string', 'max:5000'],
        ], [
            'status.required' => 'Status pengaduan wajib dipilih.',
            'status.in' => 'Status pengaduan tidak dikenal.',
            'catatan_internal.string' => 'Catatan internal harus berupa teks.',
            'catatan_internal.max' => 'Catatan internal paling banyak 5000 karakter.',
        ]);
    }

    /**
     * Hapus pengaduan (mis. spam) beserta foto lampirannya,
     * tercatat di audit log tanpa menyalin nama, HP, atau isi
     * pengaduan ke log.
     */
    public function hapus(User $pengguna, Pengaduan $pengaduan): void
    {
        Audit::catat($pengguna, 'pengaduan_dihapus', $pengaduan, [
            'kategori' => [$pengaduan->kategori, null],
            'status' => [$pengaduan->status, null],
            'ada_foto' => [$pengaduan->foto_path !== null, null],
        ]);

        if (PathFoto::sah($pengaduan->foto_path, 'pengaduan/foto/')) {
            FotoPenduduk::hapus($pengaduan->foto_path);
        }
        $pengaduan->delete();
    }

    /**
     * @param  array<string, string>  $peta
     * @return list<array{nilai: string, label: string}>
     */
    public function pilihan(array $peta): array
    {
        return collect($peta)
            ->map(fn (string $label, string $nilai): array => [
                'nilai' => $nilai, 'label' => $label,
            ])->values()->all();
    }
}
