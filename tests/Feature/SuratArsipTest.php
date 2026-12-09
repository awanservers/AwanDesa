<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\JenisSurat;
use App\Models\Penduduk;
use App\Models\Surat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Arsip layanan surat (fase 2 Task 8): daftar cari/filter, detail
 * snapshot, pembatalan beralasan, ekspor CSV aman tanpa NIK.
 */
class SuratArsipTest extends TestCase
{
    use RefreshDatabase;

    private User $operator;

    private int $urutan = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-09 10:00:00');
        $this->operator = User::factory()->operatorDenganIzin([
            'surat.lihat', 'surat.tambah', 'surat.ubah', 'surat.ekspor',
        ])->create(['name' => 'Operator Penerbit']);
    }

    /**
     * Buat surat arsip langsung dengan snapshot terkendali.
     *
     * @param  array<string, mixed>  $atribut
     */
    private function buatSurat(array $atribut = []): Surat
    {
        $this->urutan++;
        $jenis = $atribut['jenis'] ?? JenisSurat::query()
            ->where('kunci_baku', 'domisili')->firstOrFail();
        $nama = $atribut['nama'] ?? 'Siti Warga';
        $nik = $atribut['nik'] ?? '3201014912000001';
        $nomor = $atribut['nomor_lengkap']
            ?? sprintf('470/%03d/Ds-SukaMaju/XII/2026', $this->urutan);
        $keperluan = $atribut['keperluan'] ?? 'mengurus KTP';
        $tanggal = $atribut['tanggal'] ?? '2026-12-09';
        $manual = $atribut['sumber_manual'] ?? false;

        return Surat::create([
            'jenis_surat_id' => $jenis->id,
            'penduduk_id' => $atribut['penduduk_id'] ?? null,
            'sumber_manual' => $manual,
            'isian_manual' => $manual ? ['nama' => $nama, 'nik' => $nik] : null,
            'nomor_urut' => $atribut['nomor_urut'] ?? $this->urutan,
            'tahun' => 2026,
            'nomor_lengkap' => $nomor,
            'keperluan' => $keperluan,
            'isian_tambahan' => $atribut['isian_tambahan'] ?? [],
            'snapshot' => [
                'kop' => [
                    'nama_desa' => 'Suka Maju',
                    'kecamatan' => 'Cibinong',
                    'kabupaten' => 'Bogor',
                    'provinsi' => 'Jawa Barat',
                    'alamat' => 'Jl. Raya Desa No. 1',
                    'telepon' => '0251-000000',
                    'email' => 'desa@example.id',
                    'website' => null,
                    'kode_pos' => '16911',
                    'logo_path' => null,
                ],
                'jenis' => [
                    'id' => $jenis->id,
                    'kunci_baku' => $jenis->kunci_baku,
                    'nama' => $atribut['jenis_nama'] ?? $jenis->nama,
                    'kode_klasifikasi' => $jenis->kode_klasifikasi,
                ],
                'nomor_lengkap' => $nomor,
                'nomor_urut' => $atribut['nomor_urut'] ?? $this->urutan,
                'tahun' => 2026,
                'tanggal_surat' => $tanggal,
                'keperluan' => $keperluan,
                'template_redaksi' => 'Redaksi {{nama}}',
                'isi_html' => "<p>Yang bertanda tangan menerangkan {$nama} "
                    ."dengan NIK {$nik} berdomisili di desa ini.</p>",
                'warga' => [
                    'sumber_manual' => $manual,
                    'penduduk_id' => $atribut['penduduk_id'] ?? null,
                    'nama' => $nama,
                    'nik' => $nik,
                    'tempat_lahir' => 'Bogor',
                    'tanggal_lahir' => '2000-12-10',
                    'alamat' => 'Jl. Kenanga No. 2',
                ],
                'isian_tambahan' => $atribut['isian_tambahan'] ?? [],
                'penandatangan' => [
                    'nama' => 'Kepala Saat Terbit',
                    'jabatan' => 'Kepala Desa',
                    'keterangan' => null,
                    'mode' => 'kepala',
                ],
            ],
            'kode_verifikasi' => 'kode-rahasia-'.$this->urutan,
            'status' => $atribut['status'] ?? Surat::STATUS_TERBIT,
            'alasan_batal' => $atribut['alasan_batal'] ?? null,
            'penerbit_id' => $atribut['penerbit_id'] ?? $this->operator->id,
            'penandatangan' => [
                'nama' => 'Kepala Saat Terbit',
                'jabatan' => 'Kepala Desa',
                'keterangan' => null,
            ],
            'diterbitkan_pada' => $atribut['diterbitkan_pada']
                ?? $tanggal.' 10:00:00',
            'dibatalkan_pada' => ($atribut['status'] ?? null)
                === Surat::STATUS_DIBATALKAN ? $tanggal.' 11:00:00' : null,
        ]);
    }

    public function test_arsip_tampil_terbaru_dulu_tanpa_nik(): void
    {
        $this->withoutVite();
        $lama = $this->buatSurat(['tanggal' => '2026-12-01']);
        $baru = $this->buatSurat([
            'nama' => 'Budi Manual', 'sumber_manual' => true,
            'nik' => '3201010101900002',
        ]);

        $this->actingAs($this->operator)->get('/admin/surat')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Surat/Index')
                ->where('surat.total', 2)
                ->where('surat.data.0.id', $baru->id)
                ->where('surat.data.0.nama_warga', 'Budi Manual')
                ->where('surat.data.0.sumber_manual', true)
                ->where('surat.data.0.penerbit_nama', 'Operator Penerbit')
                ->where('surat.data.0.status', 'terbit')
                ->where('surat.data.1.id', $lama->id)
                ->missing('surat.data.0.nik')
                ->missing('surat.data.0.snapshot')
                ->missing('surat.data.0.kode_verifikasi')
                ->where('izin.tambah', true)
                ->where('izin.ubah', true)
                ->where('izin.ekspor', true)
                ->has('jenis')
            );
    }

    /**
     * Regresi v0.2.4: arsip selalu terbaru di atas. Surat bertanggal
     * lebih baru tetap di atas walau disisipkan lebih dulu (id lebih
     * kecil), dan surat pada waktu terbit yang sama diurutkan id
     * turun agar yang terakhir diterbitkan tampil pertama.
     */
    public function test_arsip_urut_turun_tanggal_lalu_id(): void
    {
        $this->withoutVite();
        $terbaru = $this->buatSurat([
            'nama' => 'Paling Baru',
            'diterbitkan_pada' => '2026-12-09 10:00:00',
        ]);
        $seriAwal = $this->buatSurat([
            'nama' => 'Seri Awal',
            'diterbitkan_pada' => '2026-12-08 10:00:00',
        ]);
        $seriAkhir = $this->buatSurat([
            'nama' => 'Seri Akhir',
            'diterbitkan_pada' => '2026-12-08 10:00:00',
        ]);
        $terlama = $this->buatSurat([
            'nama' => 'Paling Lama',
            'diterbitkan_pada' => '2026-12-01 10:00:00',
        ]);

        $this->actingAs($this->operator)->get('/admin/surat')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('surat.total', 4)
                ->where('surat.data.0.id', $terbaru->id)
                ->where('surat.data.1.id', $seriAkhir->id)
                ->where('surat.data.2.id', $seriAwal->id)
                ->where('surat.data.3.id', $terlama->id));
    }

    public function test_pencarian_nomor_dan_nama_termasuk_manual(): void
    {
        $this->withoutVite();
        $siti = $this->buatSurat();
        $budi = $this->buatSurat([
            'nama' => 'Budi Manual', 'sumber_manual' => true,
            'nik' => '3201010101900002',
        ]);

        // Nama sebagian, tidak peka huruf besar/kecil.
        $this->actingAs($this->operator)->get('/admin/surat?q=budi')
            ->assertInertia(fn (Assert $page) => $page
                ->where('surat.total', 1)
                ->where('surat.data.0.id', $budi->id));

        // Nomor sebagian.
        $this->actingAs($this->operator)
            ->get('/admin/surat?q='.urlencode('470/001'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('surat.total', 1)
                ->where('surat.data.0.id', $siti->id));

        // NIK penuh bukan kunci pencarian: arsip tidak menjadi
        // oracle untuk menebak NIK warga.
        $this->actingAs($this->operator)->get('/admin/surat?q=3201014912000001')
            ->assertInertia(fn (Assert $page) => $page
                ->where('surat.total', 0));
    }

    public function test_filter_jenis_status_dan_rentang_tanggal(): void
    {
        $this->withoutVite();
        $usaha = JenisSurat::query()->where('kunci_baku', 'usaha')
            ->firstOrFail();
        $this->buatSurat(['tanggal' => '2026-11-20']);
        $target = $this->buatSurat([
            'jenis' => $usaha, 'nama' => 'Pengusaha Desa',
            'status' => Surat::STATUS_DIBATALKAN,
            'alasan_batal' => 'Salah nama usaha',
            'tanggal' => '2026-12-05',
        ]);
        $this->buatSurat(['nama' => 'Warga Lain', 'tanggal' => '2026-12-09']);

        $this->actingAs($this->operator)->get(
            "/admin/surat?jenis_surat_id={$usaha->id}&status=dibatalkan"
            .'&dari=2026-12-01&sampai=2026-12-31',
        )->assertInertia(fn (Assert $page) => $page
            ->where('surat.total', 1)
            ->where('surat.data.0.id', $target->id)
            ->where('filter.jenis_surat_id', (string) $usaha->id)
            ->where('filter.status', 'dibatalkan'));

        // Rentang terbalik ditukar, bukan menghasilkan daftar kosong
        // yang membingungkan.
        $this->actingAs($this->operator)
            ->get('/admin/surat?dari=2026-12-31&sampai=2026-12-01')
            ->assertInertia(fn (Assert $page) => $page
                ->where('surat.total', 2)
                ->where('filter.dari', '2026-12-01')
                ->where('filter.sampai', '2026-12-31'));

        // Tanggal dan status tidak sah diabaikan, bukan error.
        $this->actingAs($this->operator)
            ->get('/admin/surat?dari=bukan-tanggal&status=ngawur&jenis_surat_id=abc')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('surat.total', 3)
                ->where('filter.dari', '')
                ->where('filter.status', '')
                ->where('filter.jenis_surat_id', ''));
    }

    public function test_filter_arsip_dan_tanggal_terbit_zona_jakarta(): void
    {
        $this->withoutVite();
        // 9 Des 17.30 UTC = 10 Des 00.30 WIB: masuk filter tanggal
        // 10 Desember Jakarta, bukan 9 Desember.
        $surat = $this->buatSurat([
            'tanggal' => '2026-12-10',
            'diterbitkan_pada' => '2026-12-09 17:30:00',
        ]);

        $this->actingAs($this->operator)
            ->get('/admin/surat?dari=2026-12-10&sampai=2026-12-10')
            ->assertInertia(fn (Assert $page) => $page
                ->where('surat.total', 1)
                ->where('surat.data.0.id', $surat->id)
                ->where('surat.data.0.tanggal_terbit', '2026-12-10'));

        $this->actingAs($this->operator)
            ->get('/admin/surat?dari=2026-12-09&sampai=2026-12-09')
            ->assertInertia(fn (Assert $page) => $page
                ->where('surat.total', 0));
    }

    public function test_arsip_dan_detail_wajib_surat_lihat(): void
    {
        $surat = $this->buatSurat();
        $tanpaLihat = User::factory()->operatorDenganIzin([
            'surat.tambah', 'surat.ubah', 'surat.ekspor',
        ])->create();

        $this->actingAs($tanpaLihat)->get('/admin/surat')->assertForbidden();
        $this->actingAs($tanpaLihat)->get("/admin/surat/{$surat->id}")
            ->assertForbidden();
        auth()->logout();
        $this->get('/admin/surat')->assertRedirect('/login');
    }

    public function test_detail_snapshot_utuh_tanpa_data_warga_mentah(): void
    {
        $this->withoutVite();
        $penduduk = Penduduk::factory()->create([
            'nik' => '3201014912000001', 'nama' => 'Siti Warga',
        ]);
        $usaha = JenisSurat::query()->where('kunci_baku', 'usaha')
            ->firstOrFail();
        $surat = $this->buatSurat([
            'jenis' => $usaha, 'penduduk_id' => $penduduk->id,
            'isian_tambahan' => ['nama_usaha' => 'Warung Siti'],
        ]);

        // Data hidup berubah sesudah terbit; detail tetap snapshot.
        $penduduk->update(['nama' => 'Nama Berubah Total']);
        $usaha->update(['nama' => 'Nama Jenis Baru']);

        $this->actingAs($this->operator)->get("/admin/surat/{$surat->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Surat/Detail')
                ->where('surat.nomor_lengkap', $surat->nomor_lengkap)
                ->where('surat.jenis_nama', 'Surat Keterangan Usaha')
                ->where('surat.nama_warga', 'Siti Warga')
                ->where('surat.keperluan', 'mengurus KTP')
                ->where('surat.kop.nama_desa', 'Suka Maju')
                ->where('surat.penandatangan.nama', 'Kepala Saat Terbit')
                ->where('surat.penerbit_nama', 'Operator Penerbit')
                ->where('surat.isian_tambahan.0.label', 'Nama usaha')
                ->where('surat.isian_tambahan.0.nilai', 'Warung Siti')
                ->where(
                    'surat.isi_html',
                    fn (string $isi): bool => str_contains($isi, 'Siti Warga')
                        && str_contains($isi, '3201014912000001'),
                )
                // Isi surat utuh memang memuat NIK sesuai redaksi,
                // tetapi data warga mentah tidak dikirim terpisah.
                ->missing('surat.warga')
                ->missing('surat.nik')
                ->missing('surat.snapshot')
                ->missing('surat.template_redaksi')
                ->where('izin.ubah', true)
            );

        $this->actingAs($this->operator)->get('/admin/surat/999999')
            ->assertNotFound();
    }

    public function test_batal_beralasan_tercatat_dan_nomor_tidak_berubah(): void
    {
        $surat = $this->buatSurat();

        $this->actingAs($this->operator)
            ->post("/admin/surat/{$surat->id}/batal", [
                'alasan_batal' => 'Salah ketik nama warga',
            ])
            ->assertRedirect("/admin/surat/{$surat->id}")
            ->assertSessionHas('status');

        $surat->refresh();
        $this->assertSame(Surat::STATUS_DIBATALKAN, $surat->status);
        $this->assertSame('Salah ketik nama warga', $surat->alasan_batal);
        $this->assertNotNull($surat->dibatalkan_pada);
        $this->assertTrue(AuditLog::query()
            ->where('aksi', 'surat_dibatalkan')
            ->where('model_id', $surat->id)->exists());
    }

    public function test_batal_tanpa_alasan_atau_izin_ditolak(): void
    {
        $surat = $this->buatSurat();

        $this->actingAs($this->operator)
            ->post("/admin/surat/{$surat->id}/batal", ['alasan_batal' => '   '])
            ->assertSessionHasErrors('alasan_batal');
        $this->actingAs($this->operator)
            ->post("/admin/surat/{$surat->id}/batal", [])
            ->assertSessionHasErrors('alasan_batal');
        $this->assertSame(Surat::STATUS_TERBIT, $surat->fresh()->status);

        $tanpaUbah = User::factory()->operatorDenganIzin([
            'surat.lihat', 'surat.tambah', 'surat.ekspor',
        ])->create();
        $this->actingAs($tanpaUbah)
            ->post("/admin/surat/{$surat->id}/batal", [
                'alasan_batal' => 'Mencoba membatalkan',
            ])
            ->assertForbidden();
        $this->assertSame(Surat::STATUS_TERBIT, $surat->fresh()->status);
    }

    public function test_batal_surat_yang_sudah_dibatalkan_ditolak(): void
    {
        $surat = $this->buatSurat([
            'status' => Surat::STATUS_DIBATALKAN,
            'alasan_batal' => 'Alasan pertama',
        ]);

        $this->actingAs($this->operator)
            ->post("/admin/surat/{$surat->id}/batal", [
                'alasan_batal' => 'Alasan kedua',
            ])
            ->assertSessionHasErrors('surat');

        $this->assertSame('Alasan pertama', $surat->fresh()->alasan_batal);
    }

    public function test_ekspor_wajib_izin_surat_ekspor_di_endpoint_langsung(): void
    {
        $this->buatSurat();
        $tanpaEkspor = User::factory()->operatorDenganIzin([
            'surat.lihat', 'surat.tambah', 'surat.ubah',
        ])->create();

        $this->actingAs($tanpaEkspor)->get('/admin/surat/ekspor')
            ->assertForbidden();
        $this->assertFalse(AuditLog::query()
            ->where('aksi', 'surat_diekspor')->exists());
    }

    public function test_ekspor_csv_aman_tanpa_nik_dan_terfilter(): void
    {
        $penerbitJahat = User::factory()->operatorDenganIzin([])
            ->create(['name' => ' =Operator Jahat']);
        $this->buatSurat([
            'nama' => '=SUM(A1:A2)',
            'jenis_nama' => '-Jenis Jahat',
            'keperluan' => '+2+2',
            'status' => Surat::STATUS_DIBATALKAN,
            'alasan_batal' => '@SUM(A1:A2)',
            'penerbit_id' => $penerbitJahat->id,
        ]);
        $this->buatSurat(['nama' => 'Tidak Ikut Ekspor']);

        $respons = $this->actingAs($this->operator)
            ->get('/admin/surat/ekspor?status=dibatalkan')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $csv = $respons->streamedContent();
        $this->assertStringContainsString('Nomor Surat', $csv);
        $this->assertStringContainsString('Nama Warga', $csv);
        // Sel diawali = + - @ (termasuk sesudah spasi) diamankan
        // dengan awalan petik agar tidak jadi rumus spreadsheet.
        $this->assertStringContainsString("'=SUM(A1:A2)", $csv);
        $this->assertStringContainsString("'-Jenis Jahat", $csv);
        $this->assertStringContainsString("'+2+2", $csv);
        $this->assertStringContainsString("'@SUM(A1:A2)", $csv);
        $this->assertStringContainsString("'=Operator Jahat", $csv);
        $this->assertStringNotContainsString('Tidak Ikut Ekspor', $csv);
        // Tanpa NIK dan tanpa kode verifikasi.
        $this->assertStringNotContainsString('3201014912000001', $csv);
        $this->assertStringNotContainsString('kode-rahasia', $csv);

        $audit = AuditLog::query()->where('aksi', 'surat_diekspor')
            ->firstOrFail();
        $this->assertSame(1, $audit->perubahan['jumlah_baris'][1]);
        $this->assertSame(
            'dibatalkan', $audit->perubahan['filter'][1]['status'],
        );
    }

    public function test_ekspor_csv_tidak_bisa_dibobol_kutip_dan_koma(): void
    {
        // Payload klasik breakout CSV: bila fputcsv meng-escape
        // kutip dengan backslash, spreadsheet yang tidak mengenal
        // escape itu membaca =2+2 sebagai sel rumus tersendiri.
        $payload = 'x\\",=2+2,\\"y';
        $this->buatSurat(['keperluan' => $payload]);

        $csv = $this->actingAs($this->operator)->get('/admin/surat/ekspor')
            ->assertOk()->streamedContent();

        // Kutip di dalam sel digandakan (RFC 4180), bukan di-escape
        // backslash, sehingga payload terbaca kembali persis
        // sebagai satu sel teks saat CSV diurai ulang di bawah.

        $baris = array_values(array_filter(
            array_map('trim', explode("\n", $csv)),
        ));
        $kepala = str_getcsv(ltrim($baris[0], "\xEF\xBB\xBF"), ',', '"', '');
        $data = str_getcsv($baris[1], ',', '"', '');
        $this->assertCount(count($kepala), $data);
        $this->assertSame($payload, $data[4]);
        foreach ($data as $sel) {
            $this->assertStringStartsNotWith('=', (string) $sel);
        }
    }

    public function test_batal_tanpa_surat_lihat_tidak_diarahkan_ke_403(): void
    {
        $surat = $this->buatSurat();
        $pengubahSaja = User::factory()->operatorDenganIzin(['surat.ubah'])
            ->create();

        // Detail arsip wajib surat.lihat; pengubah tanpa izin itu
        // diarahkan ke halaman yang dapat dibukanya, dengan flash
        // keberhasilan yang sama.
        $this->actingAs($pengubahSaja)
            ->post("/admin/surat/{$surat->id}/batal", [
                'alasan_batal' => 'Salah ketik nama warga',
            ])
            ->assertRedirect('/admin/surat/jenis')
            ->assertSessionHas('status');

        $this->assertSame(
            Surat::STATUS_DIBATALKAN, $surat->fresh()->status,
        );
    }

    public function test_audit_ekspor_tidak_menyimpan_digit_panjang_kata_cari(): void
    {
        $this->buatSurat();

        $this->actingAs($this->operator)
            ->get('/admin/surat/ekspor?q=3201014912000001')
            ->assertOk();

        $audit = AuditLog::query()->where('aksi', 'surat_diekspor')
            ->firstOrFail();
        $this->assertStringNotContainsString(
            '3201014912000001',
            json_encode($audit->perubahan),
        );
    }

    public function test_cetak_dari_arsip_bertanda_di_layar(): void
    {
        $this->withoutVite();
        $surat = $this->buatSurat();

        $this->actingAs($this->operator)
            ->get("/admin/surat/{$surat->id}/cetak?dari=arsip")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Surat/Cetak')
                ->where('dari_arsip', true));

        $this->actingAs($this->operator)
            ->get("/admin/surat/{$surat->id}/cetak")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('dari_arsip', false));
    }
}
