<?php

namespace Tests\Feature;

use App\Models\AsetDesa;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * v0.6.0: kategori inventaris mengikuti golongan aset tetap
 * resmi (OpenSID) dengan pencatatan satuan/massal. Migrasi
 * memetakan slug lama v0.5.x tanpa menghilangkan data dan aman
 * dijalankan ulang; panel menegakkan jumlah 1 untuk pencatatan
 * satuan dan kategori terkunci satuan.
 */
class InventarisKategoriOpensidTest extends TestCase
{
    use RefreshDatabase;

    private function migrasi(): object
    {
        return require database_path(
            'migrations/2026_12_10_210000_kategori_inventaris_opensid.php',
        );
    }

    /** @param array<string, mixed> $timpah */
    private function sisipkan(array $timpah): void
    {
        DB::table('aset_desa')->insert(array_merge([
            'kode' => 'AST-001',
            'nama' => 'Aset lama',
            'kategori' => 'lainnya',
            'jumlah' => 1,
            'satuan' => 'unit',
            'kondisi' => 'baik',
            'lokasi' => 'Kantor desa',
            'nilai_perolehan' => 1000000,
            'status' => 'aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ], $timpah));
    }

    public function test_migrasi_memetakan_slug_lama_dan_idempoten(): void
    {
        // Simulasikan skema v0.5.x: belum ada kolom pencatatan,
        // kategori masih slug lama, plus kategori tak dikenal.
        Schema::table('aset_desa', function (Blueprint $table): void {
            $table->dropColumn('pencatatan');
        });
        $baris = [
            // kode, nama, kategori lama, jumlah, nilai,
            // kategori baru, pencatatan baru
            ['LAP-001', 'Laptop kantor', 'elektronik', 1, 7000000,
                'peralatan_mesin', 'satuan'],
            ['MTR-001', 'Motor dinas', 'kendaraan', 1, 20000000,
                'peralatan_mesin', 'satuan'],
            ['KRS-001', 'Kursi plastik', 'peralatan', 50, 2500000,
                'peralatan_mesin', 'massal'],
            ['TND-001', 'Tenda kerucut', 'lainnya', 4, 12000000,
                'peralatan_mesin', 'massal'],
            ['MSN-001', 'Mesin potong rumput', 'lainnya', 1, 3500000,
                'peralatan_mesin', 'satuan'],
            ['BLI-001', 'Balai desa', 'bangunan', 1, 800000000,
                'gedung_bangunan', 'satuan'],
            ['TNH-001', 'Tanah kas desa', 'tanah', 1, 500000000,
                'tanah', 'satuan'],
            ['ANEH-001', 'Barang misterius', 'kategori_ngawur', 3, 900000,
                'aset_tetap_lainnya', 'massal'],
            ['ANEH-002', 'Barang tunggal', 'kategori_ngawur', 1, 400000,
                'aset_tetap_lainnya', 'satuan'],
        ];
        foreach ($baris as [$kode, $nama, $kategori, $jumlah, $nilai]) {
            $this->sisipkan([
                'kode' => $kode, 'nama' => $nama,
                'kategori' => $kategori, 'jumlah' => $jumlah,
                'nilai_perolehan' => $nilai,
            ]);
        }

        $this->migrasi()->up();

        $this->assertTrue(Schema::hasColumn('aset_desa', 'pencatatan'));
        $this->assertDatabaseCount('aset_desa', count($baris));
        foreach ($baris as [$kode, $nama, , $jumlah, $nilai, $baru, $pencatatan]) {
            // Pemetaan benar dan data lain utuh.
            $this->assertDatabaseHas('aset_desa', [
                'kode' => $kode, 'nama' => $nama,
                'kategori' => $baru, 'pencatatan' => $pencatatan,
                'jumlah' => $jumlah, 'nilai_perolehan' => $nilai,
                'lokasi' => 'Kantor desa', 'status' => 'aktif',
            ]);
        }

        // Baris kategori resmi berpencatatan kosong diisi:
        // massal bila jumlah > 1, selain itu satuan; kategori
        // terkunci selalu satuan.
        DB::table('aset_desa')->where('kode', 'KRS-001')
            ->update(['pencatatan' => '']);
        DB::table('aset_desa')->where('kode', 'LAP-001')
            ->update(['pencatatan' => '']);
        DB::table('aset_desa')->where('kode', 'TNH-001')
            ->update(['pencatatan' => 'massal']);

        // Up lagi idempoten: tidak gagal, tidak menggandakan,
        // dan hasil pemetaan tidak berubah.
        $this->migrasi()->up();
        $this->migrasi()->up();

        $this->assertDatabaseCount('aset_desa', count($baris));
        $this->assertDatabaseHas('aset_desa', [
            'kode' => 'KRS-001', 'kategori' => 'peralatan_mesin',
            'pencatatan' => 'massal', 'jumlah' => 50,
        ]);
        $this->assertDatabaseHas('aset_desa', [
            'kode' => 'LAP-001', 'kategori' => 'peralatan_mesin',
            'pencatatan' => 'satuan', 'jumlah' => 1,
        ]);
        $this->assertDatabaseHas('aset_desa', [
            'kode' => 'TNH-001', 'kategori' => 'tanah',
            'pencatatan' => 'satuan', 'jumlah' => 1,
        ]);
        $this->assertDatabaseHas('aset_desa', [
            'kode' => 'BLI-001', 'kategori' => 'gedung_bangunan',
            'pencatatan' => 'satuan',
        ]);
    }

    public function test_petakan_kategori_lama_pencatatan_kosong_atau_null(): void
    {
        $this->assertSame(
            ['kategori' => 'peralatan_mesin', 'pencatatan' => 'massal'],
            AsetDesa::petakanKategoriLama('peralatan_mesin', 30, null),
        );
        $this->assertSame(
            ['kategori' => 'aset_tetap_lainnya', 'pencatatan' => 'satuan'],
            AsetDesa::petakanKategoriLama('aset_tetap_lainnya', 1, ''),
        );
        $this->assertSame(
            ['kategori' => 'jalan_irigasi_jaringan', 'pencatatan' => 'satuan'],
            AsetDesa::petakanKategoriLama('jalan_irigasi_jaringan', 1, null),
        );
        // Baris resmi berpencatatan sah tidak berubah.
        $this->assertSame(
            ['kategori' => 'peralatan_mesin', 'pencatatan' => 'satuan'],
            AsetDesa::petakanKategoriLama('peralatan_mesin', 1, 'satuan'),
        );
    }

    public function test_down_migrasi_memetakan_balik_dan_membuang_kolom(): void
    {
        foreach ([
            ['KRS-001', 'peralatan_mesin', 'massal', 50],
            ['LAP-001', 'peralatan_mesin', 'satuan', 1],
            ['BLI-001', 'gedung_bangunan', 'satuan', 1],
            ['JLN-001', 'jalan_irigasi_jaringan', 'satuan', 1],
            ['TNH-001', 'tanah', 'satuan', 1],
        ] as [$kode, $kategori, $pencatatan, $jumlah]) {
            $this->sisipkan([
                'kode' => $kode, 'kategori' => $kategori,
                'pencatatan' => $pencatatan, 'jumlah' => $jumlah,
            ]);
        }

        $this->migrasi()->down();

        $this->assertTrue(Schema::hasTable('aset_desa'));
        $this->assertFalse(Schema::hasColumn('aset_desa', 'pencatatan'));
        $this->assertDatabaseCount('aset_desa', 5);
        foreach ([
            ['KRS-001', 'peralatan'],
            ['LAP-001', 'lainnya'],
            ['BLI-001', 'bangunan'],
            ['JLN-001', 'lainnya'],
            ['TNH-001', 'tanah'],
        ] as [$kode, $kategori]) {
            $this->assertDatabaseHas('aset_desa', [
                'kode' => $kode, 'kategori' => $kategori,
            ]);
        }

        // Down kedua aman, lalu up lagi memetakan kembali.
        $this->migrasi()->down();
        $this->migrasi()->up();
        $this->assertTrue(Schema::hasColumn('aset_desa', 'pencatatan'));
        $this->assertDatabaseHas('aset_desa', [
            'kode' => 'KRS-001', 'kategori' => 'peralatan_mesin',
            'pencatatan' => 'massal', 'jumlah' => 50,
        ]);
        $this->assertDatabaseHas('aset_desa', [
            'kode' => 'BLI-001', 'kategori' => 'gedung_bangunan',
            'pencatatan' => 'satuan',
        ]);
    }

    public function test_panel_satuan_dan_kategori_terkunci_jumlah_harus_satu(): void
    {
        $this->withoutVite();
        $pengelola = User::factory()->operatorDenganIzin([
            'inventaris.lihat', 'inventaris.tambah',
        ])->create();
        $muatan = fn (array $timpah): array => array_merge([
            'kode' => 'AST-001',
            'nama' => 'Aset uji',
            'kategori' => 'peralatan_mesin',
            'pencatatan' => 'satuan',
            'jumlah' => 1,
            'satuan' => 'unit',
            'kondisi' => 'baik',
            'nilai_perolehan' => 1000000,
        ], $timpah);

        // Peralatan dan mesin satuan: 3 laptop bukan satu data.
        $this->actingAs($pengelola)->post('/admin/inventaris', $muatan([
            'kode' => 'LAP-001', 'nama' => 'Laptop kantor', 'jumlah' => 3,
        ]))->assertSessionHasErrors('jumlah');

        // Kategori terkunci satuan jumlah 2 ditolak, termasuk
        // bila pencatatan dikirim massal (dinormalisasi satuan).
        foreach ([
            'tanah', 'gedung_bangunan', 'jalan_irigasi_jaringan',
            'konstruksi_dalam_pengerjaan',
        ] as $i => $kategori) {
            $this->actingAs($pengelola)->post('/admin/inventaris', $muatan([
                'kode' => "TRK-00{$i}", 'kategori' => $kategori,
                'pencatatan' => 'massal', 'jumlah' => 2,
            ]))->assertSessionHasErrors('jumlah');
        }
        $this->assertDatabaseCount('aset_desa', 0);

        // Massal 50 kursi semerk diterima satu data.
        $this->actingAs($pengelola)->post('/admin/inventaris', $muatan([
            'kode' => 'KRS-001', 'nama' => 'Kursi plastik',
            'pencatatan' => 'massal', 'jumlah' => 50, 'satuan' => 'buah',
        ]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('aset_desa', [
            'kode' => 'KRS-001', 'kategori' => 'peralatan_mesin',
            'pencatatan' => 'massal', 'jumlah' => 50,
        ]);
    }
}
