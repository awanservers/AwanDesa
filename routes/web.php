<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PemulihanAdminController;
use App\Http\Controllers\InstallerController;
use App\Http\Controllers\Pengaturan\AkunController;
use App\Http\Controllers\Pengaturan\TemaController;
use App\Http\Controllers\PengaturanDesaController;
use App\Http\Controllers\WilayahController;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');

    // Pemulihan admin: hanya aktif bila berkas token ada (lihat
    // PemulihanAdminController); tanpa berkas menjawab 404.
    Route::get('/pemulihan-admin', [PemulihanAdminController::class, 'create'])
        ->name('pemulihan-admin');
    Route::post('/pemulihan-admin', [PemulihanAdminController::class, 'store'])
        ->middleware('throttle:pemulihan')
        ->name('pemulihan-admin.store');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/', fn () => Inertia::render('Beranda'))->name('beranda');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::patch('/pengaturan/tema', TemaController::class)->name('pengaturan.tema');

    // Pengelolaan akun hanya untuk admin.
    Route::middleware('admin')->group(function (): void {
        Route::get('/pengaturan/akun', [AkunController::class, 'index'])
            ->name('pengaturan.akun.index');
        Route::post('/pengaturan/akun', [AkunController::class, 'store'])
            ->name('pengaturan.akun.store');
        Route::put('/pengaturan/akun/{user}', [AkunController::class, 'update'])
            ->name('pengaturan.akun.update');
    });

    // Identitas desa: lihat dan ubah izin terpisah.
    Route::get('/pengaturan/desa', [PengaturanDesaController::class, 'index'])
        ->middleware('can:pengaturan.lihat')
        ->name('pengaturan.desa.index');
    // POST dan PUT sama-sama diterima: unggah logo memakai multipart,
    // yang tidak dapat dibaca PHP pada permintaan PUT murni.
    Route::match(['post', 'put'], '/pengaturan/desa', [PengaturanDesaController::class, 'update'])
        ->middleware('can:pengaturan.ubah')
        ->name('pengaturan.desa.update');

    // Wilayah berjenjang dusun, RW, RT; izin dicek per aksi.
    Route::get('/wilayah', [WilayahController::class, 'index'])
        ->middleware('can:wilayah.lihat')->name('wilayah.index');
    Route::post('/wilayah/dusun', [WilayahController::class, 'storeDusun'])
        ->middleware('can:wilayah.tambah')->name('wilayah.dusun.store');
    Route::put('/wilayah/dusun/{dusun}', [WilayahController::class, 'updateDusun'])
        ->middleware('can:wilayah.ubah')->name('wilayah.dusun.update');
    Route::delete('/wilayah/dusun/{dusun}', [WilayahController::class, 'destroyDusun'])
        ->middleware('can:wilayah.hapus')->name('wilayah.dusun.destroy');
    Route::post('/wilayah/rw', [WilayahController::class, 'storeRw'])
        ->middleware('can:wilayah.tambah')->name('wilayah.rw.store');
    Route::put('/wilayah/rw/{rw}', [WilayahController::class, 'updateRw'])
        ->middleware('can:wilayah.ubah')->name('wilayah.rw.update');
    Route::delete('/wilayah/rw/{rw}', [WilayahController::class, 'destroyRw'])
        ->middleware('can:wilayah.hapus')->name('wilayah.rw.destroy');
    Route::post('/wilayah/rt', [WilayahController::class, 'storeRt'])
        ->middleware('can:wilayah.tambah')->name('wilayah.rt.store');
    Route::put('/wilayah/rt/{rt}', [WilayahController::class, 'updateRt'])
        ->middleware('can:wilayah.ubah')->name('wilayah.rt.update');
    Route::delete('/wilayah/rt/{rt}', [WilayahController::class, 'destroyRt'])
        ->middleware('can:wilayah.hapus')->name('wilayah.rt.destroy');

    // Stub terproteksi izin; ekspor penduduk nyata dibangun pada Task 7.
    Route::get('/penduduk/ekspor', fn (): Response => response(
        'Ekspor penduduk belum tersedia.'
    ))->middleware('can:penduduk.ekspor')->name('penduduk.ekspor');
});

// Installer sekali jalan; terkunci permanen (403) setelah terpasang.
// CSRF bawaan grup web tetap aktif, POST dibatasi throttle:installer.
Route::get('/install', [InstallerController::class, 'index'])->name('installer');
Route::post('/install/token', [InstallerController::class, 'token'])
    ->middleware('throttle:installer')
    ->name('installer.token');
Route::post('/install/tes-database', [InstallerController::class, 'tesDatabase'])
    ->middleware('throttle:installer')
    ->name('installer.tes-database');
Route::post('/install', [InstallerController::class, 'store'])
    ->middleware('throttle:installer')
    ->name('installer.store');
