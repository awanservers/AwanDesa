<?php

namespace Tests\Feature;

use App\Models\JenisSurat;
use App\Models\Surat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Halaman verifikasi publik (fase 2 Task 9): QR surat membuka
 * /verifikasi/{kode} tanpa login. Hanya nama desa, jenis, nomor,
 * tanggal terbit, nama warga, dan status yang tampil; NIK, KK,
 * alamat, dan tanggal lahir dari snapshot tidak pernah bocor.
 */
class VerifikasiSuratTest extends TestCase
{
    use RefreshDatabase;

    private User $operator;

    private int $urutan = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-09 10:00:00');
        $this->operator = User::factory()->create();
    }

    /**
     * Buat surat langsung dengan snapshot terkendali, termasuk data
     * sensitif yang wajib tidak tampil di halaman publik.
     *
     * @param  array<string, mixed>  $atribut
     */
    private function buatSurat(array $atribut = []): Surat
    {
        $this->urutan++;
        $jenis = JenisSurat::query()
            ->where('kunci_baku', 'domisili')->firstOrFail();
        $nama = $atribut['nama'] ?? 'Siti Warga';
        $manual = $atribut['sumber_manual'] ?? false;
        $nomor = sprintf('470/%03d/Ds-SukaMaju/XII/2026', $this->urutan);

        return Surat::create([
            'jenis_surat_id' => $jenis->id,
            'penduduk_id' => null,
            'sumber_manual' => $manual,
            'isian_manual' => $manual ? [
                'nama' => $nama,
                'nik' => '3201014912000001',
                'alamat' => 'Jl. Kenanga No. 2',
            ] : null,
            'nomor_urut' => $this->urutan,
            'tahun' => 2026,
            'nomor_lengkap' => $nomor,
            'keperluan' => 'keperluan-rahasia-xyz',
            'isian_tambahan' => ['catatan' => 'isian-rahasia-xyz'],
            'snapshot' => [
                'kop' => [
                    'nama_desa' => 'Suka Maju',
                    'kecamatan' => 'Cibinong',
                    'kabupaten' => 'Bogor',
                    'alamat' => 'Jl. Raya Desa No. 1',
                    'telepon' => '0251-000000',
                    'email' => 'desa@example.id',
                ],
                'jenis' => [
                    'id' => $jenis->id,
                    'kunci_baku' => $jenis->kunci_baku,
                    'nama' => 'Surat Keterangan Domisili',
                    'kode_klasifikasi' => '470',
                ],
                'nomor_lengkap' => $nomor,
                'tanggal_surat' => '2026-12-09',
                'keperluan' => 'keperluan-rahasia-xyz',
                'isi_html' => '<p>Isi surat dengan NIK 3201014912000001.</p>',
                'warga' => [
                    'sumber_manual' => $atribut['manual_snapshot'] ?? $manual,
                    'nama' => $nama,
                    'nik' => '3201014912000001',
                    'nomor_kk' => '3201010101200002',
                    'tempat_lahir' => 'Bogor',
                    'tanggal_lahir' => '2000-12-10',
                    'alamat' => 'Jl. Kenanga No. 2',
                ],
                'isian_tambahan' => ['catatan' => 'isian-rahasia-xyz'],
                'penandatangan' => [
                    'nama' => 'Kepala Saat Terbit',
                    'jabatan' => 'Kepala Desa',
                ],
            ],
            // Kode asli Task 4: 128 bit acak sebagai hex 32 karakter.
            'kode_verifikasi' => $atribut['kode_verifikasi']
                ?? sprintf('%032x', $this->urutan),
            'status' => $atribut['status'] ?? Surat::STATUS_TERBIT,
            'alasan_batal' => $atribut['alasan_batal'] ?? null,
            'penerbit_id' => $this->operator->id,
            'penandatangan' => ['nama' => 'Kepala Saat Terbit'],
            'diterbitkan_pada' => '2026-12-09 10:00:00',
            'dibatalkan_pada' => ($atribut['status'] ?? null)
                === Surat::STATUS_DIBATALKAN ? '2026-12-09 11:00:00' : null,
        ]);
    }

    public function test_kode_benar_tampil_tanpa_login_dan_tanpa_data_sensitif(): void
    {
        $surat = $this->buatSurat();

        $respons = $this->get('/verifikasi/'.$surat->kode_verifikasi);

        $respons->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Suka Maju')
            ->assertSee('Surat Keterangan Domisili')
            ->assertSee($surat->nomor_lengkap)
            ->assertSee('9 Desember 2026')
            ->assertSee('Siti Warga')
            ->assertSee('Terbit');
        // Snapshot memuat semuanya; tidak satu pun boleh tampil.
        foreach ([
            '3201014912000001', // NIK
            '3201010101200002', // nomor KK
            'Jl. Kenanga No. 2', // alamat warga
            '2000-12-10', // tanggal lahir mentah
            '10 Desember 2000', // tanggal lahir terformat
            'keperluan-rahasia-xyz',
            'isian-rahasia-xyz',
            'Kepala Saat Terbit',
            $surat->kode_verifikasi,
        ] as $rahasia) {
            $respons->assertDontSee($rahasia);
        }
    }

    public function test_surat_dibatalkan_tampil_dibatalkan_tanpa_alasan(): void
    {
        $surat = $this->buatSurat([
            'status' => Surat::STATUS_DIBATALKAN,
            'alasan_batal' => 'alasan-batal-rahasia-xyz',
        ]);

        $this->get('/verifikasi/'.$surat->kode_verifikasi)
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Dibatalkan')
            ->assertDontSee('alasan-batal-rahasia-xyz');
    }

    public function test_nama_sumber_manual_tersamar_sebagian(): void
    {
        $surat = $this->buatSurat([
            'sumber_manual' => true,
            'nama' => 'Tamu Belum Tercatat',
        ]);

        $this->get('/verifikasi/'.$surat->kode_verifikasi)
            ->assertOk()
            ->assertSee('T*** B*** T***')
            ->assertDontSee('Tamu Belum Tercatat')
            ->assertDontSee('Tamu')
            ->assertDontSee('Tercatat');
    }

    public function test_kolom_manual_tetap_tersamar_walau_snapshot_tidak_sepakat(): void
    {
        // Ketidaksepakatan kolom dan snapshot tidak boleh membuka
        // nama utuh: salah satu menyatakan manual, nama disamarkan.
        foreach ([false, 'tidak-dikenal'] as $manualSnapshot) {
            $surat = $this->buatSurat([
                'sumber_manual' => true,
                'manual_snapshot' => $manualSnapshot,
                'nama' => 'Tamu Belum Tercatat',
            ]);

            $this->get('/verifikasi/'.$surat->kode_verifikasi)
                ->assertOk()
                ->assertSee('T*** B*** T***')
                ->assertDontSee('Tamu Belum Tercatat')
                ->assertDontSee('Tamu');
        }

        // Arah sebaliknya juga tersamar: snapshot manual menang
        // atas kolom tercatat.
        $surat = $this->buatSurat([
            'sumber_manual' => false,
            'manual_snapshot' => true,
            'nama' => 'Tamu Belum Tercatat',
        ]);

        $this->get('/verifikasi/'.$surat->kode_verifikasi)
            ->assertOk()
            ->assertSee('T*** B*** T***')
            ->assertDontSee('Tamu Belum Tercatat');
    }

    public function test_kode_salah_dan_format_rusak_responsnya_identik(): void
    {
        $this->buatSurat();

        $acuan = $this->get('/verifikasi/'.str_repeat('a', 32));
        $acuan->assertNotFound()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('tidak ditemukan');

        // Semua kegagalan menjawab badan yang persis sama: tidak ada
        // petunjuk apakah formatnya rusak atau kodenya tidak ada,
        // dan kode yang dicoba tidak dipantulkan kembali.
        foreach ([
            'bukan-kode',
            '12345',
            str_repeat('a', 31),
            str_repeat('a', 33),
            str_repeat('g', 32), // bukan hex
            'kode/dengan/garis-miring',
            '%20%20',
            str_repeat('a', 500),
        ] as $kodeRusak) {
            $respons = $this->get('/verifikasi/'.$kodeRusak);
            $respons->assertNotFound();
            $this->assertSame(
                $acuan->getContent(),
                $respons->getContent(),
                "Respons kode {$kodeRusak} berbeda dari acuan.",
            );
        }

        // Tanpa kode sama sekali juga jawaban yang sama.
        foreach (['/verifikasi', '/verifikasi/'] as $url) {
            $respons = $this->get($url);
            $respons->assertNotFound();
            $this->assertSame($acuan->getContent(), $respons->getContent());
        }
    }

    public function test_kode_huruf_besar_dari_cetakan_tetap_dikenali(): void
    {
        // Kode tercetak sebagai teks di kaki surat; pengetikan manual
        // dengan huruf besar tidak boleh menggagalkan verifikasi.
        $surat = $this->buatSurat([
            'kode_verifikasi' => 'abcdef0123456789abcdef0123456789',
        ]);

        $this->get('/verifikasi/'.strtoupper($surat->kode_verifikasi))
            ->assertOk()
            ->assertSee('Siti Warga');
    }

    public function test_sebelum_terpasang_diarahkan_ke_installer(): void
    {
        // InstallerBootstrap tetap berlaku: sebelum terpasang rute
        // publik ini tidak membuka apa pun, sesudah terpasang (tes
        // lain di berkas ini) ia jalan tanpa login.
        $surat = $this->buatSurat();
        $dir = sys_get_temp_dir().'/awandesa-belum-terpasang-'
            .bin2hex(random_bytes(6));
        config([
            'awandesa.installer.lock_path' => $dir.'/terpasang.lock',
            'awandesa.installer.env_path' => $dir.'/.env',
        ]);

        $this->get('/verifikasi/'.$surat->kode_verifikasi)
            ->assertRedirect('/install')
            ->assertDontSee('Siti Warga');
    }

    public function test_form_kode_manual_mengalihkan_ke_halaman_kode(): void
    {
        $kode = str_repeat('a', 32);

        $this->get('/verifikasi')
            ->assertNotFound()
            ->assertSee('Periksa surat lain')
            ->assertSee('name="kode"', false);
        $this->get('/verifikasi?kode='.$kode)
            ->assertRedirect('/verifikasi/'.$kode);
    }

    public function test_permintaan_berlebihan_dari_satu_ip_dibatasi(): void
    {
        // Batas longgar 30 per menit per IP: pemindaian QR normal
        // tidak terganggu, penebakan massal tertahan.
        for ($i = 0; $i < 30; $i++) {
            $this->get('/verifikasi/'.str_repeat('b', 32))
                ->assertNotFound();
        }

        $this->get('/verifikasi/'.str_repeat('b', 32))
            ->assertStatus(429);
    }
}
