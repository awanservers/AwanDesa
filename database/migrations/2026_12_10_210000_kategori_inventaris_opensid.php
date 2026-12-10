<?php

use App\Models\AsetDesa;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kategori inventaris mengikuti golongan aset tetap resmi
 * (OpenSID) + kolom pencatatan satuan/massal (v0.6.0).
 *
 * Kategori lama v0.5.x dipetakan tanpa menghilangkan data:
 * elektronik/kendaraan -> peralatan_mesin satuan,
 * peralatan -> peralatan_mesin massal,
 * lainnya -> peralatan_mesin (massal bila jumlah > 1),
 * bangunan -> gedung_bangunan satuan, tanah tetap satuan,
 * kategori tak dikenal -> aset_tetap_lainnya (massal bila
 * jumlah > 1). Baris kategori resmi yang pencatatannya kosong
 * diisi satuan (massal bila jumlah > 1 pada peralatan_mesin /
 * aset_tetap_lainnya). Pemetaan yang sama dipakai restore
 * backup lama (AsetDesa::petakanKategoriLama).
 *
 * Aman diulang dan aman MySQL/SQLite: kolom hanya ditambah bila
 * belum ada, pemetaan baris idempoten (baris yang sudah resmi
 * tidak berubah), dan tidak ada tabel yang dihapus. Di
 * MySQL/MariaDB DDL implicit commit, jadi update terputus
 * sesudah kolom terbuat tidak ikut rollback; up yang diulang
 * melewati penambahan kolom dan menyelesaikan pemetaannya.
 * Slug terpanjang konstruksi_dalam_pengerjaan (28 karakter)
 * muat di kolom kategori varchar(30) yang sudah ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('aset_desa')) {
            return;
        }

        if (! Schema::hasColumn('aset_desa', 'pencatatan')) {
            Schema::table('aset_desa', function (Blueprint $table): void {
                // satuan | massal (AsetDesa::PENCATATAN).
                $table->string('pencatatan', 20)
                    ->default(AsetDesa::PENCATATAN_SATUAN)
                    ->after('kategori');
            });
        }

        DB::table('aset_desa')
            ->select('id', 'kategori', 'pencatatan', 'jumlah')
            ->chunkById(500, function ($baris): void {
                foreach ($baris as $aset) {
                    $petakan = AsetDesa::petakanKategoriLama(
                        (string) $aset->kategori,
                        (int) $aset->jumlah,
                        $aset->pencatatan !== null
                            ? (string) $aset->pencatatan : null,
                    );
                    if ($petakan['kategori'] !== $aset->kategori
                        || $petakan['pencatatan'] !== $aset->pencatatan) {
                        DB::table('aset_desa')
                            ->where('id', $aset->id)
                            ->update($petakan);
                    }
                }
            });
    }

    public function down(): void
    {
        if (! Schema::hasTable('aset_desa')) {
            return;
        }

        // Rollback dev saja: petakan balik sebaik mungkin ke
        // slug lama. peralatan_mesin massal -> peralatan,
        // satuan -> lainnya (elektronik/kendaraan asal tidak
        // dapat dibedakan lagi), gedung_bangunan -> bangunan,
        // jalan/aset tetap lainnya/konstruksi -> lainnya,
        // tanah tetap tanah. Tabel tidak pernah dihapus.
        $adaPencatatan = Schema::hasColumn('aset_desa', 'pencatatan');
        $kolom = $adaPencatatan
            ? ['id', 'kategori', 'pencatatan']
            : ['id', 'kategori'];
        DB::table('aset_desa')
            ->select($kolom)
            ->chunkById(500, function ($baris) use ($adaPencatatan): void {
                foreach ($baris as $aset) {
                    $pencatatan = $adaPencatatan
                        ? (string) ($aset->pencatatan ?? '') : '';
                    $lama = match ((string) $aset->kategori) {
                        'peralatan_mesin' => $pencatatan
                            === AsetDesa::PENCATATAN_MASSAL
                            ? 'peralatan' : 'lainnya',
                        'gedung_bangunan' => 'bangunan',
                        'jalan_irigasi_jaringan', 'aset_tetap_lainnya',
                        'konstruksi_dalam_pengerjaan' => 'lainnya',
                        default => (string) $aset->kategori,
                    };
                    if ($lama !== $aset->kategori) {
                        DB::table('aset_desa')
                            ->where('id', $aset->id)
                            ->update(['kategori' => $lama]);
                    }
                }
            });

        if ($adaPencatatan) {
            Schema::table('aset_desa', function (Blueprint $table): void {
                $table->dropColumn('pencatatan');
            });
        }
    }
};
