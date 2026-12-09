<?php

namespace Tests\Feature;

use App\Models\Agenda;
use App\Models\Artikel;
use App\Models\AuditLog;
use App\Models\Pengumuman;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Zona waktu konten fase 3: jam dinding Asia/Jakarta (WIB) dari form
 * datetime-local disimpan sebagai UTC (pola WaktuSurat; timezone
 * aplikasi tetap UTC), tampilan admin mengembalikannya ke jam
 * Jakarta yang sama, dan scope/status membandingkan instannya.
 * Tanpa ini agenda 19.30 WIB baru lampau pukul 02.30 WIB.
 */
class KontenZonaWaktuTest extends TestCase
{
    use RefreshDatabase;

    private function keJakarta(string $waktu): void
    {
        $this->travelTo(Carbon::createFromFormat(
            'Y-m-d H:i:s', $waktu, 'Asia/Jakarta',
        ));
    }

    public function test_agenda_1930_wib_disimpan_utc_dan_mendatang_sampai_selesai_wib(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $this->keJakarta('2026-12-20 19:00:00');

        $this->actingAs($admin)->post('/admin/konten/agenda', [
            'judul' => 'Musyawarah Dusun',
            'mulai_pada' => '2026-12-20T19:30',
            'selesai_pada' => '2026-12-20T21:00',
            'lokasi' => 'Balai Desa',
            'keterangan' => null,
        ])->assertSessionHasNoErrors();

        $agenda = Agenda::firstOrFail();
        // 19.30 WIB = 12.30 UTC; kolom menyimpan UTC.
        $this->assertSame(
            '2026-12-20 12:30:00',
            $agenda->mulai_pada->format('Y-m-d H:i:s'),
        );
        $this->assertSame(
            '2026-12-20 14:00:00',
            $agenda->selesai_pada->format('Y-m-d H:i:s'),
        );
        // Audit mencatat jam dinding Jakarta yang diisi admin.
        $audit = AuditLog::where('aksi', 'agenda_dibuat')->firstOrFail();
        $this->assertSame(
            [null, '2026-12-20 19:30:00'],
            $audit->perubahan['mulai_pada'],
        );

        // Daftar dan form ubah menampilkan jam Jakarta yang sama.
        $this->actingAs($admin)->get('/admin/konten/agenda')
            ->assertInertia(fn (Assert $page) => $page
                ->where('agenda.0.mulai_pada', '20/12/2026, 19:30')
                ->where('agenda.0.selesai_pada', '20/12/2026, 21:00')
                ->where('agenda.0.mendatang', true));
        $this->actingAs($admin)->get("/admin/konten/agenda/{$agenda->id}/ubah")
            ->assertInertia(fn (Assert $page) => $page
                ->where('agenda.mulai_pada', '2026-12-20T19:30')
                ->where('agenda.selesai_pada', '2026-12-20T21:00'));

        // Tepat saat mulai dan selama berlangsung: mendatang.
        $this->keJakarta('2026-12-20 19:30:00');
        $this->assertTrue(Agenda::mendatang()->exists());
        $this->keJakarta('2026-12-20 20:45:00');
        $this->assertTrue(Agenda::mendatang()->exists());

        // Lewat selesai 21.00 WIB: lampau, bukan menunggu 04.00 WIB.
        $this->keJakarta('2026-12-20 21:01:00');
        $this->assertFalse(Agenda::mendatang()->exists());
        $this->actingAs($admin)->get('/admin/konten/agenda')
            ->assertInertia(fn (Assert $page) => $page
                ->where('agenda.0.mendatang', false));
    }

    public function test_agenda_tanpa_selesai_lampau_begitu_mulai_wib_lewat(): void
    {
        $admin = User::factory()->admin()->create();
        $this->keJakarta('2026-12-20 19:00:00');

        $this->actingAs($admin)->post('/admin/konten/agenda', [
            'judul' => 'Ronda Malam',
            'mulai_pada' => '2026-12-20T19:30',
            'selesai_pada' => null,
            'lokasi' => null,
            'keterangan' => null,
        ])->assertSessionHasNoErrors();

        $this->keJakarta('2026-12-20 19:29:00');
        $this->assertTrue(Agenda::mendatang()->exists());
        $this->keJakarta('2026-12-20 19:31:00');
        $this->assertFalse(Agenda::mendatang()->exists());
    }

    public function test_pengumuman_berakhir_2359_wib_kedaluwarsa_setelahnya(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $this->keJakarta('2026-12-20 12:00:00');

        $this->actingAs($admin)->post('/admin/konten/pengumuman', [
            'judul' => 'Pelayanan Libur',
            'isi' => 'Kantor desa tutup besok.',
            'mulai_tampil_pada' => null,
            'berakhir_tampil_pada' => '2026-12-20T23:59',
        ])->assertSessionHasNoErrors();

        $pengumuman = Pengumuman::firstOrFail();
        // 23.59 WIB = 16.59 UTC hari yang sama.
        $this->assertSame(
            '2026-12-20 16:59:00',
            $pengumuman->berakhir_tampil_pada->format('Y-m-d H:i:s'),
        );

        $this->actingAs($admin)->get('/admin/konten/pengumuman')
            ->assertInertia(fn (Assert $page) => $page
                ->where(
                    'pengumuman.0.berakhir_tampil_pada',
                    '20/12/2026, 23:59',
                )
                ->where('pengumuman.0.status_tampil', 'aktif'));
        $this->actingAs($admin)
            ->get("/admin/konten/pengumuman/{$pengumuman->id}/ubah")
            ->assertInertia(fn (Assert $page) => $page
                ->where(
                    'pengumuman.berakhir_tampil_pada',
                    '2026-12-20T23:59',
                ));

        // 23.30 WIB masih aktif; 00.30 WIB besok sudah kedaluwarsa,
        // bukan baru kedaluwarsa pukul 06.59 WIB.
        $this->keJakarta('2026-12-20 23:30:00');
        $this->assertTrue(Pengumuman::aktif()->exists());
        $this->assertTrue($pengumuman->fresh()->aktifPublik());
        $this->keJakarta('2026-12-21 00:30:00');
        $this->assertFalse(Pengumuman::aktif()->exists());
        $this->assertFalse($pengumuman->fresh()->aktifPublik());
        $this->actingAs($admin)->get('/admin/konten/pengumuman')
            ->assertInertia(fn (Assert $page) => $page
                ->where('pengumuman.0.status_tampil', 'kedaluwarsa'));
    }

    public function test_pengumuman_mulai_tampil_wib_belum_tampil_sebelumnya(): void
    {
        $admin = User::factory()->admin()->create();
        $this->keJakarta('2026-12-20 12:00:00');

        $this->actingAs($admin)->post('/admin/konten/pengumuman', [
            'judul' => 'Jadwal Posyandu',
            'isi' => 'Posyandu dibuka pagi ini.',
            'mulai_tampil_pada' => '2026-12-21T08:00',
            'berakhir_tampil_pada' => null,
        ])->assertSessionHasNoErrors();

        // 07.00 WIB: belum tampil (dulu sudah tampil sejak 01.00 WIB).
        $this->keJakarta('2026-12-21 07:00:00');
        $this->assertFalse(Pengumuman::aktif()->exists());
        $this->keJakarta('2026-12-21 08:00:00');
        $this->assertTrue(Pengumuman::aktif()->exists());
    }

    public function test_artikel_terjadwal_terbit_pada_jam_wib_yang_diisi(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $this->keJakarta('2026-12-20 19:00:00');

        $this->actingAs($admin)->post('/admin/konten/artikel', [
            'judul' => 'Pengumuman Musyawarah',
            'kategori_artikel_id' => null,
            'ringkasan' => null,
            'isi' => 'Musyawarah digelar malam ini.',
            'status' => 'terbit',
            'diterbitkan_pada' => '2026-12-20T19:30',
        ])->assertSessionHasNoErrors();

        $artikel = Artikel::firstOrFail();
        $this->assertSame(
            '2026-12-20 12:30:00',
            $artikel->diterbitkan_pada->format('Y-m-d H:i:s'),
        );
        $this->assertFalse($artikel->terbitPublik());
        $this->assertFalse(Artikel::terbit()->exists());

        $this->actingAs($admin)->get('/admin/konten/artikel')
            ->assertInertia(fn (Assert $page) => $page
                ->where('artikel.0.diterbitkan_pada', '20/12/2026, 19:30')
                ->where('artikel.0.terbit_publik', false));
        $this->actingAs($admin)->get("/admin/konten/artikel/{$artikel->id}/ubah")
            ->assertInertia(fn (Assert $page) => $page
                ->where('artikel.diterbitkan_pada', '2026-12-20T19:30'));

        // 19.31 WIB sudah terbit publik, bukan menunggu 02.30 WIB.
        $this->keJakarta('2026-12-20 19:31:00');
        $this->assertTrue($artikel->fresh()->terbitPublik());
        $this->assertTrue(Artikel::terbit()->exists());
    }

    public function test_artikel_terbit_tanpa_tanggal_tampil_jam_wib_sekarang(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $this->keJakarta('2026-12-20 19:00:00');

        $this->actingAs($admin)->post('/admin/konten/artikel', [
            'judul' => 'Berita Langsung',
            'kategori_artikel_id' => null,
            'ringkasan' => null,
            'isi' => 'Isi berita.',
            'status' => 'terbit',
            'diterbitkan_pada' => null,
        ])->assertSessionHasNoErrors();

        $artikel = Artikel::firstOrFail();
        // Instan sekarang disimpan UTC (12.00), ditampilkan 19.00 WIB.
        $this->assertSame(
            '2026-12-20 12:00:00',
            $artikel->diterbitkan_pada->format('Y-m-d H:i:s'),
        );
        $this->assertTrue($artikel->terbitPublik());
        $this->actingAs($admin)->get('/admin/konten/artikel')
            ->assertInertia(fn (Assert $page) => $page
                ->where('artikel.0.diterbitkan_pada', '20/12/2026, 19:00'));
    }

    public function test_format_waktu_formulir_diketatkan_ke_datetime_local(): void
    {
        $admin = User::factory()->admin()->create();
        $this->keJakarta('2026-12-20 12:00:00');

        // Format selain datetime-local ditolak, termasuk tanggal
        // mustahil yang dulu lolos aturan date longgar.
        foreach (['2026-12-20 19:30:00', '20/12/2026 19:30', '2026-02-30T19:30'] as $buruk) {
            $this->actingAs($admin)->post('/admin/konten/agenda', [
                'judul' => 'Format Buruk',
                'mulai_pada' => $buruk,
                'selesai_pada' => null,
                'lokasi' => null,
                'keterangan' => null,
            ])->assertSessionHasErrors('mulai_pada');
        }
        $this->assertSame(0, Agenda::count());

        $this->actingAs($admin)->post('/admin/konten/artikel', [
            'judul' => 'Format Buruk',
            'kategori_artikel_id' => null,
            'ringkasan' => null,
            'isi' => 'Isi.',
            'status' => 'terbit',
            'diterbitkan_pada' => '2026-12-20 19:30:00',
        ])->assertSessionHasErrors('diterbitkan_pada');

        // datetime-local berdetik tetap sah.
        $this->actingAs($admin)->post('/admin/konten/agenda', [
            'judul' => 'Format Berdetik',
            'mulai_pada' => '2026-12-20T19:30:00',
            'selesai_pada' => null,
            'lokasi' => null,
            'keterangan' => null,
        ])->assertSessionHasNoErrors();
        $this->assertSame(
            '2026-12-20 12:30:00',
            Agenda::firstOrFail()->mulai_pada->format('Y-m-d H:i:s'),
        );
    }
}
