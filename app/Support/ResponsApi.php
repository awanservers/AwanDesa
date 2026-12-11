<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Amplop respons API Android (kontrak §3): semua balasan JSON
 * berbentuk {data, pesan?}, daftar berpaginasi menambah meta
 * halaman/per_halaman/total/halaman_terakhir, dan error berbentuk
 * {pesan, kode, errors?}. Semua controller API memakai helper ini
 * agar bentuknya tidak menyimpang antar-endpoint. Float utuh
 * (mis. persen statistik 0.0/100.0) dipertahankan sebagai float
 * di JSON, bukan berubah jadi int.
 */
class ResponsApi
{
    /** Balasan berhasil; pesan hanya disertakan bila diisi. */
    public static function sukses(mixed $data, ?string $pesan = null, int $status = 200): JsonResponse
    {
        $isi = ['data' => $data];
        if ($pesan !== null) {
            $isi['pesan'] = $pesan;
        }

        return response()->json($isi, $status, [], JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * Daftar berpaginasi. $petakan mengubah satu baris model
     * menjadi array siap kirim (penyamaran NIK/KK dan sejenisnya
     * terjadi di pemetaan ini, bukan di app).
     *
     * @param  callable(mixed): array<string, mixed>  $petakan
     */
    public static function daftar(LengthAwarePaginator $paginator, callable $petakan): JsonResponse
    {
        return response()->json([
            'data' => array_map($petakan, $paginator->items()),
            'meta' => [
                'halaman' => $paginator->currentPage(),
                'per_halaman' => $paginator->perPage(),
                'total' => $paginator->total(),
                'halaman_terakhir' => $paginator->lastPage(),
            ],
        ], 200, [], JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * Error bahasa manusia siap tampil + kode stabil untuk logika
     * app. $errors per kolom hanya untuk validasi 422.
     *
     * @param  array<string, list<string>>|null  $errors
     */
    public static function galat(string $pesan, string $kode, int $status, ?array $errors = null): JsonResponse
    {
        $isi = ['pesan' => $pesan, 'kode' => $kode];
        if ($errors !== null) {
            $isi['errors'] = $errors;
        }

        return response()->json($isi, $status, [], JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * Parameter paginasi kontrak §3: ?halaman=&per_halaman=,
     * per_halaman dibatasi 1..100, bawaan 25.
     *
     * @return array{halaman: int, per_halaman: int}
     */
    public static function parameterPaginasi(Request $request): array
    {
        // input() agar POST cari (kata kunci di body) juga bisa
        // membawa halaman/per_halaman di body yang sama.
        $halaman = max(1, (int) $request->input('halaman', 1));
        $perHalaman = (int) $request->input('per_halaman', 25);
        $perHalaman = max(1, min(100, $perHalaman));

        return ['halaman' => $halaman, 'per_halaman' => $perHalaman];
    }
}
