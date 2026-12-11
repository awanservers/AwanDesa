<?php

use App\Providers\AppServiceProvider;
use Barryvdh\DomPDF\ServiceProvider as DompdfServiceProvider;
use Laravel\Sanctum\SanctumServiceProvider;

return [
    AppServiceProvider::class,

    // Sanctum + Dompdf didaftarkan EKSPLISIT, tidak mengandalkan
    // package discovery: update dari versi sebelum v0.9.0
    // dijalankan UpdateService versi lama yang belum menyegarkan
    // bootstrap/cache/packages.php, sehingga manifest basi tidak
    // memuat provider paket baru ini dan semua rute auth:sanctum
    // menjawab 500 "Auth guard [sanctum] is not defined" (kejadian
    // live v0.9.0). Registrasi eksplisit membuat guard + PDF tetap
    // hidup walau manifest basi; discovery yang sehat tidak
    // mendaftarkannya dua kali (Laravel mendedup provider).
    SanctumServiceProvider::class,
    DompdfServiceProvider::class,
];
