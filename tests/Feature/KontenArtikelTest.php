<?php

namespace Tests\Feature;

use App\Models\Artikel;
use App\Models\AuditLog;
use App\Models\KategoriArtikel;
use App\Models\User;
use App\Support\SlugKonten;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Tests\TestCase;

/**
 * Task 3 fase 3: admin artikel dan kategori artikel di panel /admin.
 * Slug unik otomatis, draf/terbit, foto sampul aman di folder publik
 * khusus konten, izin modul konten, dan audit log perubahan.
 */
class KontenArtikelTest extends TestCase
{
    use RefreshDatabase;

    /** @param  array<string, mixed>  $timpah
     * @return array<string, mixed> */
    private function muatanArtikel(array $timpah = []): array
    {
        return array_merge([
            'judul' => 'Gotong Royong Membersihkan Sungai',
            'kategori_artikel_id' => null,
            'ringkasan' => 'Warga bergotong royong membersihkan sungai desa.',
            'isi' => "Warga berkumpul sejak pagi.\n\nSungai kembali bersih.",
            'status' => 'draf',
            'diterbitkan_pada' => null,
        ], $timpah);
    }

    private function jpegDenganExif(): UploadedFile
    {
        $gambar = imagecreatetruecolor(40, 30);
        ob_start();
        imagejpeg($gambar);
        $jpeg = (string) ob_get_clean();
        imagedestroy($gambar);
        $payload = "Exif\0\0PENANDA-EXIF-SAMPUL";
        $jpegExif = substr($jpeg, 0, 2)."\xFF\xE1"
            .pack('n', strlen($payload) + 2).$payload.substr($jpeg, 2);
        $path = tempnam(sys_get_temp_dir(), 'sampul');
        file_put_contents($path, $jpegExif);

        // Nama asli sengaja mencurigakan: nama tersimpan harus acak
        // buatan server, bukan nama unggahan.
        return new UploadedFile($path, 'foto-liburan-saya.jpg', 'image/jpeg', null, true);
    }

    public function test_izin_konten_mengatur_akses_artikel_dan_kategori(): void
    {
        $this->withoutVite();
        $artikel = Artikel::factory()->create();
        $kategori = KategoriArtikel::factory()->create();

        $tanpaIzin = User::factory()->operatorDenganIzin(['penduduk.lihat'])->create();
        $this->actingAs($tanpaIzin)->get('/admin/konten/artikel')->assertForbidden();
        $this->actingAs($tanpaIzin)->get('/admin/konten/kategori')->assertForbidden();
        $this->actingAs($tanpaIzin)
            ->post('/admin/konten/artikel', $this->muatanArtikel())
            ->assertForbidden();
        $this->actingAs($tanpaIzin)
            ->post('/admin/konten/kategori', ['nama' => 'Berita'])
            ->assertForbidden();

        // Lihat saja: daftar terbuka, semua aksi ubah tertutup.
        $lihatSaja = User::factory()->operatorDenganIzin(['konten.lihat'])->create();
        $this->actingAs($lihatSaja)->get('/admin/konten/artikel')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Konten/Artikel/Index')
                ->where('izin.tambah', false)
                ->where('izin.ubah', false)
                ->where('izin.hapus', false)
                ->has('artikel', 1));
        $this->actingAs($lihatSaja)->get('/admin/konten/kategori')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Konten/Kategori')
                ->has('kategori', 1));
        $this->actingAs($lihatSaja)->get('/admin/konten/artikel/tambah')
            ->assertForbidden();
        $this->actingAs($lihatSaja)
            ->post('/admin/konten/artikel', $this->muatanArtikel())
            ->assertForbidden();
        $this->actingAs($lihatSaja)
            ->put("/admin/konten/artikel/{$artikel->id}", $this->muatanArtikel())
            ->assertForbidden();
        $this->actingAs($lihatSaja)
            ->delete("/admin/konten/artikel/{$artikel->id}")
            ->assertForbidden();
        $this->actingAs($lihatSaja)
            ->put("/admin/konten/kategori/{$kategori->id}", ['nama' => 'Baru', 'urutan' => 1])
            ->assertForbidden();
        $this->actingAs($lihatSaja)
            ->delete("/admin/konten/kategori/{$kategori->id}")
            ->assertForbidden();

        // Tambah tanpa ubah/hapus (paket operator konten tanpa hapus).
        $penambah = User::factory()->operatorDenganIzin([
            'konten.lihat', 'konten.tambah',
        ])->create();
        $this->actingAs($penambah)->get('/admin/konten/artikel/tambah')->assertOk();
        $this->actingAs($penambah)
            ->post('/admin/konten/artikel', $this->muatanArtikel())
            ->assertRedirect('/admin/konten/artikel')
            ->assertSessionHasNoErrors();
        $this->actingAs($penambah)
            ->delete("/admin/konten/artikel/{$artikel->id}")
            ->assertForbidden();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/admin/konten/artikel')->assertOk();
        $this->actingAs($admin)->get('/admin/konten/kategori')->assertOk();
    }

    public function test_tamu_diarahkan_login(): void
    {
        $this->get('/admin/konten/artikel')->assertRedirect('/login');
        $this->get('/admin/konten/kategori')->assertRedirect('/login');
    }

    public function test_buat_artikel_draf_slug_otomatis_tanpa_kategori_dan_audit(): void
    {
        $operator = User::factory()->operatorDenganIzin([
            'konten.lihat', 'konten.tambah', 'konten.ubah',
        ])->create();

        $this->actingAs($operator)
            ->post('/admin/konten/artikel', $this->muatanArtikel())
            ->assertRedirect('/admin/konten/artikel')
            ->assertSessionHasNoErrors();

        $artikel = Artikel::firstOrFail();
        $this->assertSame('gotong-royong-membersihkan-sungai', $artikel->slug);
        $this->assertNull($artikel->kategori_artikel_id);
        $this->assertSame(Artikel::STATUS_DRAF, $artikel->status);
        $this->assertNull($artikel->diterbitkan_pada);
        $this->assertFalse($artikel->terbitPublik());
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'artikel_dibuat',
            'model_id' => $artikel->id,
            'user_id' => $operator->id,
        ]);
    }

    public function test_slug_bentrok_diberi_akhiran_angka(): void
    {
        $admin = User::factory()->admin()->create();

        foreach (range(1, 3) as $i) {
            $this->actingAs($admin)
                ->post('/admin/konten/artikel', $this->muatanArtikel([
                    'judul' => 'Musyawarah Desa!',
                ]))
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(
            ['musyawarah-desa', 'musyawarah-desa-2', 'musyawarah-desa-3'],
            Artikel::orderBy('id')->pluck('slug')->all(),
        );

        // Kategori dengan nama sama juga tidak bentrok slug-nya.
        $this->actingAs($admin)->post('/admin/konten/kategori', ['nama' => 'Berita Desa'])
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/admin/konten/kategori', ['nama' => 'Berita Desa'])
            ->assertSessionHasNoErrors();
        $this->assertSame(
            ['berita-desa', 'berita-desa-2'],
            KategoriArtikel::orderBy('id')->pluck('slug')->all(),
        );
    }

    public function test_slug_konten_mengabaikan_baris_sendiri_dan_memotong_panjang(): void
    {
        $artikel = Artikel::create([
            'judul' => 'Satu', 'slug' => 'satu', 'isi' => 'Isi.',
        ]);
        $this->assertSame(
            'satu',
            SlugKonten::unik('Satu', Artikel::class, $artikel->id, 220),
        );
        $this->assertSame(
            'satu-2',
            SlugKonten::unik('Satu', Artikel::class, null, 220),
        );
        // Judul sangat panjang: slug tidak melewati kolom, akhiran
        // bentrok tetap muat.
        $panjang = str_repeat('kata ', 80);
        $slug = SlugKonten::unik($panjang, Artikel::class, null, 220);
        $this->assertLessThanOrEqual(220, strlen($slug));
        Artikel::create(['judul' => 'Panjang', 'slug' => $slug, 'isi' => 'Isi.']);
        $slugBentrok = SlugKonten::unik($panjang, Artikel::class, null, 220);
        $this->assertLessThanOrEqual(220, strlen($slugBentrok));
        $this->assertStringEndsWith('-2', $slugBentrok);
    }

    public function test_terbit_tanpa_tanggal_memakai_sekarang_dan_terjadwal_belum_tampil(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/konten/artikel', $this->muatanArtikel([
            'judul' => 'Langsung Terbit',
            'status' => 'terbit',
            'diterbitkan_pada' => null,
        ]))->assertSessionHasNoErrors();
        $langsung = Artikel::where('slug', 'langsung-terbit')->firstOrFail();
        $this->assertNotNull($langsung->diterbitkan_pada);
        $this->assertTrue($langsung->terbitPublik());

        // Flash terjadwal jujur: belum tampil, bukan "berhasil
        // diterbitkan" seolah sudah dapat dibaca warga.
        $this->actingAs($admin)->post('/admin/konten/artikel', $this->muatanArtikel([
            'judul' => 'Terjadwal Besok',
            'status' => 'terbit',
            'diterbitkan_pada' => now()->addDay()->format('Y-m-d\TH:i'),
        ]))->assertSessionHasNoErrors()
            ->assertSessionHas(
                'status',
                fn (string $pesan): bool => str_contains($pesan, 'dijadwalkan terbit pada')
                    && str_contains($pesan, 'belum tampil di website publik')
                    && ! str_contains($pesan, 'berhasil diterbitkan'),
            );
        $terjadwal = Artikel::where('slug', 'terjadwal-besok')->firstOrFail();
        $this->assertFalse($terjadwal->terbitPublik());
        $this->assertSame(
            ['langsung-terbit'],
            Artikel::terbit()->pluck('slug')->all(),
        );

        // Mengubah artikel menjadi terjadwal juga jujur di flash.
        $this->actingAs($admin)
            ->put("/admin/konten/artikel/{$langsung->id}", $this->muatanArtikel([
                'judul' => 'Langsung Terbit',
                'status' => 'terbit',
                'diterbitkan_pada' => now()->addDays(2)->format('Y-m-d\TH:i'),
            ]))->assertSessionHasNoErrors()
            ->assertSessionHas(
                'status',
                fn (string $pesan): bool => str_contains($pesan, 'dijadwalkan terbit pada')
                    && str_contains($pesan, 'belum tampil di website publik'),
            );
        $this->assertFalse($langsung->fresh()->terbitPublik());
    }

    public function test_ubah_artikel_slug_tetap_dan_audit_tercatat(): void
    {
        $admin = User::factory()->admin()->create();
        $kategori = KategoriArtikel::create(['nama' => 'Berita', 'slug' => 'berita']);
        $artikel = Artikel::create([
            'judul' => 'Judul Lama', 'slug' => 'judul-lama', 'isi' => 'Isi lama.',
        ]);

        $this->actingAs($admin)
            ->put("/admin/konten/artikel/{$artikel->id}", $this->muatanArtikel([
                'judul' => 'Judul Baru Sekali',
                'kategori_artikel_id' => $kategori->id,
                'isi' => 'Isi baru.',
                'status' => 'terbit',
                'diterbitkan_pada' => '2026-12-01T08:00',
            ]))
            ->assertRedirect('/admin/konten/artikel')
            ->assertSessionHasNoErrors();

        $artikel->refresh();
        $this->assertSame('Judul Baru Sekali', $artikel->judul);
        // Slug tidak berubah agar tautan publik yang sudah tersebar
        // tidak putus.
        $this->assertSame('judul-lama', $artikel->slug);
        $this->assertSame($kategori->id, $artikel->kategori_artikel_id);
        $this->assertSame('2026-12-01 01:00:00', $artikel->diterbitkan_pada->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'artikel_diubah', 'model_id' => $artikel->id,
        ]);
    }

    public function test_hapus_artikel_menghapus_foto_sampul_dan_audit(): void
    {
        Storage::fake('public');
        $admin = User::factory()->admin()->create();
        Storage::disk('public')->put('konten/artikel/contoh.jpg', 'isi-foto');
        $artikel = Artikel::create([
            'judul' => 'Akan Dihapus', 'slug' => 'akan-dihapus', 'isi' => 'Isi.',
            'foto_sampul_path' => 'konten/artikel/contoh.jpg',
        ]);

        $this->actingAs($admin)
            ->delete("/admin/konten/artikel/{$artikel->id}")
            ->assertRedirect('/admin/konten/artikel')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('artikel', ['id' => $artikel->id]);
        Storage::disk('public')->assertMissing('konten/artikel/contoh.jpg');
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'artikel_dihapus', 'model_id' => $artikel->id,
        ]);
    }

    public function test_validasi_artikel_dan_kategori(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/konten/artikel', $this->muatanArtikel([
            'judul' => '   ',
        ]))->assertSessionHasErrors('judul');
        $this->actingAs($admin)->post('/admin/konten/artikel', $this->muatanArtikel([
            'judul' => '!!!',
        ]))->assertSessionHasErrors('judul');
        $this->actingAs($admin)->post('/admin/konten/artikel', $this->muatanArtikel([
            'isi' => '',
        ]))->assertSessionHasErrors('isi');
        $this->actingAs($admin)->post('/admin/konten/artikel', $this->muatanArtikel([
            'status' => 'ngawur',
        ]))->assertSessionHasErrors('status');
        $this->actingAs($admin)->post('/admin/konten/artikel', $this->muatanArtikel([
            'kategori_artikel_id' => 99999,
        ]))->assertSessionHasErrors('kategori_artikel_id');
        $this->actingAs($admin)->post('/admin/konten/artikel', $this->muatanArtikel([
            'diterbitkan_pada' => 'bukan-tanggal',
        ]))->assertSessionHasErrors('diterbitkan_pada');

        $this->actingAs($admin)->post('/admin/konten/kategori', ['nama' => ''])
            ->assertSessionHasErrors('nama');
        $this->actingAs($admin)->post('/admin/konten/kategori', ['nama' => '***'])
            ->assertSessionHasErrors('nama');
        $this->assertDatabaseCount('artikel', 0);
        $this->assertDatabaseCount('kategori_artikel', 0);
    }

    public function test_kategori_crud_hapus_membuat_artikel_tanpa_kategori(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/konten/kategori', [
            'nama' => 'Pengumuman Warga', 'urutan' => 2,
        ])->assertRedirect('/admin/konten/kategori')->assertSessionHasNoErrors();
        $kategori = KategoriArtikel::firstOrFail();
        $this->assertSame('pengumuman-warga', $kategori->slug);
        $this->assertSame(2, $kategori->urutan);
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'kategori_artikel_dibuat', 'model_id' => $kategori->id,
        ]);

        $artikel = Artikel::create([
            'kategori_artikel_id' => $kategori->id,
            'judul' => 'Berita Satu', 'slug' => 'berita-satu', 'isi' => 'Isi.',
        ]);

        $this->actingAs($admin)
            ->put("/admin/konten/kategori/{$kategori->id}", [
                'nama' => 'Info Warga', 'urutan' => 1,
            ])
            ->assertSessionHasNoErrors();
        $kategori->refresh();
        $this->assertSame('Info Warga', $kategori->nama);
        // Slug kategori tetap agar tautan filter publik tidak putus.
        $this->assertSame('pengumuman-warga', $kategori->slug);
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'kategori_artikel_diubah', 'model_id' => $kategori->id,
        ]);

        $this->actingAs($admin)
            ->delete("/admin/konten/kategori/{$kategori->id}")
            ->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('kategori_artikel', ['id' => $kategori->id]);
        $this->assertNull($artikel->fresh()->kategori_artikel_id);
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'kategori_artikel_dihapus', 'model_id' => $kategori->id,
        ]);
    }

    public function test_foto_sampul_encode_ulang_exif_hilang_nama_acak_folder_konten(): void
    {
        Storage::fake('public');
        Storage::fake('privat');
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/konten/artikel', $this->muatanArtikel([
            'foto_sampul' => $this->jpegDenganExif(),
        ]))->assertSessionHasNoErrors();

        $artikel = Artikel::firstOrFail();
        $this->assertNotNull($artikel->foto_sampul_path);
        $this->assertStringStartsWith('konten/artikel/', $artikel->foto_sampul_path);
        $this->assertStringNotContainsString('foto-liburan', $artikel->foto_sampul_path);
        Storage::disk('public')->assertExists($artikel->foto_sampul_path);
        Storage::disk('privat')->assertMissing($artikel->foto_sampul_path);
        $isi = Storage::disk('public')->get($artikel->foto_sampul_path);
        $this->assertStringNotContainsString('PENANDA-EXIF-SAMPUL', $isi);
        $this->assertStringNotContainsString('Exif', $isi);
    }

    public function test_unggah_bukan_gambar_dan_terlalu_besar_ditolak(): void
    {
        Storage::fake('public');
        $admin = User::factory()->admin()->create();

        // PDF bukan gambar.
        $this->actingAs($admin)->post('/admin/konten/artikel', $this->muatanArtikel([
            'foto_sampul' => UploadedFile::fake()->create('dokumen.pdf', 10, 'application/pdf'),
        ]))->assertSessionHasErrors('foto_sampul');

        // Teks yang menyamar jadi JPG (isi bukan gambar).
        $path = tempnam(sys_get_temp_dir(), 'sampul');
        file_put_contents($path, 'ini bukan gambar sama sekali');
        $this->actingAs($admin)->post('/admin/konten/artikel', $this->muatanArtikel([
            'foto_sampul' => new UploadedFile($path, 'sampul.jpg', 'image/jpeg', null, true),
        ]))->assertSessionHasErrors('foto_sampul');

        // Gambar sah tetapi melewati batas ukuran 5 MB.
        $this->actingAs($admin)->post('/admin/konten/artikel', $this->muatanArtikel([
            'foto_sampul' => UploadedFile::fake()->image('besar.jpg', 100, 100)->size(6000),
        ]))->assertSessionHasErrors('foto_sampul');

        $this->assertDatabaseCount('artikel', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_ganti_dan_hapus_foto_sampul_membersihkan_berkas_lama(): void
    {
        Storage::fake('public');
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/konten/artikel', $this->muatanArtikel([
            'foto_sampul' => $this->jpegDenganExif(),
        ]))->assertSessionHasNoErrors();
        $artikel = Artikel::firstOrFail();
        $fotoLama = $artikel->foto_sampul_path;

        // Ganti foto lewat POST multipart (pola penduduk/pengaturan).
        $this->actingAs($admin)->post("/admin/konten/artikel/{$artikel->id}", $this->muatanArtikel([
            'foto_sampul' => $this->jpegDenganExif(),
        ]))->assertSessionHasNoErrors();
        $artikel->refresh();
        $this->assertNotSame($fotoLama, $artikel->foto_sampul_path);
        Storage::disk('public')->assertMissing($fotoLama);
        Storage::disk('public')->assertExists($artikel->foto_sampul_path);
        $fotoBaru = $artikel->foto_sampul_path;

        // Hapus foto tanpa mengganti.
        $this->actingAs($admin)->post("/admin/konten/artikel/{$artikel->id}", $this->muatanArtikel([
            'hapus_foto_sampul' => true,
        ]))->assertSessionHasNoErrors();
        $this->assertNull($artikel->fresh()->foto_sampul_path);
        Storage::disk('public')->assertMissing($fotoBaru);
    }

    public function test_halaman_form_artikel_memuat_kategori_dan_nilai_awal(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $kategori = KategoriArtikel::create(['nama' => 'Berita', 'slug' => 'berita']);
        $artikel = Artikel::create([
            'kategori_artikel_id' => $kategori->id,
            'judul' => 'Judul Awal', 'slug' => 'judul-awal',
            'ringkasan' => 'Ringkas.', 'isi' => 'Isi awal.',
            'status' => 'terbit', 'diterbitkan_pada' => '2026-12-01 08:30:00',
        ]);

        $this->actingAs($admin)->get('/admin/konten/artikel/tambah')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Konten/Artikel/Form')
                ->where('artikel', null)
                ->has('kategori', 1));

        $this->actingAs($admin)->get("/admin/konten/artikel/{$artikel->id}/ubah")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Konten/Artikel/Form')
                ->where('artikel.judul', 'Judul Awal')
                ->where('artikel.slug', 'judul-awal')
                ->where('artikel.kategori_artikel_id', $kategori->id)
                ->where('artikel.diterbitkan_pada', '2026-12-01T15:30'));
    }

    public function test_ubah_isi_saja_panjang_sama_tercatat_audit(): void
    {
        $admin = User::factory()->admin()->create();
        // Semua kolom lain sama persis dengan muatan; hanya isi yang
        // berubah, dengan panjang yang sama persis.
        $artikel = Artikel::create([
            'judul' => 'Gotong Royong Membersihkan Sungai',
            'slug' => 'gotong-royong-membersihkan-sungai',
            'ringkasan' => 'Warga bergotong royong membersihkan sungai desa.',
            'isi' => 'Warga berkumpul di balai desa.',
            'status' => Artikel::STATUS_DRAF,
        ]);

        $this->actingAs($admin)
            ->put("/admin/konten/artikel/{$artikel->id}", $this->muatanArtikel([
                'isi' => 'Warga berkumpul di balai kota.',
            ]))
            ->assertRedirect('/admin/konten/artikel')
            ->assertSessionHasNoErrors();

        $log = AuditLog::where('aksi', 'artikel_diubah')
            ->where('model_id', $artikel->id)->sole();
        $this->assertArrayHasKey('isi', $log->perubahan);
        [$sebelum, $sesudah] = $log->perubahan['isi'];
        $this->assertNotSame($sebelum, $sesudah);
        // Panjang sama, jadi pembedanya harus sidik isi (hash).
        $this->assertStringContainsString('30 karakter', $sebelum);
        $this->assertStringContainsString('30 karakter', $sesudah);
    }

    public function test_gagal_tulis_foto_sampul_tidak_menyimpan_artikel(): void
    {
        $admin = User::factory()->admin()->create();
        // Disk menolak menulis (mis. folder tidak dapat ditulis di
        // hosting): put mengembalikan false.
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('put')->andReturnFalse();
        Storage::shouldReceive('disk')->with('public')->andReturn($disk);

        $this->actingAs($admin)->post('/admin/konten/artikel', $this->muatanArtikel([
            'foto_sampul' => $this->jpegDenganExif(),
        ]))->assertSessionHasErrors('foto_sampul');

        // Tidak ada sukses palsu: artikel (dan path fotonya) tidak
        // tersimpan.
        $this->assertDatabaseCount('artikel', 0);
        $this->assertStringContainsString(
            'gagal disimpan',
            (string) session('errors')->first('foto_sampul'),
        );
    }

    public function test_foto_sampul_dimensi_berlebih_dan_svg_ditolak_tanpa_berkas_yatim(): void
    {
        Storage::fake('public');
        $admin = User::factory()->admin()->create();

        // Kepala PNG mengaku 6000x6000 (36 megapiksel): lolos batas
        // sisi validasi, tetapi total pikselnya berlebih untuk
        // di-decode GD di hosting bersama.
        $ihdr = pack('NNCCCCC', 6000, 6000, 8, 2, 0, 0, 0);
        $png = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.$ihdr
            .pack('N', crc32('IHDR'.$ihdr));
        $pathPng = tempnam(sys_get_temp_dir(), 'sampul');
        file_put_contents($pathPng, $png);
        $this->actingAs($admin)->post('/admin/konten/artikel', $this->muatanArtikel([
            'foto_sampul' => new UploadedFile($pathPng, 'raksasa.png', 'image/png', null, true),
        ]))->assertSessionHasErrors('foto_sampul');
        $this->assertStringContainsString(
            'megapiksel',
            (string) session('errors')->first('foto_sampul'),
        );

        // SVG dapat memuat skrip: ditolak.
        $pathSvg = tempnam(sys_get_temp_dir(), 'sampul');
        file_put_contents(
            $pathSvg,
            '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10">'
            .'<script>alert(1)</script></svg>',
        );
        $this->actingAs($admin)->post('/admin/konten/artikel', $this->muatanArtikel([
            'foto_sampul' => new UploadedFile($pathSvg, 'sampul.svg', 'image/svg+xml', null, true),
        ]))->assertSessionHasErrors('foto_sampul');

        $this->assertDatabaseCount('artikel', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }
}
