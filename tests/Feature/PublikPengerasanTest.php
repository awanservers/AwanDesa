<?php

namespace Tests\Feature;

use App\Models\Agenda;
use App\Models\Artikel;
use App\Models\Dusun;
use App\Models\Galeri;
use App\Models\KategoriArtikel;
use App\Models\Keluarga;
use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\Pengumuman;
use App\Models\PerangkatDesa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Fase 3 task 8: pengerasan website publik. Sapuan kebocoran data
 * pribadi dan XSS di semua halaman publik, prefix foto perangkat
 * dan foto konten, pagination luar jangkauan, cache foto perangkat
 * dan sitemap, fokus tautan pita angka beranda.
 */
class PublikPengerasanTest extends TestCase
{
    use RefreshDatabase;

    private const HALAMAN = [
        '/', '/profil', '/artikel', '/galeri', '/agenda',
        '/pengumuman', '/statistik', '/kontak', '/sitemap.xml',
    ];

    private function desa(array $atribut = []): PengaturanDesa
    {
        return PengaturanDesa::factory()->terpasang()->create(array_merge([
            'nama_desa' => 'Sukamaju',
            'kecamatan' => 'Cianjur',
            'kabupaten' => 'Kabupaten Cianjur',
            'provinsi' => 'Jawa Barat',
            'alamat' => 'Jl. Raya Sukamaju No. 1',
            'telepon' => '0263-123456',
            'email' => 'pemdes@sukamaju.desa.id',
            'jam_layanan' => 'Senin-Jumat 08.00-15.00',
            'nama_kepala_desa' => 'H. Darmawan',
            'sambutan_kepala_desa' => 'Selamat datang.',
        ], $atribut));
    }

    public function test_semua_halaman_publik_tanpa_data_pribadi_dan_internal(): void
    {
        $this->desa([
            'kode_wilayah' => 'KODEWILAYAHRAHASIA',
            'kode_desa_singkat' => 'KODESINGKATRAHASIA',
            'pola_nomor_surat' => 'POLANOMORRAHASIA',
            'website' => 'https://website-internal-rahasia.example',
        ]);
        $warga = Penduduk::factory()->create([
            'nama' => 'NamaWargaSangatRahasia',
            'nik' => '3201234567890009',
            'telepon' => '0812999888777',
            'alamat' => 'Kampung Rahasia RT 99',
            'tanggal_lahir' => '1980-01-02',
        ]);
        Keluarga::factory()->create([
            'nomor_kk' => '3201234567890010',
            'alamat' => 'AlamatKeluargaRahasia',
        ]);
        PerangkatDesa::factory()->create([
            'jabatan' => 'Kaur Perencanaan',
            'nama' => 'Budi Santoso',
            'penduduk_id' => $warga->id,
        ]);
        PerangkatDesa::factory()->nonaktif()->create([
            'nama' => 'PerangkatNonaktifRahasia',
        ]);
        Artikel::factory()->create(['judul' => 'DrafArtikelRahasia']);
        Artikel::factory()->create([
            'judul' => 'TerjadwalArtikelRahasia',
            'status' => Artikel::STATUS_TERBIT,
            'diterbitkan_pada' => now()->addDay(),
        ]);
        Pengumuman::factory()->create([
            'judul' => 'PengumumanKedaluwarsaRahasia',
            'berakhir_tampil_pada' => now()->subDay(),
        ]);

        $rahasia = [
            'NamaWargaSangatRahasia', '3201234567890009', '0812999888777',
            'Kampung Rahasia RT 99', '1980-01-02', '02/01/1980',
            '3201234567890010', 'AlamatKeluargaRahasia',
            'PerangkatNonaktifRahasia', 'DrafArtikelRahasia',
            'TerjadwalArtikelRahasia', 'PengumumanKedaluwarsaRahasia',
            'KODEWILAYAHRAHASIA', 'KODESINGKATRAHASIA',
            'POLANOMORRAHASIA', 'website-internal-rahasia',
            'penduduk/foto', '/admin/penduduk',
        ];

        foreach (self::HALAMAN as $alamat) {
            $respons = $this->get($alamat)->assertOk();
            foreach ($rahasia as $satu) {
                $respons->assertDontSee($satu, false);
            }
        }
        $this->assertGuest();
    }

    public function test_isi_semua_konten_publik_diescape_tidak_menjadi_markup(): void
    {
        $script = '<script>alert(1)</script>';
        $svg = '"><svg onload=alert(2)>';
        $this->desa([
            'nama_desa' => 'Sukamaju'.$script,
            'sambutan_kepala_desa' => 'Sambutan '.$svg,
            'alamat' => 'Jl. Raya '.$script,
            'telepon' => '0812'.$svg,
            'email' => 'pemdes@sukamaju.desa.id'.$svg,
            'jam_layanan' => 'Senin '.$script,
        ]);
        $kategori = KategoriArtikel::factory()->create([
            'nama' => 'Kegiatan'.$script,
            'slug' => 'kegiatan',
        ]);
        Artikel::factory()->terbit()->create([
            'kategori_artikel_id' => $kategori->id,
            'judul' => 'Panen '.$script,
            'slug' => 'panen-raya',
            'ringkasan' => 'Ringkasan '.$svg,
            'isi' => "Isi **tebal {$script}** dan {$svg}",
        ]);
        Galeri::factory()->create([
            'foto_path' => 'konten/galeri/foto.jpg',
            'keterangan' => 'Keterangan '.$script,
        ]);
        Agenda::factory()->create([
            'judul' => 'Musyawarah '.$script,
            'mulai_pada' => now()->addDay(),
            'lokasi' => 'Balai '.$svg,
            'keterangan' => 'Keterangan agenda '.$script,
        ]);
        Pengumuman::factory()->create([
            'judul' => 'Posyandu '.$script,
            'isi' => 'Isi pengumuman '.$svg,
        ]);
        PerangkatDesa::factory()->create([
            'jabatan' => 'Kaur '.$script,
            'nama' => 'Budi '.$svg,
        ]);
        $dusun = Dusun::factory()->create(['nama' => 'Krajan'.$script]);
        Penduduk::factory()->create(['dusun_id' => $dusun->id]);

        foreach ([...self::HALAMAN, '/artikel/panen-raya'] as $alamat) {
            $respons = $this->get($alamat)->assertOk();
            $respons->assertDontSee($script, false)
                ->assertDontSee('<svg onload', false);
        }

        // Penekanan sah tetap dirender, isinya tetap teks.
        $this->get('/artikel/panen-raya')->assertOk()
            ->assertSee('<strong>tebal &lt;script&gt;alert(1)&lt;/script&gt;</strong>', false);
    }

    public function test_foto_perangkat_publik_hanya_prefix_perangkat_dan_cache_pendek(): void
    {
        $this->desa();
        Storage::fake('privat');
        Storage::disk('privat')->put('perangkat/foto/aktif.jpg', 'isi-foto-aktif');
        Storage::disk('privat')->put('penduduk/foto/warga.jpg', 'isi-foto-warga-rahasia');

        $aktif = PerangkatDesa::factory()->create([
            'nama' => 'Budi Santoso',
            'foto' => 'perangkat/foto/aktif.jpg',
        ]);
        // Baris perangkat yang path fotonya menunjuk foto penduduk
        // (data rusak/manipulasi) tidak boleh membuka foto warga.
        $menyimpang = PerangkatDesa::factory()->create([
            'nama' => 'Perangkat Menyimpang',
            'foto' => 'penduduk/foto/warga.jpg',
        ]);

        $this->get('/profil')->assertOk()
            ->assertSee("/profil/perangkat/{$aktif->id}/foto", false)
            ->assertDontSee("/profil/perangkat/{$menyimpang->id}/foto", false)
            ->assertDontSee('penduduk/foto/warga.jpg', false);

        $foto = $this->get("/profil/perangkat/{$aktif->id}/foto")->assertOk();
        $this->assertSame('isi-foto-aktif', $foto->streamedContent());
        $this->assertStringContainsString(
            'max-age=300',
            (string) $foto->headers->get('Cache-Control')
        );

        $this->get("/profil/perangkat/{$menyimpang->id}/foto")
            ->assertNotFound();
    }

    public function test_url_foto_konten_hanya_prefix_konten_dan_logo(): void
    {
        $this->desa([
            'logo_path' => 'penduduk/foto/logo-rahasia.jpg',
            'foto_sampul_beranda_path' => '../private/penduduk/foto/sampul-rahasia.jpg',
        ]);
        Artikel::factory()->terbit()->create([
            'judul' => 'Panen Raya',
            'slug' => 'panen-raya',
            'foto_sampul_path' => '../private/penduduk/foto/artikel-rahasia.jpg',
        ]);
        Galeri::factory()->create([
            'foto_path' => 'penduduk/foto/galeri-rahasia.jpg',
            'keterangan' => 'Foto kegiatan',
        ]);

        foreach (['/', '/artikel', '/artikel/panen-raya', '/galeri'] as $alamat) {
            $this->get($alamat)->assertOk()
                ->assertDontSee('rahasia.jpg', false)
                ->assertDontSee('private/penduduk', false)
                ->assertDontSee('penduduk/foto', false);
        }

        // Prefix sah tetap tampil.
        PengaturanDesa::current()->update([
            'logo_path' => 'logo/logo-desa.png',
            'foto_sampul_beranda_path' => 'konten/beranda/sampul.jpg',
        ]);
        $this->get('/')->assertOk()
            ->assertSee('logo/logo-desa.png', false)
            ->assertSee('konten/beranda/sampul.jpg', false);
    }

    public function test_pagination_luar_jangkauan_dialihkan_ke_halaman_terakhir(): void
    {
        $this->desa();
        $kategori = KategoriArtikel::factory()->create([
            'nama' => 'Kegiatan', 'slug' => 'kegiatan',
        ]);
        Artikel::factory()->terbit()->create([
            'kategori_artikel_id' => $kategori->id,
        ]);
        Galeri::factory()->create();
        Pengumuman::factory()->create();
        Agenda::factory()->create(['mulai_pada' => now()->subDay()]);

        $this->get('/artikel?page=99')
            ->assertRedirect('/artikel?page=1');
        $this->get('/artikel?kategori=kegiatan&page=99')
            ->assertRedirect('/artikel?kategori=kegiatan&page=1');
        $this->get('/galeri?page=99')->assertRedirect('/galeri?page=1');
        $this->get('/pengumuman?page=99')
            ->assertRedirect('/pengumuman?page=1');
        $this->get('/agenda?lampau=99')->assertRedirect('/agenda?lampau=1');

        // Halaman dalam jangkauan tetap normal dan tidak mengaku kosong.
        $this->get('/artikel?page=1')->assertOk()
            ->assertDontSee('Belum ada artikel terbit');
    }

    public function test_sitemap_cache_pendek_dan_fokus_pita_angka_terlihat(): void
    {
        $this->desa();
        Penduduk::factory()->create();

        $sitemap = $this->get('/sitemap.xml')->assertOk();
        $this->assertStringContainsString(
            'max-age=3600',
            (string) $sitemap->headers->get('Cache-Control')
        );

        // Tautan Statistik di pita angka berlatar hijau gelap: garis
        // fokusnya harus putih, bukan hijau gelap yang sama.
        $this->get('/')->assertOk()
            ->assertSee('.pita-angka a:focus-visible', false)
            ->assertSee('outline-color: #ffffff', false);
    }
}
