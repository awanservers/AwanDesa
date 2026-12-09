<?php

namespace Tests\Feature;

use App\Models\Agenda;
use App\Models\Artikel;
use App\Models\Galeri;
use App\Models\KategoriArtikel;
use App\Models\PengaturanDesa;
use App\Models\Pengumuman;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\KatalogIzin;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Task 2 fase 3: skema konten website publik dan izin modul konten,
 * termasuk sinkronisasi izin pada instalasi lama yang update tanpa
 * menjalankan seeder.
 */
class KontenSkemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_tabel_dan_kolom_konten_tersedia(): void
    {
        foreach (['kategori_artikel', 'artikel', 'galeri', 'agenda', 'pengumuman'] as $tabel) {
            $this->assertTrue(Schema::hasTable($tabel), "Tabel {$tabel} harus ada");
        }

        $this->assertTrue(Schema::hasColumns('kategori_artikel', ['nama', 'slug', 'urutan']));
        $this->assertTrue(Schema::hasColumns('artikel', [
            'kategori_artikel_id', 'judul', 'slug', 'ringkasan', 'isi',
            'foto_sampul_path', 'status', 'diterbitkan_pada',
        ]));
        $this->assertTrue(Schema::hasColumns('galeri', ['foto_path', 'keterangan', 'urutan']));
        $this->assertTrue(Schema::hasColumns('agenda', [
            'judul', 'mulai_pada', 'selesai_pada', 'lokasi', 'keterangan',
        ]));
        $this->assertTrue(Schema::hasColumns('pengumuman', [
            'judul', 'isi', 'mulai_tampil_pada', 'berakhir_tampil_pada',
        ]));
        $this->assertTrue(Schema::hasColumns('pengaturan_desa', [
            'sambutan_kepala_desa', 'foto_sampul_beranda_path',
        ]));
    }

    public function test_sambutan_dan_sampul_beranda_bisa_disimpan_di_pengaturan(): void
    {
        $pengaturan = PengaturanDesa::current();
        $pengaturan->update([
            'sambutan_kepala_desa' => 'Selamat datang di desa kami.',
            'foto_sampul_beranda_path' => 'konten/sampul-abc.jpg',
        ]);

        $this->assertSame('Selamat datang di desa kami.', $pengaturan->fresh()->sambutan_kepala_desa);
        $this->assertSame('konten/sampul-abc.jpg', $pengaturan->fresh()->foto_sampul_beranda_path);
    }

    public function test_slug_artikel_dan_kategori_unik(): void
    {
        KategoriArtikel::create(['nama' => 'Berita', 'slug' => 'berita']);
        Artikel::create(['judul' => 'Satu', 'slug' => 'satu', 'isi' => 'Isi.']);

        $this->expectException(QueryException::class);
        KategoriArtikel::create(['nama' => 'Berita Lain', 'slug' => 'berita']);
    }

    public function test_slug_artikel_bentrok_ditolak_database(): void
    {
        Artikel::create(['judul' => 'Satu', 'slug' => 'sama', 'isi' => 'Isi.']);

        $this->expectException(QueryException::class);
        Artikel::create(['judul' => 'Dua', 'slug' => 'sama', 'isi' => 'Isi.']);
    }

    public function test_relasi_kategori_artikel_dan_hapus_kategori_tidak_menghapus_artikel(): void
    {
        $kategori = KategoriArtikel::create(['nama' => 'Berita', 'slug' => 'berita']);
        $artikel = Artikel::create([
            'kategori_artikel_id' => $kategori->id,
            'judul' => 'Gotong Royong',
            'slug' => 'gotong-royong',
            'isi' => 'Warga bergotong royong.',
        ]);

        $this->assertTrue($artikel->kategori->is($kategori));
        $this->assertTrue($kategori->artikel->contains($artikel));

        // Kategori terhapus: artikel tetap ada, hanya kehilangan kategori.
        $kategori->delete();
        $this->assertNull($artikel->fresh()->kategori_artikel_id);
        $this->assertDatabaseHas('artikel', ['id' => $artikel->id]);
    }

    public function test_scope_terbit_hanya_artikel_terbit_yang_sudah_waktunya(): void
    {
        Artikel::create([
            'judul' => 'Terbit', 'slug' => 'terbit', 'isi' => 'Isi.',
            'status' => Artikel::STATUS_TERBIT, 'diterbitkan_pada' => now()->subHour(),
        ]);
        Artikel::create([
            'judul' => 'Draf', 'slug' => 'draf', 'isi' => 'Isi.',
            'status' => Artikel::STATUS_DRAF, 'diterbitkan_pada' => now()->subHour(),
        ]);
        Artikel::create([
            'judul' => 'Terjadwal', 'slug' => 'terjadwal', 'isi' => 'Isi.',
            'status' => Artikel::STATUS_TERBIT, 'diterbitkan_pada' => now()->addDay(),
        ]);
        Artikel::create([
            'judul' => 'Tanpa Tanggal', 'slug' => 'tanpa-tanggal', 'isi' => 'Isi.',
            'status' => Artikel::STATUS_TERBIT, 'diterbitkan_pada' => null,
        ]);

        $this->assertSame(['terbit'], Artikel::terbit()->pluck('slug')->all());
    }

    public function test_scope_aktif_pengumuman_menghormati_masa_tampil(): void
    {
        Pengumuman::create(['judul' => 'Selalu', 'isi' => 'Isi.']);
        Pengumuman::create([
            'judul' => 'Sedang', 'isi' => 'Isi.',
            'mulai_tampil_pada' => now()->subDay(), 'berakhir_tampil_pada' => now()->addDay(),
        ]);
        Pengumuman::create([
            'judul' => 'Belum Mulai', 'isi' => 'Isi.',
            'mulai_tampil_pada' => now()->addDay(),
        ]);
        Pengumuman::create([
            'judul' => 'Kedaluwarsa', 'isi' => 'Isi.',
            'berakhir_tampil_pada' => now()->subDay(),
        ]);

        $judul = Pengumuman::aktif()->pluck('judul')->sort()->values()->all();
        $this->assertSame(['Sedang', 'Selalu'], $judul);
    }

    public function test_scope_mendatang_agenda_dan_urutan_galeri(): void
    {
        Agenda::create(['judul' => 'Lampau', 'mulai_pada' => now()->subDay()]);
        Agenda::create(['judul' => 'Besok', 'mulai_pada' => now()->addDay()]);
        Agenda::create(['judul' => 'Lusa', 'mulai_pada' => now()->addDays(2)]);

        $this->assertSame(
            ['Besok', 'Lusa'],
            Agenda::mendatang()->orderBy('mulai_pada')->pluck('judul')->all()
        );

        Galeri::create(['foto_path' => 'konten/b.jpg', 'keterangan' => 'Kedua', 'urutan' => 2]);
        Galeri::create(['foto_path' => 'konten/a.jpg', 'keterangan' => 'Pertama', 'urutan' => 1]);
        $this->assertSame(
            ['Pertama', 'Kedua'],
            Galeri::query()->orderBy('urutan')->pluck('keterangan')->all()
        );
    }

    public function test_scope_mendatang_agenda_berlangsung_dan_tanpa_selesai(): void
    {
        // Sedang berlangsung: sudah mulai, selesai masih mendatang.
        Agenda::create([
            'judul' => 'Berlangsung',
            'mulai_pada' => now()->subHour(), 'selesai_pada' => now()->addHour(),
        ]);
        // Tanpa selesai_pada agenda dianggap sesaat: sesudah
        // mulai_pada lewat ia lampau, bukan berlangsung selamanya.
        Agenda::create(['judul' => 'Sudah Mulai Tanpa Selesai', 'mulai_pada' => now()->subHour()]);
        Agenda::create(['judul' => 'Nanti Tanpa Selesai', 'mulai_pada' => now()->addHour()]);
        // Sudah selesai walau mulainya belum lama.
        Agenda::create([
            'judul' => 'Baru Selesai',
            'mulai_pada' => now()->subHours(2), 'selesai_pada' => now()->subHour(),
        ]);

        $this->assertSame(
            ['Berlangsung', 'Nanti Tanpa Selesai'],
            Agenda::mendatang()->orderBy('mulai_pada')->pluck('judul')->all()
        );
    }

    public function test_migrasi_konten_aman_dijalankan_ulang(): void
    {
        // Regresi update terputus di MySQL: DDL implicit commit,
        // jadi tabel/kolom yang sudah terbuat tidak ikut rollback
        // dan migrasi yang diulang tidak boleh gagal "table
        // already exists" / "duplicate column".
        $kategori = KategoriArtikel::create(['nama' => 'Berita', 'slug' => 'berita']);

        $migrasi = require database_path(
            'migrations/2026_12_10_000000_create_konten_tables.php',
        );
        $migrasi->up();
        $migrasi->up();

        foreach (['kategori_artikel', 'artikel', 'galeri', 'agenda', 'pengumuman'] as $tabel) {
            $this->assertTrue(Schema::hasTable($tabel), "Tabel {$tabel} harus ada");
        }
        $this->assertTrue(Schema::hasColumns('pengaturan_desa', [
            'sambutan_kepala_desa', 'foto_sampul_beranda_path',
        ]));
        // Data yang sudah ada tidak hilang/terbuat ulang.
        $this->assertDatabaseHas('kategori_artikel', ['id' => $kategori->id, 'slug' => 'berita']);
        $this->assertDatabaseHas('permissions', ['name' => 'konten.lihat']);
    }

    public function test_migrasi_konten_melanjutkan_up_yang_terputus_di_tengah(): void
    {
        // Keadaan setengah jalan: sebagian tabel belum terbuat dan
        // baru satu kolom pengaturan yang terpasang. Up yang
        // diulang harus melengkapi sisanya, bukan gagal.
        Schema::drop('pengumuman');
        Schema::drop('agenda');
        Schema::table('pengaturan_desa', function (Blueprint $table): void {
            $table->dropColumn('foto_sampul_beranda_path');
        });

        $migrasi = require database_path(
            'migrations/2026_12_10_000000_create_konten_tables.php',
        );
        $migrasi->up();

        $this->assertTrue(Schema::hasTable('agenda'));
        $this->assertTrue(Schema::hasTable('pengumuman'));
        $this->assertTrue(Schema::hasColumns('pengaturan_desa', [
            'sambutan_kepala_desa', 'foto_sampul_beranda_path',
        ]));
    }

    public function test_down_migrasi_konten_setelah_up_sebagian_aman(): void
    {
        // Up terputus di tengah lalu digulung balik: tabel yang
        // belum terbuat dan kolom yang belum terpasang tidak boleh
        // membuat down() gagal.
        Schema::drop('pengumuman');
        Schema::drop('agenda');
        Schema::drop('galeri');
        Schema::table('pengaturan_desa', function (Blueprint $table): void {
            $table->dropColumn('foto_sampul_beranda_path');
        });

        $migrasi = require database_path(
            'migrations/2026_12_10_000000_create_konten_tables.php',
        );
        $migrasi->down();
        // Down kedua (semua sudah hilang) juga aman.
        $migrasi->down();

        foreach (['kategori_artikel', 'artikel', 'galeri', 'agenda', 'pengumuman'] as $tabel) {
            $this->assertFalse(Schema::hasTable($tabel), "Tabel {$tabel} harus hilang");
        }
        $this->assertTrue(Schema::hasTable('pengaturan_desa'));
        $this->assertFalse(Schema::hasColumn('pengaturan_desa', 'sambutan_kepala_desa'));
        $this->assertFalse(Schema::hasColumn('pengaturan_desa', 'foto_sampul_beranda_path'));

        // Sesudah down, up memasang lagi semuanya.
        $migrasi->up();
        $this->assertTrue(Schema::hasTable('artikel'));
        $this->assertTrue(Schema::hasColumns('pengaturan_desa', [
            'sambutan_kepala_desa', 'foto_sampul_beranda_path',
        ]));
    }

    public function test_modul_konten_di_katalog_dan_paket_operator_website(): void
    {
        foreach (['konten.lihat', 'konten.tambah', 'konten.ubah', 'konten.hapus'] as $izin) {
            $this->assertContains($izin, KatalogIzin::semua());
        }
        $this->assertFalse(KatalogIzin::khususAdmin('konten.lihat'));

        $operator = User::factory()->denganPeran('operator-website')->create();
        $this->assertTrue($operator->can('konten.lihat'));
        $this->assertTrue($operator->can('konten.tambah'));
        $this->assertTrue($operator->can('konten.ubah'));
        // Pola paket peran yang ada: izin hapus tetap wilayah admin.
        $this->assertFalse($operator->can('konten.hapus'));
        $this->assertFalse($operator->can('penduduk.lihat'));

        $admin = User::factory()->admin()->create();
        $this->assertTrue($admin->can('konten.hapus'));

        $polos = User::factory()->operator()->create();
        $this->assertFalse($polos->can('konten.lihat'));
    }

    public function test_sinkronisasi_update_dari_versi_lama_tanpa_seeder(): void
    {
        // Simulasikan database v0.2.4: izin konten belum ada dan paket
        // operator-website masih berisi izin lama saja. Jalur update
        // (UpdateService::jalankanMigrasi) memanggil sinkronisasi ini
        // sesudah migrasi, tanpa db:seed.
        $operator = User::factory()->denganPeran('operator-website')->create();
        Permission::query()->where('name', 'like', 'konten.%')->delete();
        $peran = Role::where('name', 'operator-website')->firstOrFail();
        $peran->permissions()->sync(
            Permission::whereIn('name', ['statistik.lihat', 'pengaturan.lihat'])->pluck('id')
        );
        $this->assertDatabaseMissing('permissions', ['name' => 'konten.lihat']);

        KatalogIzin::sinkronkan(paksa: true);

        foreach (['konten.lihat', 'konten.tambah', 'konten.ubah', 'konten.hapus'] as $izin) {
            $this->assertDatabaseHas('permissions', ['name' => $izin]);
        }
        $operator->refresh()->load(['roles.permissions', 'permissions']);
        $this->assertTrue($operator->can('konten.tambah'));
        $this->assertFalse($operator->can('konten.hapus'));

        // Idempoten: sinkronisasi berikutnya tidak menggandakan izin.
        KatalogIzin::sinkronkan(paksa: true);
        $this->assertSame(count(KatalogIzin::semua()), Permission::count());
        $this->assertSame(count(KatalogIzin::peran()), Role::count());
    }
}
