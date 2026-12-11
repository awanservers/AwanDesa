<?php

namespace Tests\Feature;

use App\Models\JenisSurat;
use App\Models\Penduduk;
use App\Models\PengaturanDesa;
use App\Models\PerangkatDesa;
use App\Models\Surat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SuratControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-09 10:00:00');
        $this->operator = User::factory()->operatorDenganIzin([
            'surat.lihat', 'surat.tambah', 'penduduk.lihat',
        ])->create();
        PengaturanDesa::factory()->terpasang()->create([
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
        ]);
    }

    private function jenis(string $kunciBaku): JenisSurat
    {
        return JenisSurat::query()->where('kunci_baku', $kunciBaku)->firstOrFail();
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

    /** @param array<string, mixed> $timpa @return array<string, mixed> */
    private function muatan(Penduduk $penduduk, array $timpa = []): array
    {
        return array_merge([
            'jenis_surat_id' => $this->jenis('domisili')->id,
            'sumber' => 'tercatat',
            'penduduk_id' => $penduduk->id,
            // Bentuk persis kiriman UI: kolom tak terpakai null.
            'isian_manual' => null,
            'keperluan' => 'mengurus KTP',
            'isian_tambahan' => [],
            'penandatangan' => 'kepala',
            'penandatangan_id' => null,
        ], $timpa);
    }

    public function test_halaman_buat_hanya_jenis_aktif_dan_perangkat_aktif(): void
    {
        $this->withoutVite();
        $this->jenis('umum')->update(['aktif' => false]);
        PerangkatDesa::factory()->kepalaDesaAktif()->create(['nama' => 'Kepala Aktif']);
        PerangkatDesa::factory()->sekretarisDesaAktif()->create(['nama' => 'Sekdes Aktif']);
        PerangkatDesa::factory()->create(['nama' => 'Staf Nonaktif', 'status' => 'nonaktif']);

        $this->actingAs($this->operator)->get('/admin/surat/buat')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Surat/Buat')
                ->has('jenis', 7)
                ->where('jenis.0.nama', 'Surat Keterangan Domisili')
                ->has('jenis.0.field_tambahan')
                ->has('perangkat', 2)
                ->where('penandatangan.kepala_nama', 'Kepala Aktif')
                ->where('penandatangan.sekdes_nama', 'Sekdes Aktif')
                ->where('kop.nama_desa', 'Suka Maju')
                ->where('kop.kode_pos', '16911')
                ->where('tanggal_hari_ini', '2026-12-09')
                ->where('tanggal_label', '9 Desember 2026')
                ->where('boleh_kelola_jenis', false));
    }

    public function test_tanpa_surat_tambah_ditolak_semua_endpoint_langsung(): void
    {
        $penduduk = $this->penduduk();
        // Lihat dan ubah (kelola jenis) tidak memberi hak menerbitkan.
        $bukanPenerbit = User::factory()->operatorDenganIzin([
            'surat.lihat', 'surat.ubah', 'penduduk.lihat',
        ])->create();

        $this->actingAs($bukanPenerbit)->get('/admin/surat/buat')->assertForbidden();
        $this->actingAs($bukanPenerbit)
            ->postJson('/admin/surat/cari-penduduk', ['q' => 'Siti'])->assertForbidden();
        $this->actingAs($bukanPenerbit)
            ->postJson('/admin/surat/pratinjau', $this->muatan($penduduk))
            ->assertForbidden();
        $this->actingAs($bukanPenerbit)
            ->post('/admin/surat', $this->muatan($penduduk))->assertForbidden();

        $this->assertSame(0, Surat::count());
    }

    public function test_store_tercatat_tanggal_selalu_hari_ini(): void
    {
        $penduduk = $this->penduduk();

        // Operator memegang surat.lihat: setelah terbit langsung
        // diarahkan ke halaman cetak.
        $this->actingAs($this->operator)->post('/admin/surat', $this->muatan($penduduk, [
            // Tanggal kiriman apa pun tidak pernah dipakai.
            'tanggal_surat' => '2020-01-01',
            'tanggal' => '2020-01-01',
            'diterbitkan_pada' => '2020-01-01 00:00:00',
        ]))->assertRedirect('/admin/surat/'.Surat::firstOrFail()->id.'/cetak')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status');

        $surat = Surat::firstOrFail();
        $this->assertSame('470/001/Ds-SukaMaju/XII/2026', $surat->nomor_lengkap);
        $this->assertSame('2026-12-09', $surat->snapshot['tanggal_surat']);
        $this->assertSame('2026-12-09', $surat->diterbitkan_pada->format('Y-m-d'));
        // Redaksi domisili tidak memuat tanggal; tanggal tampil pada
        // blok tanda tangan dari snapshot tanggal_surat di atas.
        $this->assertStringNotContainsString('2020', $surat->snapshot['isi_html']);
    }

    public function test_pratinjau_render_tanpa_menyimpan_dan_tidak_membakar_nomor(): void
    {
        $penduduk = $this->penduduk();

        $this->actingAs($this->operator)
            ->postJson('/admin/surat/pratinjau', $this->muatan($penduduk, [
                'tanggal_surat' => '2020-01-01',
            ]))
            ->assertOk()
            ->assertJsonPath('nomor_lengkap', null)
            ->assertJsonPath('tanggal_surat', '2026-12-09')
            ->assertJsonPath('tanggal_label', '9 Desember 2026')
            ->assertJsonPath('jenis.nama', 'Surat Keterangan Domisili')
            ->assertJsonPath('kop.nama_desa', 'Suka Maju')
            ->assertJsonPath('nama_warga', 'Siti Warga')
            ->assertJsonPath('sumber_manual', false)
            ->assertJsonPath('penandatangan.nama', 'Kepala Pengaturan')
            ->assertJsonPath('penandatangan.jabatan', 'Kepala Desa');

        $isi = $this->actingAs($this->operator)
            ->postJson('/admin/surat/pratinjau', $this->muatan($penduduk))
            ->assertOk()->json('isi_html');
        $this->assertStringContainsString('Siti Warga', $isi);
        $this->assertStringContainsString('mengurus KTP', $isi);

        $this->assertSame(0, Surat::count());
        $this->assertDatabaseCount('penghitung_nomor_surat', 0);

        // Terbit sesudah pratinjau tetap mendapat nomor pertama.
        $this->actingAs($this->operator)
            ->post('/admin/surat', $this->muatan($penduduk))
            ->assertSessionHasNoErrors();
        $this->assertSame(1, Surat::firstOrFail()->nomor_urut);
    }

    public function test_field_tambahan_wajib_kosong_ditolak_pratinjau_dan_store(): void
    {
        $penduduk = $this->penduduk();
        $muatan = $this->muatan($penduduk, [
            'jenis_surat_id' => $this->jenis('usaha')->id,
            'isian_tambahan' => ['nama_usaha' => 'Warung Siti'],
        ]);

        $this->actingAs($this->operator)->postJson('/admin/surat/pratinjau', $muatan)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['isian_tambahan.bidang_usaha']);

        $this->actingAs($this->operator)->post('/admin/surat', $muatan)
            ->assertSessionHasErrors(['isian_tambahan.bidang_usaha']);
        $this->assertSame(0, Surat::count());
    }

    public function test_store_manual_dan_penandatangan_an_sekdes_plt(): void
    {
        PerangkatDesa::factory()->sekretarisDesaAktif()->create(['nama' => 'Sekdes Aktif']);
        $kaur = PerangkatDesa::factory()->create([
            'nama' => 'Kaur Aktif', 'jabatan' => 'Kaur Keuangan',
        ]);

        $manual = [
            'jenis_surat_id' => $this->jenis('domisili')->id,
            'sumber' => 'manual',
            'penduduk_id' => null,
            'isian_manual' => [
                'nama' => 'Tamu Belum Tercatat',
                'alamat' => 'Jl. Singgah No. 3',
            ],
            'keperluan' => 'mengurus administrasi',
            'isian_tambahan' => [],
            'penandatangan' => 'an_sekdes',
        ];
        $this->actingAs($this->operator)->post('/admin/surat', $manual)
            ->assertSessionHasNoErrors();
        $pertama = Surat::firstOrFail();
        $this->assertTrue($pertama->sumber_manual);
        $this->assertNull($pertama->penduduk_id);
        $this->assertSame('Sekdes Aktif', $pertama->penandatangan['nama']);
        $this->assertSame('a.n. Kepala Desa', $pertama->penandatangan['keterangan']);

        $this->actingAs($this->operator)->post('/admin/surat', [
            ...$manual,
            'penandatangan' => 'plt',
            'penandatangan_id' => $kaur->id,
        ])->assertSessionHasNoErrors();
        $kedua = Surat::orderByDesc('id')->firstOrFail();
        $this->assertSame('Kaur Aktif', $kedua->penandatangan['nama']);
        $this->assertSame('Plt. Kepala Desa', $kedua->penandatangan['jabatan']);
        $this->assertSame(2, $kedua->nomor_urut);
    }

    public function test_cari_penduduk_anti_oracle_nik_dan_maks_20(): void
    {
        $this->penduduk();
        $this->penduduk([
            'nik' => '3201014912000002', 'nama' => 'Siti Meninggal',
            'status_aktif' => 'meninggal',
        ]);
        for ($i = 0; $i < 25; $i++) {
            $this->penduduk([
                'nik' => '3201014912001'.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                'nama' => 'Warga Serupa '.$i,
            ]);
        }

        // Nama sebagian cocok; status nonaktif ikut tampil agar surat
        // kematian/pindah dapat memilih orangnya, NIK tetap tersamar.
        $hasil = $this->actingAs($this->operator)
            ->postJson('/admin/surat/cari-penduduk', ['q' => 'Siti'])->assertOk()->json();
        $this->assertCount(2, $hasil);
        // Urut nama: Siti Meninggal sebelum Siti Warga.
        $this->assertSame('320101******0002', $hasil[0]['nik_masked']);
        $this->assertSame('meninggal', $hasil[0]['status_aktif']);
        $this->assertSame('320101******0001', $hasil[1]['nik_masked']);
        $this->assertArrayNotHasKey('nik', $hasil[0]);

        // NIK sebagian tidak pernah menjadi oracle.
        $this->actingAs($this->operator)
            ->postJson('/admin/surat/cari-penduduk', ['q' => '3201014912'])
            ->assertOk()->assertExactJson([]);
        $this->actingAs($this->operator)
            ->postJson('/admin/surat/cari-penduduk', ['q' => '0001'])
            ->assertOk()->assertExactJson([]);

        // NIK persis 16 digit cocok untuk pemegang penduduk.lihat.
        $persis = $this->actingAs($this->operator)
            ->postJson('/admin/surat/cari-penduduk', ['q' => '3201014912000001'])
            ->assertOk()->json();
        $this->assertCount(1, $persis);
        $this->assertSame('Siti Warga', $persis[0]['nama']);

        // Tanpa penduduk.lihat pencarian penduduk ditolak seluruhnya:
        // hasil nama pun membocorkan id dan status penduduk.
        $tanpaLihat = User::factory()->operatorDenganIzin(['surat.tambah'])->create();
        $this->actingAs($tanpaLihat)
            ->postJson('/admin/surat/cari-penduduk', ['q' => '3201014912000001'])
            ->assertForbidden();
        $this->actingAs($tanpaLihat)
            ->postJson('/admin/surat/cari-penduduk', ['q' => 'Siti Warga'])
            ->assertForbidden();

        // Hasil dibatasi 20.
        $banyak = $this->actingAs($this->operator)
            ->postJson('/admin/surat/cari-penduduk', ['q' => 'Warga Serupa'])
            ->assertOk()->json();
        $this->assertCount(20, $banyak);

        // Kata kosong tidak membocorkan daftar penduduk.
        $this->actingAs($this->operator)->postJson('/admin/surat/cari-penduduk', ['q' => ''])
            ->assertOk()->assertExactJson([]);
    }

    public function test_tipe_masukan_longgar_ditolak_controller(): void
    {
        $penduduk = $this->penduduk();
        $kasus = [
            ['jenis_surat_id' => [$this->jenis('domisili')->id]],
            ['jenis_surat_id' => 1.5],
            ['jenis_surat_id' => '1abc'],
            ['jenis_surat_id' => true],
            ['penduduk_id' => [$penduduk->id]],
            ['penduduk_id' => 1.5],
            ['keperluan' => ['mengurus KTP']],
            ['keperluan' => 123],
            ['sumber' => 'asing'],
            ['sumber' => ['tercatat']],
            ['penandatangan' => ['mode' => 'kepala']],
            ['penandatangan' => 'asing'],
            ['isian_tambahan' => 'bukan-array'],
            ['isian_tambahan' => ['kunci_asing' => 'nilai']],
            // Sumber tercatat tidak boleh membawa isian manual.
            ['isian_manual' => ['nama' => 'Penyusup']],
            ['penandatangan_id' => 'abc'],
            ['penandatangan' => 'plt'],
            ['penandatangan' => 'plt', 'penandatangan_id' => 1.5],
            ['penandatangan' => 'plt', 'penandatangan_id' => [1]],
        ];

        foreach ($kasus as $timpa) {
            $this->actingAs($this->operator)
                ->postJson('/admin/surat/pratinjau', $this->muatan($penduduk, $timpa))
                ->assertUnprocessable();
        }

        // Nilai field tambahan non-skalar dan bool ditolak.
        $usaha = $this->muatan($penduduk, [
            'jenis_surat_id' => $this->jenis('usaha')->id,
            'isian_tambahan' => [
                'nama_usaha' => ['Warung'], 'bidang_usaha' => 'Kuliner',
                'alamat_usaha' => 'Jl. Usaha',
            ],
        ]);
        $this->actingAs($this->operator)->postJson('/admin/surat/pratinjau', $usaha)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['isian_tambahan.nama_usaha']);
        $usaha['isian_tambahan']['nama_usaha'] = true;
        $this->actingAs($this->operator)->postJson('/admin/surat/pratinjau', $usaha)
            ->assertUnprocessable();

        // Manual: kunci asing, nilai non-skalar, dan penduduk_id
        // yang ikut terkirim semuanya ditolak.
        $manual = [
            'jenis_surat_id' => $this->jenis('domisili')->id,
            'sumber' => 'manual',
            'isian_manual' => ['nama' => 'Tamu', 'kunci_asing' => 'x'],
            'keperluan' => 'administrasi',
            'penandatangan' => 'kepala',
        ];
        $this->actingAs($this->operator)->postJson('/admin/surat/pratinjau', $manual)
            ->assertUnprocessable();
        $manual['isian_manual'] = ['nama' => ['Tamu']];
        $this->actingAs($this->operator)->postJson('/admin/surat/pratinjau', $manual)
            ->assertUnprocessable();
        $manual['isian_manual'] = ['nama' => 'Tamu'];
        $manual['penduduk_id'] = $penduduk->id;
        $this->actingAs($this->operator)->postJson('/admin/surat/pratinjau', $manual)
            ->assertUnprocessable();

        $this->assertSame(0, Surat::count());
    }

    public function test_jenis_nonaktif_dan_penduduk_nonaktif_ditolak_sesuai_jenis(): void
    {
        $meninggal = $this->penduduk(['status_aktif' => 'meninggal']);

        // Domisili untuk yang meninggal ditolak.
        $this->actingAs($this->operator)
            ->post('/admin/surat', $this->muatan($meninggal))
            ->assertSessionHasErrors(['penduduk_id']);

        // Surat kematian untuk yang meninggal diterima.
        $this->actingAs($this->operator)->post('/admin/surat', $this->muatan($meninggal, [
            'jenis_surat_id' => $this->jenis('kematian')->id,
            'isian_tambahan' => [
                'tanggal_meninggal' => '2026-12-08',
                'jam_meninggal' => '08:30',
                'tempat_meninggal' => 'Rumah sakit',
                'sebab_meninggal' => 'sakit',
                'nama_pelapor' => 'Budi Pelapor',
                'nik_pelapor' => '3201010101900001',
                'tanggal_lahir_pelapor' => '1990-01-01',
                'pekerjaan_pelapor' => 'Petani',
                'alamat_pelapor' => 'Jl. Kenanga No. 2',
                'hubungan_pelapor' => 'Anak kandung',
            ],
        ]))->assertSessionHasNoErrors();
        $this->assertSame(1, Surat::count());

        // Jenis nonaktif tidak dapat diterbitkan walau id-nya ditebak.
        $this->jenis('domisili')->update(['aktif' => false]);
        $aktif = $this->penduduk(['nik' => '3201014912000009', 'nama' => 'Warga Aktif']);
        $this->actingAs($this->operator)
            ->post('/admin/surat', $this->muatan($aktif))
            ->assertSessionHasErrors(['jenis_surat_id']);
        $this->assertSame(1, Surat::count());
    }

    public function test_tercatat_wajib_penduduk_lihat_manual_tetap_bisa(): void
    {
        $penduduk = $this->penduduk();
        // Hanya surat.tambah, tanpa penduduk.lihat: tidak boleh
        // memanen NIK/biodata dengan menebak penduduk_id.
        $penerbitSaja = User::factory()->operatorDenganIzin(['surat.tambah'])->create();

        $pratinjau = $this->actingAs($penerbitSaja)
            ->postJson('/admin/surat/pratinjau', $this->muatan($penduduk))
            ->assertForbidden();
        $pratinjau->assertDontSee($penduduk->nik);
        $pratinjau->assertDontSee('Siti Warga');

        // Id yang tidak ada pun 403 yang sama, bukan oracle keberadaan.
        $this->actingAs($penerbitSaja)->postJson('/admin/surat/pratinjau', $this->muatan($penduduk, [
            'penduduk_id' => 99999,
        ]))->assertForbidden();

        $store = $this->actingAs($penerbitSaja)
            ->post('/admin/surat', $this->muatan($penduduk))
            ->assertForbidden();
        $store->assertDontSee($penduduk->nik);
        $this->assertSame(0, Surat::count());

        // Sumber manual tetap cukup surat.tambah, pratinjau dan terbit.
        $manual = [
            'jenis_surat_id' => $this->jenis('domisili')->id,
            'sumber' => 'manual',
            'penduduk_id' => null,
            'isian_manual' => ['nama' => 'Tamu Belum Tercatat'],
            'keperluan' => 'mengurus administrasi',
            'isian_tambahan' => [],
            'penandatangan' => 'kepala',
            'penandatangan_id' => null,
        ];
        $this->actingAs($penerbitSaja)->postJson('/admin/surat/pratinjau', $manual)
            ->assertOk()->assertJsonPath('nama_warga', 'Tamu Belum Tercatat');
        $this->actingAs($penerbitSaja)->post('/admin/surat', $manual)
            ->assertSessionHasNoErrors();
        $this->assertSame(1, Surat::count());
        $this->assertTrue(Surat::firstOrFail()->sumber_manual);
    }

    public function test_pesan_manual_nonaktif_generik_tanpa_penduduk_lihat(): void
    {
        $meninggal = $this->penduduk(['status_aktif' => 'meninggal']);
        $pindah = $this->penduduk([
            'nik' => '3201014912000002', 'nama' => 'Warga Pindah',
            'status_aktif' => 'pindah',
        ]);
        $penerbitSaja = User::factory()->operatorDenganIzin(['surat.tambah'])->create();

        $muatanManual = fn (string $nik): array => [
            'jenis_surat_id' => $this->jenis('domisili')->id,
            'sumber' => 'manual',
            'penduduk_id' => null,
            'isian_manual' => ['nama' => 'Nama Manual', 'nik' => $nik],
            'keperluan' => 'mengurus administrasi',
            'isian_tambahan' => [],
            'penandatangan' => 'kepala',
            'penandatangan_id' => null,
        ];

        // Status persis tidak bocor: pesan untuk meninggal dan
        // pindah harus sama persis dan generik.
        $pesan = [];
        foreach ([$meninggal->nik, $pindah->nik] as $nik) {
            $respons = $this->actingAs($penerbitSaja)
                ->postJson('/admin/surat/pratinjau', $muatanManual($nik))
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['isian_manual.nik']);
            $pesan[] = $respons->json('errors.isian_manual\.nik.0')
                ?? $respons->json('errors')['isian_manual.nik'][0];
        }
        $this->assertSame($pesan[0], $pesan[1]);
        $this->assertStringNotContainsString('meninggal', $pesan[0]);
        $this->assertStringNotContainsString('pindah', $pesan[0]);
        $this->assertStringNotContainsString('tercatat', $pesan[0]);

        // Store memakai pesan generik yang sama.
        $this->actingAs($penerbitSaja)->post('/admin/surat', $muatanManual($meninggal->nik))
            ->assertSessionHasErrors(['isian_manual.nik' => $pesan[0]]);
        $this->assertSame(0, Surat::count());

        // Pemegang penduduk.lihat tetap mendapat detail statusnya.
        $detail = $this->actingAs($this->operator)
            ->postJson('/admin/surat/pratinjau', $muatanManual($meninggal->nik))
            ->assertUnprocessable();
        $pesanDetail = $detail->json('errors')['isian_manual.nik'][0];
        $this->assertStringContainsString('meninggal dunia', $pesanDetail);
    }
}
