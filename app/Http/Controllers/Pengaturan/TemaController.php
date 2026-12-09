<?php

namespace App\Http\Controllers\Pengaturan;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TemaController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tema' => ['required', Rule::in(['light', 'dark'])],
        ]);

        $request->user()->update(['tema' => $validated['tema']]);

        return back();
    }
}
