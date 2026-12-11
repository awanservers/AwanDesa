<?php

use App\Support\KatalogJenisSurat;
use Illuminate\Database\Migrations\Migration;

/**
 * v0.8.3: placeholder penghasilan SKTM dan jumlah pengikut surat
 * pindah masuk redaksi template baku terpasang. Keduanya tetap
 * tidak wajib; barisnya dihapus saat render bila kosong.
 * Sinkronisasi katalog aman untuk ubahan desa dan idempoten.
 */
return new class extends Migration
{
    public function up(): void
    {
        KatalogJenisSurat::sinkronkan();
    }

    public function down(): void
    {
        // Pelengkapan template tidak dibalik.
    }
};
