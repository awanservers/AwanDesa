<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\IdentitasDesa;
use App\Support\ResponsApi;
use Illuminate\Http\JsonResponse;

/**
 * Identitas desa publik untuk layar login aplikasi Android
 * (kontrak §2.1): app menampilkan nama + logo desa sebelum
 * kolom kata sandi aktif, supaya perangkat tidak memasukkan
 * sandi ke alamat palsu.
 */
class IdentitasController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return ResponsApi::sukses(IdentitasDesa::data());
    }
}
