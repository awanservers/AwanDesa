<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\PengaturanDesa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PengaturanDesaTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, string> */
    private function identitas(): array
    {
        return [
            'nama_desa' => 'Sukamaju',
            'kecamatan' => 'Cibinong',
            'kabupaten' => 'Bogor',
            'provinsi' => 'Jawa Barat',
            'kode_wilayah' => '32.01.01.2001',
            'alamat' => 'Jalan Raya Desa Nomor 1',
            'telepon' => '(0251) 123-456',
            'email' => 'desa@example.id',
            'website' => 'https://sukamaju.example.id',
            'nama_kepala_desa' => 'Budi Santoso',
            'kode_pos' => '16911',
            'kode_desa_singkat' => 'Ds-Sukamaju',
            'pola_nomor_surat' => '{kode}/{nomor_urut}/{kode_desa}/{bulan_romawi}/{tahun}',
            'versi_dasar' => 1,
        ];
    }

    public function test_tamu_dan_operator_tanpa_izin_lihat_ditolak(): void
    {
        $this->get('/admin/pengaturan/desa')->assertRedirect('/login');

        $operator = User::factory()->operatorDenganIzin(['pengaturan.ubah'])->create();
        $this->actingAs($operator)->get('/admin/pengaturan/desa')->assertForbidden();
    }

    public function test_operator_lihat_saja_dapat_melihat_tetapi_tidak_mengubah(): void
    {
        $this->withoutVite();
        PengaturanDesa::factory()->create(['nama_desa' => 'Sukamaju']);
        $operator = User::factory()->operatorDenganIzin(['pengaturan.lihat'])->create();

        $this->actingAs($operator)->get('/admin/pengaturan/desa')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengaturan/Desa')
                ->where('pengaturan.nama_desa', 'Sukamaju')
                ->where('pengaturan.kode_pos', null)
                ->where('pengaturan.kode_desa_singkat', null)
                ->where(
                    'pengaturan.pola_nomor_surat',
                    '{kode}/{nomor_urut}/{kode_desa}/{bulan_romawi}/{tahun}'
                )
                ->where('dapat_ubah', false));

        $this->actingAs($operator)->post('/admin/pengaturan/desa', $this->identitas())
            ->assertForbidden();
    }

    public function test_admin_mengubah_identitas_dengan_trim_dan_audit(): void
    {
        $admin = User::factory()->admin()->create(['username' => 'admin.desa']);
        $pengaturan = PengaturanDesa::factory()->terpasang()->create([
            'nama_desa' => 'Nama Lama',
        ]);
        $terpasangAt = $pengaturan->terpasang_at;

        $data = $this->identitas();
        $data['nama_desa'] = '  Sukamaju  ';
        // Kolom pemasangan dan logo_path tidak boleh diubah lewat form.
        $data['terpasang_at'] = null;
        $data['versi_terpasang'] = '9.9.9';
        $data['logo_path'] = 'logo/sisipan.png';

        $this->actingAs($admin)->post('/admin/pengaturan/desa', $data)
            ->assertRedirect('/admin/pengaturan/desa')
            ->assertSessionHas('status');

        $pengaturan->refresh();
        $this->assertSame('Sukamaju', $pengaturan->nama_desa);
        $this->assertSame('Budi Santoso', $pengaturan->nama_kepala_desa);
        $this->assertTrue($pengaturan->terpasang_at->equalTo($terpasangAt));
        $this->assertSame('0.7.1', $pengaturan->versi_terpasang);
        $this->assertNull($pengaturan->logo_path);
        $this->assertDatabaseCount('pengaturan_desa', 1);
        $this->assertDatabaseHas('audit_log', [
            'user_id' => $admin->id,
            'username' => 'admin.desa',
            'aksi' => 'pengaturan_desa_diubah',
            'model_id' => $pengaturan->id,
        ]);
        $audit = AuditLog::where('aksi', 'pengaturan_desa_diubah')->firstOrFail();
        $this->assertSame(['Nama Lama', 'Sukamaju'], $audit->perubahan['nama_desa']);
    }

    public function test_validasi_identitas_desa(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/pengaturan/desa', [
            'nama_desa' => '',
            'kecamatan' => str_repeat('a', 101),
            'kabupaten' => 'Bogor',
            'provinsi' => 'Jawa Barat',
            'kode_wilayah' => str_repeat('1', 21),
            'alamat' => str_repeat('a', 256),
            'telepon' => 'telepon-abc',
            'email' => 'bukan-email',
            'website' => 'bukan-url',
            'nama_kepala_desa' => str_repeat('a', 101),
        ])->assertSessionHasErrors([
            'nama_desa', 'kecamatan', 'kode_wilayah', 'alamat',
            'telepon', 'email', 'website', 'nama_kepala_desa',
        ]);
    }

    public function test_menyimpan_kode_pos_kode_desa_singkat_dan_pola_nomor_surat(): void
    {
        $admin = User::factory()->admin()->create();
        PengaturanDesa::factory()->terpasang()->create();

        $data = $this->identitas();
        $data['kode_desa_singkat'] = 'Ds-Skm';
        $data['pola_nomor_surat'] = '{kode}/{nomor_urut}/{tahun}';

        $this->actingAs($admin)->post('/admin/pengaturan/desa', $data)
            ->assertRedirect('/admin/pengaturan/desa')
            ->assertSessionHasNoErrors();

        $pengaturan = PengaturanDesa::current();
        $this->assertSame('16911', $pengaturan->kode_pos);
        $this->assertSame('Ds-Skm', $pengaturan->kode_desa_singkat);
        $this->assertSame('{kode}/{nomor_urut}/{tahun}', $pengaturan->pola_nomor_surat);
        $audit = AuditLog::where('aksi', 'pengaturan_desa_diubah')->firstOrFail();
        $this->assertSame([null, '16911'], $audit->perubahan['kode_pos']);
    }

    public function test_kode_desa_singkat_dan_pola_dibuatkan_bila_kosong(): void
    {
        $admin = User::factory()->admin()->create();
        PengaturanDesa::factory()->terpasang()->create();

        $data = $this->identitas();
        $data['kode_desa_singkat'] = '';
        $data['pola_nomor_surat'] = '';

        $this->actingAs($admin)->post('/admin/pengaturan/desa', $data)
            ->assertRedirect('/admin/pengaturan/desa')
            ->assertSessionHasNoErrors();

        $pengaturan = PengaturanDesa::current();
        // Nilai awal kode desa singkat diturunkan dari nama desa.
        $this->assertSame('Ds-Sukamaju', $pengaturan->kode_desa_singkat);
        $this->assertSame(
            '{kode}/{nomor_urut}/{kode_desa}/{bulan_romawi}/{tahun}',
            $pengaturan->pola_nomor_surat
        );
    }

    public function test_validasi_kode_pos_kode_desa_singkat_dan_pola_nomor_surat(): void
    {
        $admin = User::factory()->admin()->create();
        PengaturanDesa::factory()->terpasang()->create();

        $data = $this->identitas();
        $data['kode_pos'] = '1691';
        $data['kode_desa_singkat'] = 'Ds/Skm';
        // Tanpa {nomor_urut} nomor surat akan berulang.
        $data['pola_nomor_surat'] = '{kode}/{tahun}';
        $this->actingAs($admin)->post('/admin/pengaturan/desa', $data)
            ->assertSessionHasErrors([
                'kode_pos', 'kode_desa_singkat', 'pola_nomor_surat',
            ]);

        $data = $this->identitas();
        $data['pola_nomor_surat'] = '{nomor_urut}/{acak}';
        $this->actingAs($admin)->post('/admin/pengaturan/desa', $data)
            ->assertSessionHasErrors('pola_nomor_surat');

        $pesan = (string) session('errors')->first('pola_nomor_surat');
        $this->assertStringNotContainsString('validation.', $pesan);

        // Kurung kurawal tidak seimbang harus ditolak saat simpan,
        // bukan lolos lalu macet di halaman Buat Surat.
        foreach (['{nomor_urut', '{nomor_urut}}', '{{nomor_urut}'] as $polaRusak) {
            $data = $this->identitas();
            $data['pola_nomor_surat'] = $polaRusak;
            $this->actingAs($admin)->post('/admin/pengaturan/desa', $data)
                ->assertSessionHasErrors('pola_nomor_surat');
        }
    }

    public function test_unggah_logo_menyimpan_di_storage_publik_dan_menghapus_logo_lama(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('logo/lama.png', 'lama');
        $admin = User::factory()->admin()->create();
        $pengaturan = PengaturanDesa::factory()->create(['logo_path' => 'logo/lama.png']);

        $data = $this->identitas();
        $data['logo'] = UploadedFile::fake()->image('logo desa.png', 120, 120);

        $this->actingAs($admin)->post('/admin/pengaturan/desa', $data)
            ->assertRedirect('/admin/pengaturan/desa');

        $pengaturan->refresh();
        $this->assertNotNull($pengaturan->logo_path);
        $this->assertStringStartsWith('logo/', $pengaturan->logo_path);
        $this->assertStringNotContainsString('logo desa', $pengaturan->logo_path);
        Storage::disk('public')->assertExists($pengaturan->logo_path);
        Storage::disk('public')->assertMissing('logo/lama.png');
        $this->assertDatabaseHas('audit_log', ['aksi' => 'pengaturan_desa_diubah']);
    }

    public function test_logo_bukan_gambar_atau_terlalu_besar_ditolak_tanpa_menghapus_logo_lama(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('logo/lama.png', 'lama');
        $admin = User::factory()->admin()->create();
        PengaturanDesa::factory()->create(['logo_path' => 'logo/lama.png']);

        $data = $this->identitas();
        $data['logo'] = UploadedFile::fake()->create('logo.php', 10, 'application/x-php');
        $this->actingAs($admin)->post('/admin/pengaturan/desa', $data)
            ->assertSessionHasErrors('logo');

        $data['logo'] = UploadedFile::fake()->image('logo.svg', 10, 10);
        $this->actingAs($admin)->post('/admin/pengaturan/desa', $data)
            ->assertSessionHasErrors('logo');

        $data['logo'] = UploadedFile::fake()->image('besar.png', 10, 10)->size(2049);
        $this->actingAs($admin)->post('/admin/pengaturan/desa', $data)
            ->assertSessionHasErrors('logo');

        $this->assertSame('logo/lama.png', PengaturanDesa::current()->logo_path);
        Storage::disk('public')->assertExists('logo/lama.png');
    }

    public function test_simpan_dengan_versi_basi_ditolak_dan_logo_baru_dibersihkan(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('logo/lama.png', 'lama');
        $admin = User::factory()->admin()->create();
        PengaturanDesa::factory()->create(['logo_path' => 'logo/lama.png']);

        // Penyimpanan pertama menaikkan versi; yang kedua memakai versi
        // dasar lama sehingga harus ditolak di dalam transaksi.
        $this->actingAs($admin)->post('/admin/pengaturan/desa', $this->identitas())
            ->assertRedirect('/admin/pengaturan/desa')->assertSessionHasNoErrors();
        $this->assertSame(2, PengaturanDesa::current()->versi);

        $data = $this->identitas();
        $data['nama_desa'] = 'Nama Penimpa';
        $data['logo'] = UploadedFile::fake()->image('baru.png', 60, 60);
        $this->actingAs($admin)->post('/admin/pengaturan/desa', $data)
            ->assertSessionHasErrors('pengaturan');

        $pengaturan = PengaturanDesa::current();
        $this->assertSame('Sukamaju', $pengaturan->nama_desa);
        $this->assertSame('logo/lama.png', $pengaturan->logo_path);
        Storage::disk('public')->assertExists('logo/lama.png');
        $this->assertCount(1, Storage::disk('public')->files('logo'));
    }

    public function test_logo_melebihi_batas_dimensi_ditolak(): void
    {
        Storage::fake('public');
        $admin = User::factory()->admin()->create();
        PengaturanDesa::factory()->create();

        $data = $this->identitas();
        $data['logo'] = UploadedFile::fake()->image('lebar.png', 2001, 10);
        $this->actingAs($admin)->post('/admin/pengaturan/desa', $data)
            ->assertSessionHasErrors('logo');
    }

    public function test_logo_jpg_dan_webp_asli_diterima(): void
    {
        Storage::fake('public');
        $admin = User::factory()->admin()->create();
        PengaturanDesa::factory()->create();

        foreach (['jpg', 'webp'] as $index => $format) {
            $data = $this->identitas();
            $data['versi_dasar'] = $index + 1;
            $data['logo'] = $this->berkasGambar($format, 40, 40);
            $this->actingAs($admin)->post('/admin/pengaturan/desa', $data)
                ->assertRedirect('/admin/pengaturan/desa')->assertSessionHasNoErrors();
            $path = PengaturanDesa::current()->logo_path;
            $this->assertStringEndsWith(".{$format}", (string) $path);
            Storage::disk('public')->assertExists($path);
        }
    }

    public function test_logo_dikodekan_ulang_sehingga_muatan_tambahan_hilang(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD tidak tersedia.');
        }
        Storage::fake('public');
        $admin = User::factory()->admin()->create();
        PengaturanDesa::factory()->create();

        $data = $this->identitas();
        $data['logo'] = $this->berkasGambar('png', 40, 40, '<?php echo "sisipan";');
        $this->actingAs($admin)->post('/admin/pengaturan/desa', $data)
            ->assertRedirect('/admin/pengaturan/desa')->assertSessionHasNoErrors();

        $isi = Storage::disk('public')->get(PengaturanDesa::current()->logo_path);
        $this->assertStringNotContainsString('sisipan', $isi);
        $this->assertNotFalse(imagecreatefromstring($isi));
    }

    private function berkasGambar(string $format, int $lebar, int $tinggi, string $muatan = ''): UploadedFile
    {
        $gambar = imagecreatetruecolor($lebar, $tinggi);
        $path = tempnam(sys_get_temp_dir(), 'logo-uji-');
        match ($format) {
            'jpg' => imagejpeg($gambar, $path, 90),
            'webp' => imagewebp($gambar, $path, 90),
            default => imagepng($gambar, $path),
        };
        imagedestroy($gambar);
        if ($muatan !== '') {
            file_put_contents($path, $muatan, FILE_APPEND);
        }

        return new UploadedFile($path, "logo.{$format}", null, null, true);
    }

    public function test_logo_dapat_dihapus(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('logo/lama.png', 'lama');
        $admin = User::factory()->admin()->create();
        PengaturanDesa::factory()->create(['logo_path' => 'logo/lama.png']);

        $data = $this->identitas();
        $data['hapus_logo'] = true;

        $this->actingAs($admin)->post('/admin/pengaturan/desa', $data)
            ->assertRedirect('/admin/pengaturan/desa');

        $this->assertNull(PengaturanDesa::current()->logo_path);
        Storage::disk('public')->assertMissing('logo/lama.png');
    }
}
