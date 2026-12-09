<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tombstone kategori baku yang dihapus keras oleh admin.
     *
     * Tanpa catatan ini, sinkronisasi kategori saat update/restore
     * (KategoriReferensi::sinkronkan) akan membuat ulang kategori
     * baku yang sengaja dihapus, sehingga penghapusan tidak pernah
     * bertahan melewati update berikutnya.
     */
    public function up(): void
    {
        Schema::create('kategori_baku_terhapus', function (Blueprint $table): void {
            $table->id();
            $table->string('jenis', 40);
            $table->string('kode', 80);
            $table->timestamps();
            $table->unique(['jenis', 'kode']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kategori_baku_terhapus');
    }
};
