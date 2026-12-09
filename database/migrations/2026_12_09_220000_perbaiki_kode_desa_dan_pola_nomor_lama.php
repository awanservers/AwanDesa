<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Perbaikan v0.2.1 Task 2: kode desa singkat terpotong dan pola
 * nomor lama tanpa {kode}/{tahun}.
 *
 * - Kode desa singkat turunan lama dibatasi 12 karakter gabungan,
 *   sehingga "Persemakmuran" tersimpan sebagai "Ds-Persemakmura".
 *   Bila kode tersimpan persis sama dengan turunan lama yang
 *   terpotong dan turunan baru (batas 17, pas kolom 20) berbeda,
 *   kode diperbarui ke turunan utuh. Kode pilihan admin yang tidak
 *   sama dengan turunan lama tidak disentuh. Nomor surat lama yang
 *   sudah beku tidak berubah; hanya nomor terbit berikutnya yang
 *   memakai kode utuh.
 * - Pola nomor lama yang sah selain kurang {kode} dan/atau {tahun}
 *   dilengkapi otomatis ({kode} di depan, {tahun} di belakang,
 *   dipisah "/") agar penerbitan tidak terblokir pola lama; admin
 *   melihat hasilnya di Pengaturan Desa dan dapat mengubahnya.
 *   Pola kosong (berarti bawaan) dan pola rusak lain (penanda
 *   asing/tidak seimbang/tanpa {nomor_urut}) tidak ditebak —
 *   validasi saat simpan dan pesan perbaikan saat terbit yang
 *   menanganinya.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pengaturan_desa')
            || ! Schema::hasColumn('pengaturan_desa', 'kode_desa_singkat')
            || ! Schema::hasColumn('pengaturan_desa', 'pola_nomor_surat')) {
            return;
        }

        foreach (DB::table('pengaturan_desa')->get() as $baris) {
            $perubahan = [];

            $kode = trim((string) ($baris->kode_desa_singkat ?? ''));
            $namaDesa = (string) ($baris->nama_desa ?? '');
            if ($kode !== '' && $namaDesa !== '') {
                $lama = $this->turunan($namaDesa, 12);
                $baru = $this->turunan($namaDesa, 17);
                if ($kode === $lama && $baru !== $lama) {
                    $perubahan['kode_desa_singkat'] = $baru;
                }
            }

            $pola = trim((string) ($baris->pola_nomor_surat ?? ''));
            $polaBaru = $this->lengkapiPola($pola);
            if ($polaBaru !== null && $polaBaru !== $pola) {
                $perubahan['pola_nomor_surat'] = $polaBaru;
            }

            if ($perubahan !== []) {
                DB::table('pengaturan_desa')
                    ->where('id', $baris->id)
                    ->update($perubahan);
            }
        }
    }

    public function down(): void
    {
        // Perbaikan data satu arah: mengembalikan kode terpotong
        // atau pola kurang penanda tidak masuk akal.
    }

    /** Turunan kode desa singkat dengan batas gabungan tertentu. */
    private function turunan(string $namaDesa, int $batas): string
    {
        $kata = preg_split('/[^A-Za-z0-9]+/', trim($namaDesa)) ?: [];
        $gabung = '';
        foreach ($kata as $satu) {
            if ($satu !== '') {
                $gabung .= ucfirst(strtolower($satu));
            }
        }
        $gabung = substr($gabung, 0, $batas);

        return 'Ds-'.($gabung !== '' ? $gabung : 'Desa');
    }

    /**
     * Lengkapi pola lama yang hanya kurang {kode}/{tahun}; null
     * bila pola kosong, sudah lengkap, atau rusak dengan cara lain.
     */
    private function lengkapiPola(string $pola): ?string
    {
        if ($pola === '' || ! str_contains($pola, '{nomor_urut}')) {
            return null;
        }
        $sisa = preg_replace('/\{[^{}]*\}/', '', $pola) ?? '';
        if (str_contains($sisa, '{') || str_contains($sisa, '}')) {
            return null;
        }
        preg_match_all('/\{([^{}]*)\}/', $pola, $cocok);
        foreach ($cocok[1] as $penanda) {
            if (! in_array($penanda, [
                'kode', 'nomor_urut', 'kode_desa', 'bulan_romawi', 'tahun',
            ], true)) {
                return null;
            }
        }

        $baru = $pola;
        if (! str_contains($baru, '{kode}')) {
            $baru = '{kode}/'.$baru;
        }
        if (! str_contains($baru, '{tahun}')) {
            $baru .= '/{tahun}';
        }

        return $baru === $pola ? null : $baru;
    }
};
