<?php

namespace Tests\Feature;

use App\Models\AsetDesa;
use App\Models\AuditLog;
use App\Models\PeminjamanAset;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Peminjaman aset inventaris v0.7.0: warga meminjam tercatat,
 * satuan tidak bisa dobel, massal tidak melebihi tersedia,
 * pengembalian tercatat kondisinya, terlambat ditandai, saring
 * status dipinjam dan ringkasannya, izin inventaris.ubah.
 */
class InventarisPeminjamanTest extends TestCase
{
    use RefreshDatabase;

    private function pengelola(): User
    {
        return User::factory()->operatorDenganIzin([
            'inventaris.lihat', 'inventaris.tambah', 'inventaris.ubah',
        ])->create();
    }

    private function asetSatuan(string $kode = 'AST-LAPTOP-1'): AsetDesa
    {
        return AsetDesa::factory()->create([
            'kode' => $kode,
            'nama' => 'Laptop kantor desa',
            'kategori' => 'peralatan_mesin',
            'pencatatan' => 'satuan',
            'jumlah' => 1,
            'satuan' => 'unit',
            'kondisi' => 'baik',
            'status' => 'aktif',
        ]);
    }

    private function asetMassal(): AsetDesa
    {
        return AsetDesa::factory()->create([
            'kode' => 'AST-KURSI',
            'nama' => 'Kursi plastik balai',
            'kategori' => 'peralatan_mesin',
            'pencatatan' => 'massal',
            'jumlah' => 100,
            'satuan' => 'buah',
            'kondisi' => 'baik',
            'status' => 'aktif',
        ]);
    }

    /** @param array<string, mixed> $timpah */
    private function muatanPinjam(array $timpah = []): array
    {
        return array_merge([
            'nama_peminjam' => 'Slamet Warga',
            'nomor_hp' => '081234567890',
            'jumlah' => 1,
            'tanggal_pinjam' => '2026-12-10',
            'tanggal_rencana_kembali' => '2026-12-17',
            'keperluan' => 'Acara hajatan warga.',
        ], $timpah);
    }

    public function test_pinjam_satuan_tercatat_dan_tidak_bisa_dobel(): void
    {
        $this->withoutVite();
        $this->travelTo('2026-12-10 10:00:00');
        $aset = $this->asetSatuan();
        $user = $this->pengelola();

        $this->actingAs($user)
            ->post("/admin/inventaris/{$aset->id}/pinjamkan", $this->muatanPinjam())
            ->assertRedirect("/admin/inventaris/{$aset->id}")
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('peminjaman_aset', [
            'aset_desa_id' => $aset->id,
            'nama_peminjam' => 'Slamet Warga',
            'jumlah' => 1,
            'tanggal_kembali' => null,
        ]);
        $audit = AuditLog::where('aksi', 'inventaris_dipinjamkan')->sole();
        $this->assertSame('[terisi]', $audit->perubahan['nomor_hp'][1]);

        // Pinjam dobel satuan ditolak.
        $this->actingAs($user)
            ->post("/admin/inventaris/{$aset->id}/pinjamkan", $this->muatanPinjam([
                'nama_peminjam' => 'Warga Lain',
            ]))
            ->assertSessionHasErrors('jumlah');
        $this->assertSame(1, PeminjamanAset::count());

        // Jumlah satuan selain 1 ditolak walau belum dipinjam.
        $lain = $this->asetSatuan('AST-LAPTOP-2');
        $this->actingAs($user)
            ->post("/admin/inventaris/{$lain->id}/pinjamkan", $this->muatanPinjam([
                'jumlah' => 2,
            ]))
            ->assertSessionHasErrors('jumlah');
    }

    public function test_pinjam_massal_tidak_melebihi_tersedia(): void
    {
        $this->withoutVite();
        $this->travelTo('2026-12-10 10:00:00');
        $aset = $this->asetMassal();
        $user = $this->pengelola();

        $this->actingAs($user)
            ->post("/admin/inventaris/{$aset->id}/pinjamkan", $this->muatanPinjam([
                'jumlah' => 80,
            ]))->assertSessionHasNoErrors();
        $this->actingAs($user)
            ->post("/admin/inventaris/{$aset->id}/pinjamkan", $this->muatanPinjam([
                'nama_peminjam' => 'Warga Kedua',
                'jumlah' => 21,
            ]))->assertSessionHasErrors('jumlah');
        $this->actingAs($user)
            ->post("/admin/inventaris/{$aset->id}/pinjamkan", $this->muatanPinjam([
                'nama_peminjam' => 'Warga Kedua',
                'jumlah' => 20,
            ]))->assertSessionHasNoErrors();
        $this->assertSame(100, $aset->fresh()->jumlahDipinjam());
        $this->assertSame(0, $aset->fresh()->jumlahTersedia());
    }

    public function test_kembali_tercatat_kondisi_dan_bisa_dipinjam_lagi(): void
    {
        $this->withoutVite();
        $this->travelTo('2026-12-10 10:00:00');
        $aset = $this->asetSatuan();
        $user = $this->pengelola();
        $pinjam = PeminjamanAset::factory()->create([
            'aset_desa_id' => $aset->id,
            'nama_peminjam' => 'Slamet Warga',
            'tanggal_pinjam' => '2026-12-08',
            'tanggal_rencana_kembali' => '2026-12-09',
        ]);

        // Terlambat sebelum kembali.
        $this->assertTrue($pinjam->terlambat());

        $this->actingAs($user)
            ->post(
                "/admin/inventaris/{$aset->id}/peminjaman/{$pinjam->id}/kembalikan",
                [
                    'tanggal_kembali' => '2026-12-10',
                    'kondisi_kembali' => 'rusak_ringan',
                    'catatan_kembali' => 'Engsel longgar.',
                ],
            )
            ->assertRedirect("/admin/inventaris/{$aset->id}")
            ->assertSessionHasNoErrors();
        $pinjam->refresh();
        $this->assertSame('2026-12-10', $pinjam->tanggal_kembali->format('Y-m-d'));
        $this->assertSame('rusak_ringan', $pinjam->kondisi_kembali);
        $this->assertTrue($pinjam->terlambat());
        // Kondisi aset satuan ikut diperbarui.
        $this->assertSame('rusak_ringan', $aset->fresh()->kondisi);
        $this->assertTrue(
            AuditLog::where('aksi', 'inventaris_dikembalikan')->exists(),
        );

        // Kembali dua kali ditolak, pinjam lagi boleh.
        $this->actingAs($user)
            ->post(
                "/admin/inventaris/{$aset->id}/peminjaman/{$pinjam->id}/kembalikan",
                [
                    'tanggal_kembali' => '2026-12-10',
                    'kondisi_kembali' => 'baik',
                ],
            )->assertSessionHasErrors('tanggal_kembali');
        $this->actingAs($user)
            ->post("/admin/inventaris/{$aset->id}/pinjamkan", $this->muatanPinjam())
            ->assertSessionHasNoErrors();
    }

    public function test_daftar_saring_dipinjam_ringkasan_dan_detail_riwayat(): void
    {
        $this->withoutVite();
        $this->travelTo('2026-12-10 10:00:00');
        $laptop = $this->asetSatuan();
        $kursi = $this->asetMassal();
        PeminjamanAset::factory()->create([
            'aset_desa_id' => $laptop->id,
            'nama_peminjam' => 'Slamet Warga',
            'tanggal_pinjam' => '2026-12-01',
            'tanggal_rencana_kembali' => '2026-12-05',
        ]);
        PeminjamanAset::factory()->create([
            'aset_desa_id' => $kursi->id,
            'nama_peminjam' => 'Siti Warga',
            'jumlah' => 30,
            'tanggal_pinjam' => '2026-12-09',
            'tanggal_rencana_kembali' => '2026-12-20',
        ]);
        $user = $this->pengelola();

        $this->actingAs($user)->get('/admin/inventaris?status=dipinjam')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Inventaris/Index')
                ->where('aset.total', 2)
                ->where('ringkasan.dipinjam.jumlah_aset', 2)
                ->where('ringkasan.dipinjam.total_unit', 31)
                ->where('ringkasan.dipinjam.terlambat', 1)
                ->where('aset.data.0.dipinjam', true));

        $this->actingAs($user)->get("/admin/inventaris/{$laptop->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Inventaris/Detail')
                ->where('aset.dipinjam', true)
                ->where('aset.jumlah_tersedia', 0)
                ->where('aset.pinjam_terlambat', true)
                ->where('aset.peminjaman.0.nama_peminjam', 'Slamet Warga')
                ->where('aset.peminjaman.0.masih_dipinjam', true)
                ->where('aset.peminjaman.0.terlambat', true));
    }

    public function test_izin_dan_aset_dihapuskan_dan_hapuskan_saat_dipinjam(): void
    {
        $this->withoutVite();
        $this->travelTo('2026-12-10 10:00:00');
        $aset = $this->asetSatuan();
        $lihat = User::factory()
            ->operatorDenganIzin(['inventaris.lihat'])->create();
        $this->actingAs($lihat)
            ->post("/admin/inventaris/{$aset->id}/pinjamkan", $this->muatanPinjam())
            ->assertForbidden();

        $user = $this->pengelola();
        $pinjam = PeminjamanAset::factory()->create([
            'aset_desa_id' => $aset->id,
        ]);
        $this->actingAs($lihat)
            ->post(
                "/admin/inventaris/{$aset->id}/peminjaman/{$pinjam->id}/kembalikan",
                ['tanggal_kembali' => '2026-12-10', 'kondisi_kembali' => 'baik'],
            )->assertForbidden();

        // Sedang dipinjam tidak bisa dihapuskan.
        $this->actingAs($user)
            ->post("/admin/inventaris/{$aset->id}/hapuskan", [
                'alasan_penghapusan' => 'Rusak berat.',
                'tanggal_penghapusan' => '2026-12-10',
            ])->assertSessionHasErrors('alasan_penghapusan');

        // Aset dihapuskan tidak bisa dipinjamkan.
        $dihapuskan = AsetDesa::factory()->dihapuskan()->create([
            'pencatatan' => 'satuan', 'jumlah' => 1,
        ]);
        $this->actingAs($user)
            ->post(
                "/admin/inventaris/{$dihapuskan->id}/pinjamkan",
                $this->muatanPinjam(),
            )->assertSessionHasErrors('nama_peminjam');
    }
}
