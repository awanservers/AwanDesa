<?php

namespace Tests\Feature;

use App\Models\AsetDesa;
use App\Models\AuditLog;
use App\Models\PengaturanDesa;
use App\Models\PerangkatDesa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Task 3 v0.5.0: ekspor CSV inventaris hasil saring yang sama
 * dengan daftar (izin inventaris.ekspor, aman injeksi rumus pola
 * ekspor surat/penduduk, kolom lengkap, tercatat audit) dan cetak
 * laporan terang kop desa (izin inventaris.lihat, tabel aset aktif
 * hasil saring, total nilai, ruang tanda tangan). Termasuk tiga
 * perbaikan minor review Task 2: pratinjau foto form digerbangi
 * izin lihat, tanggal hapuskan bawaan tanggal lokal, dan tanggal
 * penghapusan tidak sebelum tahun perolehan.
 */
class InventarisEksporCetakTest extends TestCase
{
    use RefreshDatabase;

    private function operator(array $izin): User
    {
        return User::factory()->operatorDenganIzin($izin)->create();
    }

    /** @return list<list<string>> baris CSV terurai, tanpa BOM */
    private function uraiCsv(string $isi): array
    {
        $baris = array_values(array_filter(
            array_map('trim', explode("\n", $isi)),
            fn (string $b): bool => $b !== '',
        ));

        return array_map(
            fn (string $b): array => array_map(
                fn ($sel): string => (string) $sel,
                str_getcsv(ltrim($b, "\xEF\xBB\xBF"), ',', '"', ''),
            ),
            $baris,
        );
    }

    public function test_ekspor_csv_berizin_ekspor_kolom_lengkap_dan_tercatat_audit(): void
    {
        $aset = AsetDesa::factory()->create([
            'kode' => 'AST-001',
            'nama' => 'Laptop kantor desa',
            'kategori' => 'peralatan_mesin',
            'jumlah' => 2,
            'satuan' => 'unit',
            'kondisi' => 'rusak_ringan',
            'lokasi' => 'Kantor desa',
            'penanggung_jawab' => 'Sekretaris Desa',
            'tahun_perolehan' => 2024,
            'sumber_perolehan' => 'APBDes',
            'nilai_perolehan' => 15000000,
            'keterangan' => 'Untuk pelayanan administrasi.',
        ]);
        $pengekspor = $this->operator(['inventaris.ekspor']);

        $respons = $this->actingAs($pengekspor)->get('/admin/inventaris/ekspor');
        $respons->assertOk();
        $this->assertStringContainsString(
            'text/csv', (string) $respons->headers->get('Content-Type'),
        );
        $this->assertStringContainsString(
            'inventaris-aset-', (string) $respons->headers->get('Content-Disposition'),
        );

        $baris = $this->uraiCsv($respons->streamedContent());
        $this->assertSame([
            'Kode', 'Nama', 'Kategori', 'Pencatatan', 'Jumlah', 'Satuan',
            'Kondisi',
            'Lokasi', 'Penanggung Jawab', 'Tahun Perolehan',
            'Sumber Perolehan', 'Nilai Perolehan', 'Status',
            'Alasan Penghapusan', 'Tanggal Penghapusan', 'Keterangan',
        ], $baris[0]);
        $this->assertSame([
            'AST-001', 'Laptop kantor desa', 'Peralatan dan Mesin',
            'Massal', '2', 'unit',
            'Rusak ringan', 'Kantor desa', 'Sekretaris Desa', '2024',
            'APBDes', '15000000', 'Aktif', '', '',
            'Untuk pelayanan administrasi.',
        ], $baris[1]);
        $this->assertCount(2, $baris);

        $audit = AuditLog::where('aksi', 'inventaris_diekspor')->firstOrFail();
        $this->assertSame($pengekspor->id, $audit->user_id);
        $this->assertSame(1, $audit->perubahan['jumlah_baris'][1]);
        // Nilai aset tidak disalin ke audit log ekspor.
        $this->assertStringNotContainsString(
            '15000000', json_encode($audit->perubahan),
        );
        unset($aset);
    }

    public function test_ekspor_mengikuti_saring_daftar_yang_sama(): void
    {
        AsetDesa::factory()->create([
            'kode' => 'AST-001', 'nama' => 'Laptop pelayanan',
            'kategori' => 'peralatan_mesin', 'kondisi' => 'baik',
            'lokasi' => 'Kantor desa',
        ]);
        AsetDesa::factory()->create([
            'kode' => 'AST-002', 'nama' => 'Laptop gudang',
            'kategori' => 'peralatan_mesin', 'kondisi' => 'rusak_berat',
            'lokasi' => 'Gudang desa',
        ]);
        AsetDesa::factory()->create([
            'kode' => 'AST-003', 'nama' => 'Motor dinas',
            'kategori' => 'peralatan_mesin', 'pencatatan' => 'satuan', 'kondisi' => 'baik',
            'lokasi' => 'Kantor desa',
        ]);
        AsetDesa::factory()->dihapuskan()->create([
            'kode' => 'AST-004', 'nama' => 'Laptop lama',
            'kategori' => 'peralatan_mesin', 'kondisi' => 'baik',
            'lokasi' => 'Kantor desa',
        ]);
        $pengekspor = $this->operator(['inventaris.ekspor']);

        // Bawaan sama dengan daftar: hanya aset aktif.
        $baris = $this->uraiCsv($this->actingAs($pengekspor)
            ->get('/admin/inventaris/ekspor')->assertOk()->streamedContent());
        $this->assertSame(
            ['AST-003', 'AST-002', 'AST-001'],
            array_column(array_slice($baris, 1), 0),
        );

        // Saring gabungan q + kategori + kondisi + lokasi + urut.
        $baris = $this->uraiCsv($this->actingAs($pengekspor)
            ->get('/admin/inventaris/ekspor?q=laptop&kategori=peralatan_mesin'
                .'&kondisi=baik&lokasi='.urlencode('Kantor desa').'&urut=kode')
            ->assertOk()->streamedContent());
        $this->assertCount(2, $baris);
        $this->assertSame('AST-001', $baris[1][0]);

        // Status dihapuskan dan semua ikut terbawa, lengkap dengan
        // alasan dan tanggal penghapusan.
        $baris = $this->uraiCsv($this->actingAs($pengekspor)
            ->get('/admin/inventaris/ekspor?status=dihapuskan')
            ->assertOk()->streamedContent());
        $this->assertCount(2, $baris);
        $this->assertSame('AST-004', $baris[1][0]);
        $this->assertSame('Dihapuskan', $baris[1][12]);
        $this->assertNotSame('', $baris[1][13]);
        $this->assertNotSame('', $baris[1][14]);

        $baris = $this->uraiCsv($this->actingAs($pengekspor)
            ->get('/admin/inventaris/ekspor?status=semua&urut=kode')
            ->assertOk()->streamedContent());
        $this->assertSame(
            ['AST-001', 'AST-002', 'AST-003', 'AST-004'],
            array_column(array_slice($baris, 1), 0),
        );
    }

    public function test_ekspor_tanpa_izin_ekspor_ditolak(): void
    {
        $this->get('/admin/inventaris/ekspor')->assertRedirect('/login');

        foreach ([
            ['inventaris.lihat'],
            ['inventaris.tambah', 'inventaris.ubah'],
            ['penduduk.ekspor'],
        ] as $izin) {
            $this->actingAs($this->operator($izin))
                ->get('/admin/inventaris/ekspor')->assertForbidden();
        }

        // Admin tetap bisa (semua izin katalog).
        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin/inventaris/ekspor')->assertOk();
    }

    public function test_ekspor_csv_aman_injeksi_rumus_dan_kutip(): void
    {
        AsetDesa::factory()->create([
            'kode' => 'AST-001',
            'nama' => '=2+2',
            'lokasi' => '  @SUM(1+1)',
            'penanggung_jawab' => '+cmd',
            'sumber_perolehan' => '-2+2',
            'keterangan' => "\t=HYPERLINK(\"http://jahat\")",
        ]);
        // Payload breakout kutip pola ekspor penduduk/surat.
        $payload = 'x\\",=2+2,\\"y';
        AsetDesa::factory()->create([
            'kode' => 'AST-002', 'nama' => $payload,
            'keterangan' => "baris satu\n=rumus baris dua",
        ]);
        $pengekspor = $this->operator(['inventaris.ekspor']);

        $isi = $this->actingAs($pengekspor)
            ->get('/admin/inventaris/ekspor?urut=kode')
            ->assertOk()->streamedContent();

        // Urai ulang dengan parser CSV sungguhan (keterangan
        // bernewline tetap satu sel).
        $aliran = fopen('php://temp', 'r+');
        fwrite($aliran, ltrim($isi, "\xEF\xBB\xBF"));
        rewind($aliran);
        $baris = [];
        while (($sel = fgetcsv($aliran, null, ',', '"', '')) !== false) {
            $baris[] = array_map(fn ($s): string => (string) $s, $sel);
        }
        fclose($aliran);

        $this->assertCount(3, $baris);
        foreach (array_slice($baris, 1) as $data) {
            $this->assertCount(count($baris[0]), $data);
            foreach ($data as $sel) {
                $tanpaSpasi = ltrim($sel, " \t\r\n");
                $this->assertDoesNotMatchRegularExpression(
                    '/^[=+\-@]/', $tanpaSpasi,
                    "Sel CSV tidak boleh diawali karakter rumus: {$sel}",
                );
            }
        }
        // Nilai berbahaya dinetralkan dengan apostrof di depan,
        // isinya tetap terbaca petugas.
        $this->assertSame("'=2+2", $baris[1][1]);
        $this->assertSame("'@SUM(1+1)", $baris[1][7]);
        $this->assertSame($payload, $baris[2][1]);
    }

    public function test_ekspor_dibatasi_throttle_dan_audit_menyamarkan_digit_panjang(): void
    {
        $pengekspor = $this->operator(['inventaris.ekspor']);
        $nik = '3201234567890123';

        $this->actingAs($pengekspor)
            ->get('/admin/inventaris/ekspor?q='.$nik)->assertOk();
        $audit = AuditLog::where('aksi', 'inventaris_diekspor')->firstOrFail();
        $this->assertStringNotContainsString(
            $nik, json_encode($audit->perubahan),
        );

        for ($i = 0; $i < 9; $i++) {
            $this->actingAs($pengekspor)
                ->get('/admin/inventaris/ekspor')->assertOk();
        }
        $this->actingAs($pengekspor)
            ->get('/admin/inventaris/ekspor')->assertStatus(429);
    }

    /**
     * Regresi review Task 3: filter lokasi teks bebas sama
     * risikonya dengan kata cari — deretan digit panjang yang
     * salah ketik di lokasi tidak boleh tersimpan utuh di audit
     * log ekspor, disamarkan pola yang sama dengan q.
     */
    public function test_audit_ekspor_menyamarkan_digit_panjang_di_filter_lokasi(): void
    {
        $pengekspor = $this->operator(['inventaris.ekspor']);
        $nik = '3201234567890123';

        $this->actingAs($pengekspor)->get(
            '/admin/inventaris/ekspor?lokasi='
            .urlencode("Gudang {$nik} RT 1234567"),
        )->assertOk();

        $audit = AuditLog::where('aksi', 'inventaris_diekspor')
            ->firstOrFail();
        $this->assertStringNotContainsString(
            $nik, json_encode($audit->perubahan),
        );
        $this->assertStringNotContainsString(
            '1234567', json_encode($audit->perubahan),
        );
        $this->assertSame(
            'Gudang 320123******0123 RT ***',
            $audit->perubahan['filter'][1]['lokasi'],
        );
    }

    /**
     * Regresi review Task 3: tfoot bawaan browser adalah
     * table-footer-group, yang dicetak berulang di kaki tiap
     * halaman — baris total laporan akan muncul di semua
     * halaman, bukan hanya akhir tabel. Saat cetak tfoot harus
     * table-row-group agar total hanya tampil sekali di akhir;
     * kepala tabel (thead) tetap berulang tiap halaman.
     */
    public function test_total_cetak_tidak_berulang_tiap_halaman(): void
    {
        $cetak = (string) file_get_contents(
            resource_path('js/Pages/Inventaris/Cetak.tsx'),
        );

        $this->assertStringContainsString(
            'tfoot { display: table-row-group; }', $cetak,
        );
        $this->assertStringNotContainsString(
            'table-footer-group', $cetak,
        );
        $this->assertStringContainsString(
            'thead { display: table-header-group; }', $cetak,
        );
    }

    public function test_cetak_laporan_berizin_lihat_kop_tabel_aktif_total_dan_tanda_tangan(): void
    {
        $this->withoutVite();
        PengaturanDesa::factory()->create([
            'nama_desa' => 'Persemakmuran',
            'kecamatan' => 'Sukamaju',
            'kabupaten' => 'Sukamakmur',
            'nama_kepala_desa' => 'Nama Cadangan',
        ]);
        PerangkatDesa::factory()->kepalaDesaAktif()->create([
            'nama' => 'Budi Kepala',
        ]);
        AsetDesa::factory()->create([
            'kode' => 'AST-001', 'nama' => 'Laptop kantor',
            'kategori' => 'peralatan_mesin', 'jumlah' => 2, 'satuan' => 'unit',
            'kondisi' => 'baik', 'lokasi' => 'Kantor desa',
            'tahun_perolehan' => 2024, 'nilai_perolehan' => 15000000,
        ]);
        AsetDesa::factory()->create([
            'kode' => 'AST-002', 'nama' => 'Tanah kas',
            'kategori' => 'tanah', 'jumlah' => 1, 'satuan' => 'bidang',
            'kondisi' => 'baik', 'lokasi' => 'Dusun Krajan',
            'tahun_perolehan' => 2019, 'nilai_perolehan' => 500000000,
        ]);
        // Aset dihapuskan tidak masuk laporan aktif.
        AsetDesa::factory()->dihapuskan()->create([
            'kode' => 'AST-003', 'nama' => 'Mesin tik lama',
            'nilai_perolehan' => 999000000,
        ]);
        $pelihat = $this->operator(['inventaris.lihat']);

        $this->actingAs($pelihat)->get('/admin/inventaris/cetak')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Inventaris/Cetak')
                ->where('kop.nama_desa', 'Persemakmuran')
                ->where('kop.kecamatan', 'Sukamaju')
                ->where('kop.kabupaten', 'Sukamakmur')
                ->has('aset', 2)
                ->where('aset.0.kode', 'AST-002')
                ->where('aset.1.kode', 'AST-001')
                ->where('aset.1.kategori_label', 'Peralatan dan Mesin')
                ->where('aset.1.pencatatan_label', 'Massal')
                ->where('aset.1.kondisi_label', 'Baik')
                ->where('total.jumlah_aset', 2)
                ->where('total.total_unit', 3)
                ->where('total.total_nilai', 515000000)
                ->where('penandatangan.nama', 'Budi Kepala')
                ->where('penandatangan.jabatan', 'Kepala Desa')
                ->has('tanggal_label')
                ->has('saring'));
    }

    public function test_cetak_mengikuti_saring_dan_tetap_hanya_aset_aktif(): void
    {
        $this->withoutVite();
        PengaturanDesa::factory()->create();
        AsetDesa::factory()->create([
            'kode' => 'AST-001', 'nama' => 'Laptop kantor',
            'kategori' => 'peralatan_mesin', 'kondisi' => 'baik',
            'lokasi' => 'Kantor desa', 'nilai_perolehan' => 10000000,
        ]);
        AsetDesa::factory()->create([
            'kode' => 'AST-002', 'nama' => 'Balai desa',
            'kategori' => 'gedung_bangunan', 'pencatatan' => 'satuan',
            'jumlah' => 1, 'kondisi' => 'baik',
            'lokasi' => 'Kantor desa', 'nilai_perolehan' => 20000000,
        ]);
        AsetDesa::factory()->dihapuskan()->create([
            'kode' => 'AST-003', 'nama' => 'Laptop lama',
            'kategori' => 'peralatan_mesin', 'kondisi' => 'baik',
            'lokasi' => 'Kantor desa', 'nilai_perolehan' => 30000000,
        ]);
        $pelihat = $this->operator(['inventaris.lihat']);

        // Status apa pun di query, laporan cetak selalu aset aktif
        // hasil saring lain (q/kategori/kondisi/lokasi/urut).
        $this->actingAs($pelihat)
            ->get('/admin/inventaris/cetak?status=semua&kategori=peralatan_mesin'
                .'&kondisi=baik&lokasi='.urlencode('Kantor desa').'&urut=kode')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Inventaris/Cetak')
                ->has('aset', 1)
                ->where('aset.0.kode', 'AST-001')
                ->where('total.total_nilai', 10000000)
                ->where('filter.status', 'aktif'));
    }

    /**
     * Panduan operator menjanjikan ekspor dan cetak keduanya
     * tercatat audit log. Cetak mencatat inventaris_dicetak
     * dengan jumlah baris laporan dan filter yang sama
     * tersamarnya dengan ekspor: deretan digit panjang pada kata
     * cari dan lokasi tidak tersimpan utuh, status tercatat
     * aktif (yang benar-benar dicetak), dan nilai aset tidak
     * disalin ke audit log.
     */
    public function test_cetak_tercatat_audit_dengan_filter_tersamar_digit(): void
    {
        $this->withoutVite();
        PengaturanDesa::factory()->create();
        AsetDesa::factory()->create([
            'kode' => 'AST-001', 'nama' => 'Laptop kantor',
            'kategori' => 'peralatan_mesin', 'kondisi' => 'baik',
            'lokasi' => 'Kantor desa', 'nilai_perolehan' => 15000000,
        ]);
        AsetDesa::factory()->dihapuskan()->create([
            'kode' => 'AST-002', 'nama' => 'Laptop lama',
            'kategori' => 'peralatan_mesin', 'kondisi' => 'baik',
            'lokasi' => 'Kantor desa', 'nilai_perolehan' => 30000000,
        ]);
        $pencetak = $this->operator(['inventaris.lihat']);

        $this->actingAs($pencetak)
            ->get('/admin/inventaris/cetak?status=semua'
                .'&kategori=peralatan_mesin&kondisi=baik'
                .'&lokasi='.urlencode('Kantor desa').'&urut=kode')
            ->assertOk();

        $audit = AuditLog::where('aksi', 'inventaris_dicetak')
            ->firstOrFail();
        $this->assertSame($pencetak->id, $audit->user_id);
        // Hanya aset aktif yang masuk laporan, jadi satu baris.
        $this->assertSame(1, $audit->perubahan['jumlah_baris'][1]);
        $this->assertSame(
            'aktif', $audit->perubahan['filter'][1]['status'],
        );
        $this->assertSame(
            'peralatan_mesin', $audit->perubahan['filter'][1]['kategori'],
        );
        $this->assertStringNotContainsString(
            '15000000', json_encode($audit->perubahan),
        );

        $nik = '3201234567890123';
        $this->actingAs($pencetak)->get(
            '/admin/inventaris/cetak?q='.$nik.'&lokasi='
            .urlencode("Gudang {$nik} RT 1234567"),
        )->assertOk();

        $audit = AuditLog::where('aksi', 'inventaris_dicetak')
            ->latest('id')->firstOrFail();
        $this->assertStringNotContainsString(
            $nik, json_encode($audit->perubahan),
        );
        $this->assertStringNotContainsString(
            '1234567', json_encode($audit->perubahan),
        );
        $this->assertSame(
            '320123******0123',
            $audit->perubahan['filter'][1]['q'],
        );
        $this->assertSame(
            'Gudang 320123******0123 RT ***',
            $audit->perubahan['filter'][1]['lokasi'],
        );
    }

    public function test_cetak_tanpa_izin_lihat_ditolak(): void
    {
        $this->get('/admin/inventaris/cetak')->assertRedirect('/login');

        foreach ([
            ['inventaris.ekspor'],
            ['inventaris.tambah', 'inventaris.ubah'],
        ] as $izin) {
            $this->actingAs($this->operator($izin))
                ->get('/admin/inventaris/cetak')->assertForbidden();
        }

        // Cetak yang ditolak tidak meninggalkan audit cetak.
        $this->assertSame(0, AuditLog::where(
            'aksi', 'inventaris_dicetak',
        )->count());
    }

    public function test_daftar_membawa_izin_ekspor_untuk_tombol(): void
    {
        $this->withoutVite();

        $this->actingAs($this->operator([
            'inventaris.lihat', 'inventaris.ekspor',
        ]))->get('/admin/inventaris')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('izin.lihat', true)
                ->where('izin.ekspor', true));

        $this->actingAs($this->operator(['inventaris.lihat']))
            ->get('/admin/inventaris')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('izin.ekspor', false));
    }

    public function test_form_ubah_tanpa_izin_lihat_tidak_membawa_url_foto(): void
    {
        $this->withoutVite();
        $aset = AsetDesa::factory()->create([
            'foto_path' => 'inventaris/foto/contoh.jpg',
        ]);

        // Pengubah tanpa izin lihat: pratinjau foto tidak boleh
        // dimuat (rute foto berizin lihat), tetapi keberadaan foto
        // tetap diketahui agar kotak hapus foto bisa tampil.
        $this->actingAs($this->operator(['inventaris.ubah']))
            ->get("/admin/inventaris/{$aset->id}/ubah")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Inventaris/Form')
                ->where('aset.foto_url', null)
                ->where('aset.ada_foto', true)
                ->where('izin.lihat', false));

        $this->actingAs($this->operator([
            'inventaris.lihat', 'inventaris.ubah',
        ]))->get("/admin/inventaris/{$aset->id}/ubah")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('aset.foto_url', "/admin/inventaris/{$aset->id}/foto")
                ->where('aset.ada_foto', true));
    }

    public function test_hapuskan_tanggal_sebelum_tahun_perolehan_ditolak(): void
    {
        $aset = AsetDesa::factory()->create([
            'tahun_perolehan' => 2024,
            'status' => AsetDesa::STATUS_AKTIF,
        ]);
        $pengubah = $this->operator(['inventaris.ubah']);

        $this->actingAs($pengubah)
            ->post("/admin/inventaris/{$aset->id}/hapuskan", [
                'alasan_penghapusan' => 'Rusak berat.',
                'tanggal_penghapusan' => '2023-12-31',
            ])
            ->assertSessionHasErrors('tanggal_penghapusan');
        $this->assertSame(
            AsetDesa::STATUS_AKTIF, $aset->fresh()->status,
        );

        // Tahun yang sama dengan tahun perolehan sah.
        $this->actingAs($pengubah)
            ->post("/admin/inventaris/{$aset->id}/hapuskan", [
                'alasan_penghapusan' => 'Rusak berat.',
                'tanggal_penghapusan' => '2024-01-01',
            ])
            ->assertSessionHasNoErrors();
        $this->assertSame(
            AsetDesa::STATUS_DIHAPUSKAN, $aset->fresh()->status,
        );
    }

    public function test_hapuskan_tanpa_tahun_perolehan_tanggal_lama_sah(): void
    {
        $aset = AsetDesa::factory()->create([
            'tahun_perolehan' => null,
            'status' => AsetDesa::STATUS_AKTIF,
        ]);

        $this->actingAs($this->operator(['inventaris.ubah']))
            ->post("/admin/inventaris/{$aset->id}/hapuskan", [
                'alasan_penghapusan' => 'Tidak ditemukan lagi.',
                'tanggal_penghapusan' => '2010-05-01',
            ])
            ->assertSessionHasNoErrors();
        $this->assertSame(
            AsetDesa::STATUS_DIHAPUSKAN, $aset->fresh()->status,
        );
    }
}
