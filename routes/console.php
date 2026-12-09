<?php

use App\Services\ImportPendudukService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Bersihkan berkas unggahan import penduduk yang kedaluwarsa.
Artisan::command('import:bersihkan-kedaluwarsa', function (): void {
    $jumlah = app(ImportPendudukService::class)
        ->bersihkanKedaluwarsa();
    $this->info("{$jumlah} import kedaluwarsa dibersihkan.");
})->purpose('Bersihkan berkas import penduduk yang kedaluwarsa');

Schedule::command('import:bersihkan-kedaluwarsa')->daily();
