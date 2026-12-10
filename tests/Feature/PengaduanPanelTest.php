<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Pengaduan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Task 4 v0.4.0: panel pengaduan warga. Menu dan halaman berizin
 * pengaduan.lihat, ubah status/catatan berizin pengaduan.ubah, foto
 * lampiran hanya lewat rute berizin dari disk privat, perubahan
 * status tercatat di audit log, badge jumlah baru di menu panel.
 */
class PengaduanPanelTest extends TestCase
{
    use RefreshDatabase;

    private function operatorLihat(): User
    {
        return User::factory()
            ->operatorDenganIzin(['pengaduan.lihat'])->create();
    }

    private function operatorUbah(): User
    {
        return User::factory()->operatorDenganIzin([
            'pengaduan.lihat', 'pengaduan.ubah',
        ])->create();
    }

    public function test_tamu_dan_tanpa_izin_tidak_bisa_membuka_panel_pengaduan(): void
    {
        $this->withoutVite();
        $pengaduan = Pengaduan::factory()->create();

        $this->get('/admin/pengaduan')->assertRedirect('/login');
        $this->get("/admin/pengaduan/{$pengaduan->id}")
            ->assertRedirect('/login');

        $tanpaIzin = User::factory()
            ->operatorDenganIzin(['penduduk.lihat'])->create();
        $this->actingAs($tanpaIzin)->get('/admin/pengaduan')
            ->assertForbidden();
        $this->actingAs($tanpaIzin)->get("/admin/pengaduan/{$pengaduan->id}")
            ->assertForbidden();
        $this->actingAs($tanpaIzin)
            ->get("/admin/pengaduan/{$pengaduan->id}/foto")
            ->assertForbidden();
        $this->actingAs($tanpaIzin)
            ->put("/admin/pengaduan/{$pengaduan->id}", [
                'status' => 'diproses',
            ])->assertForbidden();
    }

    public function test_daftar_pengaduan_terbaru_dan_baru_didahulukan_tanpa_hp_dan_isi(): void
    {
        $this->withoutVite();
        $selesai = Pengaduan::factory()->create([
            'judul' => 'Sampah sudah diangkut',
            'status' => Pengaduan::STATUS_SELESAI,
            'created_at' => now()->subHour(),
        ]);
        $baruLama = Pengaduan::factory()->create([
            'judul' => 'Lampu jalan mati',
            'status' => Pengaduan::STATUS_BARU,
            'created_at' => now()->subDays(2),
        ]);
        $baru = Pengaduan::factory()->create([
            'judul' => 'Jalan berlubang',
            'nama' => 'Siti Warga',
            'hp' => '+6281234567890',
            'isi' => 'Isi rahasia pengaduan jalan.',
            'kategori' => 'infrastruktur',
            'status' => Pengaduan::STATUS_BARU,
            'created_at' => now(),
        ]);

        $this->actingAs($this->operatorLihat())->get('/admin/pengaduan')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengaduan/Index')
                ->where('pengaduan.total', 3)
                ->where('pengaduan.data.0.id', $baru->id)
                ->where('pengaduan.data.1.id', $baruLama->id)
                ->where('pengaduan.data.2.id', $selesai->id)
                ->where('pengaduan.data.0.nama', 'Siti Warga')
                ->where('pengaduan.data.0.kategori_label', 'Infrastruktur')
                ->where('pengaduan.data.0.status_label', 'Baru')
                ->missing('pengaduan.data.0.hp')
                ->missing('pengaduan.data.0.isi')
                ->where('jumlah.baru', 2)
                ->where('jumlah.selesai', 1)
                ->where('izin.ubah', false));
    }

    public function test_filter_status_kategori_dan_cari(): void
    {
        $this->withoutVite();
        Pengaduan::factory()->create([
            'judul' => 'Jalan berlubang', 'nama' => 'Siti Warga',
            'kategori' => 'infrastruktur', 'status' => 'baru',
        ]);
        Pengaduan::factory()->create([
            'judul' => 'Sampah menumpuk', 'nama' => 'Budi Warga',
            'kategori' => 'kebersihan', 'status' => 'diproses',
            'hp' => '+6281399998888',
        ]);
        Pengaduan::factory()->create([
            'judul' => 'Pos ronda sepi', 'nama' => 'Ani Warga',
            'kategori' => 'keamanan', 'status' => 'baru',
            'isi' => 'Malam hari tidak ada yang berjaga.',
        ]);
        $operator = $this->operatorLihat();

        $this->actingAs($operator)->get('/admin/pengaduan?status=baru')
            ->assertInertia(fn (Assert $page) => $page
                ->where('pengaduan.total', 2)
                ->where('filter.status', 'baru'));
        $this->actingAs($operator)
            ->get('/admin/pengaduan?kategori=kebersihan')
            ->assertInertia(fn (Assert $page) => $page
                ->where('pengaduan.total', 1)
                ->where('pengaduan.data.0.judul', 'Sampah menumpuk'));
        // Cari nama, judul, isi, dan nomor HP.
        foreach (['Siti', 'berlubang', 'berjaga', '99998888'] as $kata) {
            $this->actingAs($operator)
                ->get('/admin/pengaduan?q='.urlencode($kata))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('pengaduan.total', 1));
        }
        // Nilai filter tidak sah dibuang, bukan error dan bukan
        // menyembunyikan semua pengaduan.
        $this->actingAs($operator)
            ->get('/admin/pengaduan?status=ngawur&kategori=ngawur')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('pengaduan.total', 3)
                ->where('filter.status', '')
                ->where('filter.kategori', ''));
    }

    public function test_detail_berisi_nama_hp_tautan_hubungi_balik_dan_foto(): void
    {
        $this->withoutVite();
        $pengaduan = Pengaduan::factory()->create([
            'nama' => 'Siti Warga',
            'hp' => '+6281234567890',
            'kategori' => 'pelayanan',
            'judul' => 'Antrean surat lama',
            'isi' => 'Menunggu sejak pagi.',
            'foto_path' => 'pengaduan/foto/abc123.jpg',
            'catatan_internal' => 'Sudah diteruskan ke sekdes.',
        ]);

        $this->actingAs($this->operatorLihat())
            ->get("/admin/pengaduan/{$pengaduan->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengaduan/Detail')
                ->where('pengaduan.nama', 'Siti Warga')
                ->where('pengaduan.hp', '+6281234567890')
                ->where('pengaduan.tautan_tel', 'tel:+6281234567890')
                ->where('pengaduan.tautan_wa', 'https://wa.me/6281234567890')
                ->where('pengaduan.kategori_label', 'Pelayanan')
                ->where('pengaduan.isi', 'Menunggu sejak pagi.')
                ->where('pengaduan.catatan_internal', 'Sudah diteruskan ke sekdes.')
                ->where(
                    'pengaduan.foto_url',
                    "/admin/pengaduan/{$pengaduan->id}/foto",
                )
                ->missing('pengaduan.foto_path')
                ->where('izin.ubah', false));
    }

    public function test_detail_tanpa_foto_tidak_mengirim_url_foto(): void
    {
        $this->withoutVite();
        $pengaduan = Pengaduan::factory()->create(['foto_path' => null]);

        $this->actingAs($this->operatorLihat())
            ->get("/admin/pengaduan/{$pengaduan->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('pengaduan.foto_url', null));
    }

    public function test_foto_hanya_untuk_izin_lihat_dari_disk_privat(): void
    {
        Storage::fake('privat');
        Storage::fake('public');
        Storage::disk('privat')->put('pengaduan/foto/abc123.jpg', 'isi-foto');
        $pengaduan = Pengaduan::factory()->create([
            'foto_path' => 'pengaduan/foto/abc123.jpg',
        ]);

        $respons = $this->actingAs($this->operatorLihat())
            ->get("/admin/pengaduan/{$pengaduan->id}/foto")
            ->assertOk();
        $this->assertSame('isi-foto', $respons->streamedContent());

        // Tanpa foto, berkas hilang, dan path traversal/rusak semua
        // menjawab 404 yang sama, tidak membocorkan berkas lain.
        $tanpaFoto = Pengaduan::factory()->create(['foto_path' => null]);
        $hilang = Pengaduan::factory()->create([
            'foto_path' => 'pengaduan/foto/tidak-ada.jpg',
        ]);
        Storage::disk('privat')->put('penduduk/foto/warga.jpg', 'foto-penduduk');
        $traversal = Pengaduan::factory()->create([
            'foto_path' => 'pengaduan/foto/../../penduduk/foto/warga.jpg',
        ]);
        $prefixLain = Pengaduan::factory()->create([
            'foto_path' => 'penduduk/foto/warga.jpg',
        ]);
        foreach ([$tanpaFoto, $hilang, $traversal, $prefixLain] as $item) {
            $this->actingAs($this->operatorLihat())
                ->get("/admin/pengaduan/{$item->id}/foto")
                ->assertNotFound();
        }
    }

    public function test_ubah_status_dan_catatan_berizin_ubah_tercatat_audit(): void
    {
        $pengaduan = Pengaduan::factory()->create([
            'status' => 'baru', 'catatan_internal' => null,
        ]);
        $operator = $this->operatorUbah();

        $this->actingAs($operator)
            ->put("/admin/pengaduan/{$pengaduan->id}", [
                'status' => 'diproses',
                'catatan_internal' => '  Petugas turun besok pagi.  ',
            ])
            ->assertRedirect("/admin/pengaduan/{$pengaduan->id}")
            ->assertSessionHas('status');

        $pengaduan->refresh();
        $this->assertSame('diproses', $pengaduan->status);
        $this->assertSame(
            'Petugas turun besok pagi.', $pengaduan->catatan_internal,
        );

        $log = AuditLog::sole();
        $this->assertSame($operator->id, $log->user_id);
        $this->assertSame('pengaduan_status_diubah', $log->aksi);
        $this->assertSame(Pengaduan::class, $log->model_type);
        $this->assertSame($pengaduan->id, $log->model_id);
        $this->assertSame(['baru', 'diproses'], $log->perubahan['status']);
    }

    public function test_status_bisa_kembali_dan_catatan_bisa_dikosongkan(): void
    {
        $pengaduan = Pengaduan::factory()->create([
            'status' => 'selesai', 'catatan_internal' => 'Catatan lama.',
        ]);

        $this->actingAs($this->operatorUbah())
            ->put("/admin/pengaduan/{$pengaduan->id}", [
                'status' => 'baru', 'catatan_internal' => '',
            ])->assertRedirect("/admin/pengaduan/{$pengaduan->id}");

        $pengaduan->refresh();
        $this->assertSame('baru', $pengaduan->status);
        $this->assertNull($pengaduan->catatan_internal);
        $this->assertSame(
            ['selesai', 'baru'],
            AuditLog::sole()->perubahan['status'],
        );
    }

    public function test_lihat_saja_tidak_bisa_ubah_dan_status_ngawur_ditolak(): void
    {
        $pengaduan = Pengaduan::factory()->create(['status' => 'baru']);

        $this->actingAs($this->operatorLihat())
            ->put("/admin/pengaduan/{$pengaduan->id}", [
                'status' => 'selesai',
            ])->assertForbidden();

        $this->actingAs($this->operatorUbah())
            ->from("/admin/pengaduan/{$pengaduan->id}")
            ->put("/admin/pengaduan/{$pengaduan->id}", [
                'status' => 'ngawur',
            ])->assertSessionHasErrors('status');

        $this->assertSame('baru', $pengaduan->fresh()->status);
        $this->assertSame(0, AuditLog::count());
    }

    public function test_simpan_tanpa_perubahan_tidak_menulis_audit(): void
    {
        $pengaduan = Pengaduan::factory()->create([
            'status' => 'diproses', 'catatan_internal' => 'Tetap.',
        ]);

        $this->actingAs($this->operatorUbah())
            ->put("/admin/pengaduan/{$pengaduan->id}", [
                'status' => 'diproses', 'catatan_internal' => 'Tetap.',
            ])->assertRedirect("/admin/pengaduan/{$pengaduan->id}");

        $this->assertSame(0, AuditLog::count());
    }

    public function test_ubah_catatan_saja_tercatat_audit_tanpa_status(): void
    {
        $pengaduan = Pengaduan::factory()->create([
            'status' => 'diproses', 'catatan_internal' => null,
        ]);

        $this->actingAs($this->operatorUbah())
            ->put("/admin/pengaduan/{$pengaduan->id}", [
                'status' => 'diproses',
                'catatan_internal' => 'Menunggu material.',
            ])->assertRedirect("/admin/pengaduan/{$pengaduan->id}");

        $log = AuditLog::sole();
        $this->assertSame('pengaduan_catatan_diubah', $log->aksi);
        $this->assertArrayNotHasKey('status', $log->perubahan);
    }

    public function test_ubah_tanpa_izin_lihat_diarahkan_beranda_bukan_detail(): void
    {
        $pengaduan = Pengaduan::factory()->create(['status' => 'baru']);
        $ubahSaja = User::factory()
            ->operatorDenganIzin(['pengaduan.ubah'])->create();

        $this->actingAs($ubahSaja)
            ->put("/admin/pengaduan/{$pengaduan->id}", [
                'status' => 'diproses',
            ])->assertRedirect('/admin');

        $this->assertSame('diproses', $pengaduan->fresh()->status);
    }

    public function test_badge_jumlah_baru_hanya_untuk_pemegang_izin_lihat(): void
    {
        $this->withoutVite();
        Pengaduan::factory()->count(2)->create(['status' => 'baru']);
        Pengaduan::factory()->create(['status' => 'selesai']);

        $this->actingAs($this->operatorLihat())->get('/admin/pengaduan')
            ->assertInertia(fn (Assert $page) => $page
                ->where('pengaduan_baru', 2)
                ->where('auth.user.izin', fn ($izin) => collect($izin)
                    ->contains('pengaduan.lihat')));

        // Admin memegang seluruh katalog, badge ikut tampil.
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/admin/pengaduan')
            ->assertInertia(fn (Assert $page) => $page
                ->where('pengaduan_baru', 2));

        // Tanpa izin lihat tidak ada hitungan yang dibocorkan ke
        // halaman panel mana pun.
        $tanpaIzin = User::factory()
            ->operatorDenganIzin(['penduduk.lihat'])->create();
        $this->actingAs($tanpaIzin)->get('/admin')
            ->assertInertia(fn (Assert $page) => $page
                ->where('pengaduan_baru', null));
    }
}
