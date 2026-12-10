<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Dusun;
use App\Models\ImportJob;
use App\Models\Keluarga;
use App\Models\Penduduk;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;
use App\Services\ImportPendudukService;
use App\Support\KategoriReferensi;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class ImportPendudukTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $berkasSementara = [];

    protected function tearDown(): void
    {
        foreach ($this->berkasSementara as $path) {
            @unlink($path);
        }
        parent::tearDown();
    }

    /** @return list<string> */
    private function header(): array
    {
        // Urutan kolom sama dengan berkas dummy pengguna dan template resmi.
        return [
            'NIK', 'Nomor KK', 'Nama', 'Jenis Kelamin', 'Tempat Lahir',
            'Tanggal Lahir', 'Agama', 'Pendidikan', 'Pekerjaan',
            'Status Perkawinan', 'Hubungan Keluarga', 'Status Domisili',
            'Golongan Darah', 'Disabilitas', 'Dusun', 'RW', 'RT', 'Alamat',
            'Domisili Luar', 'Punya KTP', 'Punya KK', 'Nama Ayah',
            'Nama Ibu', 'Telepon',
        ];
    }

    /** @param array<string, mixed> $timpah @return list<mixed> */
    private function baris(array $timpah = []): array
    {
        $nilai = array_merge([
            'NIK' => '3201010101800001',
            'Nama' => 'Budi Santoso',
            'Jenis Kelamin' => 'Laki-laki',
            'Tempat Lahir' => 'Bogor',
            'Tanggal Lahir' => '01/01/1980',
            'Agama' => 'Islam',
            'Pendidikan' => 'SLTA/Sederajat',
            'Pekerjaan' => 'Petani/Pekebun',
            'Status Perkawinan' => 'Kawin',
            'Hubungan Keluarga' => 'Kepala Keluarga',
            'Status Domisili' => 'Tetap',
            'Golongan Darah' => 'O',
            'Disabilitas' => 'Tidak Ada',
            'Dusun' => 'Krajan',
            'RW' => '001',
            'RT' => '001',
            'Alamat' => 'Jl. Melati No. 1',
            'Nomor KK' => '3201010101809001',
            'Nama Ayah' => 'Slamet',
            'Nama Ibu' => 'Painem',
            'Telepon' => '081234567890',
            'Punya KTP' => 'Ya',
            'Punya KK' => 'Ya',
            'Domisili Luar' => 'Tidak',
        ], $timpah);

        return array_map(fn (string $kolom): mixed => $nilai[$kolom] ?? null, $this->header());
    }

    /** @param list<list<mixed>> $baris */
    private function buatBerkas(array $baris): string
    {
        $path = tempnam(sys_get_temp_dir(), 'import-').'.xlsx';
        $this->berkasSementara[] = $path;
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues($this->header()));
        foreach ($baris as $satu) {
            $writer->addRow(Row::fromValues($satu));
        }
        $writer->close();

        return $path;
    }

    /** Jalankan potongan berantai lewat endpoint, seperti UI. */
    private function jalankanPotongan(User $user, ImportJob $job): void
    {
        $job->refresh();
        for ($i = 0; $i < $job->jumlah_potongan; $i++) {
            $this->actingAs($user)
                ->postJson("/admin/penduduk/import/{$job->id}/potongan/{$i}")
                ->assertOk()
                ->assertJsonStructure(['status', 'potongan_selesai', 'jumlah_potongan', 'persen', 'selesai']);
        }
    }

    private function wilayah(): void
    {
        $dusun = Dusun::factory()->create(['nama' => 'Krajan']);
        $rw = Rw::factory()->create(['dusun_id' => $dusun->id, 'nama' => '001']);
        Rt::factory()->create(['rw_id' => $rw->id, 'nama' => '001']);
    }

    public function test_import_menolak_nik_notasi_ilmiah_dan_melaporkan_barisnya(): void
    {
        $this->wilayah();
        $berkas = $this->buatBerkas([$this->baris(['NIK' => '3.20101010180001E+15'])]);

        $hasil = app(ImportPendudukService::class)->pratinjau($berkas);

        $this->assertSame(1, $hasil->gagal);
        $this->assertSame(2, $hasil->kesalahan[0]['baris']);
        $this->assertStringContainsString('NIK', $hasil->kesalahan[0]['pesan']);
    }

    public function test_pratinjau_baris_valid_tidak_menulis_data(): void
    {
        $this->wilayah();
        $berkas = $this->buatBerkas([
            $this->baris(['Dusun' => ' krajan ', 'Agama' => 'islam', 'RW' => '1', 'RT' => 'RT 1']),
            $this->baris([
                'NIK' => '3201014102850002', 'Nama' => 'Sari Wulandari',
                'Jenis Kelamin' => 'P', 'Tanggal Lahir' => new DateTimeImmutable('1985-02-01'),
                'Hubungan Keluarga' => 'Istri',
            ]),
        ]);

        $hasil = app(ImportPendudukService::class)->pratinjau($berkas);

        $this->assertSame(2, $hasil->total);
        $this->assertSame(0, $hasil->gagal, json_encode($hasil->kesalahan));
        $this->assertSame(2, $hasil->baru);
        $this->assertSame(1, $hasil->keluargaBaru);
        $this->assertSame('NIK', $hasil->pemetaan['nik']);
        $this->assertSame(0, Penduduk::count());
        $this->assertSame(0, Keluarga::count());
    }

    public function test_wilayah_dan_kategori_tidak_dikenal_galat_kecuali_opsi_buat(): void
    {
        $this->wilayah();
        $berkas = $this->buatBerkas([$this->baris([
            'Dusun' => 'Baru', 'Pekerjaan' => 'Penjaga Mercusuar',
        ])]);
        $service = app(ImportPendudukService::class);

        $tanpaOpsi = $service->pratinjau($berkas);
        $this->assertSame(1, $tanpaOpsi->gagal);
        $pesan = implode(' ', array_column($tanpaOpsi->kesalahan, 'pesan'));
        $this->assertStringContainsString('Dusun', $pesan);
        $this->assertStringContainsString('Pekerjaan', $pesan);

        $denganOpsi = $service->pratinjau($berkas, [
            'buat_wilayah' => true, 'buat_kategori' => true,
        ]);
        $this->assertSame(0, $denganOpsi->gagal, json_encode($denganOpsi->kesalahan));
        $this->assertNotEmpty($denganOpsi->wilayahBaru);
        $this->assertNotEmpty($denganOpsi->kategoriBaru);
        // Pratinjau tidak membuat apa pun.
        $this->assertSame(1, Dusun::count());
    }

    public function test_duplikat_dalam_berkas_dan_mode_lewati_atau_timpa(): void
    {
        $this->wilayah();
        $service = app(ImportPendudukService::class);

        $ganda = $this->buatBerkas([$this->baris(), $this->baris(['Nama' => 'Budi Lain'])]);
        $hasilGanda = $service->pratinjau($ganda);
        $this->assertSame(1, $hasilGanda->gagal);
        $this->assertSame(3, $hasilGanda->kesalahan[0]['baris']);

        Penduduk::factory()->create(['nik' => '3201010101800001']);
        $satu = $this->buatBerkas([$this->baris()]);

        $lewati = $service->pratinjau($satu, ['mode_duplikat' => 'lewati']);
        $this->assertSame(1, $lewati->dilewati);
        $this->assertSame(0, $lewati->baru);

        $timpa = $service->pratinjau($satu, ['mode_duplikat' => 'timpa']);
        $this->assertSame(1, $timpa->perbarui);
        $this->assertSame(0, $timpa->dilewati);
    }

    public function test_kepala_ganda_dan_kk_rusak_dilaporkan(): void
    {
        $this->wilayah();
        $berkas = $this->buatBerkas([
            $this->baris(),
            $this->baris(['NIK' => '3201014102850002', 'Nama' => 'Sari']),
            $this->baris([
                'NIK' => '3201010101100003', 'Nama' => 'Anak',
                'Hubungan Keluarga' => 'Anak', 'Nomor KK' => '3.20101E+15',
            ]),
        ]);

        $hasil = app(ImportPendudukService::class)->pratinjau($berkas);

        $this->assertSame(2, $hasil->gagal);
        $pesan = implode(' ', array_column($hasil->kesalahan, 'pesan'));
        $this->assertStringContainsString('Kepala Keluarga', $pesan);
        $this->assertStringContainsString('Nomor KK', $pesan);
    }

    public function test_batas_baris_ditegakkan(): void
    {
        $this->wilayah();
        config(['import_penduduk.maks_baris' => 1]);
        $berkas = $this->buatBerkas([
            $this->baris(),
            $this->baris(['NIK' => '3201014102850002', 'Hubungan Keluarga' => 'Istri']),
        ]);

        $hasil = app(ImportPendudukService::class)->pratinjau($berkas);

        $this->assertGreaterThan(0, $hasil->gagal);
        $this->assertStringContainsString('maksimal', implode(' ', array_column($hasil->kesalahan, 'pesan')));
    }

    public function test_alur_unggah_pratinjau_jalankan_dan_import_ulang(): void
    {
        $this->withoutVite();
        $this->wilayah();
        Storage::fake('privat');
        config(['import_penduduk.ukuran_potongan' => 1]);
        $operator = User::factory()->operatorDenganIzin(['penduduk.import'])->create();
        $lihatSaja = User::factory()->operatorDenganIzin(['penduduk.lihat'])->create();

        $this->actingAs($lihatSaja)->get('/admin/penduduk/import')->assertForbidden();
        $this->actingAs($operator)->get('/admin/penduduk/import')->assertOk();

        $path = $this->buatBerkas([
            $this->baris(),
            $this->baris([
                'NIK' => '3201014102850002', 'Nama' => 'Sari Wulandari',
                'Jenis Kelamin' => 'Perempuan', 'Hubungan Keluarga' => 'Istri',
            ]),
        ]);
        $unggah = fn (string $mode): mixed => $this->actingAs($operator)->post('/admin/penduduk/import', [
            'berkas' => new UploadedFile($path, 'penduduk.xlsx', null, null, true),
            'mode_duplikat' => $mode,
        ]);

        $respons = $unggah('lewati');
        $job = ImportJob::sole();
        $respons->assertRedirect("/admin/penduduk/import/{$job->id}");
        $this->assertSame('pratinjau', $job->status);
        $this->assertSame(2, $job->baru);
        Storage::disk('privat')->assertExists($job->path);
        $this->assertSame(0, Penduduk::count());

        $this->assertDatabaseHas('audit_log', ['aksi' => 'penduduk_import_diunggah']);
        $this->actingAs($operator)->post("/admin/penduduk/import/{$job->id}/jalankan")
            ->assertRedirect("/admin/penduduk/import/{$job->id}");
        // Tanpa queue worker: jalankan hanya menandai menunggu, potongan
        // dipanggil berantai oleh UI dan idempoten per indeks.
        $this->assertSame('menunggu', $job->refresh()->status);
        $this->assertSame(2, $job->jumlah_potongan);
        $this->jalankanPotongan($operator, $job);
        $this->actingAs($operator)->post("/admin/penduduk/import/{$job->id}/potongan/0");

        $job->refresh();
        $this->assertSame('selesai', $job->status);
        $this->assertSame(2, $job->hasil_baru);
        $this->assertNull($job->path);
        $this->assertSame(2, Penduduk::count());
        $keluarga = Keluarga::sole();
        $kepala = Penduduk::where('nik', '3201010101800001')->sole();
        $this->assertSame($kepala->id, $keluarga->kepala_keluarga_id);
        $this->assertSame($keluarga->id, $kepala->keluarga_id);

        $audit = AuditLog::where('aksi', 'penduduk_diimport')->sole();
        $this->assertStringNotContainsString('3201010101800001', json_encode($audit->perubahan));

        // Import ulang berkas sama mode lewati tidak menggandakan.
        $unggah('lewati');
        $job2 = ImportJob::latest('id')->first();
        $this->assertSame(2, $job2->dilewati);
        $this->actingAs($operator)->post("/admin/penduduk/import/{$job2->id}/jalankan");
        $this->jalankanPotongan($operator, $job2);
        $this->assertSame(2, Penduduk::count());
        $this->assertSame(2, $job2->refresh()->hasil_dilewati);
    }

    public function test_unggah_ditolak_bila_bukan_xlsx_dan_job_milik_orang_lain(): void
    {
        $this->withoutVite();
        $this->wilayah();
        Storage::fake('privat');
        $operator = User::factory()->operatorDenganIzin(['penduduk.import'])->create();
        $lain = User::factory()->operatorDenganIzin(['penduduk.import'])->create();

        $this->actingAs($operator)->post('/admin/penduduk/import', [
            'berkas' => UploadedFile::fake()->create('data.csv', 10, 'text/csv'),
            'mode_duplikat' => 'lewati',
        ])->assertSessionHasErrors('berkas');

        $path = $this->buatBerkas([$this->baris()]);
        $this->actingAs($operator)->post('/admin/penduduk/import', [
            'berkas' => new UploadedFile($path, 'penduduk.xlsx', null, null, true),
            'mode_duplikat' => 'lewati',
        ]);
        $job = ImportJob::sole();

        $this->actingAs($lain)->get("/admin/penduduk/import/{$job->id}")->assertForbidden();
        $this->actingAs($lain)->post("/admin/penduduk/import/{$job->id}/jalankan")->assertForbidden();

        // Batalkan membersihkan berkas privat sementara.
        $pathJob = $job->path;
        $this->actingAs($operator)->delete("/admin/penduduk/import/{$job->id}")
            ->assertRedirect('/admin/penduduk/import');
        $this->assertSame('dibatalkan', $job->refresh()->status);
        Storage::disk('privat')->assertMissing($pathJob);
        $this->assertDatabaseHas('audit_log', ['aksi' => 'penduduk_import_dibatalkan']);
    }

    public function test_berkas_dummy_pengguna_terimport_utuh(): void
    {
        Storage::fake('privat');
        $fixture = base_path('tests/Fixtures/data-dummy-penduduk.xlsx');
        $service = app(ImportPendudukService::class);

        // Tiga dusun dummy belum ada: tanpa opsi buat wilayah semua gagal,
        // dengan opsi eksplisit pratinjau bersih.
        $tanpaOpsi = $service->pratinjau($fixture);
        $this->assertSame(28, $tanpaOpsi->gagal);

        $hasil = $service->pratinjau($fixture, ['buat_wilayah' => true]);
        $this->assertSame(28, $hasil->total);
        $this->assertSame(28, $hasil->baru);
        $this->assertSame(0, $hasil->gagal, json_encode($hasil->kesalahan));
        $this->assertSame(10, $hasil->keluargaBaru);

        $user = User::factory()->operatorDenganIzin(['penduduk.import'])->create();
        Storage::disk('privat')->put('import/dummy.xlsx', file_get_contents($fixture));
        $job = ImportJob::create([
            'user_id' => $user->id,
            'nama_berkas' => 'data-dummy-penduduk.xlsx',
            'path' => 'import/dummy.xlsx',
            'mode_duplikat' => 'lewati',
            'buat_wilayah' => true,
            'buat_kategori' => false,
            'status' => 'pratinjau',
        ]);
        $service->simpanPratinjau($job, $hasil);
        $service->mulai($job);
        $this->assertSame('menunggu', $job->refresh()->status);
        $this->jalankanPotongan($user, $job);

        $job->refresh();
        $this->assertSame('selesai', $job->status);
        $this->assertSame(28, $job->hasil_baru);
        $this->assertSame(28, Penduduk::count());
        $this->assertSame(10, Keluarga::count());
        $this->assertSame(10, Keluarga::whereNotNull('kepala_keluarga_id')->count());
        $this->assertSame(3, Dusun::count());
        Storage::disk('privat')->assertMissing('import/dummy.xlsx');
    }

    public function test_batal_saat_berjalan_aman_dan_berkas_dibersihkan(): void
    {
        $this->withoutVite();
        $this->wilayah();
        Storage::fake('privat');
        config(['import_penduduk.ukuran_potongan' => 1]);
        $operator = User::factory()->operatorDenganIzin(['penduduk.import'])->create();
        $path = $this->buatBerkas([
            $this->baris(),
            $this->baris(['NIK' => '3201014102850002', 'Hubungan Keluarga' => 'Istri']),
        ]);
        $this->actingAs($operator)->post('/admin/penduduk/import', [
            'berkas' => new UploadedFile($path, 'penduduk.xlsx', null, null, true),
            'mode_duplikat' => 'lewati',
        ]);
        $job = ImportJob::sole();
        $pathJob = $job->path;
        $this->actingAs($operator)->post("/admin/penduduk/import/{$job->id}/jalankan");
        $this->actingAs($operator)->post("/admin/penduduk/import/{$job->id}/potongan/0");
        $this->assertSame('berjalan', $job->refresh()->status);
        $this->assertSame(1, Penduduk::count());

        $this->actingAs($operator)->delete("/admin/penduduk/import/{$job->id}")
            ->assertRedirect('/admin/penduduk/import');
        $this->assertSame('dibatalkan', $job->refresh()->status);
        Storage::disk('privat')->assertMissing($pathJob);

        // Potongan berikutnya tidak menghidupkan import yang dibatalkan.
        $this->actingAs($operator)->post("/admin/penduduk/import/{$job->id}/potongan/1");
        $this->assertSame('dibatalkan', $job->refresh()->status);
        $this->assertSame(1, Penduduk::count());
        $this->assertSame(1, $job->hasil_baru);
    }

    public function test_zip_bomb_dan_baris_sparse_jauh_ditolak(): void
    {
        $this->wilayah();
        $service = app(ImportPendudukService::class);

        // Entri sangat besar setelah dekompresi walau berkas kecil.
        $bomb = tempnam(sys_get_temp_dir(), 'bomb-').'.xlsx';
        $this->berkasSementara[] = $bomb;
        $zip = new \ZipArchive;
        $zip->open($bomb, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<Types/>');
        $zip->addFromString('xl/workbook.xml', '<workbook/>');
        $zip->addFromString('xl/sharedStrings.xml', str_repeat('A', 40 * 1024 * 1024));
        $zip->close();
        try {
            $service->pratinjau($bomb);
            $this->fail('Zip bomb seharusnya ditolak.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('terlalu besar', $e->getMessage());
        }

        // Baris data sparse jauh di luar batas ditolak, bukan dimuat.
        $path = $this->buatBerkas([$this->baris()]);
        $zip = new \ZipArchive;
        $zip->open($path);
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $xml = str_replace('r="2"', 'r="100000"', $xml);
        $zip->addFromString('xl/worksheets/sheet1.xml', $xml);
        $zip->close();
        $hasil = $service->pratinjau($path);
        $this->assertGreaterThan(0, $hasil->gagal);
        $this->assertStringContainsString(
            'terlalu jauh', implode(' ', array_column($hasil->kesalahan, 'pesan')),
        );
    }

    public function test_timpa_kolom_kosong_tidak_mengubah_data_lama_dan_ada_peringatan(): void
    {
        $this->withoutVite();
        $this->wilayah();
        Storage::fake('privat');
        $lama = Penduduk::factory()->create([
            'nik' => '3201010101800001',
            'alamat' => 'Alamat Lama',
            'telepon' => '089999999999',
            'nama_ayah' => 'Ayah Lama',
            'golongan_darah_id' => KategoriReferensi::ambil('golongan_darah', 'B')->id,
            'punya_ktp' => true,
        ]);
        $operator = User::factory()->operatorDenganIzin(['penduduk.import'])->create();
        $path = $this->buatBerkas([$this->baris([
            'Nama' => 'Budi Baru', 'Alamat' => '', 'Telepon' => '',
            'Nama Ayah' => '', 'Golongan Darah' => '', 'Punya KTP' => '',
            'Nomor KK' => '',
        ])]);

        $hasil = app(ImportPendudukService::class)
            ->pratinjau($path, ['mode_duplikat' => 'timpa']);
        $this->assertSame(1, $hasil->perbarui);
        $this->assertStringContainsString(
            'kosong', implode(' ', $hasil->peringatan),
        );

        $this->actingAs($operator)->post('/admin/penduduk/import', [
            'berkas' => new UploadedFile($path, 'penduduk.xlsx', null, null, true),
            'mode_duplikat' => 'timpa',
        ]);
        $job = ImportJob::sole();
        $this->actingAs($operator)->post("/admin/penduduk/import/{$job->id}/jalankan");
        $this->jalankanPotongan($operator, $job);

        $lama->refresh();
        $this->assertSame('Budi Baru', $lama->nama);
        $this->assertSame('Alamat Lama', $lama->alamat);
        $this->assertSame('089999999999', $lama->telepon);
        $this->assertSame('Ayah Lama', $lama->nama_ayah);
        $this->assertTrue($lama->punya_ktp);
        $this->assertSame(
            KategoriReferensi::ambil('golongan_darah', 'B')->id,
            $lama->golongan_darah_id,
        );
    }

    public function test_peringatan_nonaktif_dan_kepala_lama_diganti_lalu_diturunkan(): void
    {
        $this->withoutVite();
        $this->wilayah();
        Storage::fake('privat');
        $keluarga = Keluarga::factory()->create(['nomor_kk' => '3201010101809001']);
        $kepalaLama = Penduduk::factory()->create([
            'nik' => '3201010101800009', 'keluarga_id' => $keluarga->id,
            'hubungan_keluarga_id' => KategoriReferensi::ambil('hubungan_keluarga', 'Kepala Keluarga')->id,
        ]);
        $keluarga->update(['kepala_keluarga_id' => $kepalaLama->id]);
        $nonaktif = Penduduk::factory()->create([
            'nik' => '3201014102850002', 'status_aktif' => 'meninggal',
        ]);
        $operator = User::factory()->operatorDenganIzin(['penduduk.import'])->create();
        $path = $this->buatBerkas([
            $this->baris(),
            $this->baris([
                'NIK' => '3201014102850002', 'Nama' => 'Sari',
                'Hubungan Keluarga' => 'Istri',
            ]),
        ]);

        $hasil = app(ImportPendudukService::class)
            ->pratinjau($path, ['mode_duplikat' => 'timpa']);
        $peringatan = implode(' ', $hasil->peringatan);
        $this->assertStringContainsString('tidak aktif', $peringatan);
        $this->assertStringContainsString('Kepala', $peringatan);
        $this->assertStringNotContainsString('3201010101809001', $peringatan);

        $this->actingAs($operator)->post('/admin/penduduk/import', [
            'berkas' => new UploadedFile($path, 'penduduk.xlsx', null, null, true),
            'mode_duplikat' => 'timpa',
        ]);
        $job = ImportJob::sole();
        $this->actingAs($operator)->post("/admin/penduduk/import/{$job->id}/jalankan");
        $this->jalankanPotongan($operator, $job);

        $kepalaBaru = Penduduk::where('nik', '3201010101800001')->sole();
        $this->assertSame($kepalaBaru->id, $keluarga->refresh()->kepala_keluarga_id);
        $this->assertSame(
            KategoriReferensi::ambil('hubungan_keluarga', 'Famili Lain')->id,
            $kepalaLama->refresh()->hubungan_keluarga_id,
        );
        $this->assertSame('meninggal', $nonaktif->refresh()->status_aktif);
    }

    public function test_pratinjau_kedaluwarsa_dibersihkan_dan_pesan_gagal_generik(): void
    {
        $this->withoutVite();
        Storage::fake('privat');
        $operator = User::factory()->operatorDenganIzin(['penduduk.import'])->create();
        Storage::disk('privat')->put('import/lama.xlsx', 'isi');
        $job = ImportJob::create([
            'user_id' => $operator->id, 'nama_berkas' => 'lama.xlsx',
            'path' => 'import/lama.xlsx', 'mode_duplikat' => 'lewati',
            'status' => 'pratinjau',
        ]);
        $job->forceFill(['created_at' => now()->subDays(2)])->saveQuietly();

        $this->actingAs($operator)->get('/admin/penduduk/import')->assertOk();
        $this->assertSame('kedaluwarsa', $job->refresh()->status);
        Storage::disk('privat')->assertMissing('import/lama.xlsx');

        app(ImportPendudukService::class)->tandaiGagal(
            $job, 'SQLSTATE rahasia NIK 3201010101800001 meledak',
        );
        // Job kedaluwarsa tidak ditimpa; buat job berjalan untuk pesan generik.
        $job2 = ImportJob::create([
            'user_id' => $operator->id, 'nama_berkas' => 'x.xlsx',
            'mode_duplikat' => 'lewati', 'status' => 'berjalan',
        ]);
        app(ImportPendudukService::class)->tandaiGagal(
            $job2, 'SQLSTATE rahasia NIK 3201010101800001 meledak',
        );
        $this->assertSame('gagal', $job2->refresh()->status);
        $this->assertStringNotContainsString('3201010101800001', $job2->pesan_gagal);
        $this->assertStringNotContainsString('SQLSTATE', $job2->pesan_gagal);
    }

    public function test_potongan_lompat_ditolak_tanpa_efek_dan_ulang_idempoten(): void
    {
        $this->withoutVite();
        $this->wilayah();
        Storage::fake('privat');
        config(['import_penduduk.ukuran_potongan' => 1]);
        $operator = User::factory()->operatorDenganIzin(['penduduk.import'])->create();
        $path = $this->buatBerkas([
            $this->baris(),
            $this->baris(['NIK' => '3201014102850002', 'Hubungan Keluarga' => 'Istri']),
        ]);
        $this->actingAs($operator)->post('/admin/penduduk/import', [
            'berkas' => new UploadedFile($path, 'penduduk.xlsx', null, null, true),
            'mode_duplikat' => 'lewati',
        ]);
        $job = ImportJob::sole();
        $pathJob = $job->path;
        $this->actingAs($operator)->post("/admin/penduduk/import/{$job->id}/jalankan");

        // Indeks terakhir duluan ditolak jelas, tanpa efek apa pun.
        $this->actingAs($operator)->postJson("/admin/penduduk/import/{$job->id}/potongan/1")
            ->assertStatus(422)->assertJsonStructure(['status', 'pesan']);
        $job->refresh();
        $this->assertSame('menunggu', $job->status);
        $this->assertSame(0, $job->hasil_baru);
        $this->assertSame([], $job->potongan_selesai ?? []);
        $this->assertSame(0, Penduduk::count());
        Storage::disk('privat')->assertExists($pathJob);

        // Urutan benar berjalan, ulang indeks selesai idempoten.
        $this->actingAs($operator)->postJson("/admin/penduduk/import/{$job->id}/potongan/0")
            ->assertOk();
        $this->actingAs($operator)->postJson("/admin/penduduk/import/{$job->id}/potongan/0")
            ->assertOk();
        $this->assertSame(1, $job->refresh()->hasil_baru);
        $this->assertSame(1, Penduduk::count());

        $this->actingAs($operator)->postJson("/admin/penduduk/import/{$job->id}/potongan/1")
            ->assertOk()->assertJsonPath('selesai', true);
        $this->assertSame('selesai', $job->refresh()->status);
        $this->assertSame(2, $job->hasil_baru);
        Storage::disk('privat')->assertMissing($pathJob);
    }

    public function test_pratinjau_keluarga_baru_tidak_menghitung_kk_yang_dilewati(): void
    {
        $this->wilayah();
        Penduduk::factory()->create(['nik' => '3201010101800001']);
        $berkas = $this->buatBerkas([$this->baris()]);

        $hasil = app(ImportPendudukService::class)
            ->pratinjau($berkas, ['mode_duplikat' => 'lewati']);

        $this->assertSame(1, $hasil->dilewati);
        $this->assertSame(0, $hasil->keluargaBaru);
    }

    public function test_template_dibangkitkan_dengan_kolom_contoh_dan_petunjuk(): void
    {
        $operator = User::factory()->operatorDenganIzin(['penduduk.import'])->create();

        $respons = $this->actingAs($operator)->get('/admin/penduduk/import/template');

        $respons->assertOk();
        $respons->assertDownload('template-penduduk.xlsx');
        $isi = $respons->getFile()->getPathname();
        $reader = new Reader;
        $reader->open($isi);
        $lembar = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $baris = [];
            foreach ($sheet->getRowIterator() as $row) {
                $baris[] = array_map(fn ($cell): string => (string) $cell->getValue(), $row->getCells());
            }
            $lembar[$sheet->getName()] = $baris;
        }
        $reader->close();

        $this->assertSame('NIK', $lembar['Penduduk'][0][0]);
        $this->assertArrayHasKey('Petunjuk', $lembar);
        $petunjuk = implode(' ', array_map(fn (array $b): string => implode(' ', $b), $lembar['Petunjuk']));
        $this->assertStringContainsString('Teks', $petunjuk);
        $this->assertStringContainsString('CONTOH', $petunjuk);
        // Template hanya dari endpoint, tidak ada salinan publik duplikat.
        $this->assertFileDoesNotExist(public_path('templates/template-penduduk.xlsx'));
    }
}
