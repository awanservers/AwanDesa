<?php

namespace App\Http\Controllers;

use App\Models\Surat;
use App\Support\RenderSurat;
use App\Support\WaktuSurat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Verifikasi keaslian surat untuk publik (fase 2 Task 9): tujuan QR
 * di kaki surat cetak, tanpa login.
 *
 * Hanya lima data ringkas dari snapshot yang boleh tampil: nama
 * desa, jenis surat, nomor, tanggal terbit, dan nama warga, plus
 * status terbit/dibatalkan. Snapshot utuh memuat NIK penuh, alamat,
 * dan tanggal lahir, jadi query di sini mengambil kolom JSON satu
 * per satu (daftar putih), bukan memuat snapshot lalu memilih di
 * tampilan. Nama warga sumber manual disamarkan sebagian.
 *
 * Kode yang tidak dikenal dan kode yang formatnya rusak menjawab
 * halaman tidak ditemukan yang persis sama, tanpa memantulkan kode
 * yang dicoba, agar halaman ini tidak menjadi alat menebak kode.
 */
class VerifikasiSuratController extends Controller
{
    public function __invoke(Request $request, ?string $kode = null): Response|RedirectResponse
    {
        // Form kode manual di halaman verifikasi: warga mengetik
        // kode tercetak di kaki surat bila QR tidak bisa dipindai.
        $kodeManual = trim((string) $request->query('kode', ''));
        if ($kode === null && $kodeManual !== '') {
            return redirect()->route('verifikasi-surat', ['kode' => $kodeManual]);
        }

        $surat = $this->cari($kode);

        if ($surat === null) {
            return $this->respons(['surat' => null], 404);
        }

        // Gagal aman: kolom atau snapshot menyatakan manual, nama
        // disamarkan. Ketidaksepakatan keduanya (termasuk nilai
        // snapshot yang tidak dikenal) tidak boleh membuka nama
        // utuh warga yang belum tercatat.
        $manual = (bool) $surat->sumber_manual
            || in_array(
                $surat->manual_snapshot,
                [true, 1, '1', 'true'],
                true,
            );
        $namaWarga = $this->teks($surat->nama_warga);

        return $this->respons([
            'surat' => [
                'nama_desa' => $this->teks($surat->nama_desa),
                'jenis' => $this->teks($surat->jenis_nama),
                // Nomor beku saat terbit; snapshot/kolom lama
                // hanya cadangan baris yang belum dibekukan.
                'nomor' => $this->teks($surat->nomor_lengkap_beku)
                    ?: $this->teks($surat->nomor_snapshot)
                    ?: (string) $surat->nomor_lengkap,
                'tanggal' => $this->tanggal($surat),
                'nama_warga' => $manual
                    ? $this->samarkanNama($namaWarga)
                    : $namaWarga,
                // Hanya status terbit yang dinyatakan berlaku; nilai
                // lain apa pun tampil sebagai dibatalkan (gagal aman).
                'terbit' => $surat->status === Surat::STATUS_TERBIT,
            ],
        ], 200);
    }

    /**
     * Surat untuk kode ini, atau null untuk semua kegagalan. Format
     * sah hanya hex 32 karakter (128 bit dari Task 4); huruf besar
     * diterima karena kode juga tercetak sebagai teks dan mungkin
     * diketik manual. Selain itu tidak ada query sama sekali.
     */
    private function cari(?string $kode): ?Surat
    {
        if ($kode === null
            || preg_match('/\A[0-9a-fA-F]{32}\z/', $kode) !== 1) {
            return null;
        }

        return Surat::query()
            ->where('kode_verifikasi', strtolower($kode))
            ->select([
                'status', 'nomor_lengkap', 'nomor_lengkap_beku',
                'sumber_manual',
                'diterbitkan_pada',
                'snapshot->kop->nama_desa as nama_desa',
                'snapshot->jenis->nama as jenis_nama',
                'snapshot->nomor_lengkap as nomor_snapshot',
                'snapshot->tanggal_surat as tanggal_snapshot',
                'snapshot->warga->nama as nama_warga',
                'snapshot->warga->sumber_manual as manual_snapshot',
            ])
            ->first();
    }

    /** Tanggal terbit dari snapshot, cadangan kolom diterbitkan_pada. */
    private function tanggal(Surat $surat): string
    {
        $snapshot = $this->teks($surat->tanggal_snapshot);
        if (preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $snapshot) === 1) {
            return RenderSurat::formatTanggalIndonesia($snapshot);
        }

        return RenderSurat::formatTanggalIndonesia(
            WaktuSurat::tanggal($surat->diterbitkan_pada),
        );
    }

    /**
     * Samarkan nama sumber manual: huruf pertama tiap kata saja,
     * misalnya "Tamu Belum Tercatat" menjadi "T*** B*** T***".
     */
    private function samarkanNama(string $nama): string
    {
        $kata = preg_split('/\s+/u', trim($nama)) ?: [];
        $tersamar = [];
        foreach ($kata as $satu) {
            if ($satu !== '') {
                $tersamar[] = mb_substr($satu, 0, 1).'***';
            }
        }

        return implode(' ', $tersamar);
    }

    /** Nilai JSON snapshot yang bukan teks dianggap kosong. */
    private function teks(mixed $nilai): string
    {
        return is_string($nilai) || is_numeric($nilai)
            ? trim((string) $nilai)
            : '';
    }

    /**
     * Halaman tidak diindeks mesin pencari dan tidak disimpan cache:
     * status surat dapat berubah menjadi dibatalkan sesudah halaman
     * ini pernah dibuka.
     *
     * @param  array<string, mixed>  $data
     */
    private function respons(array $data, int $status): Response
    {
        return response()
            ->view('verifikasi-surat', $data, $status)
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store');
    }
}
