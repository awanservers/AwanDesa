<?php

namespace Tests\Feature;

use App\Models\Agenda;
use App\Models\AuditLog;
use App\Models\Galeri;
use App\Models\PengaturanDesa;
use App\Models\Pengumuman;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Task 4 fase 3: admin galeri, agenda, pengumuman, dan sambutan
 * kepala desa + foto sampul beranda di menu Konten. Izin modul
 * konten per aksi, foto aman (EXIF hilang, nama acak), validasi
 * waktu agenda dan masa tampil pengumuman, audit log perubahan.
 */
class KontenGaleriAgendaPengumumanTest extends TestCase
{
    use RefreshDatabase;

    private function jpegDenganExif(string $penanda): UploadedFile
    {
        $gambar = imagecreatetruecolor(40, 30);
        ob_start();
        imagejpeg($gambar);
        $jpeg = (string) ob_get_clean();
        imagedestroy($gambar);
        $payload = "Exif\0\0{$penanda}";
        $jpegExif = substr($jpeg, 0, 2)."\xFF\xE1"
            .pack('n', strlen($payload) + 2).$payload.substr($jpeg, 2);
        $path = tempnam(sys_get_temp_dir(), 'konten');
        file_put_contents($path, $jpegExif);

        // Nama asli sengaja mencurigakan: nama tersimpan harus acak
        // buatan server, bukan nama unggahan.
        return new UploadedFile($path, 'foto-liburan-saya.jpg', 'image/jpeg', null, true);
    }

    /** @param  array<string, mixed>  $timpah
     * @return array<string, mixed> */
    private function muatanAgenda(array $timpah = []): array
    {
        return array_merge([
            'judul' => 'Musyawarah Dusun',
            'mulai_pada' => '2026-12-20T19:30',
            'selesai_pada' => '2026-12-20T21:00',
            'lokasi' => 'Balai Desa',
            'keterangan' => 'Membahas jadwal ronda.',
        ], $timpah);
    }

    /** @param  array<string, mixed>  $timpah
     * @return array<string, mixed> */
    private function muatanPengumuman(array $timpah = []): array
    {
        return array_merge([
            'judul' => 'Pelayanan Libur Tahun Baru',
            'isi' => 'Kantor desa tutup pada 1 Januari.',
            'mulai_tampil_pada' => '2026-12-28T08:00',
            'berakhir_tampil_pada' => '2027-01-02T08:00',
        ], $timpah);
    }

    public function test_izin_konten_mengatur_akses_galeri_agenda_pengumuman_sambutan(): void
    {
        $this->withoutVite();
        Storage::fake('public');
        $galeri = Galeri::factory()->create();
        $agenda = Agenda::factory()->create();
        $pengumuman = Pengumuman::factory()->create();

        $tanpaIzin = User::factory()->operatorDenganIzin(['penduduk.lihat'])->create();
        foreach (['galeri', 'agenda', 'pengumuman', 'sambutan'] as $bagian) {
            $this->actingAs($tanpaIzin)->get("/admin/konten/{$bagian}")
                ->assertForbidden();
        }
        $this->actingAs($tanpaIzin)->post('/admin/konten/agenda', $this->muatanAgenda())
            ->assertForbidden();
        $this->actingAs($tanpaIzin)->post('/admin/konten/pengumuman', $this->muatanPengumuman())
            ->assertForbidden();
        $this->actingAs($tanpaIzin)->post('/admin/konten/sambutan', [
            'sambutan_kepala_desa' => 'Selamat datang.',
        ])->assertForbidden();

        // Lihat saja: semua daftar terbuka, semua aksi ubah tertutup.
        $lihatSaja = User::factory()->operatorDenganIzin(['konten.lihat'])->create();
        $this->actingAs($lihatSaja)->get('/admin/konten/galeri')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Konten/Galeri/Index')
                ->where('izin.tambah', false)
                ->where('izin.ubah', false)
                ->where('izin.hapus', false)
                ->has('galeri', 1));
        $this->actingAs($lihatSaja)->get('/admin/konten/agenda')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Konten/Agenda/Index')
                ->has('agenda', 1));
        $this->actingAs($lihatSaja)->get('/admin/konten/pengumuman')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Konten/Pengumuman/Index')
                ->has('pengumuman', 1));
        $this->actingAs($lihatSaja)->get('/admin/konten/sambutan')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Konten/Sambutan')
                ->where('izin.ubah', false));
        $this->actingAs($lihatSaja)->get('/admin/konten/galeri/tambah')->assertForbidden();
        $this->actingAs($lihatSaja)->get('/admin/konten/agenda/tambah')->assertForbidden();
        $this->actingAs($lihatSaja)->get('/admin/konten/pengumuman/tambah')->assertForbidden();
        $this->actingAs($lihatSaja)
            ->post("/admin/konten/galeri/{$galeri->id}", ['keterangan' => 'Baru', 'urutan' => 1])
            ->assertForbidden();
        $this->actingAs($lihatSaja)
            ->put("/admin/konten/agenda/{$agenda->id}", $this->muatanAgenda())
            ->assertForbidden();
        $this->actingAs($lihatSaja)
            ->put("/admin/konten/pengumuman/{$pengumuman->id}", $this->muatanPengumuman())
            ->assertForbidden();
        $this->actingAs($lihatSaja)->delete("/admin/konten/galeri/{$galeri->id}")->assertForbidden();
        $this->actingAs($lihatSaja)->delete("/admin/konten/agenda/{$agenda->id}")->assertForbidden();
        $this->actingAs($lihatSaja)->delete("/admin/konten/pengumuman/{$pengumuman->id}")->assertForbidden();
        $this->actingAs($lihatSaja)->post('/admin/konten/sambutan', [
            'sambutan_kepala_desa' => 'Selamat datang.',
        ])->assertForbidden();

        // Tambah tanpa ubah/hapus: boleh membuat, tidak boleh mengubah
        // yang sudah ada maupun menyimpan sambutan.
        $penambah = User::factory()->operatorDenganIzin([
            'konten.lihat', 'konten.tambah',
        ])->create();
        $this->actingAs($penambah)->get('/admin/konten/agenda/tambah')->assertOk();
        $this->actingAs($penambah)->post('/admin/konten/agenda', $this->muatanAgenda())
            ->assertRedirect('/admin/konten/agenda')
            ->assertSessionHasNoErrors();
        $this->actingAs($penambah)
            ->put("/admin/konten/agenda/{$agenda->id}", $this->muatanAgenda())
            ->assertForbidden();
        $this->actingAs($penambah)->post('/admin/konten/sambutan', [
            'sambutan_kepala_desa' => 'Selamat datang.',
        ])->assertForbidden();

        $admin = User::factory()->admin()->create();
        foreach (['galeri', 'agenda', 'pengumuman', 'sambutan'] as $bagian) {
            $this->actingAs($admin)->get("/admin/konten/{$bagian}")->assertOk();
        }
    }

    public function test_tamu_diarahkan_login(): void
    {
        foreach (['galeri', 'agenda', 'pengumuman', 'sambutan'] as $bagian) {
            $this->get("/admin/konten/{$bagian}")->assertRedirect('/login');
        }
    }

    public function test_galeri_crud_foto_aman_urutan_dan_audit(): void
    {
        Storage::fake('public');
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/konten/galeri', [
            'foto' => $this->jpegDenganExif('PENANDA-EXIF-GALERI'),
            'keterangan' => 'Panen raya di sawah dusun dua',
        ])->assertRedirect('/admin/konten/galeri')->assertSessionHasNoErrors();

        $galeri = Galeri::firstOrFail();
        $this->assertStringStartsWith('konten/galeri/', $galeri->foto_path);
        $this->assertStringEndsWith('.jpg', $galeri->foto_path);
        $this->assertStringNotContainsString('foto-liburan-saya', $galeri->foto_path);
        Storage::disk('public')->assertExists($galeri->foto_path);
        $this->assertStringNotContainsString(
            'PENANDA-EXIF-GALERI',
            Storage::disk('public')->get($galeri->foto_path),
        );
        // Urutan kosong berarti sesudah foto terakhir.
        $this->assertSame(1, $galeri->urutan);
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'galeri_dibuat',
            'model_id' => $galeri->id,
            'user_id' => $admin->id,
        ]);

        // Ubah keterangan + urutan + ganti foto: berkas lama dibersihkan.
        $fotoLama = $galeri->foto_path;
        $this->actingAs($admin)->post("/admin/konten/galeri/{$galeri->id}", [
            'foto' => $this->jpegDenganExif('PENANDA-EXIF-GALERI-2'),
            'keterangan' => 'Panen raya 2026',
            'urutan' => 5,
        ])->assertRedirect('/admin/konten/galeri')->assertSessionHasNoErrors();

        $galeri->refresh();
        $this->assertSame('Panen raya 2026', $galeri->keterangan);
        $this->assertSame(5, $galeri->urutan);
        $this->assertNotSame($fotoLama, $galeri->foto_path);
        Storage::disk('public')->assertMissing($fotoLama);
        Storage::disk('public')->assertExists($galeri->foto_path);
        $this->assertStringNotContainsString(
            'PENANDA-EXIF-GALERI-2',
            Storage::disk('public')->get($galeri->foto_path),
        );
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'galeri_diubah',
            'model_id' => $galeri->id,
        ]);

        // Ubah tanpa foto baru: foto saat ini tetap dipakai.
        $fotoTetap = $galeri->foto_path;
        $this->actingAs($admin)->post("/admin/konten/galeri/{$galeri->id}", [
            'keterangan' => '',
            'urutan' => 2,
        ])->assertSessionHasNoErrors();
        $galeri->refresh();
        $this->assertSame($fotoTetap, $galeri->foto_path);
        $this->assertNull($galeri->keterangan);

        $this->actingAs($admin)->delete("/admin/konten/galeri/{$galeri->id}")
            ->assertRedirect('/admin/konten/galeri');
        $this->assertDatabaseMissing('galeri', ['id' => $galeri->id]);
        Storage::disk('public')->assertMissing($fotoTetap);
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'galeri_dihapus',
            'model_id' => $galeri->id,
        ]);
    }

    public function test_galeri_wajib_foto_saat_tambah_dan_menolak_bukan_gambar(): void
    {
        Storage::fake('public');
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/konten/galeri', [
            'keterangan' => 'Tanpa foto',
        ])->assertSessionHasErrors('foto');
        $this->assertSame(0, Galeri::count());

        $bukanGambar = UploadedFile::fake()->create('dokumen.pdf', 10, 'application/pdf');
        $this->actingAs($admin)->post('/admin/konten/galeri', [
            'foto' => $bukanGambar,
            'keterangan' => 'Bukan gambar',
        ])->assertSessionHasErrors('foto');
        $this->assertSame(0, Galeri::count());
    }

    public function test_daftar_galeri_urut_sesuai_urutan_tampil(): void
    {
        $this->withoutVite();
        Galeri::factory()->create(['keterangan' => 'Ketiga', 'urutan' => 3]);
        Galeri::factory()->create(['keterangan' => 'Pertama', 'urutan' => 1]);
        Galeri::factory()->create(['keterangan' => 'Kedua', 'urutan' => 2]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/admin/konten/galeri')
            ->assertInertia(fn (Assert $page) => $page
                ->where('galeri.0.keterangan', 'Pertama')
                ->where('galeri.1.keterangan', 'Kedua')
                ->where('galeri.2.keterangan', 'Ketiga'));
    }

    public function test_agenda_crud_dan_audit(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/konten/agenda', $this->muatanAgenda())
            ->assertRedirect('/admin/konten/agenda')
            ->assertSessionHasNoErrors();

        $agenda = Agenda::firstOrFail();
        $this->assertSame('Musyawarah Dusun', $agenda->judul);
        $this->assertSame('2026-12-20 12:30:00', $agenda->mulai_pada->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-20 14:00:00', $agenda->selesai_pada->format('Y-m-d H:i:s'));
        $this->assertSame('Balai Desa', $agenda->lokasi);
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'agenda_dibuat',
            'model_id' => $agenda->id,
            'user_id' => $admin->id,
        ]);

        $this->actingAs($admin)->put("/admin/konten/agenda/{$agenda->id}", $this->muatanAgenda([
            'judul' => 'Musyawarah Dusun Dua',
            'selesai_pada' => null,
            'lokasi' => '',
            'keterangan' => '',
        ]))->assertRedirect('/admin/konten/agenda')->assertSessionHasNoErrors();

        $agenda->refresh();
        $this->assertSame('Musyawarah Dusun Dua', $agenda->judul);
        $this->assertNull($agenda->selesai_pada);
        $this->assertNull($agenda->lokasi);
        $this->assertNull($agenda->keterangan);
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'agenda_diubah',
            'model_id' => $agenda->id,
        ]);

        $this->actingAs($admin)->delete("/admin/konten/agenda/{$agenda->id}")
            ->assertRedirect('/admin/konten/agenda');
        $this->assertDatabaseMissing('agenda', ['id' => $agenda->id]);
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'agenda_dihapus',
            'model_id' => $agenda->id,
        ]);
    }

    public function test_agenda_selesai_sebelum_mulai_ditolak(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/konten/agenda', $this->muatanAgenda([
            'mulai_pada' => '2026-12-20T21:00',
            'selesai_pada' => '2026-12-20T19:30',
        ]))->assertSessionHasErrors('selesai_pada');
        $this->assertSame(0, Agenda::count());

        // Selesai tepat saat mulai dan tanpa selesai sama-sama sah.
        $this->actingAs($admin)->post('/admin/konten/agenda', $this->muatanAgenda([
            'selesai_pada' => '2026-12-20T19:30',
        ]))->assertSessionHasNoErrors();
        $agenda = Agenda::firstOrFail();

        // Penolakan yang sama berlaku saat mengubah.
        $this->actingAs($admin)->put("/admin/konten/agenda/{$agenda->id}", $this->muatanAgenda([
            'mulai_pada' => '2026-12-21T09:00',
            'selesai_pada' => '2026-12-20T09:00',
        ]))->assertSessionHasErrors('selesai_pada');
        $this->assertSame(
            '2026-12-20 12:30:00',
            $agenda->fresh()->mulai_pada->format('Y-m-d H:i:s'),
        );

        // Judul hanya spasi dan mulai kosong juga ditolak.
        $this->actingAs($admin)->post('/admin/konten/agenda', $this->muatanAgenda([
            'judul' => '   ',
        ]))->assertSessionHasErrors('judul');
        $this->actingAs($admin)->post('/admin/konten/agenda', $this->muatanAgenda([
            'mulai_pada' => null,
        ]))->assertSessionHasErrors('mulai_pada');
    }

    public function test_pengumuman_crud_masa_tampil_dan_audit(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/konten/pengumuman', $this->muatanPengumuman())
            ->assertRedirect('/admin/konten/pengumuman')
            ->assertSessionHasNoErrors();

        $pengumuman = Pengumuman::firstOrFail();
        $this->assertSame('2026-12-28 01:00:00', $pengumuman->mulai_tampil_pada->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-02 01:00:00', $pengumuman->berakhir_tampil_pada->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'pengumuman_dibuat',
            'model_id' => $pengumuman->id,
            'user_id' => $admin->id,
        ]);

        // Tanpa batas masa tampil berarti selalu tampil.
        $this->actingAs($admin)->put("/admin/konten/pengumuman/{$pengumuman->id}", $this->muatanPengumuman([
            'mulai_tampil_pada' => null,
            'berakhir_tampil_pada' => null,
        ]))->assertSessionHasNoErrors();
        $pengumuman->refresh();
        $this->assertNull($pengumuman->mulai_tampil_pada);
        $this->assertNull($pengumuman->berakhir_tampil_pada);
        $this->assertTrue($pengumuman->aktifPublik());
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'pengumuman_diubah',
            'model_id' => $pengumuman->id,
        ]);

        $this->actingAs($admin)->delete("/admin/konten/pengumuman/{$pengumuman->id}")
            ->assertRedirect('/admin/konten/pengumuman');
        $this->assertDatabaseMissing('pengumuman', ['id' => $pengumuman->id]);
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'pengumuman_dihapus',
            'model_id' => $pengumuman->id,
        ]);
    }

    public function test_pengumuman_berakhir_sebelum_mulai_ditolak(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/konten/pengumuman', $this->muatanPengumuman([
            'mulai_tampil_pada' => '2027-01-02T08:00',
            'berakhir_tampil_pada' => '2026-12-28T08:00',
        ]))->assertSessionHasErrors('berakhir_tampil_pada');
        $this->assertSame(0, Pengumuman::count());

        // Berakhir tepat saat mulai sah; satu sisi kosong juga sah.
        $this->actingAs($admin)->post('/admin/konten/pengumuman', $this->muatanPengumuman([
            'berakhir_tampil_pada' => '2026-12-28T08:00',
        ]))->assertSessionHasNoErrors();
        $pengumuman = Pengumuman::firstOrFail();

        $this->actingAs($admin)->put("/admin/konten/pengumuman/{$pengumuman->id}", $this->muatanPengumuman([
            'mulai_tampil_pada' => '2027-02-01T08:00',
            'berakhir_tampil_pada' => '2027-01-01T08:00',
        ]))->assertSessionHasErrors('berakhir_tampil_pada');
        $this->assertSame(
            '2026-12-28 01:00:00',
            $pengumuman->fresh()->mulai_tampil_pada->format('Y-m-d H:i:s'),
        );

        // Satu sisi masa tampil kosong tetap sah.
        $this->actingAs($admin)->post('/admin/konten/pengumuman', $this->muatanPengumuman([
            'mulai_tampil_pada' => null,
        ]))->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/admin/konten/pengumuman', $this->muatanPengumuman([
            'berakhir_tampil_pada' => null,
        ]))->assertSessionHasNoErrors();

        $this->actingAs($admin)->post('/admin/konten/pengumuman', $this->muatanPengumuman([
            'isi' => '   ',
        ]))->assertSessionHasErrors('isi');
    }

    public function test_status_tampil_pengumuman_di_daftar_admin(): void
    {
        $this->withoutVite();
        $this->travelTo('2026-12-10 12:00:00');
        Pengumuman::factory()->create([
            'judul' => 'Sedang tampil',
            'mulai_tampil_pada' => now()->subDay(),
            'berakhir_tampil_pada' => now()->addDay(),
        ]);
        Pengumuman::factory()->create([
            'judul' => 'Belum tampil',
            'mulai_tampil_pada' => now()->addDay(),
            'berakhir_tampil_pada' => null,
        ]);
        Pengumuman::factory()->create([
            'judul' => 'Kedaluwarsa',
            'mulai_tampil_pada' => null,
            'berakhir_tampil_pada' => now()->subDay(),
        ]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/admin/konten/pengumuman')
            ->assertInertia(fn (Assert $page) => $page
                ->has('pengumuman', 3)
                ->where('pengumuman', fn ($daftar): bool => collect($daftar)
                    ->pluck('status_tampil', 'judul')
                    ->all() === [
                        'Kedaluwarsa' => 'kedaluwarsa',
                        'Belum tampil' => 'belum_tampil',
                        'Sedang tampil' => 'aktif',
                    ]));
    }

    public function test_sambutan_dan_foto_sampul_beranda_tersimpan_di_pengaturan_desa(): void
    {
        $this->withoutVite();
        Storage::fake('public');
        $pengaturan = PengaturanDesa::current();
        $pengaturan->update(['nama_kepala_desa' => 'Budi Santoso']);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/admin/konten/sambutan')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Konten/Sambutan')
                ->where('nama_kepala_desa', 'Budi Santoso')
                ->where('sambutan_kepala_desa', null)
                ->where('foto_sampul_url', null)
                ->where('izin.ubah', true));

        $this->actingAs($admin)->post('/admin/konten/sambutan', [
            'sambutan_kepala_desa' => "Selamat datang di desa kami.\n\nSemoga bermanfaat.",
            'foto_sampul' => $this->jpegDenganExif('PENANDA-EXIF-SAMPUL-BERANDA'),
        ])->assertRedirect('/admin/konten/sambutan')->assertSessionHasNoErrors();

        $pengaturan->refresh();
        $this->assertStringStartsWith(
            'Selamat datang di desa kami.',
            (string) $pengaturan->sambutan_kepala_desa,
        );
        $this->assertStringStartsWith('konten/beranda/', (string) $pengaturan->foto_sampul_beranda_path);
        Storage::disk('public')->assertExists($pengaturan->foto_sampul_beranda_path);
        $this->assertStringNotContainsString(
            'PENANDA-EXIF-SAMPUL-BERANDA',
            Storage::disk('public')->get($pengaturan->foto_sampul_beranda_path),
        );
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'sambutan_diubah',
            'model_id' => $pengaturan->id,
            'user_id' => $admin->id,
        ]);

        // Ganti foto: berkas lama dibersihkan. Teks sambutan tidak
        // disalin utuh ke audit log.
        $fotoLama = $pengaturan->foto_sampul_beranda_path;
        $this->actingAs($admin)->post('/admin/konten/sambutan', [
            'sambutan_kepala_desa' => $pengaturan->sambutan_kepala_desa,
            'foto_sampul' => $this->jpegDenganExif('PENANDA-EXIF-SAMPUL-2'),
        ])->assertSessionHasNoErrors();
        $pengaturan->refresh();
        $this->assertNotSame($fotoLama, $pengaturan->foto_sampul_beranda_path);
        Storage::disk('public')->assertMissing($fotoLama);
        $audit = AuditLog::where('aksi', 'sambutan_diubah')->latest('id')->firstOrFail();
        $this->assertStringNotContainsString(
            'Selamat datang',
            json_encode($audit->perubahan),
        );

        // Hapus foto dan kosongkan sambutan.
        $fotoTerakhir = $pengaturan->foto_sampul_beranda_path;
        $this->actingAs($admin)->post('/admin/konten/sambutan', [
            'sambutan_kepala_desa' => '',
            'hapus_foto_sampul' => true,
        ])->assertSessionHasNoErrors();
        $pengaturan->refresh();
        $this->assertNull($pengaturan->sambutan_kepala_desa);
        $this->assertNull($pengaturan->foto_sampul_beranda_path);
        Storage::disk('public')->assertMissing($fotoTerakhir);

        // Menyimpan tanpa perubahan tidak menambah audit.
        $jumlahAudit = AuditLog::where('aksi', 'sambutan_diubah')->count();
        $this->actingAs($admin)->post('/admin/konten/sambutan', [
            'sambutan_kepala_desa' => '',
        ])->assertSessionHasNoErrors();
        $this->assertSame(
            $jumlahAudit,
            AuditLog::where('aksi', 'sambutan_diubah')->count(),
        );

        // Bukan gambar ditolak dan tidak mengubah pengaturan.
        $this->actingAs($admin)->post('/admin/konten/sambutan', [
            'sambutan_kepala_desa' => 'Tetap',
            'foto_sampul' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('foto_sampul');
        $this->assertNull($pengaturan->fresh()->sambutan_kepala_desa);
    }
}
