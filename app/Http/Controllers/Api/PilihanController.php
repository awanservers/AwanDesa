<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\KategoriReferensi;
use App\Support\NamaWilayah;
use App\Support\OpsiWilayah;
use App\Support\ResponsApi;
use Illuminate\Http\JsonResponse;

/**
 * Pilihan formulir bersama aplikasi Android (kontrak §6 dan
 * §5.10): kategori master aktif terkelompok dan pohon wilayah
 * dusun → RW → RT, keduanya baca saja. Mengelola Kategori
 * Master dan Wilayah tetap hanya di panel web; tidak ada
 * endpoint tulisnya di API.
 */
class PilihanController extends Controller
{
    /**
     * Pilihan kategori aktif per jenis, bentuk yang sama dengan
     * formulir penduduk panel (KategoriReferensi::pilihan):
     * nilai nonaktif tidak ditawarkan untuk data baru.
     */
    public function kategori(): JsonResponse
    {
        return ResponsApi::sukses(KategoriReferensi::pilihan());
    }

    /**
     * Pohon wilayah untuk filter dan pemilih formulir. Nama
     * RT/RW tampil ternormalisasi ("1" sama dengan "001",
     * invarian §8): baris lama yang tersimpan beda bentuk di
     * induk yang sama digabung jadi satu simpul, anaknya ikut
     * digabung, agar app tidak melihat wilayah dobel.
     */
    public function wilayah(): JsonResponse
    {
        $pohon = [];
        foreach (OpsiWilayah::daftar() as $dusun) {
            $kunciDusun = NamaWilayah::kanonis('dusun', $dusun['nama']);
            $pohon[$kunciDusun] ??= [
                'id' => $dusun['id'],
                'nama' => NamaWilayah::normalisasi('dusun', $dusun['nama']),
                'rw' => [],
            ];

            foreach ($dusun['rw'] as $rw) {
                $kunciRw = NamaWilayah::kanonis('rw', $rw['nama']);
                $pohon[$kunciDusun]['rw'][$kunciRw] ??= [
                    'id' => $rw['id'],
                    'dusun_id' => $pohon[$kunciDusun]['id'],
                    'nama' => NamaWilayah::normalisasi('rw', $rw['nama']),
                    'rt' => [],
                ];

                foreach ($rw['rt'] as $rt) {
                    $kunciRt = NamaWilayah::kanonis('rt', $rt['nama']);
                    $pohon[$kunciDusun]['rw'][$kunciRw]['rt'][$kunciRt] ??= [
                        'id' => $rt['id'],
                        'rw_id' => $pohon[$kunciDusun]['rw'][$kunciRw]['id'],
                        'nama' => NamaWilayah::normalisasi('rt', $rt['nama']),
                    ];
                }
            }
        }

        // Kunci penggabungan hanya untuk dedupe; balasan berupa
        // daftar berurutan seperti panel.
        $hasil = array_map(fn (array $dusun): array => [
            'id' => $dusun['id'],
            'nama' => $dusun['nama'],
            'rw' => array_map(fn (array $rw): array => [
                'id' => $rw['id'],
                'dusun_id' => $rw['dusun_id'],
                'nama' => $rw['nama'],
                'rt' => array_values($rw['rt']),
            ], array_values($dusun['rw'])),
        ], array_values($pohon));

        return ResponsApi::sukses($hasil);
    }
}
