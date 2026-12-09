<?php

namespace Tests\Feature;

use App\Models\JenisSurat;
use App\Models\PengaturanDesa;
use App\Models\Surat;
use App\Models\User;
use App\Services\SuratService;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Regresi v0.2.1 Task 1: nomor urut berjalan per kode klasifikasi
 * per tahun (bukan per jenis), dan nomor lengkap dibekukan saat
 * terbit. Temuan audit v0.2.0: tiga jenis berkode 470 sama-sama
 * menerbitkan 470/001/... karena penghitungnya per jenis.
 */
class PenomoranSuratKodeTest extends TestCase
{
    use RefreshDatabase;

    private SuratService $service;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-09 10:00:00');
        $this->service = app(SuratService::class);
        $this->operator = User::factory()->operatorDenganIzin([
            'surat.lihat', 'surat.tambah', 'surat.ubah', 'surat.ekspor',
        ])->create();
        PengaturanDesa::factory()->terpasang()->create([
            'nama_desa' => 'Persemakmuran',
            'kode_desa_singkat' => 'Ds-Persemakmura',
            'pola_nomor_surat' => '{kode}/{nomor_urut}/{kode_desa}/{bulan_romawi}/{tahun}',
            'nama_kepala_desa' => 'Kepala Pengaturan',
        ]);
    }

    private function jenis(string $kunciBaku): JenisSurat
    {
        return JenisSurat::query()->where('kunci_baku', $kunciBaku)->firstOrFail();
    }

    /** @param array<string, mixed> $data */
    private function terbitkan(string $kunciBaku, array $data = []): Surat
    {
        return $this->service->terbitkan([
            'jenis_surat_id' => $this->jenis($kunciBaku)->id,
            'keperluan' => 'mengurus administrasi',
            'isian_manual' => ['nama' => 'Warga Uji'],
            ...$data,
        ], $this->operator);
    }

    public function test_dua_jenis_kode_sama_tidak_dobel_dan_kode_lain_mulai_sendiri(): void
    {
        // Domisili, SKTM, dan umum sama-sama berkode 470.
        $domisili = $this->terbitkan('domisili');
        $sktm = $this->terbitkan('sktm');
        $umum = $this->terbitkan('umum');
        // Usaha berkode 503: urutannya sendiri, mulai dari 1.
        $usaha = $this->terbitkan('usaha', [
            'isian_tambahan' => [
                'nama_usaha' => 'Warung Uji',
                'bidang_usaha' => 'Perdagangan',
                'alamat_usaha' => 'Jl. Uji No. 1',
            ],
        ]);

        $this->assertSame([1, 2, 3], [
            $domisili->nomor_urut, $sktm->nomor_urut, $umum->nomor_urut,
        ]);
        $this->assertSame('470/001/Ds-Persemakmura/XII/2026', $domisili->nomor_lengkap);
        $this->assertSame('470/002/Ds-Persemakmura/XII/2026', $sktm->nomor_lengkap);
        $this->assertSame('470/003/Ds-Persemakmura/XII/2026', $umum->nomor_lengkap);
        $this->assertSame(1, $usaha->nomor_urut);
        $this->assertSame('503/001/Ds-Persemakmura/XII/2026', $usaha->nomor_lengkap);
        $this->assertSame(
            4,
            Surat::query()->distinct()->count('nomor_lengkap'),
        );

        // Kode dan nomor lengkap dibekukan di baris surat saat terbit.
        foreach ([$domisili, $sktm, $umum] as $surat) {
            $this->assertSame('470', $surat->kode_klasifikasi);
            $this->assertSame($surat->nomor_lengkap, $surat->nomor_lengkap_beku);
            $this->assertSame($surat->nomor_lengkap, $surat->snapshot['nomor_lengkap']);
        }
        $this->assertSame('503', $usaha->kode_klasifikasi);

        // Satu baris penghitung per kode per tahun.
        $this->assertDatabaseCount('penghitung_nomor_surat', 2);
        $this->assertDatabaseHas('penghitung_nomor_surat', [
            'kode_klasifikasi' => '470', 'tahun' => 2026, 'nilai_terakhir' => 3,
        ]);
        $this->assertDatabaseHas('penghitung_nomor_surat', [
            'kode_klasifikasi' => '503', 'tahun' => 2026, 'nilai_terakhir' => 1,
        ]);
    }

    public function test_ubah_kode_jenis_dan_pola_tidak_mengubah_nomor_lama_di_semua_tampilan(): void
    {
        $this->withoutVite();
        $surat = $this->terbitkan('domisili');
        $beku = '470/001/Ds-Persemakmura/XII/2026';
        $this->assertSame($beku, $surat->nomor_lengkap_beku);

        // Admin mengubah kode jenis dan pola nomor sesudah terbit,
        // bahkan kolom nomor_lengkap lama ikut berubah: tampilan
        // wajib tetap memakai nomor beku, bukan render ulang.
        $this->jenis('domisili')->update(['kode_klasifikasi' => '471']);
        PengaturanDesa::current()->update([
            'pola_nomor_surat' => 'BARU/{kode}/{nomor_urut}/{tahun}',
        ]);
        DB::table('surat')->where('id', $surat->id)
            ->update(['nomor_lengkap' => '470/999/Ds-Persemakmura/XII/2026']);

        // Arsip daftar + pencarian nomor beku.
        $this->actingAs($this->operator)->get('/admin/surat')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Surat/Index')
                ->where('surat.data.0.nomor_lengkap', $beku));
        $this->actingAs($this->operator)->get('/admin/surat?q='.urlencode($beku))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('surat.total', 1));
        $this->actingAs($this->operator)->get('/admin/surat?q=999')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('surat.total', 0));

        // Detail dan cetak.
        $this->actingAs($this->operator)->get('/admin/surat/'.$surat->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Surat/Detail')
                ->where('surat.nomor_lengkap', $beku)
                ->where('surat.kode_klasifikasi', '470'));
        $this->actingAs($this->operator)->get('/admin/surat/'.$surat->id.'/cetak')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Surat/Cetak')
                ->where('nomor_lengkap', $beku));

        // Ekspor CSV arsip.
        $csv = $this->actingAs($this->operator)->get('/admin/surat/ekspor')
            ->assertOk()->streamedContent();
        $this->assertStringContainsString($beku, $csv);
        $this->assertStringNotContainsString('470/999', $csv);

        // Verifikasi publik.
        $this->get('/verifikasi/'.$surat->kode_verifikasi)
            ->assertOk()
            ->assertSee($beku)
            ->assertDontSee('470/999')
            ->assertDontSee('BARU/');

        // Penerbitan baru memakai kode/pola baru; penghitung 470
        // tetap lanjut untuk jenis berkode 470 lain.
        $baru = $this->terbitkan('domisili');
        $this->assertSame(1, $baru->nomor_urut);
        $this->assertSame('BARU/471/001/2026', $baru->nomor_lengkap);
        $umum = $this->terbitkan('umum');
        $this->assertSame(2, $umum->nomor_urut);
        $this->assertSame('BARU/470/002/2026', $umum->nomor_lengkap);
    }

    public function test_penghitung_satu_baris_per_kode_dan_penerbitan_bersamaan_tetap_unik(): void
    {
        // Baris penghitung unik per (kode, tahun): insert kedua
        // untuk kode yang sama ditolak basis data, sehingga pola
        // insertOrIgnore -> lockForUpdate dalam transaksi
        // penerbitan selalu mengunci baris yang sama walau dua
        // operator menerbitkan jenis berbeda berkode sama.
        DB::table('penghitung_nomor_surat')->insert([
            'kode_klasifikasi' => '470', 'tahun' => 2026,
            'nilai_terakhir' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        try {
            DB::table('penghitung_nomor_surat')->insert([
                'kode_klasifikasi' => '470', 'tahun' => 2026,
                'nilai_terakhir' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->fail('Penghitung ganda per kode+tahun harus ditolak.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        // Dua penerbitan jenis berkode sama dalam satu transaksi
        // luar (simulasi urut paksa seperti tes fase 2) memakai
        // penghitung yang sama dan tidak pernah dobel.
        [$satu, $dua] = DB::transaction(fn (): array => [
            $this->terbitkan('domisili'),
            $this->terbitkan('sktm'),
        ]);
        $this->assertSame([1, 2], [$satu->nomor_urut, $dua->nomor_urut]);
        $this->assertNotSame($satu->nomor_lengkap, $dua->nomor_lengkap);
        $this->assertDatabaseCount('penghitung_nomor_surat', 1);
    }

    public function test_migrasi_membekukan_data_lama_dan_menggabungkan_penghitung(): void
    {
        // Kembalikan skema ke bentuk v0.2.0 (penghitung per jenis,
        // tanpa kolom beku), isi data lama persis temuan audit,
        // lalu jalankan migrasi v0.2.1 di atasnya.
        Schema::table('surat', function (Blueprint $table): void {
            $table->dropIndex(['nomor_lengkap_beku']);
        });
        Schema::table('surat', function (Blueprint $table): void {
            $table->dropColumn(['nomor_lengkap_beku', 'kode_klasifikasi']);
            $table->unique(['jenis_surat_id', 'tahun', 'nomor_urut']);
        });
        Schema::drop('penghitung_nomor_surat');
        Schema::create('penghitung_nomor_surat', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('jenis_surat_id')->constrained('jenis_surat')->cascadeOnDelete();
            $table->unsignedInteger('tahun');
            $table->unsignedInteger('nilai_terakhir')->default(0);
            $table->timestamps();
            $table->unique(['jenis_surat_id', 'tahun']);
        });

        $nomorSama = '470/001/Ds-Persemakmura/XII/2026';
        foreach (['domisili', 'sktm', 'umum'] as $i => $kunci) {
            $jenis = $this->jenis($kunci);
            $this->suratLama($jenis, 1, $nomorSama, '470', str_repeat((string) ($i + 1), 32));
            DB::table('penghitung_nomor_surat')->insert([
                'jenis_surat_id' => $jenis->id, 'tahun' => 2026,
                'nilai_terakhir' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        // Surat lama yang kodenya saat terbit 471, jenisnya kini
        // berkode 503: penghitung 471 wajib ikut terbawa agar
        // urutan 471 tidak dipakai ulang dari awal.
        $usaha = $this->jenis('usaha');
        $this->suratLama($usaha, 7, '471/007/Ds-Persemakmura/XII/2026', '471', str_repeat('9', 32));
        DB::table('penghitung_nomor_surat')->insert([
            'jenis_surat_id' => $usaha->id, 'tahun' => 2026,
            'nilai_terakhir' => 7,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $migrasi = require database_path(
            'migrations/2026_12_09_210000_penomoran_surat_per_kode_klasifikasi.php',
        );
        $migrasi->up();

        // Data lama dibekukan apa adanya, tidak di-renumber:
        // tiga nomor identik warisan v0.2.0 tetap seperti semula.
        $this->assertSame(3, Surat::query()
            ->where('nomor_lengkap_beku', $nomorSama)->count());
        $this->assertSame(3, Surat::query()
            ->where('nomor_lengkap', $nomorSama)
            ->where('kode_klasifikasi', '470')->count());
        $lama471 = Surat::query()
            ->where('nomor_lengkap', '471/007/Ds-Persemakmura/XII/2026')
            ->firstOrFail();
        $this->assertSame('471/007/Ds-Persemakmura/XII/2026', $lama471->nomor_lengkap_beku);
        $this->assertSame('471', $lama471->kode_klasifikasi);

        // Penghitung tergabung per kode: 470 lanjut dari 1,
        // 471 terbawa dari snapshot, 503 dari penghitung jenis
        // usaha saat ini.
        $this->assertDatabaseHas('penghitung_nomor_surat', [
            'kode_klasifikasi' => '470', 'tahun' => 2026, 'nilai_terakhir' => 1,
        ]);
        $this->assertDatabaseHas('penghitung_nomor_surat', [
            'kode_klasifikasi' => '471', 'tahun' => 2026, 'nilai_terakhir' => 7,
        ]);
        $this->assertDatabaseHas('penghitung_nomor_surat', [
            'kode_klasifikasi' => '503', 'tahun' => 2026, 'nilai_terakhir' => 7,
        ]);

        // Surat baru berkode 470 tidak lagi menabrak nomor lama.
        $baru = $this->terbitkan('umum');
        $this->assertSame(2, $baru->nomor_urut);
        $this->assertSame('470/002/Ds-Persemakmura/XII/2026', $baru->nomor_lengkap);
    }

    public function test_migrasi_menyediakan_index_fk_dan_idempoten_saat_diulang(): void
    {
        // Regresi v0.2.2: di MySQL/MariaDB unik komposit lama
        // adalah satu-satunya index penopang FK jenis_surat_id,
        // jadi migrasi wajib membuat index biasa pengganti sebelum
        // melepas unik itu (galat 1553 bila tidak). SQLite tidak
        // menegakkan aturan tersebut, jadi yang dapat diasersi di
        // sini adalah keberadaan index pengganti dan tidak adanya
        // unik lama sesudah migrasi berjalan.
        $this->assertTrue(
            Schema::hasIndex('surat', 'surat_jenis_surat_id_index'),
            'Index biasa penopang FK jenis_surat_id harus ada.',
        );
        $this->assertTrue(Schema::hasIndex('surat', ['jenis_surat_id']));
        $this->assertFalse(
            Schema::hasIndex('surat', ['jenis_surat_id', 'tahun', 'nomor_urut']),
        );

        // Keadaan setengah jalan persis situs yang update v0.2.1-nya
        // gagal di MySQL: kolom beku sudah terbuat, unik lama masih
        // ada, index pengganti belum ada. Di SQLite unik lama dapat
        // dipasang lagi dan index pengganti dilepas untuk meniru
        // keadaan itu; migrasi yang diulang harus menyelesaikannya.
        Schema::table('surat', function (Blueprint $table): void {
            $table->dropIndex('surat_jenis_surat_id_index');
            $table->unique(['jenis_surat_id', 'tahun', 'nomor_urut']);
        });
        $this->assertFalse(Schema::hasIndex('surat', ['jenis_surat_id']));

        $migrasi = require database_path(
            'migrations/2026_12_09_210000_penomoran_surat_per_kode_klasifikasi.php',
        );
        $migrasi->up();

        $this->assertTrue(Schema::hasIndex('surat', 'surat_jenis_surat_id_index'));
        $this->assertFalse(
            Schema::hasIndex('surat', ['jenis_surat_id', 'tahun', 'nomor_urut']),
        );

        // Pengulangan berikutnya (index pengganti sudah ada) juga
        // aman dan tidak mengubah apa pun.
        $migrasi->up();
        $this->assertTrue(Schema::hasIndex('surat', 'surat_jenis_surat_id_index'));
    }

    private function suratLama(
        JenisSurat $jenis,
        int $nomorUrut,
        string $nomorLengkap,
        string $kodeSnapshot,
        string $kodeVerifikasi,
    ): void {
        DB::table('surat')->insert([
            'jenis_surat_id' => $jenis->id,
            'penduduk_id' => null,
            'sumber_manual' => true,
            'isian_manual' => json_encode(['nama' => 'Warga Lama']),
            'nomor_urut' => $nomorUrut,
            'tahun' => 2026,
            'nomor_lengkap' => $nomorLengkap,
            'keperluan' => 'mengurus administrasi',
            'isian_tambahan' => json_encode([]),
            'snapshot' => json_encode([
                'jenis' => [
                    'id' => $jenis->id,
                    'nama' => $jenis->nama,
                    'kode_klasifikasi' => $kodeSnapshot,
                ],
                'nomor_lengkap' => $nomorLengkap,
                'nomor_urut' => $nomorUrut,
                'tahun' => 2026,
            ]),
            'kode_verifikasi' => $kodeVerifikasi,
            'status' => Surat::STATUS_TERBIT,
            'penerbit_id' => $this->operator->id,
            'penandatangan' => json_encode(['nama' => 'Kepala Desa']),
            'diterbitkan_pada' => '2026-12-09 10:00:00',
            'created_at' => '2026-12-09 10:00:00',
            'updated_at' => '2026-12-09 10:00:00',
        ]);
    }
}
