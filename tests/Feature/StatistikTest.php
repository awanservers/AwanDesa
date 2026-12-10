<?php

namespace Tests\Feature;

use App\Models\Dusun;
use App\Models\KategoriReferensi;
use App\Models\Keluarga;
use App\Models\Penduduk;
use App\Models\PeristiwaPenduduk;
use App\Models\User;
use App\Services\StatistikService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class StatistikTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Migrasi ulang tanpa transaksi pembungkus: invalidasi cache
     * berjalan afterCommit, jadi tes harus melihat commit sungguhan.
     * DatabaseMigrations tidak dipakai karena rollback migrasi lama
     * rusak di SQLite; migrate:fresh tidak menjalankan down().
     */
    protected function refreshTestDatabase(): void
    {
        $this->artisan('migrate:fresh', $this->migrateFreshUsing());
    }

    private function layanan(): StatistikService
    {
        return app(StatistikService::class);
    }

    /** @param list<array{label: string, jumlah: int}> $baris */
    private function jumlahLabel(array $baris, string $label): ?int
    {
        foreach ($baris as $satu) {
            if ($satu['label'] === $label) {
                return $satu['jumlah'];
            }
        }

        return null;
    }

    public function test_statistik_hanya_menghitung_penduduk_aktif(): void
    {
        Penduduk::factory()->aktif()->count(3)->create();
        Penduduk::factory()->meninggal()->count(2)->create();
        Penduduk::factory()->pindah()->create();
        $this->assertSame(3, $this->layanan()->ringkasan()['total_aktif']);
    }

    public function test_ringkasan_kosong_tanpa_angka_contoh(): void
    {
        $ringkasan = $this->layanan()->ringkasan(Carbon::parse('2026-12-09'));

        $this->assertSame(0, $ringkasan['total_aktif']);
        $this->assertSame(0, $ringkasan['total_keluarga']);
        $this->assertSame(0, $ringkasan['keluarga_tanpa_kepala']);
        foreach ($ringkasan['kategori'] as $baris) {
            foreach ($baris as $satu) {
                $this->assertSame(0, $satu['jumlah']);
                $this->assertSame(0.0, $satu['persen']);
            }
        }
    }

    public function test_per_kategori_master_termasuk_nol_dan_kustom(): void
    {
        $kustom = KategoriReferensi::create([
            'jenis' => 'agama', 'kode' => 'kepercayaan-lokal',
            'nama' => 'Kepercayaan Lokal', 'urutan' => 50, 'aktif' => true,
        ]);
        $nonaktif = KategoriReferensi::create([
            'jenis' => 'agama', 'kode' => 'agama-lama',
            'nama' => 'Agama Lama', 'urutan' => 51, 'aktif' => false,
        ]);
        Penduduk::factory()->count(2)->create(['agama_id' => $kustom->id]);
        Penduduk::factory()->create(['agama_id' => $nonaktif->id]);
        Penduduk::factory()->meninggal()->create(['agama_id' => $kustom->id]);

        $baris = $this->layanan()->perKategori('agama', Carbon::parse('2026-12-09'));

        $this->assertSame(2, $this->jumlahLabel($baris, 'Kepercayaan Lokal'));
        // Kategori nonaktif yang masih dipakai tetap tampil agar total cocok.
        $this->assertSame(1, $this->jumlahLabel($baris, 'Agama Lama (nonaktif)'));
        // Kategori baku tanpa penduduk tetap tampil dengan nol.
        $this->assertSame(0, $this->jumlahLabel($baris, 'Hindu'));
        $this->assertSame(3, array_sum(array_column($baris, 'jumlah')));
        $kustomBaris = collect($baris)->firstWhere('label', 'Kepercayaan Lokal');
        $this->assertEqualsWithDelta(66.7, $kustomBaris['persen'], 0.05);
    }

    public function test_umur_per_tanggal_acuan_di_batas_kelompok(): void
    {
        $acuan = Carbon::parse('2026-12-09');
        // Tepat 5 tahun pada tanggal acuan masuk kelompok 5-9.
        Penduduk::factory()->create(['tanggal_lahir' => '2021-12-09']);
        // Sehari lebih muda masih 4 tahun, masuk 0-4.
        Penduduk::factory()->create(['tanggal_lahir' => '2021-12-10']);
        Penduduk::factory()->create(['tanggal_lahir' => '1946-12-09']);
        Penduduk::factory()->meninggal()->create(['tanggal_lahir' => '2021-12-09']);

        $baris = $this->layanan()->perKategori('umur', $acuan);

        $this->assertSame(1, $this->jumlahLabel($baris, '0-4 tahun'));
        $this->assertSame(1, $this->jumlahLabel($baris, '5-9 tahun'));
        $this->assertSame(1, $this->jumlahLabel($baris, '80 tahun ke atas'));
        $this->assertSame(3, array_sum(array_column($baris, 'jumlah')));
    }

    public function test_umur_acuan_kabisat_29_februari_tidak_meluber(): void
    {
        // Acuan 29 Feb 2024: yang lahir 28 Feb 2019 tepat 5 tahun,
        // yang lahir 1 Mar 2019 masih 4 tahun. subYears biasa meluber
        // ke 1 Mar 2019 dan salah memasukkan yang kedua ke 5-9.
        Penduduk::factory()->create(['tanggal_lahir' => '2019-02-28']);
        Penduduk::factory()->create(['tanggal_lahir' => '2019-03-01']);
        // Lahir 29 Feb 2020: pada 28 Feb 2025 belum genap 5 tahun.
        Penduduk::factory()->create(['tanggal_lahir' => '2020-02-29']);

        $kabisat = $this->layanan()->perKategori('umur', Carbon::parse('2024-02-29'));
        $this->assertSame(1, $this->jumlahLabel($kabisat, '5-9 tahun'));
        $this->assertSame(2, $this->jumlahLabel($kabisat, '0-4 tahun'));

        $biasa = $this->layanan()->perKategori('umur', Carbon::parse('2025-02-28'));
        $this->assertSame(2, $this->jumlahLabel($biasa, '5-9 tahun'));
        $this->assertSame(1, $this->jumlahLabel($biasa, '0-4 tahun'));
    }

    public function test_wilayah_dan_jenis_kelamin_hanya_aktif(): void
    {
        $dusun = Dusun::factory()->create(['nama' => 'Krajan']);
        Dusun::factory()->create(['nama' => 'Sepi']);
        Penduduk::factory()->count(2)->create([
            'dusun_id' => $dusun->id, 'jenis_kelamin' => 'P',
        ]);
        Penduduk::factory()->meninggal()->create([
            'dusun_id' => $dusun->id, 'jenis_kelamin' => 'L',
        ]);

        $wilayah = $this->layanan()->perKategori('wilayah', now());
        $this->assertSame(2, $this->jumlahLabel($wilayah, 'Krajan'));
        $this->assertSame(0, $this->jumlahLabel($wilayah, 'Sepi'));

        $jk = $this->layanan()->perKategori('jenis_kelamin', now());
        $this->assertSame(0, $this->jumlahLabel($jk, 'Laki-laki'));
        $this->assertSame(2, $this->jumlahLabel($jk, 'Perempuan'));
    }

    public function test_kategori_tidak_dikenal_ditolak(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->layanan()->perKategori('golongan_darah', now());
    }

    public function test_keluarga_tanpa_kepala_dan_data_belum_lengkap(): void
    {
        $tanpaKepala = Keluarga::factory()->create(['kepala_keluarga_id' => null]);
        $berkepala = Keluarga::factory()->create();
        $kepala = Penduduk::factory()->create([
            'keluarga_id' => $berkepala->id,
            'alamat' => 'Jalan Kenanga 1', 'telepon' => '081200000000',
            'nama_ayah' => 'Ayah', 'nama_ibu' => 'Ibu',
        ]);
        $berkepala->update(['kepala_keluarga_id' => $kepala->id]);
        // Kepala tercatat tetapi sudah meninggal: tetap tanpa kepala aktif.
        $kepalaMeninggal = Keluarga::factory()->create();
        $meninggal = Penduduk::factory()->meninggal()->create([
            'keluarga_id' => $kepalaMeninggal->id,
        ]);
        $kepalaMeninggal->update(['kepala_keluarga_id' => $meninggal->id]);
        // Penduduk aktif belum lengkap: tanpa keluarga dan kontak kosong.
        Penduduk::factory()->create([
            'keluarga_id' => null, 'alamat' => null, 'telepon' => null,
            'nama_ayah' => null, 'nama_ibu' => null, 'golongan_darah_id' => null,
        ]);
        // Isian hanya spasi juga belum lengkap.
        Penduduk::factory()->create([
            'keluarga_id' => $berkepala->id, 'alamat' => '   ',
            'telepon' => ' ', 'nama_ayah' => '  ', 'nama_ibu' => 'Ibu',
            'golongan_darah_id' => null,
        ]);

        $ringkasan = $this->layanan()->ringkasan();

        $this->assertSame(3, $ringkasan['total_keluarga']);
        $this->assertSame(2, $ringkasan['keluarga_tanpa_kepala']);
        $belum = collect($ringkasan['data_belum_lengkap'])->keyBy('kunci');
        $this->assertSame(1, $belum['tanpa_keluarga']['jumlah']);
        $this->assertSame(2, $belum['alamat_kosong']['jumlah']);
        $this->assertSame(2, $belum['telepon_kosong']['jumlah']);
        $this->assertSame(2, $belum['nama_orang_tua_kosong']['jumlah']);
        $this->assertSame(3, $belum['golongan_darah_kosong']['jumlah']);
    }

    public function test_peristiwa_bulan_ini_termasuk_yang_tidak_aktif_lagi(): void
    {
        $this->travelTo(Carbon::parse('2026-12-15'));
        $p = Penduduk::factory()->create();
        foreach ([
            ['meninggal', '2026-12-02', null],
            ['lahir', '2026-12-01', null],
            ['lahir', '2026-11-30', null],
            ['pindah_keluar', '2026-12-03', now()],
        ] as [$jenis, $tanggal, $dibatalkan]) {
            PeristiwaPenduduk::create([
                'penduduk_id' => $p->id, 'jenis' => $jenis,
                'tanggal' => $tanggal, 'dibatalkan_pada' => $dibatalkan,
                'versi' => 1,
            ]);
        }

        $peristiwa = collect($this->layanan()->ringkasan()['peristiwa_bulan_ini'])
            ->keyBy('jenis');

        $this->assertSame(1, $peristiwa['meninggal']['jumlah']);
        $this->assertSame('Meninggal dunia', $peristiwa['meninggal']['label']);
        $this->assertSame(1, $peristiwa['lahir']['jumlah']);
        // Peristiwa yang dibatalkan tidak dihitung.
        $this->assertSame(0, $peristiwa['pindah_keluar']['jumlah']);
    }

    public function test_peristiwa_bulan_ini_tidak_menghitung_penduduk_terhapus_lunak(): void
    {
        $this->travelTo(Carbon::parse('2026-12-15'));
        // Penduduk tidak aktif lagi (meninggal) tetap dihitung.
        $meninggal = Penduduk::factory()->meninggal()->create();
        $terhapus = Penduduk::factory()->create();
        foreach ([
            [$meninggal->id, 'meninggal', '2026-12-02', null],
            [$meninggal->id, 'pindah_keluar', '2026-12-03', now()],
            [$terhapus->id, 'meninggal', '2026-12-04', null],
            [$terhapus->id, 'lahir', '2026-12-05', null],
        ] as [$pendudukId, $jenis, $tanggal, $dibatalkan]) {
            PeristiwaPenduduk::create([
                'penduduk_id' => $pendudukId, 'jenis' => $jenis,
                'tanggal' => $tanggal, 'dibatalkan_pada' => $dibatalkan,
                'versi' => 1,
            ]);
        }
        $terhapus->delete();
        $this->assertSoftDeleted($terhapus);

        $peristiwa = collect($this->layanan()->ringkasan()['peristiwa_bulan_ini'])
            ->keyBy('jenis');

        $this->assertSame(1, $peristiwa['meninggal']['jumlah']);
        $this->assertSame(0, $peristiwa['lahir']['jumlah']);
        // Peristiwa yang dibatalkan tetap tidak dihitung.
        $this->assertSame(0, $peristiwa['pindah_keluar']['jumlah']);
    }

    public function test_cache_ringkasan_terinvalidasi_saat_data_berubah(): void
    {
        $penduduk = Penduduk::factory()->create();
        $this->assertSame(1, $this->layanan()->ringkasan()['total_aktif']);

        Penduduk::factory()->create();
        $this->assertSame(2, $this->layanan()->ringkasan()['total_aktif']);

        // Ubah kategori master: label baru tampil tanpa menunggu TTL.
        $agama = KategoriReferensi::findOrFail($penduduk->agama_id);
        $agama->update(['nama' => 'Agama Diubah']);
        $baris = $this->layanan()->ringkasan()['kategori']['agama'];
        $this->assertSame(2, $this->jumlahLabel($baris, 'Agama Diubah'));

        // Hapus penduduk juga menginvalidasi.
        $penduduk->delete();
        $this->assertSame(1, $this->layanan()->ringkasan()['total_aktif']);
    }

    public function test_invalidasi_cache_after_commit_dan_digabung_sekali(): void
    {
        $this->layanan()->ringkasan();
        $versiAwal = (int) Cache::get('statistik.versi', 1);

        DB::transaction(function () use ($versiAwal): void {
            Penduduk::factory()->count(3)->create();
            // Belum commit: versi belum naik, tetapi bacaan dalam
            // transaksi yang sama tetap melihat data segar.
            $this->assertSame($versiAwal, (int) Cache::get('statistik.versi', 1));
            $this->assertSame(3, $this->layanan()->ringkasan()['total_aktif']);
        });

        // Tiga simpan dalam satu transaksi hanya menaikkan versi sekali.
        $this->assertSame($versiAwal + 1, (int) Cache::get('statistik.versi', 1));
        $this->assertSame(3, $this->layanan()->ringkasan()['total_aktif']);
    }

    public function test_invalidasi_luar_transaksi_tidak_ditekan_antar_perubahan(): void
    {
        $penduduk = Penduduk::factory()->create();
        $this->layanan()->ringkasan();
        $versiAwal = (int) Cache::get('statistik.versi', 1);

        // Dua perubahan berurutan tanpa bacaan ringkasan di antaranya:
        // keduanya harus menginvalidasi, tidak ditekan flag proses.
        $penduduk->update(['nama' => 'Nama Pertama']);
        $this->assertSame($versiAwal + 1, (int) Cache::get('statistik.versi', 1));
        $penduduk->update(['nama' => 'Nama Kedua']);
        $this->assertSame($versiAwal + 2, (int) Cache::get('statistik.versi', 1));
    }

    public function test_bacaan_kedua_dalam_transaksi_tidak_mengotori_cache(): void
    {
        Penduduk::factory()->create();
        $this->assertSame(1, $this->layanan()->ringkasan()['total_aktif']);

        // Nilai ditangkap di dalam transaksi dan di-assert di luar:
        // exception PHPUnit turunan RuntimeException, jadi assert di
        // dalam try akan tertangkap catch di bawah.
        $dalamTransaksi = [];
        try {
            DB::transaction(function () use (&$dalamTransaksi): void {
                Penduduk::factory()->create();
                $dalamTransaksi[] = $this->layanan()->ringkasan()['total_aktif'];
                $dalamTransaksi[] = $this->layanan()->ringkasan()['total_aktif'];
                throw new RuntimeException('batal');
            });
        } catch (RuntimeException $e) {
            $this->assertSame('batal', $e->getMessage());
        }

        // Dua bacaan selama transaksi segar, dan tidak ada yang
        // disimpan ke cache versi lama: sesudah rollback cache lama
        // tetap benar.
        $this->assertSame([2, 2], $dalamTransaksi);
        $this->assertSame(1, $this->layanan()->ringkasan()['total_aktif']);
    }

    public function test_rollback_tidak_menginvalidasi_cache(): void
    {
        Penduduk::factory()->create();
        $this->assertSame(1, $this->layanan()->ringkasan()['total_aktif']);
        $versiAwal = (int) Cache::get('statistik.versi', 1);

        try {
            DB::transaction(function (): void {
                Penduduk::factory()->create();
                throw new RuntimeException('batal');
            });
        } catch (RuntimeException) {
            // Transaksi dibatalkan.
        }

        $this->assertSame($versiAwal, (int) Cache::get('statistik.versi', 1));
        $this->assertSame(1, $this->layanan()->ringkasan()['total_aktif']);
    }

    public function test_halaman_statistik_dan_dashboard_berizin_tanpa_nik(): void
    {
        $penduduk = Penduduk::factory()->create();
        $berizin = User::factory()->operatorDenganIzin(['statistik.lihat'])->create();
        $tanpaIzin = User::factory()->operator()->create();

        $this->actingAs($berizin)->get('/admin/statistik')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Statistik/Index')
                ->where('ringkasan.total_aktif', 1)
                ->missing('ringkasan.nik'))
            ->assertDontSee($penduduk->nik);

        $this->actingAs($berizin)->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('ringkasan.total_aktif', 1))
            ->assertDontSee($penduduk->nik);

        $this->actingAs($tanpaIzin)->get('/admin/statistik')->assertForbidden();
        // Tanpa izin statistik, beranda tidak memuat angka statistik.
        $this->actingAs($tanpaIzin)->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Beranda')->missing('ringkasan'));

        auth()->logout();
        $this->get('/admin/statistik')->assertRedirect('/login');
    }

    public function test_tanggal_acuan_statistik_divalidasi(): void
    {
        $berizin = User::factory()->operatorDenganIzin(['statistik.lihat'])->create();

        $this->actingAs($berizin)->get('/admin/statistik?tanggal=2020-01-31')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('ringkasan.tanggal_acuan', '2020-01-31'));

        $this->actingAs($berizin)->get('/admin/statistik?tanggal=bukan-tanggal')
            ->assertSessionHasErrors('tanggal');
    }
}
