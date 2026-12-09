<?php

use App\Http\Controllers\Pengaturan\TemaController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Beranda');
})->name('beranda');

Route::middleware('auth')->group(function (): void {
    Route::patch('/pengaturan/tema', TemaController::class)->name('pengaturan.tema');
});
