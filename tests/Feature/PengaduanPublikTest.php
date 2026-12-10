<?php

namespace Tests\Feature;

use App\Models\Pengaduan;
use App\Models\PengaturanDesa;
use App\Support\FotoKonten;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Task 3 v0.4.0: form publik /pengaduan. Warga mengirim tanpa
 * login, HP Indonesia ternormalisasi +62, foto opsional privat
 * tanpa EXIF, throttle IP + HP, honeypot, Turnstile bila aktif,
 * dan data pengadu tidak pernah tampil di halaman publik.
 */
class PengaduanPublikTest extends TestCase
{
    use RefreshDatabase;

    private function desa(array $atribut = []): PengaturanDesa
    {
        return PengaturanDesa::factory()->terpasang()->create(array_merge([
            'nama_desa' => 'Sukamaju',
            'kecamatan' => 'Cianjur',
            'kabupaten' => 'Kabupaten Cianjur',
            'provinsi' => 'Jawa Barat',
        ], $atribut));
    }

    /** @param array<string, mixed> $timpah */
    private function isian(array $timpah = []): array
    {
        return array_merge([
            'nama' => 'Budi Santoso',
            'hp' => '0812-3456-7890',
            'kategori' => 'infrastruktur',
            'judul' => 'Jalan berlubang di RT 3',
            'isi' => 'Lubang besar di depan balai dusun membahayakan pengendara motor.',
        ], $timpah);
    }

    public function test_form_tampil_dengan_menu_breadcrumb_dan_tanpa_tautan_admin(): void
    {
        $this->desa();

        $respons = $this->get('/pengaduan')->assertOk();

        $respons->assertSee('Pengaduan Warga')
            ->assertSee('Nama lengkap')
            ->assertSee('Nomor HP')
            ->assertSee('Kategori')
            ->assertSee('Judul pengaduan')
            ->assertSee('Isi pengaduan')
            ->assertSee('Foto lampiran')
            ->assertSee('Kirim pengaduan');
        foreach (Pengaduan::KATEGORI as $slug => $label) {
            $respons->assertSee('value="'.$slug.'"', false)
                ->assertSee($label);
        }
        $isi = $respons->getContent();
        // Menu desktop, lembar Lainnya HP, dan footer layanan.
        $this->assertGreaterThanOrEqual(
            3,
            substr_count($isi, 'href="'.route('publik.pengaduan').'"')
        );
        // Breadcrumb Beranda > Pengaduan + JSON-LD dari jejak sama.
        $this->assertStringContainsString('aria-label="Breadcrumb"', $isi);
        $this->assertStringContainsString('BreadcrumbList', $isi);
        // Halaman aktif ditandai untuk navigasi.
        $this->assertStringContainsString('aria-current="page"', $isi);
        // Tanpa tautan admin/login, tanpa captcha saat nonaktif.
        $this->assertStringNotContainsString('/admin', $isi);
        $this->assertStringNotContainsString('href="'.route('login').'"', $isi);
        $this->assertStringNotContainsString('challenges.cloudflare.com', $isi);
        $this->assertSame(1, substr_count($isi, '<h1'));
        $this->assertGuest();
    }

    public function test_kirim_kosong_pesan_galat_sebaris_dan_ruang_gulir_header(): void
    {
        $this->desa();

        // novalidate agar kirim kosong sampai ke server dan pesan
        // galat Indonesia tampil sebaris per kolom, bukan gelembung
        // bawaan peramban. Ruang gulir menjaga label/kolom tidak
        // tertutup header sticky saat halaman bergulir ke galat.
        $isi = $this->get('/pengaduan')->assertOk()->getContent();
        $this->assertStringContainsString('id="form-pengaduan" novalidate', $isi);
        $this->assertStringContainsString('scroll-padding-top: var(--ruang-gulir)', $isi);
        $this->assertStringContainsString('scroll-margin-top: var(--ruang-gulir)', $isi);

        $this->from('/pengaduan')->post('/pengaduan', [])
            ->assertRedirect('/pengaduan')
            ->assertSessionHasErrors(['nama', 'hp', 'kategori', 'judul', 'isi']);

        $this->get('/pengaduan')->assertOk()
            ->assertSee('Nama lengkap wajib diisi.')
            ->assertSee('Nomor HP wajib diisi.')
            ->assertSee('Kategori wajib dipilih.')
            ->assertSee('Judul pengaduan wajib diisi.')
            ->assertSee('Isi pengaduan wajib diisi.');
        $this->assertDatabaseCount('pengaduan', 0);
    }

    public function test_kirim_valid_tersimpan_hp_ternormalisasi_dan_sukses_tanpa_bocor_data(): void
    {
        $this->desa();

        $respons = $this->post('/pengaduan', $this->isian());

        $respons->assertRedirect(route('publik.pengaduan'))
            ->assertSessionHas('sukses');
        $this->assertDatabaseHas('pengaduan', [
            'nama' => 'Budi Santoso',
            'hp' => '+6281234567890',
            'kategori' => 'infrastruktur',
            'judul' => 'Jalan berlubang di RT 3',
            'status' => Pengaduan::STATUS_BARU,
            'foto_path' => null,
        ]);

        // Pesan sukses tidak menggemakan data pengadu.
        $this->get('/pengaduan')->assertOk()
            ->assertSee('sudah terkirim')
            ->assertDontSee('Budi Santoso')
            ->assertDontSee('0812-3456-7890')
            ->assertDontSee('+6281234567890')
            ->assertDontSee('Jalan berlubang di RT 3');
    }

    public function test_normalisasi_hp_varian_62_dan_plus62(): void
    {
        $this->desa();

        $this->post('/pengaduan', $this->isian(['hp' => '+62 812 3456 7891']))
            ->assertSessionHasNoErrors();
        $this->post('/pengaduan', $this->isian(['hp' => '6281234567892']))
            ->assertSessionHasNoErrors();
        $this->post('/pengaduan', $this->isian(['hp' => '(0812) 3456.7893']))
            ->assertSessionHasNoErrors();

        $this->assertSame(
            ['+6281234567891', '+6281234567892', '+6281234567893'],
            Pengaduan::query()->orderBy('id')->pluck('hp')->all()
        );
    }

    public function test_hp_tidak_valid_ditolak(): void
    {
        $this->desa();

        foreach ([
            '021-1234567',        // telepon rumah, bukan HP
            '08123',              // terlalu pendek
            '0812345678901234',   // terlalu panjang
            '+1 812 3456 7890',   // bukan Indonesia
            'bukan-nomor',
            '071234567890',       // awalan bukan seluler
        ] as $hp) {
            $this->post('/pengaduan', $this->isian(['hp' => $hp]))
                ->assertSessionHasErrors('hp');
        }
        $this->assertDatabaseCount('pengaduan', 0);
    }

    public function test_batas_kolom_dan_kategori_slug_divalidasi(): void
    {
        $this->desa();

        $this->post('/pengaduan', $this->isian([
            'nama' => str_repeat('a', 101),
            'hp' => str_repeat('0', 21),
            'kategori' => 'Infrastruktur', // label, bukan slug
            'judul' => str_repeat('b', 201),
            'isi' => '',
        ]))->assertSessionHasErrors(['nama', 'hp', 'kategori', 'judul', 'isi']);

        $this->post('/pengaduan', $this->isian(['kategori' => 'acak']))
            ->assertSessionHasErrors('kategori');
        $this->post('/pengaduan', $this->isian(['nama' => '  ']))
            ->assertSessionHasErrors('nama');

        $this->assertDatabaseCount('pengaduan', 0);
    }

    public function test_isian_lama_ditampilkan_lagi_saat_galat(): void
    {
        $this->desa();

        $this->from('/pengaduan')
            ->post('/pengaduan', $this->isian(['hp' => '021-123']))
            ->assertRedirect('/pengaduan')
            ->assertSessionHasErrors('hp');

        $this->get('/pengaduan')->assertOk()
            ->assertSee('value="Budi Santoso"', false)
            ->assertSee('Jalan berlubang di RT 3');
    }

    public function test_foto_privat_exif_hilang_dan_tidak_terakses_publik(): void
    {
        $this->desa();
        Storage::fake('privat');
        Storage::fake('public');

        // JPEG sah dengan segmen APP1 EXIF berisi penanda lokasi.
        $gambar = imagecreatetruecolor(40, 30);
        ob_start();
        imagejpeg($gambar, null, 90);
        $jpeg = (string) ob_get_clean();
        imagedestroy($gambar);
        $muatanExif = "Exif\0\0PENANDA-GPS-RAHASIA";
        $segmen = "\xFF\xE1".pack('n', strlen($muatanExif) + 2).$muatanExif;
        $jpegBerExif = substr($jpeg, 0, 2).$segmen.substr($jpeg, 2);
        $pathSementara = tempnam(sys_get_temp_dir(), 'foto-uji');
        file_put_contents($pathSementara, $jpegBerExif);
        $berkas = new UploadedFile(
            $pathSementara, 'foto-lokasi-saya.jpg', 'image/jpeg', null, true
        );

        $this->post('/pengaduan', $this->isian(['foto' => $berkas]))
            ->assertSessionHasNoErrors();

        $pengaduan = Pengaduan::query()->sole();
        $this->assertNotNull($pengaduan->foto_path);
        $this->assertStringStartsWith('pengaduan/foto/', $pengaduan->foto_path);
        $this->assertStringNotContainsString(
            'foto-lokasi-saya', $pengaduan->foto_path
        );
        Storage::disk('privat')->assertExists($pengaduan->foto_path);
        $tersimpan = (string) Storage::disk('privat')->get($pengaduan->foto_path);
        $this->assertStringNotContainsString('PENANDA-GPS-RAHASIA', $tersimpan);
        $this->assertStringNotContainsString("Exif\0\0", $tersimpan);
        // Tidak ada salinan di disk publik dan tidak menjadi URL publik.
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertNull(FotoKonten::url($pengaduan->foto_path));
        // Jalur storage bawaan menolak tanpa tanda tangan (403).
        $this->get('/storage/'.$pengaduan->foto_path)->assertForbidden();
        // Path foto tidak bocor ke halaman publik mana pun.
        $this->get('/pengaduan')->assertOk()
            ->assertDontSee($pengaduan->foto_path);
        @unlink($pathSementara);
    }

    public function test_foto_bukan_gambar_ditolak(): void
    {
        $this->desa();
        Storage::fake('privat');

        $this->post('/pengaduan', $this->isian([
            'foto' => UploadedFile::fake()->create('dokumen.pdf', 10, 'application/pdf'),
        ]))->assertSessionHasErrors('foto');
        $this->post('/pengaduan', $this->isian([
            'foto' => UploadedFile::fake()->createWithContent(
                'gambar.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'
            ),
        ]))->assertSessionHasErrors('foto');

        $this->assertDatabaseCount('pengaduan', 0);
        $this->assertSame([], Storage::disk('privat')->allFiles());
    }

    public function test_honeypot_terisi_dianggap_sukses_tanpa_menyimpan(): void
    {
        $this->desa();

        $this->post('/pengaduan', $this->isian([
            'alamat_web' => 'https://spam.example',
        ]))->assertRedirect(route('publik.pengaduan'))
            ->assertSessionHas('sukses');

        $this->assertDatabaseCount('pengaduan', 0);
    }

    public function test_spam_per_nomor_hp_dibatasi(): void
    {
        $this->desa();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/pengaduan', $this->isian(['judul' => 'Pengaduan '.$i]))
                ->assertSessionHasNoErrors();
        }
        // Varian penulisan nomor yang sama tetap kena batas yang sama.
        $this->from('/pengaduan')
            ->post('/pengaduan', $this->isian(['hp' => '+6281234567890']))
            ->assertRedirect('/pengaduan')
            ->assertSessionHasErrors('pengaduan');

        $this->assertDatabaseCount('pengaduan', 5);
    }

    public function test_spam_per_ip_dibatasi(): void
    {
        $this->desa();

        for ($i = 0; $i < 15; $i++) {
            $this->post('/pengaduan', $this->isian([
                'hp' => '08123456'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                'judul' => 'Pengaduan IP '.$i,
            ]))->assertSessionHasNoErrors();
        }
        $this->from('/pengaduan')
            ->post('/pengaduan', $this->isian(['hp' => '081299990000']))
            ->assertRedirect('/pengaduan')
            ->assertSessionHasErrors('pengaduan');

        $this->assertDatabaseCount('pengaduan', 15);
    }

    public function test_turnstile_aktif_widget_tampil_dan_token_diverifikasi(): void
    {
        $this->desa([
            'turnstile_site_key' => 'site-key-uji-pengaduan',
            'turnstile_secret_key' => 'secret-key-uji-pengaduan',
        ]);
        Http::fake([
            'challenges.cloudflare.com/*' => Http::response([
                'success' => true, 'action' => 'pengaduan',
                'hostname' => 'localhost',
            ]),
        ]);

        $isi = $this->get('/pengaduan')->assertOk()->getContent();
        $this->assertStringContainsString('site-key-uji-pengaduan', $isi);
        $this->assertStringContainsString('cf-turnstile-response', $isi);
        $this->assertStringContainsString('pengaduan', $isi);
        $this->assertStringNotContainsString('secret-key-uji-pengaduan', $isi);

        // Token hilang ditolak sebelum menyentuh jaringan.
        $this->post('/pengaduan', $this->isian())
            ->assertSessionHasErrors('cf-turnstile-response');
        $this->assertDatabaseCount('pengaduan', 0);
        Http::assertNothingSent();

        // Token benar diteruskan ke siteverify dan pengaduan tersimpan.
        $this->post('/pengaduan', $this->isian([
            'cf-turnstile-response' => 'token-benar',
        ]))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('pengaduan', 1);
        Http::assertSent(fn (HttpRequest $permintaan): bool => $permintaan['secret'] === 'secret-key-uji-pengaduan'
            && $permintaan['response'] === 'token-benar');
    }

    public function test_turnstile_token_gagal_ditolak(): void
    {
        $this->desa([
            'turnstile_site_key' => 'site-key-uji-pengaduan',
            'turnstile_secret_key' => 'secret-key-uji-pengaduan',
        ]);
        Http::fake([
            'challenges.cloudflare.com/*' => Http::response(['success' => false]),
        ]);

        $this->post('/pengaduan', $this->isian([
            'cf-turnstile-response' => 'token-salah',
        ]))->assertSessionHasErrors('cf-turnstile-response');

        // Token berbentuk array tidak boleh menjadi 500.
        $this->post('/pengaduan', $this->isian([
            'cf-turnstile-response' => ['bukan', 'string'],
        ]))->assertSessionHasErrors('cf-turnstile-response');

        $this->assertDatabaseCount('pengaduan', 0);
    }

    public function test_data_pengadu_tidak_tampil_di_publik_dan_sitemap_memuat_form(): void
    {
        $this->desa();
        Pengaduan::factory()->create([
            'nama' => 'Pengadu Sangat Rahasia',
            'hp' => '+6281299998888',
            'judul' => 'Judul Pengaduan Rahasia',
            'isi' => 'Isi pengaduan yang tidak boleh tampil publik.',
        ]);

        foreach (['/', '/pengaduan', '/kontak'] as $alamat) {
            $this->get($alamat)->assertOk()
                ->assertDontSee('Pengadu Sangat Rahasia')
                ->assertDontSee('+6281299998888')
                ->assertDontSee('Judul Pengaduan Rahasia')
                ->assertDontSee('Isi pengaduan yang tidak boleh tampil publik.');
        }

        $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString(url('/pengaduan'), $sitemap);
        $this->assertStringNotContainsString('Rahasia', $sitemap);
    }
}
