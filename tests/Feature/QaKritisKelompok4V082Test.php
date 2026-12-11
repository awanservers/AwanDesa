<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Dusun;
use App\Models\KategoriReferensi;
use App\Models\Pengaduan;
use App\Models\PengaturanDesa;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;
use App\Services\UpdateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Kelompok 4 QA kritis v0.8.2: log aktivitas (pencarian kalimat
 * tampil, kalimat anggota dikeluarkan, update gagal, dobel hapus
 * permanen inventaris) dan campuran beranda/pengaduan/pengaturan/
 * wilayah/kategori/akun.
 */
class QaKritisKelompok4V082Test extends TestCase
{
    use RefreshDatabase;

    private function catat(User $pelaku, array $atribut = []): AuditLog
    {
        return AuditLog::create(array_merge([
            'user_id' => $pelaku->id,
            'username' => $pelaku->username,
            'aksi' => 'penduduk_diubah',
            'model_type' => 'App\\Models\\Penduduk',
            'model_id' => 7,
            'perubahan' => ['nama' => ['Budi', 'Budi Santoso']],
            'ip' => '203.0.113.9',
            'user_agent' => 'uji',
        ], $atribut));
    }

    /** @return array{total: int, ringkasan: list<string>} */
    private function cariLog(User $admin, string $q): array
    {
        $props = $this->actingAs($admin)
            ->get('/admin/pengaturan/log-aktivitas?q='.urlencode($q))
            ->assertOk()
            ->viewData('page')['props']['log'];

        return [
            'total' => $props['total'],
            'ringkasan' => array_column($props['data'], 'ringkasan'),
        ];
    }

    public function test_cari_log_cocok_kalimat_yang_tampil(): void
    {
        $this->withoutVite();
        // Nama tampil subjek beda dari username: "QA" hanya ada di
        // nama tampil, bukan username.
        $admin = User::factory()->admin()->create([
            'name' => 'QA Penguji',
            'username' => 'penguji.desa',
        ]);
        $this->catat($admin, [
            'aksi' => 'update.terpasang',
            'model_type' => 'App\\Models\\PengaturanDesa',
            'model_id' => 1,
            'perubahan' => ['versi_terpasang' => ['0.8.1', '0.8.2']],
        ]);
        $this->catat($admin, [
            'aksi' => 'penduduk_dihapus',
            'perubahan' => [
                'nama' => ['Budi Santoso', null],
                'nik' => ['3510********0001', null],
                'telepon' => ['081200000001', null],
                'password' => ['rahasia-qa-123', null],
            ],
        ]);
        $this->catat($admin);

        // Kata kerja kalimat tampil.
        $this->assertSame(1, $this->cariLog($admin, 'memasang')['total']);
        $this->assertSame(1, $this->cariLog($admin, 'menghapus')['total']);
        $this->assertSame(1, $this->cariLog($admin, 'mengubah')['total']);
        // Nama subjek tampil dan potongannya.
        $this->assertSame(3, $this->cariLog($admin, 'QA')['total']);
        $this->assertSame(3, $this->cariLog($admin, 'Penguji')['total']);
        // Nama objek tampil.
        $this->assertSame(2, $this->cariLog($admin, 'Budi Santoso')['total']);
        // Gabungan subjek + kata kerja + objek.
        $hasil = $this->cariLog($admin, 'QA menghapus Budi');
        $this->assertSame(1, $hasil['total']);
        $this->assertSame(
            ['QA Penguji menghapus Budi Santoso'], $hasil['ringkasan']);
        // Kata templat lama tetap ketemu.
        $this->assertSame(1, $this->cariLog($admin, 'penduduk_dihapus')['total']);
        $this->assertSame(3, $this->cariLog($admin, 'penguji.desa')['total']);

        // Nilai sensitif tersamar tidak bisa dicari (bukan oracle).
        $this->assertSame(0, $this->cariLog($admin, '3510')['total']);
        $this->assertSame(0, $this->cariLog($admin, '081200000001')['total']);
        $this->assertSame(0, $this->cariLog($admin, 'rahasia-qa-123')['total']);
        $this->assertSame(0, $this->cariLog($admin, 'nik')['total']);
    }

    public function test_kalimat_anggota_dikeluarkan_dimasukkan_dipindahkan(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create(['name' => 'Andrew']);
        foreach ([[5, null], [null, 5], [5, 6]] as [$dari, $ke]) {
            $this->catat($admin, [
                'aksi' => 'penduduk_pindah_keluarga',
                'perubahan' => [
                    'nama' => ['Sari', 'Sari'],
                    'keluarga_id' => [$dari, $ke],
                ],
            ]);
        }

        $ringkasan = $this->cariLog($admin, 'Sari')['ringkasan'];
        $this->assertContains('Andrew mengeluarkan Sari dari keluarga', $ringkasan);
        $this->assertContains('Andrew memasukkan Sari ke keluarga', $ringkasan);
        $this->assertContains(
            'Andrew memindahkan Sari ke keluarga lain', $ringkasan);
        // Kata kerja kalimatnya ikut bisa dicari.
        $this->assertSame(1, $this->cariLog($admin, 'mengeluarkan')['total']);
    }

    public function test_percobaan_update_gagal_tercatat_gagal_bukan_berhasil(): void
    {
        $this->withoutVite();
        PengaturanDesa::factory()->terpasang()->create();
        $admin = User::factory()->admin()->create(['name' => 'Andrew']);

        // Paket bukan zip sah: percobaan update gagal di validasi.
        $path = tempnam(sys_get_temp_dir(), 'paket-rusak-');
        file_put_contents($path, 'bukan zip');
        $paket = new UploadedFile($path, 'update.zip', 'application/zip', null, true);

        $this->actingAs($admin)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post('/admin/pengaturan/update', ['paket' => $paket])
            ->assertSessionHasErrors('paket');

        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'update.gagal',
            'user_id' => $admin->id,
        ]);
        $this->assertDatabaseMissing('audit_log', ['aksi' => 'update.terpasang']);

        $hasil = $this->cariLog($admin, 'gagal memasang');
        $this->assertSame(1, $hasil['total']);
        $this->assertSame(
            ['Andrew gagal memasang update aplikasi'], $hasil['ringkasan']);
    }

    public function test_hapus_permanen_inventaris_satu_baris_bermakna(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create(['name' => 'Andrew']);
        $aset = ['model_type' => 'App\\Models\\AsetDesa', 'model_id' => 9];
        $this->catat($admin, [...$aset,
            'aksi' => 'inventaris_dihapuskan',
            'perubahan' => [
                'nama' => ['Genset Lama', 'Genset Lama'],
                'alasan_penghapusan' => [null, 'Rusak berat'],
            ],
        ]);
        $this->catat($admin, [...$aset,
            'aksi' => 'inventaris_dihapus_permanen',
            'perubahan' => [
                'nama' => ['Genset Lama', null],
                'alasan_penghapusan' => ['Rusak berat', null],
            ],
        ]);
        // Aset lain yang baru dihapuskan (belum permanen) tetap tampil.
        $this->catat($admin, [
            'model_type' => 'App\\Models\\AsetDesa', 'model_id' => 10,
            'aksi' => 'inventaris_dihapuskan',
            'perubahan' => ['nama' => ['Kursi Plastik', 'Kursi Plastik']],
        ]);

        $hasil = $this->cariLog($admin, 'menghapus');
        $this->assertSame(2, $hasil['total']);
        $this->assertContains(
            'Andrew menghapus permanen Genset Lama', $hasil['ringkasan']);
        $this->assertContains(
            'Andrew menghapuskan Kursi Plastik', $hasil['ringkasan']);
        $this->assertNotContains(
            'Andrew menghapuskan Genset Lama', $hasil['ringkasan']);
        // Baris audit aslinya tidak dihapus, hanya tampilannya diringkas.
        $this->assertDatabaseCount('audit_log', 3);
    }

    public function test_beranda_peristiwa_memuat_perubahan_data(): void
    {
        $sumber = file_get_contents(
            resource_path('js/Pages/Dashboard.tsx'));
        $this->assertStringContainsString('perubahan data', $sumber);
    }

    public function test_pengaduan_teks_script_diterima_sebagai_teks_biasa(): void
    {
        PengaturanDesa::factory()->terpasang()->create([
            'nama_desa' => 'Sukamaju',
        ]);
        $isiScript = '<script>alert(1)</script> Lampu jalan mati '
            .'sejak kemarin, tolong diperbaiki.';

        $this->from('/pengaduan')->post('/pengaduan', [
            'nama' => 'Budi Santoso',
            'hp' => '0812-3456-7890',
            'kategori' => 'infrastruktur',
            'judul' => 'Lampu jalan mati',
            'isi' => $isiScript,
        ])->assertRedirect('/pengaduan')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('sukses');

        // Tersimpan apa adanya sebagai teks; tampil di panel lewat
        // React (ter-escape), tidak pernah dieksekusi.
        $this->assertDatabaseHas('pengaduan', ['isi' => $isiScript]);
        $admin = User::factory()->admin()->create();
        $pengaduan = Pengaduan::firstOrFail();
        $this->withoutVite();
        $this->actingAs($admin)
            ->get("/admin/pengaduan/{$pengaduan->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('pengaduan.isi', $isiScript));

        // Isian tidak hilang bila kiriman terhalang di luar aplikasi
        // (mis. halaman galat hosting): draf sesi peramban memulihkan
        // isian saat form dibuka lagi, dan dibersihkan saat sukses.
        $form = $this->get('/pengaduan')->assertOk()->getContent();
        $this->assertStringContainsString('sessionStorage', $form);
        $this->assertStringContainsString('draf-pengaduan', $form);
    }

    public function test_pengaturan_desa_validasi_server_dan_sebaris(): void
    {
        $pengaturan = PengaturanDesa::factory()->terpasang()->create();
        $admin = User::factory()->admin()->create();
        $dasar = [
            'nama_desa' => 'Sukamaju',
            'kecamatan' => 'Cianjur',
            'kabupaten' => 'Kabupaten Cianjur',
            'provinsi' => 'Jawa Barat',
            'versi_dasar' => $pengaturan->versi,
        ];

        // Server tetap memvalidasi semua kolom ini saat simpan.
        $this->actingAs($admin)->post('/admin/pengaturan/desa', [
            ...$dasar,
            'nama_desa' => '',
            'email' => 'bukan-email',
            'telepon' => 'telepon!',
            'kode_pos' => '123',
            'website' => 'bukan url',
        ])->assertSessionHasErrors(
            ['nama_desa', 'email', 'telepon', 'kode_pos', 'website']);

        // Validasi sebaris di form sebelum simpan, pesan manusia sama
        // dengan server, penanda galat tab lain dari galat sebaris.
        $sumber = file_get_contents(
            resource_path('js/Pages/Pengaturan/Desa.tsx'));
        foreach ([
            'Nama desa wajib diisi.',
            'Format email desa tidak valid.',
            'Kode pos harus terdiri dari 5 digit angka.',
            'Format website desa tidak valid',
            'galatSebaris',
        ] as $penanda) {
            $this->assertStringContainsString($penanda, $sumber);
        }
    }

    public function test_wilayah_nomor_satu_dan_nol_nol_satu_dobel(): void
    {
        $admin = User::factory()->admin()->create();
        $dusun = Dusun::factory()->create(['nama' => 'Krajan']);

        // RW 1 tersimpan kanonis 001; RW 001 sesudahnya dobel.
        $this->actingAs($admin)->post('/admin/wilayah/rw', [
            'dusun_id' => $dusun->id, 'nama' => '1',
        ])->assertSessionHasNoErrors();
        $rw = Rw::firstOrFail();
        $this->assertSame('001', $rw->nama);
        $this->actingAs($admin)->post('/admin/wilayah/rw', [
            'dusun_id' => $dusun->id, 'nama' => 'RW 001',
        ])->assertSessionHasErrors('nama');
        $this->assertDatabaseCount('rw', 1);

        // RT sama: 1 lalu 001 dobel, termasuk lewat ubah nama.
        $this->actingAs($admin)->post('/admin/wilayah/rt', [
            'rw_id' => $rw->id, 'nama' => 'RT 1',
        ])->assertSessionHasNoErrors();
        $rt = Rt::firstOrFail();
        $this->assertSame('001', $rt->nama);
        $this->actingAs($admin)->post('/admin/wilayah/rt', [
            'rw_id' => $rw->id, 'nama' => '002',
        ])->assertSessionHasNoErrors();
        $rtLain = Rt::where('nama', '002')->firstOrFail();
        $this->actingAs($admin)->put("/admin/wilayah/rt/{$rtLain->id}", [
            'rw_id' => $rw->id, 'nama' => '1',
        ])->assertSessionHasErrors('nama');
        $this->assertSame('002', $rtLain->fresh()->nama);

        // Data lama bernomor "1" tetap dianggap sama dengan "001"
        // dan tampil kanonis di daftar wilayah.
        $dusunLama = Dusun::factory()->create(['nama' => 'Pesisir']);
        Rw::query()->create(['dusun_id' => $dusunLama->id, 'nama' => '1']);
        // Paksa bentuk lama seolah dari sebelum normalisasi.
        Rw::query()->where('dusun_id', $dusunLama->id)
            ->update(['nama' => '1', 'nama_normalisasi' => '1']);
        $this->actingAs($admin)->post('/admin/wilayah/rw', [
            'dusun_id' => $dusunLama->id, 'nama' => '001',
        ])->assertSessionHasErrors('nama');

        $this->withoutVite();
        $props = $this->actingAs($admin)->get('/admin/wilayah')
            ->assertOk()->viewData('page')['props']['dusun'];
        $namaRw = collect($props)->flatMap(
            fn (array $d): array => array_column($d['rw'], 'nama'))->all();
        $this->assertSame(['001', '001'], $namaRw);
    }

    public function test_kategori_nama_terlalu_panjang_pesan_batas_bukan_sudah_ada(): void
    {
        $admin = User::factory()->admin()->create();

        // 90 karakter: lolos batas nama 100, tetapi kode ringkasnya
        // melewati kolom kode 80 sehingga dulu meledak jadi pesan
        // "sudah ada" di MySQL.
        $panjang = str_repeat('a', 90);
        $respons = $this->actingAs($admin)
            ->post('/admin/pengaturan/kategori', [
                'jenis' => 'agama',
                'nama' => $panjang,
            ])->assertSessionHasErrors('nama');
        $pesan = session('errors')->first('nama');
        $this->assertStringContainsString('terlalu panjang', $pesan);
        $this->assertStringContainsString('80', $pesan);
        $this->assertStringNotContainsString('sudah ada', $pesan);
        $this->assertDatabaseMissing('kategori_referensi', ['nama' => $panjang]);

        // Di atas 100 karakter pesannya menyebut batas 100.
        $this->actingAs($admin)->post('/admin/pengaturan/kategori', [
            'jenis' => 'agama',
            'nama' => str_repeat('b', 101),
        ])->assertSessionHasErrors('nama');
        $this->assertStringContainsString(
            '100', session('errors')->first('nama'));

        // Batas tampil di form.
        $sumber = file_get_contents(
            resource_path('js/Pages/Pengaturan/Kategori.tsx'));
        $this->assertStringContainsString('Maksimal 100 karakter', $sumber);
        $this->assertStringContainsString('80', $sumber);
    }

    public function test_admin_tidak_bisa_nonaktifkan_atau_turunkan_diri_dan_admin_lain_bisa(): void
    {
        $admin = User::factory()->admin()->create(['username' => 'admin.satu']);
        $adminLain = User::factory()->admin()->create(['username' => 'admin.dua']);
        $muatan = fn (User $u, array $timpah = []): array => array_merge([
            'name' => $u->name,
            'username' => $u->username,
            'email' => null,
            'password' => null,
            'peran' => 'admin',
            'izin' => [],
            'aktif' => true,
        ], $timpah);

        // Menonaktifkan diri sendiri ditolak server, pesan manusia.
        $this->actingAs($admin)
            ->put("/admin/pengaturan/akun/{$admin->id}",
                $muatan($admin, ['aktif' => false]))
            ->assertSessionHasErrors('aktif');
        $this->assertStringContainsString(
            'Anda sendiri', session('errors')->first('aktif'));
        $this->assertTrue($admin->fresh()->aktif);

        // Menurunkan peran diri sendiri ditolak server.
        $this->actingAs($admin)
            ->put("/admin/pengaturan/akun/{$admin->id}",
                $muatan($admin, ['peran' => 'operator']))
            ->assertSessionHasErrors('peran');
        $this->assertTrue($admin->fresh()->isAdmin());

        // Admin lain tetap bisa dikelola admin (turun peran +
        // nonaktif), selama masih ada admin aktif lain.
        $this->actingAs($admin)
            ->put("/admin/pengaturan/akun/{$adminLain->id}",
                $muatan($adminLain, ['peran' => 'operator', 'aktif' => false]))
            ->assertSessionHasNoErrors();
        $this->assertFalse($adminLain->fresh()->aktif);
        $this->assertFalse($adminLain->fresh()->isAdmin());

        // Form menonaktifkan pilihan peran/aktif untuk akun sendiri.
        $sumber = file_get_contents(
            resource_path('js/Pages/Pengaturan/Akun.tsx'));
        $this->assertStringContainsString('akunSendiri', $sumber);
    }

    public function test_cari_log_tidak_mengulang_pluck_aksi_dan_jalur_berat_dibatasi(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create([
            'name' => 'QA Penguji',
            'username' => 'penguji.desa',
        ]);
        $this->catat($admin, [
            'aksi' => 'penduduk_dihapus',
            'perubahan' => [
                'nama' => ['Budi Santoso', null],
                'nik' => ['3510********0001', null],
                'telepon' => ['081200000001', null],
            ],
        ]);
        $this->catat($admin);

        $kueri = [];
        $merekam = true;
        DB::listen(function ($peristiwa) use (&$kueri, &$merekam): void {
            if ($merekam) {
                $kueri[] = strtolower($peristiwa->sql);
            }
        });
        $hasil = $this->cariLog($admin, 'QA menghapus Budi Santoso');
        $merekam = false;

        $this->assertSame(1, $hasil['total']);
        // Daftar aksi (dan jenis model) diambil sekali per request,
        // bukan sekali per kata pencarian.
        $pluckAksi = array_filter($kueri, fn (string $sql): bool => str_contains($sql, 'distinct') && str_contains($sql, '"aksi"'));
        $this->assertCount(1, $pluckAksi, implode("\n", $kueri));
        $pluckModel = array_filter($kueri, fn (string $sql): bool => str_contains($sql, 'distinct') && str_contains($sql, '"model_type"'));
        $this->assertCount(1, $pluckModel, implode("\n", $kueri));
        // Model yang tidak pernah tercatat tidak ikut jalur exists:
        // tidak ada baris Artikel/Pengaduan di audit ini.
        foreach ($kueri as $sql) {
            if (! str_contains($sql, 'audit_log')) {
                continue;
            }
            $this->assertStringNotContainsString('from "artikel"', $sql);
            $this->assertStringNotContainsString('from "pengaduan"', $sql);
        }

        // Kata kerja persis tidak perlu jalur JSON nama objek.
        $kueri = [];
        $merekam = true;
        $this->assertSame(1, $this->cariLog($admin, 'menghapus')['total']);
        $merekam = false;
        foreach ($kueri as $sql) {
            $this->assertStringNotContainsString('json_extract', $sql);
        }

        // Subjek/kata kerja tetap ketemu, nilai sensitif bukan oracle.
        $this->assertSame(2, $this->cariLog($admin, 'QA')['total']);
        $this->assertSame(0, $this->cariLog($admin, '3510')['total']);
        $this->assertSame(0, $this->cariLog($admin, '081200000001')['total']);
    }

    public function test_detail_hapuskan_lama_tergabung_ke_baris_permanen(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create(['name' => 'Andrew']);
        // Baris permanen lama tidak memuat alasan: alasan dari baris
        // hapuskan yang disembunyikan harus tetap tampil di detail.
        $this->catat($admin, [
            'model_type' => 'App\\Models\\AsetDesa', 'model_id' => 9,
            'aksi' => 'inventaris_dihapuskan',
            'perubahan' => [
                'nama' => ['Genset Lama', 'Genset Lama'],
                'alasan_penghapusan' => [null, 'Rusak berat'],
                'tanggal_penghapusan' => [null, '2026-12-01'],
            ],
        ]);
        $this->catat($admin, [
            'model_type' => 'App\\Models\\AsetDesa', 'model_id' => 9,
            'aksi' => 'inventaris_dihapus_permanen',
            'perubahan' => ['nama' => ['Genset Lama', null]],
        ]);
        // Baris permanen yang sudah memuat alasan tidak ditimpa.
        $this->catat($admin, [
            'model_type' => 'App\\Models\\AsetDesa', 'model_id' => 10,
            'aksi' => 'inventaris_dihapuskan',
            'perubahan' => [
                'nama' => ['Kursi Lama', 'Kursi Lama'],
                'alasan_penghapusan' => [null, 'Alasan hapuskan'],
            ],
        ]);
        $this->catat($admin, [
            'model_type' => 'App\\Models\\AsetDesa', 'model_id' => 10,
            'aksi' => 'inventaris_dihapus_permanen',
            'perubahan' => [
                'nama' => ['Kursi Lama', null],
                'alasan_penghapusan' => ['Alasan permanen', null],
            ],
        ]);

        $props = $this->actingAs($admin)
            ->get('/admin/pengaturan/log-aktivitas?q=menghapus')
            ->assertOk()->viewData('page')['props']['log'];
        $this->assertSame(2, $props['total']);
        $detail = collect($props['data'])
            ->keyBy('ringkasan')
            ->map(fn (array $baris): array => $baris['perubahan']);
        $this->assertSame(
            [null, 'Rusak berat'],
            $detail['Andrew menghapus permanen Genset Lama']['Alasan penghapusan'],
        );
        $this->assertSame(
            [null, '2026-12-01'],
            $detail['Andrew menghapus permanen Genset Lama']['Tanggal penghapusan'],
        );
        $this->assertSame(
            ['Alasan permanen', null],
            $detail['Andrew menghapus permanen Kursi Lama']['Alasan penghapusan'],
        );
        // Audit asli tidak dihapus.
        $this->assertDatabaseCount('audit_log', 4);
    }

    public function test_draf_pengaduan_tanpa_nama_hp_dan_kedaluwarsa_30_menit(): void
    {
        PengaturanDesa::factory()->terpasang()->create();
        $form = $this->get('/pengaduan')->assertOk()->getContent();

        // Nama dan HP tidak ikut draf; isian penting tetap pulih.
        $this->assertStringContainsString(
            "var kolom = ['kategori', 'judul', 'isi'];", $form);
        $this->assertStringNotContainsString("'nama', 'hp'", $form);
        // Kedaluwarsa pendek dan draf kedaluwarsa/format lama dibersihkan.
        $this->assertStringContainsString('30 * 60 * 1000', $form);
        $this->assertStringContainsString('kedaluwarsa', $form);
        $this->assertStringContainsString('Date.now()', $form);
        $this->assertStringContainsString(
            'draf.kedaluwarsa > Date.now()', $form);
    }

    public function test_kategori_rename_panjang_boleh_karena_kode_tidak_berubah(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post('/admin/pengaturan/kategori', [
            'jenis' => 'agama', 'nama' => 'Agama Uji',
        ])->assertSessionHasNoErrors();
        $kategori = KategoriReferensi::firstOrFail();
        $kodeAwal = $kategori->kode;

        // Rename 90 karakter tanpa spasi: kode lama tetap, jadi cek
        // panjang kode 80 hanya untuk pembuatan baru.
        $panjang = str_repeat('a', 90);
        $this->actingAs($admin)
            ->put("/admin/pengaturan/kategori/{$kategori->id}", [
                'nama' => $panjang, 'urutan' => 1,
            ])->assertSessionHasNoErrors();
        $this->assertSame($panjang, $kategori->fresh()->nama);
        $this->assertSame($kodeAwal, $kategori->fresh()->kode);
    }

    public function test_cari_kalimat_kata_penghubung_dan_kata_ketujuh(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create(['name' => 'Andrew']);
        foreach ([[5, null], [null, 5], [5, 6]] as [$dari, $ke]) {
            $this->catat($admin, [
                'aksi' => 'penduduk_pindah_keluarga',
                'perubahan' => [
                    'nama' => ['Sari', 'Sari'],
                    'keluarga_id' => [$dari, $ke],
                ],
            ]);
        }
        $this->catat($admin, [
            'model_type' => 'App\\Models\\AsetDesa', 'model_id' => 3,
            'aksi' => 'inventaris_dipinjamkan',
            'perubahan' => [
                'nama' => ['Genset', 'Genset'],
                'nama_peminjam' => [null, 'Budi'],
            ],
        ]);
        $this->catat($admin, [
            'perubahan' => ['nama' => ['Budi Santoso Wijaya', 'Budi Santoso Wijaya']],
        ]);

        // Kalimat tampil utuh termasuk kata penghubungnya.
        $this->assertSame(1, $this->cariLog(
            $admin, 'Andrew mengeluarkan Sari dari keluarga')['total']);
        $this->assertSame(1, $this->cariLog(
            $admin, 'Andrew memasukkan Sari ke keluarga')['total']);
        $this->assertSame(1, $this->cariLog(
            $admin, 'Andrew memindahkan Sari ke keluarga lain')['total']);
        $this->assertSame(1, $this->cariLog(
            $admin, 'Andrew meminjamkan Genset kepada Budi')['total']);
        $this->assertSame(1, $this->cariLog($admin, 'kepada')['total']);
        $this->assertSame(1, $this->cariLog($admin, 'dari')['total']);

        // Kata ke-7 ikut dicari, bukan diam-diam dibuang.
        $this->assertSame(1, $this->cariLog(
            $admin, 'Andrew mengubah Budi Santoso Wijaya data penduduk')['total']);

        // Di atas batas kata ada keterangan kata yang tidak dipakai.
        $props = $this->actingAs($admin)->get(
            '/admin/pengaturan/log-aktivitas?q='.urlencode(
                'satu dua tiga empat lima enam tujuh delapan sembilan sepuluh'),
        )->assertOk()->viewData('page')['props'];
        $this->assertIsString($props['catatan_pencarian'] ?? null);
        $this->assertStringContainsString('sembilan', $props['catatan_pencarian']);
        $this->assertStringContainsString('sepuluh', $props['catatan_pencarian']);
        $sumber = file_get_contents(
            resource_path('js/Pages/Pengaturan/LogAktivitas.tsx'));
        $this->assertStringContainsString('catatan_pencarian', $sumber);
    }

    public function test_pengaturan_website_sebaris_selaras_server_dan_wilayah_wajib_sebaris(): void
    {
        $pengaturan = PengaturanDesa::factory()->terpasang()->create();
        $admin = User::factory()->admin()->create();
        $dasar = [
            'nama_desa' => 'Sukamaju',
            'kecamatan' => 'Cianjur',
            'kabupaten' => 'Kabupaten Cianjur',
            'provinsi' => 'Jawa Barat',
            'versi_dasar' => $pengaturan->fresh()->versi,
        ];

        // Server hanya http/https; host tanpa titik (localhost)
        // sah di server dan tidak boleh ditolak sebaris.
        $this->actingAs($admin)->post('/admin/pengaturan/desa', [
            ...$dasar, 'website' => 'ftp://sukamaju.example.id',
        ])->assertSessionHasErrors('website');
        $this->actingAs($admin)->post('/admin/pengaturan/desa', [
            ...$dasar, 'website' => 'http://localhost:8000',
        ])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/admin/pengaturan/desa', [
            ...$dasar,
            'versi_dasar' => $pengaturan->fresh()->versi,
            'website' => 'https://sukamaju.example.id/path spasi',
        ])->assertSessionHasErrors('website');

        $sumber = file_get_contents(
            resource_path('js/Pages/Pengaturan/Desa.tsx'));
        foreach ([
            'Kecamatan wajib diisi.',
            'Kabupaten wajib diisi.',
            'Provinsi wajib diisi.',
            'POLA_WEBSITE',
        ] as $penanda) {
            $this->assertStringContainsString($penanda, $sumber);
        }
        $this->assertStringNotContainsString(
            "url.hostname.includes('.')", $sumber);
    }

    public function test_update_gagal_validasi_request_tercatat_dan_alasan_aman(): void
    {
        PengaturanDesa::factory()->terpasang()->create();
        $admin = User::factory()->admin()->create();

        // Gagal validasi request (paket tidak dikirim) ikut tercatat.
        $this->actingAs($admin)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post('/admin/pengaturan/update', [])
            ->assertSessionHasErrors('paket');
        $gagal = AuditLog::where('aksi', 'update.gagal')->firstOrFail();
        $this->assertStringContainsString(
            'paket', mb_strtolower((string) $gagal->perubahan['alasan'][1]));

        // Exception non-validasi: pesan mentah path/SQL tidak disimpan.
        $this->app->instance(UpdateService::class, new class extends UpdateService
        {
            public function __construct() {}

            public function validasiPaket(string $pathPaket): array
            {
                throw new \RuntimeException(
                    'SQLSTATE[42S02] tabel hilang di /var/www/rahasia/app.php:123');
            }
        });
        $path = tempnam(sys_get_temp_dir(), 'paket-');
        file_put_contents($path, 'zip');
        $paket = new UploadedFile($path, 'update.zip', 'application/zip', null, true);
        $this->actingAs($admin)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post('/admin/pengaturan/update', ['paket' => $paket])
            ->assertServerError();

        $terakhir = AuditLog::where('aksi', 'update.gagal')
            ->latest('id')->firstOrFail();
        $alasan = (string) $terakhir->perubahan['alasan'][1];
        $this->assertStringNotContainsString('SQLSTATE', $alasan);
        $this->assertStringNotContainsString('/var/www', $alasan);
        $this->assertStringContainsString('gagal', mb_strtolower($alasan));
    }

    public function test_pesan_dusun_dobel_tidak_menyebut_nomor(): void
    {
        $admin = User::factory()->admin()->create();
        Dusun::factory()->create(['nama' => 'Krajan']);

        $this->actingAs($admin)->post('/admin/wilayah/dusun', [
            'nama' => 'Krajan',
        ])->assertSessionHasErrors('nama');
        $pesan = session('errors')->first('nama');
        $this->assertStringNotContainsString('001', $pesan);
        $this->assertStringContainsString('dusun', mb_strtolower($pesan));
    }
}
