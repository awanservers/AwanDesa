<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ResponsApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Profil akun sendiri di aplikasi Android (kontrak §2.2).
 * Kelola akun orang lain tetap web saja; di sini hanya
 * preferensi akun yang sedang masuk.
 */
class ProfilController extends Controller
{
    /** Preferensi tema terang/gelap akun, sama dengan panel. */
    public function tema(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tema' => ['required', Rule::in(['light', 'dark'])],
        ], [
            'tema.required' => 'Tema wajib dipilih.',
            'tema.in' => 'Tema harus light atau dark.',
        ]);

        $request->user()->update(['tema' => $validated['tema']]);

        return ResponsApi::sukses(
            ['tema' => $validated['tema']],
            'Tema berhasil disimpan.',
        );
    }
}
