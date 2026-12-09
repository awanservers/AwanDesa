<?php

namespace Tests\Feature;

use App\Models\Agenda;
use App\Models\Artikel;
use App\Models\Dusun;
use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\Pengumuman;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Fase 3 task 7: halaman publik agenda, pengumuman, statistik,
 * kontak, sitemap.xml, dan robots. Pengumuman kedaluwarsa/belum
 * mulai tidak tampil, statistik hanya agregat tanpa baris warga,
 * kontak hanya menampilkan data yang terisi, sitemap hanya URL
 * publik terbit (tanpa draf dan tanpa /admin).
 */
class PublikAgendaPengumumanStatistikKontakTest extends TestCase
{
    use RefreshDatabase;

    private function desa(array $atribut = []): PengaturanDesa
    {
        return PengaturanDesa::factory()->terpasang()->create(array_merge([
            'nama_desa' => 'Sukamaju',
            'kecamatan' => 'Cianjur',
            'kabupaten' => 'Kabupaten Cianjur',
            'provinsi' => 'Jawa Barat',
            'alamat' => 'Jl. Raya Sukamaju No. 1',
            'kode_pos' => '43281',
            'telepon' => '0263-123456',
            'email' => 'pemdes@sukamaju.desa.id',
        ], $atribut));
    }

    public function test_agenda_mendatang_dan_lampau_tampil_tanpa_login(): void
    {
        $this->desa();
        // Jam dinding Jakarta 19.30 tersimpan UTC 12.30; tampilan
        // publik harus kembali 19.30 (WaktuKonten).
        Agenda::factory()->create([
            'judul' => 'Musyawarah Dusun Mendatang',
            'mulai_pada' => Carbon::now('UTC')->addDays(2)->setTime(12, 30),
            'selesai_pada' => null,
            'lokasi' => 'Balai Desa',
            'keterangan' => 'Membahas jadwal ronda.',
        ]);
        Agenda::factory()->create([
            'judul' => 'Gotong Royong Sedang Berlangsung',
            'mulai_pada' => Carbon::now('UTC')->subHour(),
            'selesai_pada' => Carbon::now('UTC')->addHour(),
        ]);
        Agenda::factory()->create([
            'judul' => 'Kerja Bakti Sudah Lewat',
            'mulai_pada' => Carbon::now('UTC')->subDays(3),
            'selesai_pada' => null,
        ]);

        $respons = $this->get('/agenda')->assertOk();

        $respons->assertSee('Agenda Desa Sukamaju')
            ->assertSee('Musyawarah Dusun Mendatang')
            ->assertSee('Gotong Royong Sedang Berlangsung')
            ->assertSee('Kerja Bakti Sudah Lewat')
            ->assertSee('Balai Desa')
            ->assertSee('Membahas jadwal ronda.')
            ->assertSee('19:30')
            ->assertDontSee('sedang disiapkan');
        $this->assertGuest();
        $this->assertSame(1, substr_count($respons->getContent(), '<h1'));
        // Mendatang tampil sebelum lampau.
        $isi = $respons->getContent();
        $this->assertLessThan(
            strpos($isi, 'Kerja Bakti Sudah Lewat'),
            strpos($isi, 'Musyawarah Dusun Mendatang'),
        );
    }

    public function test_agenda_kosong_jujur(): void
    {
        $this->desa();

        $this->get('/agenda')->assertOk()
            ->assertSee('Belum ada agenda mendatang')
            ->assertSee('Belum ada agenda lampau');
    }

    public function test_pengumuman_hanya_yang_aktif(): void
    {
        $this->desa();
        Pengumuman::factory()->create([
            'judul' => 'Pengumuman Sedang Berlaku',
            'isi' => 'Layanan KTP dibuka kembali.',
            'mulai_tampil_pada' => Carbon::now('UTC')->subDay(),
            'berakhir_tampil_pada' => Carbon::now('UTC')->addDay(),
        ]);
        Pengumuman::factory()->create([
            'judul' => 'Pengumuman Tanpa Batas Waktu',
            'isi' => 'Selalu tampil.',
            'mulai_tampil_pada' => null,
            'berakhir_tampil_pada' => null,
        ]);
        Pengumuman::factory()->create([
            'judul' => 'Pengumuman Sudah Kedaluwarsa',
            'isi' => 'Tidak boleh tampil.',
            'mulai_tampil_pada' => Carbon::now('UTC')->subDays(10),
            'berakhir_tampil_pada' => Carbon::now('UTC')->subDay(),
        ]);
        Pengumuman::factory()->create([
            'judul' => 'Pengumuman Belum Mulai',
            'isi' => 'Belum waktunya.',
            'mulai_tampil_pada' => Carbon::now('UTC')->addDay(),
            'berakhir_tampil_pada' => null,
        ]);

        $this->get('/pengumuman')->assertOk()
            ->assertSee('Pengumuman Desa Sukamaju')
            ->assertSee('Pengumuman Sedang Berlaku')
            ->assertSee('Layanan KTP dibuka kembali.')
            ->assertSee('Pengumuman Tanpa Batas Waktu')
            ->assertDontSee('Pengumuman Sudah Kedaluwarsa')
            ->assertDontSee('Pengumuman Belum Mulai')
            ->assertDontSee('sedang disiapkan');
        $this->assertGuest();
    }

    public function test_pengumuman_kosong_jujur_dan_isi_diescape(): void
    {
        $this->desa();
        Pengumuman::factory()->create([
            'judul' => 'Pengumuman <b>Berbahaya</b>',
            'isi' => '<script>alert(1)</script>',
        ]);

        $this->get('/pengumuman')->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('<b>Berbahaya</b>', false);

        Pengumuman::query()->delete();
        $this->get('/pengumuman')->assertOk()
            ->assertSee('Belum ada pengumuman aktif');
    }

    public function test_statistik_hanya_agregat_tanpa_baris_warga(): void
    {
        $this->desa();
        $dusun = Dusun::factory()->create(['nama' => 'Dusun Krajan']);
        Penduduk::factory()->create([
            'nama' => 'NamaWargaSangatRahasia',
            'nik' => '3201234567890009',
            'jenis_kelamin' => 'L',
            'tanggal_lahir' => Carbon::now()->subYears(30)->format('Y-m-d'),
            'dusun_id' => $dusun->id,
        ]);
        Penduduk::factory()->create([
            'nama' => 'Warga Kedua Rahasia',
            'jenis_kelamin' => 'P',
            'tanggal_lahir' => Carbon::now()->subYears(7)->format('Y-m-d'),
            'dusun_id' => $dusun->id,
        ]);
        // Penduduk tidak aktif tidak dihitung.
        Penduduk::factory()->create([
            'jenis_kelamin' => 'L',
            'status_aktif' => 'pindah',
            'dusun_id' => $dusun->id,
        ]);

        $respons = $this->get('/statistik')->assertOk();

        $respons->assertSee('Statistik Desa Sukamaju')
            ->assertSee('Dusun Krajan')
            ->assertSee('Laki-laki')
            ->assertSee('Perempuan')
            ->assertSee('30-34 tahun')
            ->assertSee('5-9 tahun')
            ->assertDontSee('NamaWargaSangatRahasia')
            ->assertDontSee('Warga Kedua Rahasia')
            ->assertDontSee('3201234567890009')
            ->assertDontSee('sedang disiapkan');
        $this->assertGuest();
    }

    public function test_statistik_kosong_jujur(): void
    {
        $this->desa();

        $this->get('/statistik')->assertOk()
            ->assertSee('Belum ada data penduduk');
    }

    public function test_kontak_menampilkan_data_terisi_dan_tautan_peta(): void
    {
        $this->desa(['jam_layanan' => 'Senin-Jumat, 08.00-15.00 WIB']);

        $respons = $this->get('/kontak')->assertOk();

        $respons->assertSee('Kontak Desa Sukamaju')
            ->assertSee('Jl. Raya Sukamaju No. 1')
            ->assertSee('0263-123456')
            ->assertSee('pemdes@sukamaju.desa.id')
            ->assertSee('Senin-Jumat, 08.00-15.00 WIB')
            ->assertSee('google.com/maps/search', false)
            ->assertDontSee('sedang disiapkan');
        $this->assertGuest();
    }

    public function test_kontak_tanpa_data_jujur_tanpa_tautan_peta(): void
    {
        $this->desa([
            'alamat' => null,
            'kecamatan' => null,
            'kabupaten' => null,
            'provinsi' => null,
            'kode_pos' => null,
            'telepon' => null,
            'email' => null,
            'jam_layanan' => null,
        ]);

        $this->get('/kontak')->assertOk()
            ->assertSee('belum diisi operator')
            ->assertDontSee('google.com/maps/search', false);
    }

    public function test_sitemap_hanya_url_publik_terbit(): void
    {
        $this->desa();
        Artikel::factory()->terbit()->create([
            'judul' => 'Artikel Sudah Terbit',
            'slug' => 'artikel-sudah-terbit',
        ]);
        Artikel::factory()->create([
            'judul' => 'Artikel Masih Draf',
            'slug' => 'artikel-masih-draf',
            'status' => Artikel::STATUS_DRAF,
        ]);
        Artikel::factory()->create([
            'judul' => 'Artikel Terjadwal',
            'slug' => 'artikel-terjadwal',
            'status' => Artikel::STATUS_TERBIT,
            'diterbitkan_pada' => Carbon::now('UTC')->addDay(),
        ]);

        $respons = $this->get('/sitemap.xml')->assertOk();

        $respons->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $isi = $respons->getContent();
        foreach (['/', '/profil', '/artikel', '/galeri', '/agenda',
            '/pengumuman', '/statistik', '/kontak',
            '/artikel/artikel-sudah-terbit'] as $jalur) {
            $this->assertStringContainsString(url($jalur), $isi);
        }
        $this->assertStringNotContainsString('artikel-masih-draf', $isi);
        $this->assertStringNotContainsString('artikel-terjadwal', $isi);
        $this->assertStringNotContainsString('/admin', $isi);
        $this->assertStringNotContainsString('/login', $isi);
        $this->assertGuest();
    }

    public function test_robots_melarang_admin_dan_login(): void
    {
        $robots = file_get_contents(public_path('robots.txt'));

        $this->assertStringContainsString('Disallow: /admin', $robots);
        $this->assertStringContainsString('Disallow: /login', $robots);
    }

    public function test_halaman_baru_memuat_og_dan_canonical(): void
    {
        $this->desa();

        foreach (['/agenda', '/pengumuman', '/statistik', '/kontak'] as $jalur) {
            $this->get($jalur)->assertOk()
                ->assertSee('rel="canonical" href="'.url($jalur).'"', false)
                ->assertSee('property="og:title"', false)
                ->assertSee('property="og:description"', false)
                ->assertSee('property="og:url" content="'.url($jalur).'"', false);
        }
    }
}
