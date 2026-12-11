<?php

namespace Tests\Feature;

use App\Models\AsetDesa;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Task 2 v0.5.0: panel inventaris aset desa. Daftar/detail/foto
 * berizin inventaris.lihat, tambah berizin tambah, ubah dan
 * menghapuskan berizin ubah, hapus permanen berizin hapus. Foto
 * privat di-encode ulang (EXIF hilang) dan hanya disajikan lewat
 * rute berizin anti-traversal. Semua perubahan tercatat audit log
 * tanpa menyalin nilai aset apa adanya.
 */
class InventarisPanelTest extends TestCase
{
    use RefreshDatabase;

    private function operator(array $izin): User
    {
        return User::factory()->operatorDenganIzin($izin)->create();
    }

    private function pengelola(): User
    {
        return $this->operator([
            'inventaris.lihat', 'inventaris.tambah', 'inventaris.ubah',
        ]);
    }

    /** @param array<string, mixed> $timpah
     * @return array<string, mixed> */
    private function muatan(array $timpah = []): array
    {
        return array_merge([
            'kode' => 'ast-001',
            'nama' => 'Laptop kantor desa',
            'kategori' => 'peralatan_mesin',
            'pencatatan' => 'massal',
            'jumlah' => 2,
            'satuan' => 'unit',
            'kondisi' => 'baik',
            'lokasi' => 'Kantor desa',
            'penanggung_jawab' => 'Sekretaris Desa',
            'tahun_perolehan' => 2024,
            'sumber_perolehan' => 'APBDes',
            'nilai_perolehan' => 15000000,
            'keterangan' => 'Untuk pelayanan administrasi.',
        ], $timpah);
    }

    private function jpegDenganExif(): UploadedFile
    {
        $gambar = imagecreatetruecolor(40, 30);
        ob_start();
        imagejpeg($gambar);
        $jpeg = (string) ob_get_clean();
        imagedestroy($gambar);
        $payload = "Exif\0\0PENANDA-EXIF-ASET";
        $jpegExif = substr($jpeg, 0, 2)."\xFF\xE1"
            .pack('n', strlen($payload) + 2).$payload.substr($jpeg, 2);
        $path = tempnam(sys_get_temp_dir(), 'aset');
        file_put_contents($path, $jpegExif);

        return new UploadedFile($path, 'foto-aset-saya.jpg', 'image/jpeg', null, true);
    }

    public function test_tamu_dan_tanpa_izin_tidak_bisa_membuka_panel_inventaris(): void
    {
        $this->withoutVite();
        $aset = AsetDesa::factory()->create();

        foreach ([
            '/admin/inventaris',
            '/admin/inventaris/tambah',
            "/admin/inventaris/{$aset->id}",
            "/admin/inventaris/{$aset->id}/ubah",
            "/admin/inventaris/{$aset->id}/foto",
        ] as $url) {
            $this->get($url)->assertRedirect('/login');
        }

        $tanpaIzin = $this->operator(['penduduk.lihat']);
        foreach ([
            '/admin/inventaris',
            '/admin/inventaris/tambah',
            "/admin/inventaris/{$aset->id}",
            "/admin/inventaris/{$aset->id}/ubah",
            "/admin/inventaris/{$aset->id}/foto",
        ] as $url) {
            $this->actingAs($tanpaIzin)->get($url)->assertForbidden();
        }
        $this->actingAs($tanpaIzin)
            ->post('/admin/inventaris', $this->muatan())->assertForbidden();
        $this->actingAs($tanpaIzin)
            ->put("/admin/inventaris/{$aset->id}", $this->muatan())
            ->assertForbidden();
        $this->actingAs($tanpaIzin)
            ->post("/admin/inventaris/{$aset->id}/hapuskan", [
                'alasan_penghapusan' => 'Rusak berat.',
                'tanggal_penghapusan' => '2026-12-01',
            ])->assertForbidden();
        $this->actingAs($tanpaIzin)
            ->delete("/admin/inventaris/{$aset->id}")->assertForbidden();
    }

    public function test_izin_per_aksi_ditegakkan_terpisah(): void
    {
        $this->withoutVite();
        $aset = AsetDesa::factory()->create();

        // Lihat saja: tidak bisa tambah/ubah/hapuskan/hapus.
        $lihat = $this->operator(['inventaris.lihat']);
        $this->actingAs($lihat)->get('/admin/inventaris')->assertOk();
        $this->actingAs($lihat)->get('/admin/inventaris/tambah')
            ->assertForbidden();
        $this->actingAs($lihat)->post('/admin/inventaris', $this->muatan())
            ->assertForbidden();
        $this->actingAs($lihat)->get("/admin/inventaris/{$aset->id}/ubah")
            ->assertForbidden();
        $this->actingAs($lihat)
            ->put("/admin/inventaris/{$aset->id}", $this->muatan())
            ->assertForbidden();
        $this->actingAs($lihat)
            ->post("/admin/inventaris/{$aset->id}/hapuskan", [
                'alasan_penghapusan' => 'Rusak berat.',
                'tanggal_penghapusan' => '2026-12-01',
            ])->assertForbidden();
        $this->actingAs($lihat)->delete("/admin/inventaris/{$aset->id}")
            ->assertForbidden();

        // Tambah/ubah tanpa lihat: form boleh, daftar/detail/foto tidak.
        $tambahUbah = $this->operator(['inventaris.tambah', 'inventaris.ubah']);
        $this->actingAs($tambahUbah)->get('/admin/inventaris')
            ->assertForbidden();
        $this->actingAs($tambahUbah)->get('/admin/inventaris/tambah')
            ->assertOk();
        $this->actingAs($tambahUbah)->get("/admin/inventaris/{$aset->id}")
            ->assertForbidden();
        $this->actingAs($tambahUbah)->get("/admin/inventaris/{$aset->id}/ubah")
            ->assertOk();
        $this->actingAs($tambahUbah)->get("/admin/inventaris/{$aset->id}/foto")
            ->assertForbidden();
    }

    public function test_daftar_default_aset_aktif_dengan_ringkasan_kategori_dan_kondisi(): void
    {
        $this->withoutVite();
        AsetDesa::factory()->create([
            'kode' => 'AST-001', 'nama' => 'Laptop kantor',
            'kategori' => 'peralatan_mesin', 'kondisi' => 'baik',
            'jumlah' => 2, 'nilai_perolehan' => 15000000,
            'lokasi' => 'Kantor desa',
        ]);
        AsetDesa::factory()->create([
            'kode' => 'AST-002', 'nama' => 'Printer kantor',
            'kategori' => 'peralatan_mesin', 'kondisi' => 'rusak_ringan',
            'jumlah' => 1, 'nilai_perolehan' => 3000000,
            'lokasi' => 'Kantor desa',
        ]);
        AsetDesa::factory()->create([
            'kode' => 'TNH-001', 'nama' => 'Tanah kas desa',
            'kategori' => 'tanah', 'kondisi' => 'baik',
            'jumlah' => 1, 'satuan' => 'bidang',
            'nilai_perolehan' => 500000000, 'lokasi' => 'Dusun Krajan',
        ]);
        // Dihapuskan tidak masuk daftar default dan tidak masuk ringkasan.
        AsetDesa::factory()->dihapuskan()->create([
            'kode' => 'AST-099', 'nama' => 'Komputer lama',
            'kategori' => 'peralatan_mesin', 'kondisi' => 'rusak_berat',
            'jumlah' => 5, 'nilai_perolehan' => 999000000,
        ]);

        $this->actingAs($this->operator(['inventaris.lihat']))
            ->get('/admin/inventaris')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Inventaris/Index')
                ->where('aset.total', 3)
                ->where('filter.status', 'aktif')
                ->where('ringkasan.total.jumlah_aset', 3)
                ->where('ringkasan.total.total_unit', 4)
                ->missing('ringkasan.total.total_nilai')
                ->missing('aset.data.0.nilai_perolehan')
                ->where('ringkasan.kategori.1.nilai', 'peralatan_mesin')
                ->where('ringkasan.kategori.1.jumlah_aset', 2)
                ->where('ringkasan.kategori.1.total_unit', 3)
                ->missing('ringkasan.kategori.1.total_nilai')
                ->where('ringkasan.kategori.0.nilai', 'tanah')
                ->where('ringkasan.kategori.0.jumlah_aset', 1)
                ->where('ringkasan.kategori.0.total_unit', 1)
                ->where('ringkasan.kondisi.0.nilai', 'baik')
                ->where('ringkasan.kondisi.0.jumlah_aset', 2)
                ->where('ringkasan.kondisi.0.total_unit', 3)
                ->where('ringkasan.kondisi.2.nilai', 'rusak_berat')
                ->where('ringkasan.kondisi.2.jumlah_aset', 0)
                ->where('ringkasan.kondisi.2.total_unit', 0)
                ->where('izin.tambah', false)
                ->where('izin.ubah', false)
                ->where('izin.hapus', false));
    }

    public function test_cari_kode_nama_saring_kategori_kondisi_lokasi_status_dan_urut(): void
    {
        $this->withoutVite();
        AsetDesa::factory()->create([
            'kode' => 'AST-001', 'nama' => 'Laptop kantor',
            'kategori' => 'peralatan_mesin', 'kondisi' => 'baik',
            'lokasi' => 'Kantor desa',
        ]);
        AsetDesa::factory()->create([
            'kode' => 'KND-001', 'nama' => 'Motor dinas',
            'kategori' => 'peralatan_mesin', 'pencatatan' => 'satuan',
            'kondisi' => 'rusak_ringan',
            'lokasi' => 'Garasi desa',
        ]);
        AsetDesa::factory()->dihapuskan()->create([
            'kode' => 'AST-099', 'nama' => 'Laptop lama',
            'kategori' => 'peralatan_mesin', 'kondisi' => 'rusak_berat',
            'lokasi' => 'Gudang desa',
        ]);
        $operator = $this->operator(['inventaris.lihat']);

        // Cari kode tidak peka huruf dan cari nama.
        foreach (['ast-001', 'AST-001', 'laptop kantor'] as $kata) {
            $this->actingAs($operator)
                ->get('/admin/inventaris?q='.urlencode($kata))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('aset.total', 1)
                    ->where('aset.data.0.kode', 'AST-001'));
        }
        // Wildcard LIKE dari ketikan adalah huruf biasa.
        $this->actingAs($operator)->get('/admin/inventaris?q=%25')
            ->assertInertia(fn (Assert $page) => $page
                ->where('aset.total', 0));

        $this->actingAs($operator)
            ->get('/admin/inventaris?kategori=peralatan_mesin&kondisi=rusak_ringan&lokasi=Garasi%20desa')
            ->assertInertia(fn (Assert $page) => $page
                ->where('aset.total', 1)
                ->where('aset.data.0.kode', 'KND-001')
                ->where('filter.lokasi', 'Garasi desa'));
        $this->actingAs($operator)
            ->get('/admin/inventaris?status=dihapuskan')
            ->assertInertia(fn (Assert $page) => $page
                ->where('aset.total', 1)
                ->where('aset.data.0.kode', 'AST-099'));
        $this->actingAs($operator)
            ->get('/admin/inventaris?status=semua&urut=kode')
            ->assertInertia(fn (Assert $page) => $page
                ->where('aset.total', 3)
                ->where('aset.data.0.kode', 'AST-001')
                ->where('aset.data.2.kode', 'KND-001'));
        $this->actingAs($operator)
            ->get('/admin/inventaris?status=semua&urut=nama')
            ->assertInertia(fn (Assert $page) => $page
                ->where('aset.data.0.nama', 'Laptop kantor'));
        // Nilai filter tidak sah dibuang ke bawaan, bukan error.
        $this->actingAs($operator)
            ->get('/admin/inventaris?kategori=ngawur&kondisi=ngawur&status=ngawur&urut=ngawur')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('aset.total', 2)
                ->where('filter.kategori', '')
                ->where('filter.kondisi', '')
                ->where('filter.status', 'aktif')
                ->where('filter.urut', 'terbaru'));
        // Pilihan lokasi berasal dari data nyata.
        $this->actingAs($operator)->get('/admin/inventaris')
            ->assertInertia(fn (Assert $page) => $page
                ->where('lokasi', ['Garasi desa', 'Gudang desa', 'Kantor desa']));
    }

    public function test_daftar_paginasi_25_per_halaman(): void
    {
        $this->withoutVite();
        AsetDesa::factory()->count(30)->create();

        $this->actingAs($this->operator(['inventaris.lihat']))
            ->get('/admin/inventaris')
            ->assertInertia(fn (Assert $page) => $page
                ->where('aset.total', 30)
                ->where('aset.per_page', 25)
                ->has('aset.data', 25)
                ->where('aset.last_page', 2));
    }

    public function test_tambah_aset_kode_dinormalisasi_dan_tercatat_audit_tanpa_nilai(): void
    {
        $this->withoutVite();
        $pengelola = $this->pengelola();

        $this->actingAs($pengelola)
            ->post('/admin/inventaris', $this->muatan(['kode' => '  ast-001  ']))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $aset = AsetDesa::firstOrFail();
        $this->assertSame('AST-001', $aset->kode);
        $this->assertSame(AsetDesa::STATUS_AKTIF, $aset->status);

        $log = AuditLog::where('aksi', 'inventaris_dibuat')->firstOrFail();
        $this->assertSame($pengelola->id, $log->user_id);
        $this->assertSame($aset->id, $log->model_id);
        $perubahan = json_encode($log->perubahan);
        $this->assertStringContainsString('AST-001', $perubahan);
        // Nilai aset sensitif tidak disalin apa adanya ke audit log.
        $this->assertStringNotContainsString('15000000', $perubahan);
    }

    public function test_kode_unik_ramah_tidak_peka_huruf_dan_format_ketat(): void
    {
        $this->withoutVite();
        AsetDesa::factory()->create(['kode' => 'AST-001']);
        $pengelola = $this->pengelola();

        $respons = $this->actingAs($pengelola)
            ->post('/admin/inventaris', $this->muatan(['kode' => 'ast-001']));
        $respons->assertSessionHasErrors('kode');
        $pesan = session('errors')->first('kode');
        $this->assertStringContainsString('AST-001', $pesan);
        $this->assertStringContainsString('sudah dipakai', $pesan);
        $this->assertDatabaseCount('aset_desa', 1);

        foreach (['', '   ', 'kode dengan spasi', 'kode!aneh', '-AST', str_repeat('A', 51)] as $kode) {
            $this->actingAs($pengelola)
                ->post('/admin/inventaris', $this->muatan(['kode' => $kode]))
                ->assertSessionHasErrors('kode');
        }
        // Kode inventaris desa lazim memakai titik dan garis miring.
        $this->actingAs($pengelola)
            ->post('/admin/inventaris', $this->muatan(['kode' => '01.03.01/2024']))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('aset_desa', ['kode' => '01.03.01/2024']);
    }

    public function test_elektronik_satu_barang_massal_boleh_banyak(): void
    {
        $this->withoutVite();
        $pengelola = $this->pengelola();
        // 3 laptop = 3 data berkode sendiri, nilai masing-masing.
        foreach (['LAP-001', 'LAP-002', 'LAP-003'] as $kode) {
            $this->actingAs($pengelola)->post('/admin/inventaris', $this->muatan([
                'kode' => $kode, 'nama' => 'Laptop kantor',
                'kategori' => 'peralatan_mesin', 'pencatatan' => 'satuan',
                'jumlah' => 1,
                'nilai_perolehan' => 7000000,
            ]))->assertSessionHasNoErrors();
        }
        // Kursi massal semerk boleh satu data jumlah banyak.
        $this->actingAs($pengelola)->post('/admin/inventaris', $this->muatan([
            'kode' => 'KRS-001', 'nama' => 'Kursi plastik',
            'kategori' => 'peralatan_mesin', 'pencatatan' => 'massal',
            'jumlah' => 50, 'satuan' => 'buah',
            'nilai_perolehan' => 2500000,
        ]))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('aset_desa', 4);
    }

    public function test_label_qr_berizin_tanpa_nilai_aset(): void
    {
        $this->withoutVite();
        $laptop = AsetDesa::factory()->create([
            'kode' => 'LAP-001', 'kategori' => 'peralatan_mesin',
            'pencatatan' => 'satuan',
            'jumlah' => 1, 'nilai_perolehan' => 7000000,
        ]);
        AsetDesa::factory()->create([
            'kode' => 'KRS-001', 'kategori' => 'peralatan_mesin',
            'pencatatan' => 'massal',
            'jumlah' => 50, 'satuan' => 'buah',
        ]);
        $this->get('/admin/inventaris/label')->assertRedirect();
        $this->actingAs($this->operator(['penduduk.lihat']))
            ->get('/admin/inventaris/label')->assertForbidden();
        $this->actingAs($this->operator(['inventaris.lihat']))
            ->get('/admin/inventaris/label')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Inventaris/Label')
                ->has('aset', 2)
                ->where('aset.0.kode', 'KRS-001')
                ->missing('aset.0.nilai_perolehan'));
        $this->actingAs($this->operator(['inventaris.lihat']))
            ->get("/admin/inventaris/{$laptop->id}/label")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Inventaris/Label')
                ->has('aset', 1)
                ->where('aset.0.kode', 'LAP-001')
                ->where('aset.0.url_detail', url("/admin/inventaris/{$laptop->id}")));
    }

    public function test_validasi_ketat_form_tambah(): void
    {
        $this->withoutVite();
        $pengelola = $this->pengelola();
        $kasus = [
            [['nama' => ''], 'nama'],
            [['nama' => str_repeat('a', 201)], 'nama'],
            [['kategori' => 'ngawur'], 'kategori'],
            [['kategori' => 'peralatan_mesin', 'pencatatan' => 'satuan', 'jumlah' => 3], 'jumlah'],
            [['kategori' => 'aset_tetap_lainnya', 'pencatatan' => 'satuan', 'jumlah' => 2], 'jumlah'],
            [['kategori' => 'tanah', 'jumlah' => 2, 'satuan' => 'bidang'], 'jumlah'],
            [['kategori' => 'gedung_bangunan', 'jumlah' => 2], 'jumlah'],
            [['kategori' => 'jalan_irigasi_jaringan', 'jumlah' => 2], 'jumlah'],
            [['kategori' => 'konstruksi_dalam_pengerjaan', 'jumlah' => 2], 'jumlah'],
            // Kategori terkunci memaksa satuan walau dikirim massal.
            [['kategori' => 'tanah', 'pencatatan' => 'massal', 'jumlah' => 2], 'jumlah'],
            [['pencatatan' => 'ngawur'], 'pencatatan'],
            [['pencatatan' => ''], 'pencatatan'],
            [['kategori' => ''], 'kategori'],
            [['kondisi' => 'hancur'], 'kondisi'],
            [['jumlah' => 0], 'jumlah'],
            [['jumlah' => -3], 'jumlah'],
            [['jumlah' => '1.5'], 'jumlah'],
            [['jumlah' => 'banyak'], 'jumlah'],
            [['jumlah' => ''], 'jumlah'],
            [['satuan' => ''], 'satuan'],
            [['satuan' => str_repeat('a', 31)], 'satuan'],
            [['tahun_perolehan' => 1800], 'tahun_perolehan'],
            [['tahun_perolehan' => 9999], 'tahun_perolehan'],
            [['tahun_perolehan' => 'kemarin'], 'tahun_perolehan'],
            [['nilai_perolehan' => -1], 'nilai_perolehan'],
            [['nilai_perolehan' => '12.5'], 'nilai_perolehan'],
            [['nilai_perolehan' => 'mahal'], 'nilai_perolehan'],
            [['lokasi' => str_repeat('a', 201)], 'lokasi'],
            [['penanggung_jawab' => str_repeat('a', 101)], 'penanggung_jawab'],
            [['sumber_perolehan' => str_repeat('a', 101)], 'sumber_perolehan'],
            [['keterangan' => str_repeat('a', 5001)], 'keterangan'],
        ];
        foreach ($kasus as [$timpah, $kolom]) {
            $this->actingAs($pengelola)
                ->post('/admin/inventaris', $this->muatan($timpah))
                ->assertSessionHasErrors($kolom);
        }
        $this->assertDatabaseCount('aset_desa', 0);

        // Kolom opsional boleh kosong; nilai nol dan tahun kosong sah.
        $this->actingAs($pengelola)->post('/admin/inventaris', $this->muatan([
            'lokasi' => '', 'penanggung_jawab' => '', 'tahun_perolehan' => '',
            'sumber_perolehan' => '', 'nilai_perolehan' => 0, 'keterangan' => '',
        ]))->assertSessionHasNoErrors();
        $aset = AsetDesa::firstOrFail();
        $this->assertNull($aset->lokasi);
        $this->assertNull($aset->tahun_perolehan);
        $this->assertSame(0, $aset->nilai_perolehan);
    }

    public function test_form_tambah_dan_ubah_mengirim_pilihan_dan_data_aset(): void
    {
        $this->withoutVite();
        $aset = AsetDesa::factory()->create(['kode' => 'AST-001']);
        $pengelola = $this->pengelola();

        $this->actingAs($pengelola)->get('/admin/inventaris/tambah')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Inventaris/Form')
                ->where('aset', null)
                ->has('kategori', 6)
                ->has('pencatatan', 2)
                ->where('pencatatan.0.nilai', 'satuan')
                ->where('pencatatan.1.nilai', 'massal')
                ->has('kondisi', 3));
        $this->actingAs($pengelola)->get("/admin/inventaris/{$aset->id}/ubah")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Inventaris/Form')
                ->where('aset.id', $aset->id)
                ->where('aset.kode', 'AST-001')
                ->where('aset.foto_url', null));
    }

    public function test_ubah_aset_kode_sendiri_boleh_kode_aset_lain_ditolak_dan_audit(): void
    {
        $this->withoutVite();
        $aset = AsetDesa::factory()->create([
            'kode' => 'AST-001', 'nama' => 'Laptop kantor',
            'nilai_perolehan' => 10000000,
        ]);
        AsetDesa::factory()->create(['kode' => 'AST-002']);
        $pengelola = $this->pengelola();

        $this->actingAs($pengelola)
            ->put("/admin/inventaris/{$aset->id}", $this->muatan([
                'kode' => 'ast-001', 'nama' => 'Laptop pelayanan',
                'nilai_perolehan' => 12000000,
            ]))->assertSessionHasNoErrors();
        $aset->refresh();
        $this->assertSame('AST-001', $aset->kode);
        $this->assertSame('Laptop pelayanan', $aset->nama);

        $log = AuditLog::where('aksi', 'inventaris_diubah')->firstOrFail();
        $perubahan = json_encode($log->perubahan);
        $this->assertStringContainsString('Laptop pelayanan', $perubahan);
        $this->assertStringNotContainsString('12000000', $perubahan);
        $this->assertStringNotContainsString('10000000', $perubahan);

        $this->actingAs($pengelola)
            ->put("/admin/inventaris/{$aset->id}", $this->muatan(['kode' => 'AST-002']))
            ->assertSessionHasErrors('kode');
        $this->assertSame('AST-001', $aset->fresh()->kode);

        // Simpan tanpa perubahan tidak menulis audit baru.
        $jumlahLog = AuditLog::where('aksi', 'inventaris_diubah')->count();
        $this->actingAs($pengelola)
            ->put("/admin/inventaris/{$aset->id}", $this->muatan([
                'kode' => 'AST-001', 'nama' => 'Laptop pelayanan',
                'kategori' => $aset->kategori,
                'pencatatan' => $aset->pencatatan,
                'jumlah' => $aset->jumlah,
                'satuan' => $aset->satuan, 'kondisi' => $aset->kondisi,
                'lokasi' => $aset->lokasi,
                'penanggung_jawab' => $aset->penanggung_jawab,
                'tahun_perolehan' => $aset->tahun_perolehan,
                'sumber_perolehan' => $aset->sumber_perolehan,
                'nilai_perolehan' => 12000000,
                'keterangan' => $aset->keterangan,
            ]))->assertSessionHasNoErrors();
        $this->assertSame(
            $jumlahLog,
            AuditLog::where('aksi', 'inventaris_diubah')->count(),
        );
    }

    public function test_ubah_nilai_saja_tetap_tersimpan_dan_teraudit_tersamar(): void
    {
        $this->withoutVite();
        $aset = AsetDesa::factory()->create([
            'kode' => 'AST-001', 'nama' => 'Laptop kantor',
            'kategori' => 'peralatan_mesin', 'pencatatan' => 'massal',
            'jumlah' => 2, 'satuan' => 'unit',
            'kondisi' => 'baik', 'lokasi' => 'Kantor desa',
            'penanggung_jawab' => 'Sekretaris Desa',
            'tahun_perolehan' => 2024, 'sumber_perolehan' => 'APBDes',
            'nilai_perolehan' => 10000000,
            'keterangan' => 'Untuk pelayanan administrasi.',
        ]);

        // Hanya nilai yang berubah: penyamaran audit tidak boleh
        // membuat perubahan ini dianggap tidak ada perubahan.
        $this->actingAs($this->pengelola())
            ->put("/admin/inventaris/{$aset->id}", $this->muatan([
                'kode' => 'AST-001', 'nama' => 'Laptop kantor',
                'nilai_perolehan' => 12000000,
            ]))->assertSessionHasNoErrors();

        $this->assertSame(12000000, $aset->fresh()->nilai_perolehan);
        $log = AuditLog::where('aksi', 'inventaris_diubah')->firstOrFail();
        $this->assertArrayHasKey('nilai_perolehan', $log->perubahan);
        $this->assertStringNotContainsString(
            '12000000',
            json_encode($log->perubahan),
        );
    }

    public function test_detail_aset_lengkap_tanpa_path_foto(): void
    {
        $this->withoutVite();
        $aset = AsetDesa::factory()->create([
            'kode' => 'AST-001', 'nama' => 'Laptop kantor',
            'foto_path' => 'inventaris/foto/abc123.jpg',
            'nilai_perolehan' => 15000000,
        ]);

        $this->actingAs($this->pengelola())
            ->get("/admin/inventaris/{$aset->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Inventaris/Detail')
                ->where('aset.kode', 'AST-001')
                ->where('aset.kategori_label', $aset->labelKategori())
                ->where('aset.kondisi_label', $aset->labelKondisi())
                ->where('aset.status_label', 'Aktif')
                ->where('aset.nilai_perolehan', 15000000)
                ->where('aset.foto_url', "/admin/inventaris/{$aset->id}/foto")
                ->missing('aset.foto_path')
                ->where('izin.ubah', true)
                ->where('izin.hapus', false));
    }

    public function test_hapuskan_wajib_alasan_dan_tanggal_wajar_lalu_keluar_dari_aktif(): void
    {
        $this->withoutVite();
        $aset = AsetDesa::factory()->create(['kode' => 'AST-001']);
        $pengelola = $this->pengelola();

        foreach ([
            [['alasan_penghapusan' => '', 'tanggal_penghapusan' => '2026-12-01'], 'alasan_penghapusan'],
            [['alasan_penghapusan' => 'ab', 'tanggal_penghapusan' => '2026-12-01'], 'alasan_penghapusan'],
            [['alasan_penghapusan' => str_repeat('a', 1001), 'tanggal_penghapusan' => '2026-12-01'], 'alasan_penghapusan'],
            [['alasan_penghapusan' => 'Rusak berat.', 'tanggal_penghapusan' => ''], 'tanggal_penghapusan'],
            [['alasan_penghapusan' => 'Rusak berat.', 'tanggal_penghapusan' => 'bukan-tanggal'], 'tanggal_penghapusan'],
            [['alasan_penghapusan' => 'Rusak berat.', 'tanggal_penghapusan' => '2999-01-01'], 'tanggal_penghapusan'],
        ] as [$muatan, $kolom]) {
            $this->actingAs($pengelola)
                ->post("/admin/inventaris/{$aset->id}/hapuskan", $muatan)
                ->assertSessionHasErrors($kolom);
        }
        $this->assertSame(AsetDesa::STATUS_AKTIF, $aset->fresh()->status);

        $this->actingAs($pengelola)
            ->post("/admin/inventaris/{$aset->id}/hapuskan", [
                'alasan_penghapusan' => '  Rusak berat, tidak dapat diperbaiki.  ',
                'tanggal_penghapusan' => '2026-12-01',
            ])->assertSessionHasNoErrors();
        $aset->refresh();
        $this->assertSame(AsetDesa::STATUS_DIHAPUSKAN, $aset->status);
        $this->assertSame('Rusak berat, tidak dapat diperbaiki.', $aset->alasan_penghapusan);
        $this->assertSame('2026-12-01', $aset->tanggal_penghapusan->format('Y-m-d'));

        $log = AuditLog::where('aksi', 'inventaris_dihapuskan')->firstOrFail();
        $this->assertStringContainsString(
            'Rusak berat',
            json_encode($log->perubahan),
        );

        // Menghapuskan dua kali ditolak dengan pesan jelas.
        $this->actingAs($pengelola)
            ->post("/admin/inventaris/{$aset->id}/hapuskan", [
                'alasan_penghapusan' => 'Sudah dihapuskan.',
                'tanggal_penghapusan' => '2026-12-02',
            ])->assertSessionHasErrors('alasan_penghapusan');
    }

    public function test_hapus_permanen_berizin_hapus_beserta_foto_dan_audit(): void
    {
        $this->withoutVite();
        Storage::fake('privat');
        Storage::fake('public');
        Storage::disk('privat')->put('inventaris/foto/abc123.jpg', 'isi-foto');
        $aset = AsetDesa::factory()->create([
            'kode' => 'AST-001', 'foto_path' => 'inventaris/foto/abc123.jpg',
            'nilai_perolehan' => 15000000,
        ]);

        // Pengelola tanpa izin hapus tidak bisa menghapus permanen.
        $this->actingAs($this->pengelola())
            ->delete("/admin/inventaris/{$aset->id}")->assertForbidden();
        $this->assertDatabaseHas('aset_desa', ['id' => $aset->id]);

        $penghapus = $this->operator([
            'inventaris.lihat', 'inventaris.ubah', 'inventaris.hapus',
        ]);
        // Aset aktif tidak bisa dihapus permanen langsung: wajib
        // hapuskan beralasan dulu (v0.8.2).
        $this->actingAs($penghapus)
            ->delete("/admin/inventaris/{$aset->id}")
            ->assertSessionHasErrors('aset');
        $this->assertDatabaseHas('aset_desa', ['id' => $aset->id]);
        $this->actingAs($penghapus)
            ->post("/admin/inventaris/{$aset->id}/hapuskan", [
                'alasan_penghapusan' => 'Catatan salah dibuat.',
                'tanggal_penghapusan' => '2026-12-01',
            ])->assertSessionHasNoErrors();
        $this->actingAs($penghapus)
            ->delete("/admin/inventaris/{$aset->id}")
            ->assertSessionHasNoErrors()
            ->assertRedirect('/admin/inventaris');
        $this->assertDatabaseMissing('aset_desa', ['id' => $aset->id]);
        Storage::disk('privat')->assertMissing('inventaris/foto/abc123.jpg');

        $log = AuditLog::where('aksi', 'inventaris_dihapus_permanen')
            ->firstOrFail();
        $perubahan = json_encode($log->perubahan);
        $this->assertStringContainsString('AST-001', $perubahan);
        $this->assertStringNotContainsString('15000000', $perubahan);
        $this->assertStringNotContainsString('abc123', $perubahan);
    }

    public function test_foto_opsional_privat_exif_hilang_dan_rute_berizin(): void
    {
        $this->withoutVite();
        Storage::fake('privat');
        Storage::fake('public');
        $pengelola = $this->pengelola();

        $this->actingAs($pengelola)->post('/admin/inventaris', $this->muatan([
            'foto' => $this->jpegDenganExif(),
        ]))->assertSessionHasNoErrors();

        $aset = AsetDesa::firstOrFail();
        $this->assertNotNull($aset->foto_path);
        $this->assertStringStartsWith('inventaris/foto/', $aset->foto_path);
        $this->assertStringNotContainsString('foto-aset-saya', $aset->foto_path);
        Storage::disk('privat')->assertExists($aset->foto_path);
        Storage::disk('public')->assertMissing($aset->foto_path);
        $isi = Storage::disk('privat')->get($aset->foto_path);
        $this->assertStringNotContainsString('PENANDA-EXIF-ASET', $isi);
        $this->assertStringNotContainsString('Exif', $isi);

        // Rute foto hanya untuk pemegang inventaris.lihat.
        $this->actingAs($pengelola)
            ->get("/admin/inventaris/{$aset->id}/foto")->assertOk();
        $this->actingAs($this->operator(['penduduk.lihat']))
            ->get("/admin/inventaris/{$aset->id}/foto")->assertForbidden();
    }

    public function test_unggah_bukan_gambar_ditolak_tanpa_menyimpan_aset(): void
    {
        $this->withoutVite();
        Storage::fake('privat');
        $pengelola = $this->pengelola();

        $this->actingAs($pengelola)->post('/admin/inventaris', $this->muatan([
            'foto' => UploadedFile::fake()->create('dokumen.pdf', 10, 'application/pdf'),
        ]))->assertSessionHasErrors('foto');

        $path = tempnam(sys_get_temp_dir(), 'aset');
        file_put_contents($path, 'ini bukan gambar sama sekali');
        $this->actingAs($pengelola)->post('/admin/inventaris', $this->muatan([
            'foto' => new UploadedFile($path, 'aset.jpg', 'image/jpeg', null, true),
        ]))->assertSessionHasErrors('foto');

        $this->actingAs($pengelola)->post('/admin/inventaris', $this->muatan([
            'foto' => UploadedFile::fake()->image('besar.jpg', 100, 100)->size(3000),
        ]))->assertSessionHasErrors('foto');

        $this->assertDatabaseCount('aset_desa', 0);
        $this->assertSame([], Storage::disk('privat')->allFiles());
    }

    public function test_ganti_dan_hapus_foto_membersihkan_berkas_lama(): void
    {
        $this->withoutVite();
        Storage::fake('privat');
        Storage::fake('public');
        $pengelola = $this->pengelola();

        $this->actingAs($pengelola)->post('/admin/inventaris', $this->muatan([
            'foto' => $this->jpegDenganExif(),
        ]))->assertSessionHasNoErrors();
        $aset = AsetDesa::firstOrFail();
        $fotoLama = $aset->foto_path;

        // Ganti foto lewat POST multipart (pola penduduk/perangkat).
        $this->actingAs($pengelola)
            ->post("/admin/inventaris/{$aset->id}", $this->muatan([
                'foto' => $this->jpegDenganExif(),
            ]))->assertSessionHasNoErrors();
        $aset->refresh();
        $this->assertNotSame($fotoLama, $aset->foto_path);
        Storage::disk('privat')->assertMissing($fotoLama);
        Storage::disk('privat')->assertExists($aset->foto_path);
        $fotoBaru = $aset->foto_path;

        // Hapus foto tanpa mengganti.
        $this->actingAs($pengelola)
            ->post("/admin/inventaris/{$aset->id}", $this->muatan([
                'hapus_foto' => true,
            ]))->assertSessionHasNoErrors();
        $this->assertNull($aset->fresh()->foto_path);
        Storage::disk('privat')->assertMissing($fotoBaru);
    }

    public function test_rute_foto_anti_traversal_dan_tanpa_foto_404(): void
    {
        $this->withoutVite();
        Storage::fake('privat');
        Storage::fake('public');
        Storage::disk('privat')->put('penduduk/foto/warga.jpg', 'foto-warga');
        $pengelola = $this->pengelola();

        foreach ([
            'inventaris/foto/../../penduduk/foto/warga.jpg',
            'penduduk/foto/warga.jpg',
            'inventaris/foto/%2e%2e/%2e%2e/penduduk/foto/warga.jpg',
            'inventaris\\foto\\..\\..\\penduduk\\foto\\warga.jpg',
            null,
            'inventaris/foto/tidak-ada.jpg',
        ] as $path) {
            $aset = AsetDesa::factory()->create(['foto_path' => $path]);
            $this->actingAs($pengelola)
                ->get("/admin/inventaris/{$aset->id}/foto")
                ->assertNotFound();
            // Detail tidak menawarkan URL foto untuk path rusak.
            $this->actingAs($pengelola)
                ->get("/admin/inventaris/{$aset->id}")
                ->assertInertia(fn (Assert $page) => $page
                    ->where('aset.foto_url', $path === 'inventaris/foto/tidak-ada.jpg'
                        ? "/admin/inventaris/{$aset->id}/foto"
                        : null));
        }
    }

    public function test_inventaris_tidak_tampil_publik(): void
    {
        $this->withoutVite();
        AsetDesa::factory()->create(['nama' => 'Laptop kantor rahasia']);

        // Tidak ada rute publik inventaris sama sekali.
        $this->get('/inventaris')->assertNotFound();
        $this->get('/admin/inventaris')->assertRedirect('/login');
    }
}
