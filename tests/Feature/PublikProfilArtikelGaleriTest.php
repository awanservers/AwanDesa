<?php

namespace Tests\Feature;

use App\Models\Artikel;
use App\Models\Galeri;
use App\Models\KategoriArtikel;
use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\PerangkatDesa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Fase 3 task 6: halaman publik profil, artikel, galeri tanpa login.
 * Profil hanya nama/jabatan/foto perangkat aktif (tanpa data pribadi
 * warga), artikel draf dan terjadwal tidak tampil termasuk lewat URL
 * langsung, isi artikel di-escape sebelum penanda penekanan aman
 * dirender, dan galeri lazy berdimensi tanpa alt ganda figcaption.
 */
class PublikProfilArtikelGaleriTest extends TestCase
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
            'nama_kepala_desa' => 'H. Darmawan',
        ], $atribut));
    }

    public function test_profil_tampil_tanpa_login_dengan_identitas_dan_perangkat_aktif(): void
    {
        $this->desa();
        PerangkatDesa::factory()->kepalaDesaAktif()->create([
            'nama' => 'H. Darmawan',
        ]);
        PerangkatDesa::factory()->create([
            'jabatan' => 'Kaur Keuangan',
            'nama' => 'Siti Rahmawati',
            'urutan' => 3,
        ]);
        PerangkatDesa::factory()->nonaktif()->create([
            'jabatan' => 'Kasi Pelayanan',
            'nama' => 'Perangkat Sudah Berhenti',
        ]);

        $respons = $this->get('/profil')->assertOk();

        $respons->assertSee('Profil Desa Sukamaju')
            ->assertSee('Kecamatan Cianjur')
            ->assertSee('Kabupaten Cianjur')
            ->assertSee('Jl. Raya Sukamaju No. 1')
            ->assertSee('H. Darmawan')
            ->assertSee('Kepala Desa')
            ->assertSee('Siti Rahmawati')
            ->assertSee('Kaur Keuangan')
            ->assertDontSee('Perangkat Sudah Berhenti')
            ->assertDontSee('sedang disiapkan');
        $this->assertGuest();
        $this->assertSame(1, substr_count($respons->getContent(), '<h1'));
    }

    public function test_profil_tidak_membocorkan_data_pribadi_perangkat(): void
    {
        $this->desa();
        $warga = Penduduk::factory()->create([
            'nama' => 'NamaWargaSangatRahasia',
            'nik' => '3201234567890009',
            'telepon' => '0812999888777',
            'alamat' => 'Kampung Rahasia RT 99',
        ]);
        PerangkatDesa::factory()->create([
            'jabatan' => 'Kaur Perencanaan',
            'nama' => 'Budi Santoso',
            'penduduk_id' => $warga->id,
        ]);

        $respons = $this->get('/profil')->assertOk();

        $respons->assertSee('Budi Santoso')
            ->assertSee('Kaur Perencanaan');
        foreach (['NamaWargaSangatRahasia', '3201234567890009',
            '0812999888777', 'Kampung Rahasia RT 99'] as $rahasia) {
            $respons->assertDontSee($rahasia);
        }
    }

    public function test_foto_perangkat_aktif_disajikan_publik_nonaktif_404(): void
    {
        $this->desa();
        Storage::fake('privat');
        Storage::disk('privat')->put('perangkat/foto/aktif.jpg', 'isi-foto-aktif');
        Storage::disk('privat')->put('perangkat/foto/berhenti.jpg', 'isi-foto-berhenti');

        $aktif = PerangkatDesa::factory()->create([
            'nama' => 'Budi Santoso',
            'foto' => 'perangkat/foto/aktif.jpg',
        ]);
        $berhenti = PerangkatDesa::factory()->nonaktif()->create([
            'nama' => 'Perangkat Berhenti',
            'foto' => 'perangkat/foto/berhenti.jpg',
        ]);
        $tanpaFoto = PerangkatDesa::factory()->create([
            'nama' => 'Tanpa Foto',
            'foto' => null,
        ]);

        // Halaman profil menaut ke rute foto publik, bukan path privat.
        $this->get('/profil')->assertOk()
            ->assertSee("/profil/perangkat/{$aktif->id}/foto", false)
            ->assertDontSee('perangkat/foto/aktif.jpg', false)
            ->assertDontSee("/profil/perangkat/{$berhenti->id}/foto", false);

        $foto = $this->get("/profil/perangkat/{$aktif->id}/foto")->assertOk();
        $this->assertSame('isi-foto-aktif', $foto->streamedContent());
        $this->get("/profil/perangkat/{$berhenti->id}/foto")->assertNotFound();
        $this->get("/profil/perangkat/{$tanpaFoto->id}/foto")->assertNotFound();
        $this->get('/profil/perangkat/99999/foto')->assertNotFound();
    }

    public function test_profil_kosong_jujur_bila_belum_ada_perangkat(): void
    {
        $this->desa();

        $this->get('/profil')->assertOk()
            ->assertSee('Belum ada perangkat desa yang masih menjabat');
    }

    public function test_daftar_artikel_hanya_terbit_dengan_tautan_detail_dan_waktu_jakarta(): void
    {
        $this->desa();
        $kategori = KategoriArtikel::factory()->create([
            'nama' => 'Kegiatan Desa',
            'slug' => 'kegiatan-desa',
        ]);
        Artikel::factory()->terbit()->create([
            'kategori_artikel_id' => $kategori->id,
            'judul' => 'Panen Raya Padi',
            'slug' => 'panen-raya-padi',
            // 02.30 UTC = 09.30 WIB; tampilan wajib jam Jakarta.
            'diterbitkan_pada' => Carbon::parse('2026-12-01 02:30:00', 'UTC'),
        ]);
        Artikel::factory()->create([
            'judul' => 'Draf Rahasia Belum Terbit',
            'slug' => 'draf-rahasia',
        ]);
        Artikel::factory()->create([
            'judul' => 'Artikel Terjadwal Besok',
            'slug' => 'artikel-terjadwal',
            'status' => Artikel::STATUS_TERBIT,
            'diterbitkan_pada' => now()->addDay(),
        ]);

        $respons = $this->get('/artikel')->assertOk();

        $respons->assertSee('Panen Raya Padi')
            ->assertSee('Kegiatan Desa')
            ->assertSee('01/12/2026, 09:30')
            ->assertDontSee('01/12/2026, 02:30')
            ->assertSee('/artikel/panen-raya-padi', false)
            ->assertDontSee('Draf Rahasia Belum Terbit')
            ->assertDontSee('Artikel Terjadwal Besok')
            ->assertDontSee('sedang disiapkan');
        $this->assertSame(1, substr_count($respons->getContent(), '<h1'));
    }

    public function test_kategori_menyaring_daftar_artikel(): void
    {
        $this->desa();
        $kegiatan = KategoriArtikel::factory()->create([
            'nama' => 'Kegiatan Desa', 'slug' => 'kegiatan-desa',
        ]);
        $pengumuman = KategoriArtikel::factory()->create([
            'nama' => 'Info Layanan', 'slug' => 'info-layanan',
        ]);
        Artikel::factory()->terbit()->create([
            'kategori_artikel_id' => $kegiatan->id,
            'judul' => 'Gotong Royong Minggu Ini',
            'slug' => 'gotong-royong-minggu-ini',
        ]);
        Artikel::factory()->terbit()->create([
            'kategori_artikel_id' => $pengumuman->id,
            'judul' => 'Jadwal Layanan KTP',
            'slug' => 'jadwal-layanan-ktp',
        ]);
        // Kategori yang isinya hanya draf tidak ditawarkan sebagai saringan.
        $kosong = KategoriArtikel::factory()->create([
            'nama' => 'Kategori Masih Draf', 'slug' => 'kategori-masih-draf',
        ]);
        Artikel::factory()->create([
            'kategori_artikel_id' => $kosong->id,
            'judul' => 'Draf Di Kategori Kosong',
            'slug' => 'draf-di-kategori-kosong',
        ]);

        $this->get('/artikel')->assertOk()
            ->assertSee('Gotong Royong Minggu Ini')
            ->assertSee('Jadwal Layanan KTP')
            ->assertDontSee('Kategori Masih Draf')
            ->assertDontSee('Draf Di Kategori Kosong')
            // Chip saringan tanpa angka jumlah yang membingungkan,
            // satu baris geser samping agar tidak bertumpuk di HP.
            ->assertDontSee('class="jumlah"', false)
            ->assertSee('flex-wrap: nowrap', false)
            ->assertSee('overflow-x: auto', false);

        $this->get('/artikel?kategori=kegiatan-desa')->assertOk()
            ->assertSee('Gotong Royong Minggu Ini')
            ->assertDontSee('Jadwal Layanan KTP');

        // Kategori ada tetapi belum ada yang terbit: kosong jujur.
        $this->get('/artikel?kategori=kategori-masih-draf')->assertOk()
            ->assertSee('Belum ada artikel terbit')
            ->assertDontSee('Draf Di Kategori Kosong');

        // Slug kategori tidak dikenal adalah alamat yang salah.
        $this->get('/artikel?kategori=tidak-ada')->assertNotFound();
    }

    public function test_daftar_artikel_pagination(): void
    {
        $this->desa();
        for ($i = 1; $i <= 12; $i++) {
            Artikel::factory()->terbit()->create([
                'judul' => "Artikel Nomor {$i}",
                'slug' => "artikel-nomor-{$i}",
                'diterbitkan_pada' => now()->subDays(20 - $i),
            ]);
        }

        $halamanSatu = $this->get('/artikel')->assertOk();
        // Terbaru (nomor 12) di halaman pertama, terlama pindah halaman dua.
        $halamanSatu->assertSee('Artikel Nomor 12')
            ->assertDontSee('Artikel Nomor 1<')
            ->assertSee('page=2', false);

        $this->get('/artikel?page=2')->assertOk()
            ->assertSee('Artikel Nomor 1')
            ->assertDontSee('Artikel Nomor 12');
    }

    public function test_detail_artikel_terbit_dengan_penanda_aman_dan_escape(): void
    {
        $this->desa();
        $kategori = KategoriArtikel::factory()->create([
            'nama' => 'Kegiatan Desa', 'slug' => 'kegiatan-desa',
        ]);
        Artikel::factory()->terbit()->create([
            'kategori_artikel_id' => $kategori->id,
            'judul' => 'Musyawarah Dusun',
            'slug' => 'musyawarah-dusun',
            'ringkasan' => 'Warga berkumpul membahas jalan dusun.',
            'isi' => "Paragraf pertama dengan **penekanan tebal** dan *penekanan miring*.\n\n"
                ."<script>alert(1)</script> bukan HTML.\nBaris kedua paragraf yang sama.",
            'foto_sampul_path' => 'konten/artikel/musyawarah.jpg',
            'diterbitkan_pada' => Carbon::parse('2026-12-02 02:30:00', 'UTC'),
        ]);

        $respons = $this->get('/artikel/musyawarah-dusun')->assertOk();

        $respons->assertSee('Musyawarah Dusun')
            ->assertSee('Kegiatan Desa')
            ->assertSee('02/12/2026, 09:30')
            ->assertSee('Warga berkumpul membahas jalan dusun.')
            ->assertSee('<strong>penekanan tebal</strong>', false)
            ->assertSee('<em>penekanan miring</em>', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertSee('konten/artikel/musyawarah.jpg', false);
        $this->assertSame(1, substr_count($respons->getContent(), '<h1'));
    }

    public function test_detail_artikel_draf_terjadwal_dan_tidak_ada_404(): void
    {
        $this->desa();
        Artikel::factory()->create([
            'judul' => 'Draf Rahasia', 'slug' => 'draf-rahasia',
        ]);
        Artikel::factory()->create([
            'judul' => 'Terjadwal Besok',
            'slug' => 'terjadwal-besok',
            'status' => Artikel::STATUS_TERBIT,
            'diterbitkan_pada' => now()->addDay(),
        ]);
        Artikel::factory()->create([
            'judul' => 'Terbit Tanpa Tanggal',
            'slug' => 'terbit-tanpa-tanggal',
            'status' => Artikel::STATUS_TERBIT,
            'diterbitkan_pada' => null,
        ]);

        $this->get('/artikel/draf-rahasia')->assertNotFound();
        $this->get('/artikel/terjadwal-besok')->assertNotFound();
        $this->get('/artikel/terbit-tanpa-tanggal')->assertNotFound();
        $this->get('/artikel/slug-tidak-ada')->assertNotFound();
    }

    public function test_detail_artikel_lainnya_hanya_terbit(): void
    {
        $this->desa();
        $kategori = KategoriArtikel::factory()->create([
            'nama' => 'Kegiatan Desa', 'slug' => 'kegiatan-desa',
        ]);
        Artikel::factory()->terbit()->create([
            'kategori_artikel_id' => $kategori->id,
            'judul' => 'Artikel Utama Dibaca',
            'slug' => 'artikel-utama-dibaca',
        ]);
        Artikel::factory()->terbit()->create([
            'kategori_artikel_id' => $kategori->id,
            'judul' => 'Artikel Lain Sekategori',
            'slug' => 'artikel-lain-sekategori',
        ]);
        Artikel::factory()->create([
            'kategori_artikel_id' => $kategori->id,
            'judul' => 'Draf Sekategori Rahasia',
            'slug' => 'draf-sekategori-rahasia',
        ]);

        $this->get('/artikel/artikel-utama-dibaca')->assertOk()
            ->assertSee('Artikel Lain Sekategori')
            ->assertSee('/artikel/artikel-lain-sekategori', false)
            ->assertDontSee('Draf Sekategori Rahasia')
            // Layout dua kolom: sidebar terbaru + kategori, meta baca.
            ->assertSee('Artikel Terbaru')
            ->assertSee('Kategori')
            ->assertSee('Kegiatan Desa')
            ->assertSee('menit baca')
            ->assertSee('Artikel Lainnya');
    }

    public function test_daftar_artikel_kosong_jujur(): void
    {
        $this->desa();

        $this->get('/artikel')->assertOk()
            ->assertSee('Belum ada artikel terbit');
    }

    public function test_tautan_judul_artikel_beranda_ke_detail_slug(): void
    {
        $this->desa();
        Artikel::factory()->terbit()->create([
            'judul' => 'Panen Raya Padi',
            'slug' => 'panen-raya-padi',
        ]);

        $this->get('/')->assertOk()
            ->assertSee('/artikel/panen-raya-padi', false);
    }

    public function test_galeri_tampil_lazy_berdimensi_alt_tidak_ganda_figcaption(): void
    {
        $this->desa();
        Galeri::factory()->create([
            'foto_path' => 'konten/galeri/gotong-royong.jpg',
            'keterangan' => 'Gotong royong membersihkan saluran air',
            'urutan' => 1,
        ]);
        Galeri::factory()->create([
            'foto_path' => 'konten/galeri/tanpa-keterangan.jpg',
            'keterangan' => null,
            'urutan' => 2,
        ]);

        $respons = $this->get('/galeri')->assertOk();
        $isi = $respons->getContent();

        $respons->assertSee('Galeri Desa Sukamaju')
            ->assertSee('Gotong royong membersihkan saluran air')
            ->assertDontSee('sedang disiapkan');
        $this->assertSame(1, substr_count($isi, '<h1'));
        // Keterangan sudah jadi figcaption; alt tidak mengulanginya.
        $this->assertMatchesRegularExpression(
            '/<img[^>]*gotong-royong\.jpg[^>]*alt=""[^>]*width="\d+"[^>]*height="\d+"[^>]*loading="lazy"[^>]*>/',
            $isi);
        $this->assertStringContainsString(
            '<figcaption>Gotong royong membersihkan saluran air</figcaption>', $isi);
        // Tanpa keterangan, alt memberi tahu isi foto secara umum.
        $this->assertMatchesRegularExpression(
            '/<img[^>]*tanpa-keterangan\.jpg[^>]*alt="Foto kegiatan desa"[^>]*loading="lazy"[^>]*>/',
            $isi);
    }

    public function test_galeri_pagination_dan_kosong_jujur(): void
    {
        $this->desa();

        $this->get('/galeri')->assertOk()
            ->assertSee('Belum ada foto galeri');

        for ($i = 1; $i <= 14; $i++) {
            Galeri::factory()->create([
                'foto_path' => "konten/galeri/foto-{$i}.jpg",
                'keterangan' => "Keterangan foto {$i}",
                'urutan' => $i,
            ]);
        }

        $this->get('/galeri')->assertOk()
            ->assertSee('Keterangan foto 1')
            ->assertDontSee('Keterangan foto 14')
            ->assertSee('page=2', false);
        $this->get('/galeri?page=2')->assertOk()
            ->assertSee('Keterangan foto 14')
            ->assertDontSee('Keterangan foto 1<');
    }

    public function test_seo_per_halaman_profil_artikel_galeri_detail(): void
    {
        $this->desa();
        Artikel::factory()->terbit()->create([
            'judul' => 'Panen Raya Padi',
            'slug' => 'panen-raya-padi',
            'ringkasan' => 'Hasil panen raya warga Sukamaju tahun ini.',
            'foto_sampul_path' => 'konten/artikel/panen.jpg',
        ]);

        foreach (['/profil', '/artikel', '/galeri'] as $alamat) {
            $isi = $this->get($alamat)->assertOk()->getContent();
            $this->assertMatchesRegularExpression(
                '/<title>[^<]*Sukamaju[^<]*<\/title>/', $isi, $alamat);
            $this->assertMatchesRegularExpression(
                '/<meta name="description" content="[^"]+">/', $isi, $alamat);
            $this->assertStringContainsString(
                '<link rel="canonical" href="http://localhost'.$alamat.'">', $isi, $alamat);
            $this->assertStringContainsString('property="og:title"', $isi, $alamat);
            $this->assertStringContainsString('property="og:description"', $isi, $alamat);
        }

        $detail = $this->get('/artikel/panen-raya-padi')->assertOk()->getContent();
        $this->assertMatchesRegularExpression(
            '/<title>[^<]*Panen Raya Padi[^<]*<\/title>/', $detail);
        $this->assertStringContainsString(
            'Hasil panen raya warga Sukamaju tahun ini.', $detail);
        $this->assertStringContainsString(
            '<link rel="canonical" href="http://localhost/artikel/panen-raya-padi">',
            $detail);
        $this->assertMatchesRegularExpression(
            '/property="og:image" content="[^"]*konten\/artikel\/panen\.jpg"/', $detail);
    }
}
