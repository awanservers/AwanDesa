<?php

use App\Support\KategoriReferensi;
use App\Support\NamaWilayah;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Perbaikan kecil v0.2.1 Task 5 untuk data lama.
 *
 * - Nama wilayah yang tersimpan berawalan jenisnya ("Dusun Krajan",
 *   "RW 001", "RT 099") dirapikan menjadi nama polosnya agar
 *   tampilan tidak dobel ("RT RT 099"). Baris yang hasil rapihnya
 *   bertabrakan dengan saudara seinduk dibiarkan apa adanya untuk
 *   diganti manual oleh admin, bukan digabung paksa.
 * - Kategori referensi disinkronkan: varian golongan darah +/-
 *   yang dulu tidak pernah tercipta (kode slug-nya bertabrakan
 *   dengan golongan polos) kini dibuat, sehingga urutan
 *   "Tidak Tahu" tidak lagi melompat dari 4 ke 13. Baris yang
 *   sudah diubah desa tidak ditimpa.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->rapikan('dusun', 'dusun', null);
        $this->rapikan('rw', 'rw', 'dusun_id');
        $this->rapikan('rt', 'rt', 'rw_id');

        if (Schema::hasTable('kategori_referensi')) {
            KategoriReferensi::sinkronkan();
        }
    }

    public function down(): void
    {
        // Perbaikan data satu arah: mengembalikan awalan dobel atau
        // urutan lama tidak masuk akal.
    }

    private function rapikan(string $tabel, string $jenis, ?string $kolomInduk): void
    {
        if (! Schema::hasTable($tabel) || ! Schema::hasColumn($tabel, 'nama')) {
            return;
        }

        $baris = DB::table($tabel)->get();
        $dipakai = [];
        foreach ($baris as $satu) {
            $induk = $kolomInduk === null ? '' : (string) $satu->{$kolomInduk};
            $dipakai[$induk.'|'.mb_strtolower(trim((string) $satu->nama))] = $satu->id;
        }

        foreach ($baris as $satu) {
            $rapi = NamaWilayah::normalisasi($jenis, (string) $satu->nama);
            if ($rapi === '' || $rapi === trim((string) $satu->nama)) {
                continue;
            }
            $induk = $kolomInduk === null ? '' : (string) $satu->{$kolomInduk};
            $kunci = $induk.'|'.mb_strtolower($rapi);
            if (isset($dipakai[$kunci]) && $dipakai[$kunci] !== $satu->id) {
                continue;
            }

            $perubahan = ['nama' => $rapi];
            if (Schema::hasColumn($tabel, 'nama_normalisasi')) {
                $perubahan['nama_normalisasi'] = mb_strtolower($rapi);
            }
            DB::table($tabel)->where('id', $satu->id)->update($perubahan);
            $dipakai[$kunci] = $satu->id;
        }
    }
};
