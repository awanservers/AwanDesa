<?php

namespace Tests\Feature;

use App\Models\JenisSurat;
use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\PerangkatDesa;
use App\Models\Surat;
use App\Models\User;
use App\Support\RenderSurat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Halaman cetak surat (fase 2 Task 7): selalu dari snapshot beku,
 * berizin surat.lihat, QR verifikasi tanpa NIK.
 */
class SuratCetakTest extends TestCase
{
    use RefreshDatabase;

    private User $operator;

    private PengaturanDesa $pengaturan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-09 10:00:00');
        Storage::fake('public');
        Storage::disk('public')->put('logo/asli.png', 'isi-logo-asli');
        $this->operator = User::factory()->operatorDenganIzin([
            'surat.lihat', 'surat.tambah', 'penduduk.lihat',
        ])->create();
        $this->pengaturan = PengaturanDesa::factory()->terpasang()->create([
            'nama_desa' => 'Suka Maju',
            'kecamatan' => 'Cibinong',
            'kabupaten' => 'Bogor',
            'provinsi' => 'Jawa Barat',
            'alamat' => 'Jl. Raya Desa No. 1',
            'telepon' => '0251-000000',
            'email' => 'desa@example.id',
            'kode_pos' => '16911',
            'kode_desa_singkat' => 'Ds-SukaMaju',
            'pola_nomor_surat' => '{kode}/{nomor_urut}/{kode_desa}/{bulan_romawi}/{tahun}',
            'nama_kepala_desa' => 'Kepala Pengaturan',
            'logo_path' => 'logo/asli.png',
        ]);
        PerangkatDesa::factory()->kepalaDesaAktif()
            ->create(['nama' => 'Kepala Saat Terbit']);
    }

    private function penduduk(array $atribut = []): Penduduk
    {
        return Penduduk::factory()->create([
            'nik' => '3201014912000001',
            'nama' => 'Siti Warga',
            'jenis_kelamin' => 'P',
            'tempat_lahir' => 'Bogor',
            'tanggal_lahir' => '2000-12-10',
            'alamat' => 'Jl. Kenanga No. 2',
            ...$atribut,
        ]);
    }

    /** Terbitkan satu surat domisili lewat endpoint store. */
    private function terbitkan(Penduduk $penduduk, ?User $oleh = null): Surat
    {
        $jenis = JenisSurat::query()->where('kunci_baku', 'domisili')
            ->firstOrFail();

        $this->actingAs($oleh ?? $this->operator)->post('/admin/surat', [
            'jenis_surat_id' => $jenis->id,
            'sumber' => 'tercatat',
            'penduduk_id' => $penduduk->id,
            'isian_manual' => null,
            'keperluan' => 'mengurus KTP',
            'isian_tambahan' => [],
            'penandatangan' => 'kepala',
            'penandatangan_id' => null,
        ])->assertSessionHasNoErrors();

        return Surat::firstOrFail();
    }

    public function test_cetak_persis_snapshot_walau_data_berubah_sesudah_terbit(): void
    {
        $this->withoutVite();
        $penduduk = $this->penduduk();
        $surat = $this->terbitkan($penduduk);
        $isiSaatTerbit = $surat->snapshot['isi_html'];
        $logoBeku = $surat->snapshot['kop']['logo_path'];
        $this->assertMatchesRegularExpression('#^logo/[a-f0-9]{64}\.(?:png|jpg|webp)$#', $logoBeku);

        // Semua sumber hidup berubah sesudah terbit: penduduk,
        // template dan nama jenis, identitas + logo desa, dan
        // nama kepala desa aktif.
        $penduduk->update(['nama' => 'Nama Berubah Total']);
        JenisSurat::query()->where('kunci_baku', 'domisili')->firstOrFail()
            ->update([
                'nama' => 'Nama Jenis Baru',
                'template_redaksi' => 'Redaksi baru {{nama}}',
            ]);
        Storage::disk('public')->put('logo/baru.png', 'isi-logo-baru');
        $this->pengaturan->update([
            'nama_desa' => 'Desa Berubah',
            'alamat' => 'Jl. Baru No. 99',
            'logo_path' => 'logo/baru.png',
        ]);
        PerangkatDesa::query()->update(['nama' => 'Kepala Pengganti']);

        $this->actingAs($this->operator)
            ->get("/admin/surat/{$surat->id}/cetak")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Surat/Cetak')
                ->where('kop.nama_desa', 'Suka Maju')
                ->where('kop.alamat', 'Jl. Raya Desa No. 1')
                ->where('kop.logo_url', Storage::disk('public')->url($logoBeku))
                ->where('jenis_nama', 'Surat Keterangan Domisili')
                ->where('nomor_lengkap', '470/001/Ds-SukaMaju/XII/2026')
                ->where('tanggal_label', '9 Desember 2026')
                // Tampilan dirapikan (tabel identitas); snapshot
                // tersimpan tetap persis saat terbit.
                ->where(
                    'isi_html',
                    RenderSurat::rapikanUntukTampil($isiSaatTerbit),
                )
                ->where('nama_warga', 'Siti Warga')
                ->where('penandatangan.nama', 'Kepala Saat Terbit')
                ->where('status', Surat::STATUS_TERBIT));
    }

    public function test_kode_dan_url_verifikasi_tampil_tanpa_nik(): void
    {
        $this->withoutVite();
        $surat = $this->terbitkan($this->penduduk());

        $this->actingAs($this->operator)
            ->get("/admin/surat/{$surat->id}/cetak")
            ->assertOk()
            ->assertInertia(function (Assert $page) use ($surat): void {
                $page->component('Surat/Cetak')
                    ->where('kode_verifikasi', $surat->kode_verifikasi)
                    ->where(
                        'url_verifikasi',
                        url('/verifikasi/'.$surat->kode_verifikasi),
                    )
                    // Data warga mentah tidak dikirim terpisah;
                    // NIK penuh hanya di badan surat (isi_html)
                    // sesuai template, tidak di kode/URL QR.
                    ->missing('warga')
                    ->missing('nik');
                $props = $page->toArray()['props'];
                $this->assertStringNotContainsString(
                    '3201014912000001',
                    $props['kode_verifikasi'].$props['url_verifikasi'],
                );
                $this->assertStringContainsString(
                    '3201014912000001',
                    $props['isi_html'],
                );
            });
    }

    public function test_tanpa_surat_lihat_ditolak_dan_tamu_ke_login(): void
    {
        $surat = $this->terbitkan($this->penduduk());

        // Penerbit tanpa surat.lihat tidak boleh membuka cetakan.
        $penerbitSaja = User::factory()->operatorDenganIzin([
            'surat.tambah', 'penduduk.lihat',
        ])->create();
        $this->actingAs($penerbitSaja)
            ->get("/admin/surat/{$surat->id}/cetak")->assertForbidden();

        $tanpaIzin = User::factory()->operatorDenganIzin([])->create();
        $this->actingAs($tanpaIzin)
            ->get("/admin/surat/{$surat->id}/cetak")->assertForbidden();

        auth()->logout();
        $this->get("/admin/surat/{$surat->id}/cetak")
            ->assertRedirect('/login');
    }

    public function test_surat_tidak_ditemukan_404(): void
    {
        $this->actingAs($this->operator)
            ->get('/admin/surat/999999/cetak')->assertNotFound();
    }

    public function test_setelah_terbit_diarahkan_ke_cetak_bila_boleh_lihat(): void
    {
        $penduduk = $this->penduduk();
        $jenis = JenisSurat::query()->where('kunci_baku', 'domisili')
            ->firstOrFail();

        $this->actingAs($this->operator)->post('/admin/surat', [
            'jenis_surat_id' => $jenis->id,
            'sumber' => 'tercatat',
            'penduduk_id' => $penduduk->id,
            'isian_manual' => null,
            'keperluan' => 'mengurus KTP',
            'isian_tambahan' => [],
            'penandatangan' => 'kepala',
            'penandatangan_id' => null,
        ])->assertSessionHasNoErrors()
            ->assertSessionHas('status')
            ->assertRedirect('/admin/surat/'.Surat::firstOrFail()->id.'/cetak');
    }

    public function test_terbit_tanpa_surat_lihat_kembali_ke_formulir(): void
    {
        $penerbitSaja = User::factory()->operatorDenganIzin([
            'surat.tambah', 'penduduk.lihat',
        ])->create();
        $penduduk = $this->penduduk();
        $jenis = JenisSurat::query()->where('kunci_baku', 'domisili')
            ->firstOrFail();

        // Tidak diarahkan ke halaman yang akan menolaknya (403).
        $this->actingAs($penerbitSaja)->post('/admin/surat', [
            'jenis_surat_id' => $jenis->id,
            'sumber' => 'tercatat',
            'penduduk_id' => $penduduk->id,
            'isian_manual' => null,
            'keperluan' => 'mengurus KTP',
            'isian_tambahan' => [],
            'penandatangan' => 'kepala',
            'penandatangan_id' => null,
        ])->assertSessionHasNoErrors()
            ->assertSessionHas('status')
            ->assertRedirect('/admin/surat/buat');
        $this->assertSame(1, Surat::count());
    }

    public function test_surat_dibatalkan_tetap_snapshot_dan_status_tampil(): void
    {
        $this->withoutVite();
        $surat = $this->terbitkan($this->penduduk());
        $isiSaatTerbit = $surat->snapshot['isi_html'];
        $surat->update([
            'status' => Surat::STATUS_DIBATALKAN,
            'alasan_batal' => 'Salah nama warga',
            'dibatalkan_pada' => now(),
        ]);

        // Isi tetap snapshot; status + alasan dikirim ke halaman
        // cetak untuk tanda DIBATALKAN di kertas (watermark +
        // stempel), bukan hanya banner layar.
        $this->actingAs($this->operator)
            ->get("/admin/surat/{$surat->id}/cetak")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Surat/Cetak')
                ->where('status', Surat::STATUS_DIBATALKAN)
                ->where('alasan_batal', 'Salah nama warga')
                ->where(
                    'isi_html',
                    RenderSurat::rapikanUntukTampil($isiSaatTerbit),
                ));
        $this->assertSame(
            $isiSaatTerbit,
            $surat->fresh()->snapshot['isi_html'],
        );
    }

    /**
     * Regresi v0.2.3: surat baku tercetak 2 halaman karena jarak
     * layar (leading 1,625, margin antarblok besar, ruang tanda
     * tangan h-20, footer mt-10) membuat isi 270 mm, melewati
     * area cetak A4 267 mm sesudah margin @page, sehingga footer
     * QR terdorong ke halaman 2. Jarak cetak wajib dirapatkan
     * lewat varian print: tanpa mengecilkan huruf isi, dan
     * pembungkus min-h-screen dimatikan saat cetak agar 100vh
     * tidak menambah halaman kosong. Terbukti render Chromium
     * print-to-pdf: sebelum 2 halaman, sesudah 1 halaman A4/F4.
     */
    public function test_jarak_cetak_dirapatkan_agar_surat_baku_satu_halaman(): void
    {
        $cetak = file_get_contents(
            resource_path('js/Pages/Surat/Cetak.tsx'),
        );
        $css = file_get_contents(resource_path('css/app.css'));

        // Margin @page tetap; yang dirapatkan jarak di dalamnya.
        $this->assertStringContainsString(
            '@page { size: A4 portrait; margin: 15mm 18mm; }',
            $cetak,
        );
        $this->assertStringContainsString('print:min-h-0', $cetak);
        $this->assertStringContainsString('print:leading-normal', $cetak);
        $this->assertStringContainsString('print:h-16', $cetak);
        $this->assertStringContainsString('print:size-[20mm]', $cetak);
        // Huruf isi tidak dikecilkan demi muat satu halaman.
        $this->assertStringContainsString('text-[11.5pt]', $cetak);
        $this->assertStringContainsString('@media print', $css);
    }
}
