<?php

namespace Tests\Feature;

use App\Models\JenisSurat;
use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\PerangkatDesa;
use App\Models\Surat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Buat surat API Android (kontrak §5.5, invarian §8 nomor
 * 3–5): formulir hanya penandatangan layak, autocomplete NIK
 * tersamar, pratinjau semua field template muncul, terbit
 * nomor melewati arsip dobel lama, penandatangan kedaluwarsa
 * ditolak. Aturan sama panel lewat SuratService bersama.
 */
class ApiSuratBuatTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-11 10:00:00');
        PengaturanDesa::factory()->terpasang()->create([
            'nama_desa' => 'Suka Maju',
            'kecamatan' => 'Cibinong',
            'kabupaten' => 'Bogor',
            'kode_desa_singkat' => 'Ds-SukaMaju',
            'pola_nomor_surat' => '{kode}/{nomor_urut}/{kode_desa}/{bulan_romawi}/{tahun}',
            'nama_kepala_desa' => 'Kepala Pengaturan',
        ]);
        User::factory()->operatorDenganIzin([
            'surat.tambah', 'penduduk.lihat',
        ])->create(['username' => 'operator-surat']);
        $this->token = $this->login('operator-surat');
    }

    private function login(string $username): string
    {
        $this->app['auth']->forgetGuards();
        $respons = $this->postJson('/api/v1/auth/login', [
            'username' => $username,
            'password' => 'password',
            'nama_perangkat' => 'HP Uji',
        ])->assertOk();

        return (string) $respons->json('data.token');
    }

    /** @param  array<string, mixed>  $data */
    private function minta(string $method, string $uri, ?string $token = null, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->json($method, $uri, $data, $token === null
            ? []
            : ['Authorization' => "Bearer {$token}"]);
    }

    private function jenis(string $kunci): JenisSurat
    {
        return JenisSurat::query()->where('kunci_baku', $kunci)->firstOrFail();
    }

    private function penduduk(array $atribut = []): Penduduk
    {
        return Penduduk::factory()->create([
            'nik' => '3201014912000001',
            'nama' => 'Siti Warga',
            ...$atribut,
        ]);
    }

    /** @param  array<string, mixed>  $timpa */
    private function muatan(Penduduk $penduduk, array $timpa = []): array
    {
        return [
            'jenis_surat_id' => $this->jenis('domisili')->id,
            'sumber' => 'tercatat',
            'penduduk_id' => $penduduk->id,
            'isian_manual' => null,
            'keperluan' => 'mengurus administrasi',
            'isian_tambahan' => [],
            'penandatangan' => 'kepala',
            'penandatangan_id' => null,
            ...$timpa,
        ];
    }

    /** @return array<string, string> */
    private function pelapor(): array
    {
        return [
            'nama_pelapor' => 'Budi Pelapor',
            'nik_pelapor' => '3201010101800002',
            'tanggal_lahir_pelapor' => '1980-01-01',
            'pekerjaan_pelapor' => 'Petani',
            'alamat_pelapor' => 'Jl. Kenanga No. 3',
            'hubungan_pelapor' => 'Keluarga',
        ];
    }

    public function test_izin_per_endpoint(): void
    {
        $penduduk = $this->penduduk();
        $this->minta('GET', '/api/v1/surat/formulir')->assertUnauthorized();
        $this->minta('POST', '/api/v1/surat/cari-penduduk', null, ['q' => 'Siti'])
            ->assertUnauthorized();
        $this->minta('POST', '/api/v1/surat/pratinjau', null, $this->muatan($penduduk))
            ->assertUnauthorized();
        $this->minta('POST', '/api/v1/surat', null, $this->muatan($penduduk))
            ->assertUnauthorized();

        User::factory()->operatorDenganIzin(['surat.lihat', 'penduduk.lihat'])
            ->create(['username' => 'lihat-saja']);
        $tokenLihat = $this->login('lihat-saja');
        $this->minta('GET', '/api/v1/surat/formulir', $tokenLihat)
            ->assertForbidden()->assertJsonPath('kode', 'izin_ditolak');
        $this->minta('POST', '/api/v1/surat/cari-penduduk', $tokenLihat, ['q' => 'Siti'])
            ->assertForbidden();
        $this->minta('POST', '/api/v1/surat/pratinjau', $tokenLihat, $this->muatan($penduduk))
            ->assertForbidden();
        $this->minta('POST', '/api/v1/surat', $tokenLihat, $this->muatan($penduduk))
            ->assertForbidden();

        // surat.tambah tanpa penduduk.lihat: formulir boleh,
        // autocomplete dan sumber tercatat tidak boleh.
        User::factory()->operatorDenganIzin(['surat.tambah'])
            ->create(['username' => 'tambah-saja']);
        $tokenTambah = $this->login('tambah-saja');
        $this->minta('GET', '/api/v1/surat/formulir', $tokenTambah)->assertOk();
        $this->minta('POST', '/api/v1/surat/cari-penduduk', $tokenTambah, ['q' => 'Siti'])
            ->assertForbidden();
        $this->minta('POST', '/api/v1/surat/pratinjau', $tokenTambah, $this->muatan($penduduk))
            ->assertForbidden();

        $this->assertSame(0, Surat::count());
    }

    public function test_formulir_jenis_aktif_dan_penandatangan_layak_saja(): void
    {
        $this->jenis('umum')->update(['aktif' => false]);
        PerangkatDesa::factory()->kepalaDesaAktif()->create(['nama' => 'Kepala Aktif']);
        $sekdesLewat = PerangkatDesa::factory()->sekretarisDesaAktif()->create([
            'nama' => 'Sekdes Lewat', 'selesai' => '2026-01-01',
        ]);
        PerangkatDesa::factory()->create(['nama' => 'Staf Nonaktif', 'status' => 'nonaktif']);

        $respons = $this->minta('GET', '/api/v1/surat/formulir', $this->token)
            ->assertOk()
            ->assertJsonPath('data.pola_nomor', '{kode}/{nomor_urut}/{kode_desa}/{bulan_romawi}/{tahun}')
            ->assertJsonPath('data.kop.nama_desa', 'Suka Maju')
            ->assertJsonPath('data.penandatangan.kepala_nama', 'Kepala Aktif')
            ->assertJsonPath('data.penandatangan.sekdes_nama', null)
            ->assertJsonPath('data.penandatangan.sekdes_masa_lewat', true);

        $jenis = collect($respons->json('data.jenis'));
        $this->assertCount(7, $jenis);
        $this->assertFalse($jenis->contains('kunci_baku', 'umum'));
        $sktm = $jenis->firstWhere('kunci_baku', 'sktm');
        $this->assertSame(
            'penghasilan_per_bulan',
            $sktm['field_tambahan'][0]['kunci'],
        );

        // Perangkat kedaluwarsa dan nonaktif tidak ditawarkan.
        $perangkat = collect($respons->json('data.perangkat'));
        $this->assertSame(['Kepala Aktif'], $perangkat->pluck('nama')->all());

        // Plt. dengan perangkat kedaluwarsa ditolak server.
        $penduduk = $this->penduduk();
        $this->minta('POST', '/api/v1/surat', $this->token, $this->muatan($penduduk, [
            'penandatangan' => 'plt',
            'penandatangan_id' => $sekdesLewat->id,
        ]))->assertUnprocessable()
            ->assertJsonPath('kode', 'validasi_gagal')
            ->assertJsonStructure(['errors' => ['penandatangan']]);
        $this->assertSame(0, Surat::count());
    }

    public function test_kepala_desa_kedaluwarsa_tidak_ditawarkan_dan_ditolak(): void
    {
        $kepalaLewat = PerangkatDesa::factory()->kepalaDesaAktif()->create([
            'nama' => 'Kepala Lewat', 'selesai' => '2026-01-01',
        ]);
        // Nama pengaturan yang sama bukan jalan pintasnya.
        PengaturanDesa::query()->update(['nama_kepala_desa' => 'Kepala Lewat']);

        $respons = $this->minta('GET', '/api/v1/surat/formulir', $this->token)
            ->assertOk()
            ->assertJsonPath('data.penandatangan.kepala_nama', null)
            ->assertJsonPath('data.penandatangan.kepala_masa_lewat', true);
        $this->assertFalse(
            collect($respons->json('data.perangkat'))->contains('id', $kepalaLewat->id),
        );

        $penduduk = $this->penduduk();
        $this->minta('POST', '/api/v1/surat/pratinjau', $this->token, $this->muatan($penduduk))
            ->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['penandatangan']]);
        $this->assertSame(0, Surat::count());
    }

    public function test_cari_penduduk_tersamar_anti_oracle(): void
    {
        $penduduk = $this->penduduk();

        $respons = $this->minta('POST', '/api/v1/surat/cari-penduduk', $this->token, [
            'q' => 'Siti',
        ])->assertOk()->assertJsonPath('data.0.id', $penduduk->id);
        $this->assertStringNotContainsString(
            '3201014912000001', $respons->getContent(),
        );
        $this->assertNotSame(
            '3201014912000001', $respons->json('data.0.nik_masked'),
        );

        // NIK lengkap persis ketemu, hasil tetap tersamar.
        $respons = $this->minta('POST', '/api/v1/surat/cari-penduduk', $this->token, [
            'q' => '3201014912000001',
        ])->assertOk()->assertJsonPath('data.0.id', $penduduk->id);
        $this->assertStringNotContainsString(
            '3201014912000001', $respons->getContent(),
        );

        // NIK sebagian tidak menemukan apa pun (anti-oracle).
        $this->minta('POST', '/api/v1/surat/cari-penduduk', $this->token, [
            'q' => '3201014912',
        ])->assertOk()->assertJsonPath('data', []);
    }

    public function test_pratinjau_semua_field_template_muncul(): void
    {
        $penduduk = $this->penduduk();

        // SKTM: penghasilan tercetak sekali bila diisi, barisnya
        // hilang bersih bila kosong.
        $isi = $this->minta('POST', '/api/v1/surat/pratinjau', $this->token, $this->muatan($penduduk, [
            'jenis_surat_id' => $this->jenis('sktm')->id,
            'isian_tambahan' => ['penghasilan_per_bulan' => '1500000'],
        ]))->assertOk()->json('data.isi_html');
        $this->assertSame(1, substr_count($isi, 'Penghasilan per bulan: Rp1.500.000'));

        $isi = $this->minta('POST', '/api/v1/surat/pratinjau', $this->token, $this->muatan($penduduk, [
            'jenis_surat_id' => $this->jenis('sktm')->id,
        ]))->assertOk()->json('data.isi_html');
        $this->assertStringNotContainsString('Penghasilan per bulan', $isi);
        $this->assertStringNotContainsString('{{', $isi);

        // Pindah: jumlah pengikut sekali bila diisi, hilang bila kosong.
        $pindah = [
            'jenis_surat_id' => $this->jenis('pengantar_pindah')->id,
            'isian_tambahan' => [
                'alamat_tujuan' => 'Jl. Tujuan No. 9',
                'alasan_pindah' => 'pekerjaan',
                'jumlah_pengikut' => '3',
            ],
        ];
        $isi = $this->minta('POST', '/api/v1/surat/pratinjau', $this->token, $this->muatan($penduduk, $pindah))
            ->assertOk()->json('data.isi_html');
        $this->assertSame(1, substr_count($isi, 'Jumlah pengikut: 3 orang'));
        $this->assertStringContainsString('Jl. Tujuan No. 9', $isi);

        unset($pindah['isian_tambahan']['jumlah_pengikut']);
        $isi = $this->minta('POST', '/api/v1/surat/pratinjau', $this->token, $this->muatan($penduduk, $pindah))
            ->assertOk()->json('data.isi_html');
        $this->assertStringNotContainsString('Jumlah pengikut', $isi);
        $this->assertStringNotContainsString('{{', $isi);

        // Kematian: sebab dan jam muncul.
        $meninggal = $this->penduduk([
            'nik' => '3201010101800003', 'nama' => 'Budi Meninggal',
            'status_aktif' => 'meninggal',
        ]);
        $isi = $this->minta('POST', '/api/v1/surat/pratinjau', $this->token, $this->muatan($meninggal, [
            'jenis_surat_id' => $this->jenis('kematian')->id,
            'isian_tambahan' => [
                'tanggal_meninggal' => '2026-12-10',
                'jam_meninggal' => '23:45',
                'tempat_meninggal' => 'Rumah sakit',
                'sebab_meninggal' => 'Sakit',
                ...$this->pelapor(),
            ],
        ]))->assertOk()->json('data.isi_html');
        $this->assertStringContainsString('Penyebab kematian', $isi);
        $this->assertStringContainsString('Sakit', $isi);
        $this->assertStringContainsString('23.45', $isi);
        $this->assertStringNotContainsString('{{', $isi);

        // Kelahiran: nama dan jam lahir bayi muncul.
        $isi = $this->minta('POST', '/api/v1/surat/pratinjau', $this->token, $this->muatan($penduduk, [
            'jenis_surat_id' => $this->jenis('kelahiran')->id,
            'isian_tambahan' => [
                'nama_bayi' => 'Bayi Siti',
                'jenis_kelamin_bayi' => 'Perempuan',
                'tempat_lahir_bayi' => 'Puskesmas',
                'tanggal_lahir_bayi' => '2026-12-11',
                'jam_lahir_bayi' => '08:30',
                'nama_ayah' => 'Ayah Bayi',
                'nama_ibu' => 'Siti Warga',
                ...$this->pelapor(),
            ],
        ]))->assertOk()->json('data.isi_html');
        $this->assertStringContainsString('Bayi Siti', $isi);
        $this->assertStringContainsString('08.30', $isi);
        $this->assertStringNotContainsString('{{', $isi);

        // Pratinjau tidak menyimpan dan tidak membakar nomor.
        $this->assertSame(0, Surat::count());
    }

    public function test_terbit_nomor_melewati_arsip_dobel_lama(): void
    {
        $penduduk = $this->penduduk();
        $penerbit = User::query()->where('username', 'operator-surat')->firstOrFail();

        // Arsip dobel lama warisan penomoran per jenis: tiga
        // surat berkode 470 sama-sama bernomor 001.
        $nomorSama = '470/001/Ds-SukaMaju/XII/2026';
        foreach (['domisili', 'sktm', 'umum'] as $i => $kunci) {
            Surat::create([
                'jenis_surat_id' => $this->jenis($kunci)->id,
                'penduduk_id' => $penduduk->id,
                'sumber_manual' => false,
                'nomor_urut' => 1,
                'tahun' => 2026,
                'nomor_lengkap' => $nomorSama,
                'nomor_lengkap_beku' => $nomorSama,
                'kode_klasifikasi' => '470',
                'keperluan' => 'arsip lama',
                'isian_tambahan' => [],
                'snapshot' => ['jenis' => ['nama' => 'Arsip Lama']],
                'kode_verifikasi' => str_repeat((string) ($i + 1), 32),
                'status' => Surat::STATUS_TERBIT,
                'penerbit_id' => $penerbit->id,
                'penandatangan' => ['nama' => 'Kepala Lama'],
                'diterbitkan_pada' => now(),
            ]);
        }

        $respons = $this->minta('POST', '/api/v1/surat', $this->token, $this->muatan($penduduk))
            ->assertCreated()
            ->assertJsonPath('data.nomor_lengkap', '470/002/Ds-SukaMaju/XII/2026')
            ->assertJsonPath('data.nama_warga', 'Siti Warga')
            ->assertJsonPath('data.status', Surat::STATUS_TERBIT);

        // Arsip dobel lama tidak diubah; surat baru snapshot-nya
        // utuh sama panel.
        $this->assertSame(3, Surat::query()
            ->where('nomor_lengkap_beku', $nomorSama)->count());
        $baru = Surat::query()->findOrFail($respons->json('data.id'));
        $this->assertSame(2, $baru->nomor_urut);
        $this->assertStringContainsString('Siti Warga', $baru->snapshot['isi_html']);
        $this->assertSame('Kepala Pengaturan', $baru->snapshot['penandatangan']['nama']);
    }

    public function test_tidak_ada_endpoint_tulis_jenis_surat(): void
    {
        $jenis = $this->jenis('domisili');
        foreach ([
            ['POST', '/api/v1/surat/jenis'],
            ['PUT', "/api/v1/surat/jenis/{$jenis->id}"],
            ['DELETE', "/api/v1/surat/jenis/{$jenis->id}"],
        ] as [$method, $uri]) {
            $status = $this->minta($method, $uri, $this->token, [])->status();
            $this->assertContains($status, [404, 405], "{$method} {$uri}");
        }
    }
}
