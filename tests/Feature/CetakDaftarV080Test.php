<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Keluarga;
use App\Models\Penduduk;
use App\Models\Pengaduan;
use App\Models\PengaturanDesa;
use App\Models\PerangkatDesa;
use App\Models\User;
use App\Services\StatistikService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * v0.8.0: cetak daftar Penduduk, Keluarga, Perangkat Desa, dan
 * Pengaduan hasil filter yang sama dengan daftarnya (kop desa,
 * kertas terang A4/F4 di halaman Cetak/Daftar), tanpa NIK/KK utuh
 * dan tanpa HP/isi pengaduan. Plus tanggal acuan statistik dan
 * ringkasan modul Beranda dalam Asia/Jakarta sesuai izin.
 */
class CetakDaftarV080Test extends TestCase
{
    use RefreshDatabase;

    private function operator(array $izin): User
    {
        return User::factory()->operatorDenganIzin($izin)->create();
    }

    public function test_cetak_penduduk_filter_nik_tersamar_dan_audit(): void
    {
        PengaturanDesa::factory()->create(['nama_desa' => 'Sukamaju']);
        Penduduk::factory()->create([
            'nama' => 'Budi Santoso', 'nik' => '3510010101900001',
            'telepon' => '081234567890', 'status_aktif' => 'aktif',
        ]);
        Penduduk::factory()->create([
            'nama' => 'Siti Aminah', 'nik' => '3510014101900002',
            'status_aktif' => 'pindah',
        ]);
        $operator = $this->operator(['penduduk.lihat']);

        $this->actingAs($operator)
            ->get('/admin/penduduk/cetak?status_aktif=aktif')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cetak/Daftar')
                ->where('judul', 'Daftar Penduduk')
                ->where('kop.nama_desa', 'Sukamaju')
                ->has('baris', 1)
                ->where('baris.0.nama', 'Budi Santoso')
                ->where('baris.0.nik', '351001******0001')
                ->where('saring', ['Status: Aktif']));

        $audit = AuditLog::where('aksi', 'penduduk_dicetak')->firstOrFail();
        $this->assertSame(1, $audit->perubahan['jumlah_baris'][1]);
        $this->assertStringNotContainsString(
            '3510010101900001', json_encode($audit->perubahan),
        );

        $this->actingAs($this->operator(['keluarga.lihat']))
            ->get('/admin/penduduk/cetak')->assertForbidden();
    }

    public function test_cetak_keluarga_nomor_kk_tersamar(): void
    {
        $kepala = Penduduk::factory()->create(['nama' => 'Kepala Satu']);
        Keluarga::factory()->create([
            'nomor_kk' => '3510010101900099',
            'kepala_keluarga_id' => $kepala->id,
            'alamat' => 'Jalan Mawar 1',
        ]);
        Keluarga::factory()->create(['alamat' => 'Jalan Melati 2']);
        $operator = $this->operator(['keluarga.lihat']);

        $this->actingAs($operator)
            ->get('/admin/keluarga/cetak?q=Mawar')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cetak/Daftar')
                ->has('baris', 1)
                ->where('baris.0.kepala', 'Kepala Satu')
                ->where('baris.0.nomor_kk', '351001******0099'));
        $this->assertTrue(
            AuditLog::where('aksi', 'keluarga_dicetak')->exists(),
        );
    }

    public function test_cetak_perangkat_filter_status(): void
    {
        PerangkatDesa::factory()->create([
            'jabatan' => 'Kepala Desa', 'nama' => 'Andrew Putra',
            'status' => 'aktif',
        ]);
        PerangkatDesa::factory()->create([
            'jabatan' => 'Sekretaris Desa', 'nama' => 'Ratna Dewi',
            'status' => 'nonaktif',
        ]);
        $operator = $this->operator(['perangkat.lihat']);

        $this->actingAs($operator)
            ->get('/admin/perangkat/cetak?status=aktif')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cetak/Daftar')
                ->where('orientasi', 'tegak')
                ->has('baris', 1)
                ->where('baris.0.nama', 'Andrew Putra'));
        $this->assertTrue(
            AuditLog::where('aksi', 'perangkat_dicetak')->exists(),
        );
    }

    public function test_cetak_pengaduan_tanpa_hp_dan_isi(): void
    {
        Pengaduan::factory()->create([
            'nama' => 'Warga Satu', 'hp' => '+6281234567890',
            'judul' => 'Jalan rusak', 'isi' => 'Isi rahasia pengaduan',
            'catatan_internal' => 'Catatan rahasia petugas',
            'status' => Pengaduan::STATUS_BARU,
        ]);
        Pengaduan::factory()->create([
            'judul' => 'Sampah menumpuk',
            'status' => Pengaduan::STATUS_SELESAI,
        ]);
        $operator = $this->operator(['pengaduan.lihat']);

        $respons = $this->actingAs($operator)
            ->get('/admin/pengaduan/cetak?status=baru');
        $respons->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cetak/Daftar')
                ->has('baris', 1)
                ->where('baris.0.judul', 'Jalan rusak')
                ->missing('baris.0.hp')
                ->missing('baris.0.isi'));
        $this->assertStringNotContainsString(
            '6281234567890', $respons->getContent(),
        );
        $this->assertStringNotContainsString(
            'Isi rahasia pengaduan', $respons->getContent(),
        );
        $this->assertTrue(
            AuditLog::where('aksi', 'pengaduan_dicetak')->exists(),
        );
    }

    public function test_tanggal_acuan_statistik_hari_jakarta_bukan_utc(): void
    {
        // 17.30 UTC 10 Desember = 00.30 WIB 11 Desember.
        Carbon::setTestNow(Carbon::parse('2026-12-10 17:30:00', 'UTC'));
        try {
            $ringkasan = app(StatistikService::class)->ringkasan();
            $this->assertSame('2026-12-11', $ringkasan['tanggal_acuan']);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_beranda_ringkasan_modul_sesuai_izin_dan_waktu_jakarta(): void
    {
        Penduduk::factory()->create(['status_aktif' => 'aktif']);
        PerangkatDesa::factory()->create(['status' => 'aktif']);
        Pengaduan::factory()->create(['status' => Pengaduan::STATUS_BARU]);
        $operator = $this->operator([
            'penduduk.lihat', 'perangkat.lihat', 'pengaduan.lihat',
        ]);

        $this->actingAs($operator)->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Beranda')
                ->where('modul.penduduk.aktif', 1)
                ->where('modul.perangkat.aktif', 1)
                ->where('modul.pengaduan.baru', 1)
                ->where('modul.surat', null)
                ->where('modul.konten', null)
                ->where('modul.inventaris', null)
                ->has('waktu_server'));
    }
}
