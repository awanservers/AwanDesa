<?php

namespace App\Jobs;

use App\Models\ImportJob;
use App\Services\ImportPendudukService;

/**
 * Satu potongan baris import penduduk. Dipanggil sinkron oleh endpoint
 * potongan yang dirantai UI, tanpa queue worker, agar import berjalan
 * di shared hosting cPanel. Tiap potongan satu transaksi dan idempoten
 * per indeks (dijaga ImportPendudukService::prosesPotongan).
 */
class ImportPendudukChunk
{
    public function __construct(
        public int $importJobId,
        public int $indeks,
        public int $barisMulai,
        public int $barisAkhir,
        public bool $terakhir,
    ) {}

    public function handle(ImportPendudukService $service): void
    {
        $job = ImportJob::find($this->importJobId);
        if ($job === null) {
            return;
        }
        $service->prosesPotongan(
            $job, $this->indeks, $this->barisMulai, $this->barisAkhir, $this->terakhir,
        );
    }
}
