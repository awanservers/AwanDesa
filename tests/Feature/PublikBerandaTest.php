<?php

namespace Tests\Feature;

use App\Models\Agenda;
use App\Models\Artikel;
use App\Models\Galeri;
use App\Models\Keluarga;
use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\Pengumuman;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Fase 3 task 5: beranda publik tanpa login. Hanya konten terbit/
 * aktif/mendatang yang tampil, statistik hanya agregat, dan tidak
 * ada data pribadi warga (nama/NIK) di halaman publik.
 */
class PublikBerandaTest extends TestCase
{
    use RefreshDatabase;

    private function desa(array $atribut = []): PengaturanDesa
    {
        return PengaturanDesa::factory()->terpasang()->create(array_merge([
            'nama_desa' => 'Sukamaju',
            'kecamatan' => 'Cianjur',
            'kabupaten' => 'Kabupaten Cianjur',
            'alamat' => 'Jl. Raya Sukamaju No. 1',
            'telepon' => '0263-123456',
            'email' => 'pemdes@sukamaju.desa.id',
            'nama_kepala_desa' => 'H. Darmawan',
            'sambutan_kepala_desa' => 'Selamat datang di website resmi desa kami.',
            'foto_sampul_beranda_path' => 'konten/beranda/sampul.jpg',
            'jam_layanan' => 'Senin–Jumat, 08.00–15.00 WIB',
        ], $atribut));
    }

    public function test_beranda_tampil_tanpa_login_dengan_identitas_dan_sambutan(): void
    {
        $this->desa();

        $respons = $this->get('/')->assertOk();

        $respons->assertSee('Desa Sukamaju')
            ->assertSee('Kecamatan Cianjur')
            ->assertSee('Selamat datang di website resmi desa kami.')
            ->assertSee('H. Darmawan')
            // Navigasi lengkap dan footer kontak.
            ->assertSee('Beranda')->assertSee('Profil')->assertSee('Artikel')
            ->assertSee('Galeri')->assertSee('Agenda')->assertSee('Pengumuman')
            ->assertSee('Statistik')->assertSee('Kontak')
            ->assertSee('Jl. Raya Sukamaju No. 1')
            ->assertSee('0263-123456')
            ->assertSee('pemdes@sukamaju.desa.id');
        $this->assertGuest();
    }

    public function test_semua_tujuan_navigasi_publik_ada_tanpa_login(): void
    {
        $this->desa();

        // Halaman tujuan dibangun penuh di task 6-7; di akhir task 5
        // tidak boleh ada tautan navigasi yang mati.
        foreach (['/', '/profil', '/artikel', '/galeri', '/agenda',
            '/pengumuman', '/statistik', '/kontak'] as $alamat) {
            $this->get($alamat)->assertOk();
        }
    }

    public function test_hanya_artikel_terbit_yang_tampil_dan_waktu_jakarta(): void
    {
        $this->desa();
        Artikel::factory()->terbit()->create([
            'judul' => 'Panen Raya Padi',
            // 02.30 UTC = 09.30 WIB; tampilan wajib jam Jakarta.
            'diterbitkan_pada' => Carbon::parse('2026-12-01 02:30:00', 'UTC'),
        ]);
        Artikel::factory()->create(['judul' => 'Draf Rahasia Belum Terbit']);
        Artikel::factory()->create([
            'judul' => 'Artikel Terjadwal Besok',
            'status' => Artikel::STATUS_TERBIT,
            'diterbitkan_pada' => now()->addDay(),
        ]);

        $this->get('/')->assertOk()
            ->assertSee('Panen Raya Padi')
            ->assertSee('01/12/2026, 09:30')
            ->assertDontSee('01/12/2026, 02:30')
            ->assertDontSee('Draf Rahasia Belum Terbit')
            ->assertDontSee('Artikel Terjadwal Besok');
    }

    public function test_agenda_mendatang_dan_pengumuman_aktif_saja(): void
    {
        $this->desa();
        Agenda::factory()->create([
            'judul' => 'Musyawarah Dusun',
            'mulai_pada' => now()->addDays(3),
        ]);
        Agenda::factory()->create([
            'judul' => 'Agenda Sudah Lewat',
            'mulai_pada' => now()->subDays(3),
        ]);
        Pengumuman::factory()->create(['judul' => 'Jadwal Posyandu Bulan Ini']);
        Pengumuman::factory()->create([
            'judul' => 'Pengumuman Kedaluwarsa',
            'berakhir_tampil_pada' => now()->subDay(),
        ]);
        Pengumuman::factory()->create([
            'judul' => 'Pengumuman Belum Mulai',
            'mulai_tampil_pada' => now()->addDay(),
        ]);

        $this->get('/')->assertOk()
            ->assertSee('Musyawarah Dusun')
            ->assertDontSee('Agenda Sudah Lewat')
            ->assertSee('Jadwal Posyandu Bulan Ini')
            ->assertDontSee('Pengumuman Kedaluwarsa')
            ->assertDontSee('Pengumuman Belum Mulai');
    }

    public function test_agenda_pengumuman_berlencana_tanggal_dan_blok_ajakan_layanan(): void
    {
        $this->desa(['jam_layanan' => 'Senin-Jumat, 08.00-15.00 WIB']);
        // Pukul 02.00 UTC = 09.00 WIB hari yang sama; lencana harus
        // tanggal Jakarta, bukan UTC.
        $mulaiAgenda = now('UTC')->addDays(7)->setTime(2, 0);
        $mulaiPengumuman = now('UTC')->subDay()->setTime(2, 0);
        Agenda::factory()->create([
            'judul' => 'Musyawarah Desa',
            'mulai_pada' => $mulaiAgenda,
            'lokasi' => 'Balai Desa',
        ]);
        Pengumuman::factory()->create([
            'judul' => 'Pembagian Bantuan Pangan',
            'mulai_tampil_pada' => $mulaiPengumuman,
        ]);
        Pengumuman::factory()->create([
            'judul' => 'Pelayanan Administrasi Desa',
            'mulai_tampil_pada' => null,
            'berakhir_tampil_pada' => null,
        ]);

        $isi = $this->get('/')->assertOk()->getContent();

        // Lencana tanggal ringkas: angka tanggal + bulan singkat.
        $this->assertStringContainsString('lencana-tanggal', $isi);
        $bulanSingkat = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
            'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        foreach ([$mulaiAgenda, $mulaiPengumuman] as $waktuUtc) {
            $jakarta = $waktuUtc->copy()->setTimezone('Asia/Jakarta');
            $this->assertMatchesRegularExpression(
                '/lencana-tanggal[^>]*>\s*<span class="lencana-angka">'
                .$jakarta->format('j').'<\/span>\s*<span class="lencana-bulan">'
                .$bulanSingkat[$jakarta->month - 1].'<\/span>/',
                $isi);
        }
        // Pengumuman tanpa tanggal tetap tampil, lencananya ikon.
        $this->assertStringContainsString('Pelayanan Administrasi Desa', $isi);
        $this->assertStringContainsString('lencana-ikon', $isi);

        // Blok ajakan layanan sebelum footer: jam layanan dan
        // tombol kontak.
        $this->assertStringContainsString('Butuh layanan administrasi desa?', $isi);
        $this->assertStringContainsString('Senin-Jumat, 08.00-15.00 WIB', $isi);
        $this->assertStringContainsString(
            'href="'.route('publik.kontak').'"', $isi);
        $this->assertLessThan(
            strpos($isi, '<footer'),
            strpos($isi, 'Butuh layanan administrasi desa?'),
        );
    }

    public function test_footer_empat_kolom_kaya(): void
    {
        $this->desa(['jam_layanan' => 'Senin-Jumat, 08.00-15.00 WIB']);

        $isi = $this->get('/')->assertOk()->getContent();
        $footer = substr($isi, strpos($isi, '<footer'));

        foreach (['Desa Sukamaju', 'Tautan Cepat', 'Layanan Desa',
            'Kontak Kantor Desa', 'Senin-Jumat, 08.00-15.00 WIB',
            'Portal resmi Pemerintah Desa Sukamaju'] as $teks) {
            $this->assertStringContainsString($teks, $footer);
        }
        foreach (['publik.profil', 'publik.artikel', 'publik.galeri',
            'publik.agenda', 'publik.pengumuman', 'publik.statistik',
            'publik.kontak'] as $rute) {
            $this->assertStringContainsString(
                'href="'.route($rute).'"', $footer, $rute);
        }
        // Kolom identitas tidak mengulang alamat/telepon/email;
        // alamat hanya sekali di kolom Kontak.
        $this->assertSame(1, substr_count($footer, 'Jl. Raya Sukamaju No. 1'));
        $identitas = substr($footer, 0, strpos($footer, 'Tautan Cepat'));
        $this->assertStringNotContainsString('Jl. Raya Sukamaju', $identitas);
        $this->assertStringNotContainsString('0263-123456', $identitas);
        $this->assertStringNotContainsString('pemdes@sukamaju.desa.id', $identitas);
        // Kolom identitas murni keterangan portal, tanpa baris wilayah.
        $this->assertStringNotContainsString(
            'Kecamatan Cianjur', $identitas);
        $this->assertStringContainsString(
            'Portal informasi dan layanan resmi pemerintah desa untuk warga.',
            $footer);
        $this->assertStringContainsString(
            'informasi layanan warga dalam satu tempat.', $footer);
    }

    public function test_statistik_agregat_tanpa_data_pribadi_warga(): void
    {
        $this->desa();
        $warga = Penduduk::factory()->create([
            'nama' => 'WargaSangatRahasia',
            'nik' => '3201234567890001',
            'jenis_kelamin' => 'L',
        ]);
        Penduduk::factory()->create([
            'nama' => 'WargaRahasiaKedua',
            'nik' => '3201234567890002',
            'jenis_kelamin' => 'P',
            'dusun_id' => $warga->dusun_id,
            'rw_id' => $warga->rw_id,
            'rt_id' => $warga->rt_id,
        ]);
        // Yang tidak aktif tidak ikut terhitung.
        Penduduk::factory()->meninggal()->create([
            'nama' => 'WargaSudahMeninggal',
            'dusun_id' => $warga->dusun_id,
            'rw_id' => $warga->rw_id,
            'rt_id' => $warga->rt_id,
        ]);
        Keluarga::factory()->create();

        $respons = $this->get('/')->assertOk();

        // Agregat: 2 penduduk aktif, 1 keluarga, 1 dusun.
        $respons->assertSee('Total penduduk')
            ->assertSee('Keluarga')
            ->assertSee('Dusun');
        $isi = $respons->getContent();
        $this->assertMatchesRegularExpression('/>\s*2\s*<\/span>\s*<span class=\"label\">Total penduduk/', $isi);

        foreach (['WargaSangatRahasia', 'WargaRahasiaKedua',
            'WargaSudahMeninggal', '3201234567890001', '3201234567890002'] as $rahasia) {
            $respons->assertDontSee($rahasia);
        }
    }

    public function test_galeri_pilihan_tampil_dengan_keterangan(): void
    {
        $this->desa();
        Galeri::factory()->create([
            'foto_path' => 'konten/galeri/gotong-royong.jpg',
            'keterangan' => 'Gotong royong membersihkan saluran air',
        ]);

        $this->get('/')->assertOk()
            ->assertSee('Gotong royong membersihkan saluran air')
            ->assertSee('konten/galeri/gotong-royong.jpg', false);
    }

    public function test_keadaan_kosong_jujur_tanpa_konten(): void
    {
        $this->desa([
            'sambutan_kepala_desa' => null,
            'foto_sampul_beranda_path' => null,
        ]);

        $this->get('/')->assertOk()
            ->assertSee('Belum ada artikel terbit')
            ->assertSee('Belum ada agenda mendatang')
            ->assertSee('Belum ada pengumuman aktif')
            ->assertSee('Belum ada foto galeri')
            ->assertSee('Sambutan kepala desa belum diisi');
    }

    public function test_seo_dasar_beranda(): void
    {
        $this->desa();

        $isi = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('<title>', $isi);
        $this->assertStringContainsString('Desa Sukamaju', $isi);
        $this->assertMatchesRegularExpression(
            '/<meta name="description" content="[^"]*Sukamaju[^"]*">/', $isi);
        $this->assertMatchesRegularExpression(
            '/<link rel="canonical" href="[^"]*\/?">/', $isi);
        $this->assertStringContainsString('property="og:title"', $isi);
        $this->assertStringContainsString('property="og:description"', $isi);
        $this->assertStringContainsString('property="og:type" content="website"', $isi);
        $this->assertStringContainsString('property="og:image"', $isi);
        $this->assertStringContainsString('<html lang="id">', $isi);
    }

    public function test_struktur_semantik_satu_h1_dan_hero_tidak_lazy(): void
    {
        $this->desa();
        Galeri::factory()->create();

        $isi = $this->get('/')->assertOk()->getContent();

        $this->assertSame(1, substr_count($isi, '<h1'));
        foreach (['<header', '<nav', '<main', '<footer'] as $landmark) {
            $this->assertStringContainsString($landmark, $isi);
        }
        // Hero adalah gambar utama: fetchpriority tinggi, bukan lazy.
        $this->assertMatchesRegularExpression(
            '/<img[^>]*sampul\.jpg[^>]*fetchpriority="high"[^>]*>/', $isi);
        $this->assertDoesNotMatchRegularExpression(
            '/<img[^>]*sampul\.jpg[^>]*loading="lazy"[^>]*>/', $isi);
        // Foto galeri di bawah lipatan boleh lazy, tetap berdimensi.
        $this->assertMatchesRegularExpression(
            '/<img[^>]*width="\d+"[^>]*height="\d+"[^>]*loading="lazy"[^>]*>/', $isi);
    }

    public function test_header_floating_footer_bawah_dan_hero_tanpa_placeholder_raksasa(): void
    {
        // Tanpa foto sampul dan tanpa sambutan: keadaan yang
        // dikeluhkan pengguna v0.3.0 (kotak placeholder raksasa,
        // header tidak floating, footer menggantung).
        $this->desa([
            'foto_sampul_beranda_path' => null,
            'sambutan_kepala_desa' => null,
        ]);

        $isi = $this->get('/')->assertOk()->getContent();

        // Header floating sticky membulat ber-bayangan.
        $this->assertStringContainsString('position: sticky', $isi);
        $this->assertStringContainsString('border-radius: 18px', $isi);
        $this->assertStringContainsString('box-shadow: var(--bayang)', $isi);
        // Footer selalu di bawah: body flex setinggi layar, main
        // mengisi sisa ruang.
        $this->assertStringContainsString('min-height: 100dvh', $isi);
        $this->assertStringContainsString('flex: 1 0 auto', $isi);
        // Hero tanpa foto memakai latar hijau ringkas, bukan kotak
        // placeholder pucat berisi teks belum diunggah.
        $this->assertStringContainsString('sampul tanpa-foto', $isi);
        $this->assertStringNotContainsString('sampul-kosong', $isi);
        $this->assertStringNotContainsString('Foto sampul beranda belum diunggah', $isi);
        // Footer hijau desa gelap ringkas teks putih (pilihan
        // pengguna v0.3.4), logo beralas putih agar kelihatan.
        $this->assertStringContainsString('background: #123f27', $isi);
        $this->assertStringContainsString('.kaki h2', $isi);
        $this->assertMatchesRegularExpression(
            '/\.kaki-identitas img \{[^}]*background: #ffffff/s', $isi);
    }

    public function test_penanda_penebalan_tidak_bocor_di_ringkasan_dan_pengumuman(): void
    {
        $this->desa();
        // Ringkasan isian operator berpenanda **.
        Artikel::factory()->terbit()->create([
            'judul' => 'Artikel Ringkasan Berpenanda',
            'ringkasan' => '**Penting** untuk warga.',
            'diterbitkan_pada' => now()->subHour(),
        ]);
        // Tanpa ringkasan: turunan isi berpenanda ** dan *.
        Artikel::factory()->terbit()->create([
            'judul' => 'Artikel Isi Berpenanda',
            'ringkasan' => null,
            'isi' => '**Tebal** dan *miring* di awal isi.',
            'diterbitkan_pada' => now()->subHours(2),
        ]);
        Pengumuman::factory()->create([
            'judul' => 'Pengumuman Berpenanda',
            'isi' => '**Wajib** hadir tepat waktu.',
        ]);

        $this->get('/')->assertOk()
            ->assertSee('Penting untuk warga.')
            ->assertSee('Tebal dan miring di awal isi.')
            ->assertSee('Wajib hadir tepat waktu.')
            ->assertDontSee('**');
    }

    public function test_navigasi_bawah_hp_dan_lembar_lainnya(): void
    {
        // Permintaan pengguna v0.3.2: menu HP jangan geser samping,
        // pakai navigasi bawah ala aplikasi HP.
        $this->desa();

        $isi = $this->get('/')->assertOk()->getContent();

        // Bar bawah lima tujuan, menu atas disembunyikan di HP.
        $this->assertStringContainsString('nav-bawah', $isi);
        $this->assertStringContainsString('aria-label="Navigasi bawah"', $isi);
        foreach (['Beranda', 'Artikel', 'Agenda', 'Pengumuman', 'Lainnya'] as $label) {
            $this->assertStringContainsString($label, $isi);
        }
        // Lembar Lainnya tanpa JS berat: details/summary bawaan.
        $this->assertStringContainsString('<details class="lainnya', $isi);
        foreach (['Profil', 'Galeri', 'Statistik', 'Kontak'] as $label) {
            $this->assertStringContainsString($label, $isi);
        }
        // Login admin rahasia: tidak ada tautan masuk panel di publik.
        $this->assertStringNotContainsString('Masuk panel', $isi);
        $this->assertStringNotContainsString('href="'.route('beranda').'"', $isi);
        // Footer disembunyikan di HP, navigasi bawah menggantikannya;
        // desktop footer tetap (di luar media query). Ruang isi
        // bawah agar blok ajakan tidak menempel bar.
        $this->assertStringContainsString('footer.situs { display: none; }', $isi);
        $this->assertStringContainsString('<footer class="situs">', $isi);
        $this->assertStringContainsString('main { padding-bottom: 40px; }', $isi);
        // Ikon kontak footer desktop: pin, telepon, email, jam.
        $this->assertStringContainsString('kaki-kontak', $isi);
        $this->assertGreaterThanOrEqual(4, substr_count($isi, '<svg viewBox="0 0 24 24" aria-hidden="true">'));
        // Tombol ajakan layanan rata tepi kanan blok di desktop.
        $this->assertStringContainsString('.ajakan-aksi { display: grid; gap: 14px; justify-items: end; text-align: right; }', $isi);
        // Ruang bawah agar bar tidak menutup isi, aman notch.
        $this->assertStringContainsString('safe-area-inset-bottom', $isi);
        $this->assertStringContainsString('padding-bottom: calc(var(--tinggi-nav-bawah)', $isi);
        // Menu geser samping lama tidak ada lagi.
        $this->assertStringNotContainsString('overflow-x: auto', $isi);
    }

    public function test_isi_konten_diescape_tidak_menjadi_html(): void
    {
        $this->desa();
        Artikel::factory()->terbit()->create([
            'judul' => '<script>alert(1)</script>Judul',
            'ringkasan' => '<b>tebal</b>',
        ]);

        $this->get('/')->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;Judul', false);
    }
}
