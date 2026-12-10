<?php

namespace Tests\Feature;

use App\Models\KategoriReferensi as Kategori;
use App\Models\Penduduk;
use App\Models\User;
use App\Services\ImportPendudukService;
use App\Services\StatistikService;
use App\Support\KategoriReferensi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class KategoriMasterTest extends TestCase
{
    use RefreshDatabase;

    public function test_izin_kategori_dan_admin_mengelola_kategori(): void
    {
        $this->withoutVite();
        $tanpaIzin = User::factory()->operatorDenganIzin(['penduduk.lihat'])->create();
        $this->actingAs($tanpaIzin)->get('/admin/pengaturan/kategori')->assertForbidden();
        $this->actingAs($tanpaIzin)->post('/admin/pengaturan/kategori', [
            'jenis' => 'agama', 'nama' => 'Kepercayaan Lokal',
        ])->assertForbidden();

        $lihatSaja = User::factory()->operatorDenganIzin(['kategori.lihat'])->create();
        $this->actingAs($lihatSaja)->get('/admin/pengaturan/kategori')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengaturan/Kategori')
                ->where('izin.ubah', false)
                ->has('jenis', count(KategoriReferensi::LABEL)));
        $this->actingAs($lihatSaja)->post('/admin/pengaturan/kategori', [
            'jenis' => 'agama', 'nama' => 'Kepercayaan Lokal',
        ])->assertForbidden();

        // Operator Website memegang pengaturan.lihat tetapi tidak
        // boleh membuka Kategori Master (QA akun v0.7.4).
        $website = User::factory()->denganPeran('operator-website')->create();
        $this->actingAs($website)->get('/admin/pengaturan/kategori')
            ->assertForbidden();
        $this->actingAs($website)->post('/admin/pengaturan/kategori', [
            'jenis' => 'agama', 'nama' => 'Kepercayaan Lokal',
        ])->assertForbidden();

        $pengelola = User::factory()->operatorDenganIzin([
            'kategori.lihat', 'kategori.ubah',
        ])->create();
        $this->actingAs($pengelola)->post('/admin/pengaturan/kategori', [
            'jenis' => 'agama', 'nama' => 'Kepercayaan Lokal',
        ])->assertRedirect('/admin/pengaturan/kategori')->assertSessionHasNoErrors();
        $kategori = Kategori::where('nama', 'Kepercayaan Lokal')->firstOrFail();
        $this->assertTrue($kategori->aktif);
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'kategori_dibuat', 'model_id' => $kategori->id,
            'user_id' => $pengelola->id,
        ]);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->put("/admin/pengaturan/kategori/{$kategori->id}", [
            'nama' => 'Kepercayaan Leluhur', 'urutan' => 3,
        ])->assertSessionHasNoErrors();
        $kategori->refresh();
        $this->assertSame('Kepercayaan Leluhur', $kategori->nama);
        // Kode tetap agar import lama tetap menemukan kategori ini.
        $this->assertSame('kepercayaan-lokal', $kategori->kode);
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'kategori_diubah', 'model_id' => $kategori->id,
        ]);
    }

    public function test_nama_ganda_dan_jenis_ngawur_ditolak(): void
    {
        $admin = User::factory()->admin()->create();
        KategoriReferensi::sinkronkan();

        $this->actingAs($admin)->post('/admin/pengaturan/kategori', [
            'jenis' => 'agama', 'nama' => 'islam',
        ])->assertSessionHasErrors('nama');
        $this->actingAs($admin)->post('/admin/pengaturan/kategori', [
            'jenis' => 'jenis_ngawur', 'nama' => 'Apa Saja',
        ])->assertSessionHasErrors('jenis');
    }

    public function test_terpakai_tidak_bisa_hapus_keras_tetapi_bisa_nonaktif(): void
    {
        $admin = User::factory()->admin()->create();
        $kategori = Kategori::create([
            'jenis' => 'agama', 'kode' => 'kepercayaan-lokal',
            'nama' => 'Kepercayaan Lokal', 'urutan' => 50, 'aktif' => true,
        ]);
        Penduduk::factory()->create(['agama_id' => $kategori->id]);

        $this->actingAs($admin)->delete("/admin/pengaturan/kategori/{$kategori->id}")
            ->assertSessionHasErrors('kategori');
        $this->assertNotNull(Kategori::find($kategori->id));

        $this->actingAs($admin)
            ->post("/admin/pengaturan/kategori/{$kategori->id}/nonaktifkan")
            ->assertSessionHasNoErrors();
        $this->assertFalse($kategori->fresh()->aktif);
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'kategori_dinonaktifkan', 'model_id' => $kategori->id,
        ]);

        // Formulir tidak lagi menawarkan, statistik tetap menghitung.
        $pilihan = collect(KategoriReferensi::pilihan()['agama'])
            ->pluck('nama')->all();
        $this->assertNotContains('Kepercayaan Lokal', $pilihan);
        $baris = app(StatistikService::class)
            ->perKategori('agama', Carbon::parse('2026-12-09'));
        $this->assertSame(
            1,
            collect($baris)->firstWhere('label', 'Kepercayaan Lokal (nonaktif)')['jumlah'],
        );

        // Template import mengikuti kategori aktif saja.
        $path = tempnam(sys_get_temp_dir(), 'template-').'.xlsx';
        app(ImportPendudukService::class)->buatTemplate($path);
        $reader = new Reader;
        $reader->open($path);
        $teks = '';
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                foreach ($row->getCells() as $cell) {
                    $teks .= (string) $cell->getValue().' ';
                }
            }
        }
        $reader->close();
        @unlink($path);
        $this->assertStringNotContainsString('Kepercayaan Lokal', $teks);
        $this->assertStringContainsString('Islam', $teks);

        $this->actingAs($admin)
            ->post("/admin/pengaturan/kategori/{$kategori->id}/aktifkan")
            ->assertSessionHasNoErrors();
        $this->assertTrue($kategori->fresh()->aktif);
    }

    public function test_belum_terpakai_bisa_dihapus_dan_tercatat_audit(): void
    {
        $admin = User::factory()->admin()->create();
        $kategori = Kategori::create([
            'jenis' => 'pekerjaan', 'kode' => 'pengrajin-bambu',
            'nama' => 'Pengrajin Bambu', 'urutan' => 90, 'aktif' => true,
        ]);

        $this->actingAs($admin)->delete("/admin/pengaturan/kategori/{$kategori->id}")
            ->assertRedirect('/admin/pengaturan/kategori')
            ->assertSessionHasNoErrors();
        $this->assertNull(Kategori::find($kategori->id));
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'kategori_dihapus', 'model_id' => $kategori->id,
        ]);
        // Kategori buatan admin bukan baku: tidak perlu tombstone.
        $this->assertDatabaseMissing('kategori_baku_terhapus', [
            'jenis' => 'pekerjaan', 'kode' => 'pengrajin-bambu',
        ]);
    }

    public function test_kategori_baku_dihapus_tidak_hidup_lagi_saat_sinkronisasi(): void
    {
        $admin = User::factory()->admin()->create();
        KategoriReferensi::sinkronkan();
        $baku = Kategori::where('jenis', 'agama')
            ->where('kode', 'kepercayaan-lainnya')->firstOrFail();

        $this->actingAs($admin)->delete("/admin/pengaturan/kategori/{$baku->id}")
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('kategori_baku_terhapus', [
            'jenis' => 'agama', 'kode' => 'kepercayaan-lainnya',
        ]);

        // Sinkronisasi yang dijalankan update/restore tidak boleh
        // menghidupkan kembali kategori baku yang sengaja dihapus,
        // sementara kategori baku lain tetap utuh.
        KategoriReferensi::sinkronkan();
        $this->assertDatabaseMissing('kategori_referensi', [
            'jenis' => 'agama', 'kode' => 'kepercayaan-lainnya',
        ]);
        $this->assertDatabaseHas('kategori_referensi', [
            'jenis' => 'agama', 'kode' => 'islam',
        ]);

        // Admin membuat ulang secara eksplisit: tombstone gugur dan
        // sinkronisasi berikutnya mempertahankannya sebagai satu baris.
        $this->actingAs($admin)->post('/admin/pengaturan/kategori', [
            'jenis' => 'agama', 'nama' => 'Kepercayaan Lainnya',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('kategori_baku_terhapus', [
            'jenis' => 'agama', 'kode' => 'kepercayaan-lainnya',
        ]);
        KategoriReferensi::sinkronkan();
        $this->assertSame(1, Kategori::where('jenis', 'agama')
            ->where('kode', 'kepercayaan-lainnya')->count());
    }
}
