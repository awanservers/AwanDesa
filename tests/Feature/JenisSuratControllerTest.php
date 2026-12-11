<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\JenisSurat;
use App\Models\Surat;
use App\Models\User;
use App\Support\KatalogJenisSurat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class JenisSuratControllerTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, mixed> $timpa @return array<string, mixed> */
    private function muatanSah(array $timpa = []): array
    {
        return array_merge([
            'nama' => 'Surat Keterangan Bepergian',
            'kode_klasifikasi' => '470',
            'template_redaksi' => 'Yang bertanda tangan menerangkan bahwa {{nama}} '
                ."bermaksud bepergian ke {{isian_tujuan}}.\n\n"
                .'Surat ini dibuat untuk keperluan {{keperluan}}.',
            'field_tambahan' => [
                ['kunci' => 'tujuan', 'label' => 'Tujuan bepergian', 'tipe' => 'teks', 'wajib' => true],
            ],
            'izinkan_nonaktif' => false,
            'aktif' => true,
            'urutan' => 20,
        ], $timpa);
    }

    private function pengelola(): User
    {
        return User::factory()->operatorDenganIzin(['surat.lihat', 'surat.ubah'])->create();
    }

    private function buatSurat(JenisSurat $jenis, User $penerbit): Surat
    {
        return Surat::create([
            'jenis_surat_id' => $jenis->id,
            'penduduk_id' => null,
            'sumber_manual' => true,
            'isian_manual' => ['nama' => 'Warga Uji'],
            'nomor_urut' => 1,
            'tahun' => 2026,
            'nomor_lengkap' => '470/001/Ds/XII/2026',
            'keperluan' => 'Uji',
            'isian_tambahan' => [],
            'snapshot' => ['isi' => 'Uji'],
            'kode_verifikasi' => str_repeat('a', 32),
            'status' => Surat::STATUS_TERBIT,
            'penerbit_id' => $penerbit->id,
            'diterbitkan_pada' => now(),
        ]);
    }

    public function test_tanpa_surat_ubah_ditolak_semua_endpoint_langsung(): void
    {
        $this->withoutVite();
        KatalogJenisSurat::sinkronkan();
        $jenis = JenisSurat::where('kunci_baku', 'domisili')->firstOrFail();
        // Operator surat yang hanya bisa melihat dan menerbitkan,
        // tanpa izin kelola jenis.
        $operator = User::factory()->operatorDenganIzin(['surat.lihat', 'surat.tambah'])->create();

        $this->actingAs($operator)->get('/admin/surat/jenis')->assertForbidden();
        $this->actingAs($operator)->get('/admin/surat/jenis/tambah')->assertForbidden();
        $this->actingAs($operator)->post('/admin/surat/jenis', $this->muatanSah())->assertForbidden();
        $this->actingAs($operator)->get("/admin/surat/jenis/{$jenis->id}/ubah")->assertForbidden();
        $this->actingAs($operator)->put("/admin/surat/jenis/{$jenis->id}", $this->muatanSah())->assertForbidden();
        $this->actingAs($operator)->post("/admin/surat/jenis/{$jenis->id}/nonaktifkan")->assertForbidden();
        $this->actingAs($operator)->post("/admin/surat/jenis/{$jenis->id}/aktifkan")->assertForbidden();
        $this->actingAs($operator)->delete("/admin/surat/jenis/{$jenis->id}")->assertForbidden();

        $this->assertSame(8, JenisSurat::count());
        $this->assertTrue($jenis->fresh()->aktif);
    }

    public function test_pengelola_melihat_daftar_dan_formulir(): void
    {
        $this->withoutVite();
        KatalogJenisSurat::sinkronkan();
        $pengelola = $this->pengelola();
        $jenis = JenisSurat::where('kunci_baku', 'kematian')->firstOrFail();

        $this->actingAs($pengelola)->get('/admin/surat/jenis')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Surat/Jenis/Index')
                ->has('jenis', 8)
                ->where('jenis.0.nama', 'Surat Keterangan Domisili')
                ->where('jenis.0.baku', true)
                ->where('jenis.0.jumlah_surat', 0));

        $this->actingAs($pengelola)->get('/admin/surat/jenis/tambah')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Surat/Jenis/Form')
                ->where('jenis', null)
                ->has('placeholder', 23)
                ->where('placeholder.0.nama', 'nama'));

        $this->actingAs($pengelola)->get("/admin/surat/jenis/{$jenis->id}/ubah")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Surat/Jenis/Form')
                ->where('jenis.kunci_baku', 'kematian')
                ->where('jenis.baku', true)
                ->where('jenis.izinkan_nonaktif', true));
    }

    public function test_tambah_jenis_baru_tercatat_audit_dan_bukan_baku(): void
    {
        $pengelola = $this->pengelola();

        // kunci_baku kiriman tidak pernah dipercaya: jenis buatan desa
        // selalu bukan baku walau kuncinya meniru katalog.
        $this->actingAs($pengelola)->post('/admin/surat/jenis', $this->muatanSah([
            'kunci_baku' => 'domisili',
            'izinkan_nonaktif' => true,
        ]))->assertRedirect('/admin/surat/jenis')->assertSessionHasNoErrors();

        $jenis = JenisSurat::where('nama', 'Surat Keterangan Bepergian')->firstOrFail();
        $this->assertNull($jenis->kunci_baku);
        $this->assertFalse($jenis->baku());
        $this->assertTrue($jenis->izinkan_nonaktif);
        $this->assertTrue($jenis->aktif);
        $this->assertSame('tujuan', $jenis->field_tambahan[0]['kunci']);
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'jenis_surat_dibuat', 'model_id' => $jenis->id,
            'user_id' => $pengelola->id,
        ]);
    }

    public function test_placeholder_asing_ditolak_dengan_pesan_indonesia(): void
    {
        $pengelola = $this->pengelola();

        $respons = $this->actingAs($pengelola)->post('/admin/surat/jenis', $this->muatanSah([
            'template_redaksi' => 'Halo {{nama}}, email {{alamat_email}} dan {{isian_belum_ada}}.',
        ]));
        $respons->assertSessionHasErrors('template_redaksi');
        $pesan = session('errors')->first('template_redaksi');
        $this->assertStringContainsString('Placeholder tidak dikenal', $pesan);
        $this->assertStringContainsString('alamat_email', $pesan);
        $this->assertStringContainsString('isian_belum_ada', $pesan);
        $this->assertDatabaseMissing('jenis_surat', ['nama' => 'Surat Keterangan Bepergian']);

        // Grammar ketat Task 3: kurung tunggal dan newline di dalam
        // kurung juga ditolak, bukan lolos lalu tidak ter-render.
        $this->actingAs($pengelola)->post('/admin/surat/jenis', $this->muatanSah([
            'template_redaksi' => 'Halo {nama}.',
        ]))->assertSessionHasErrors('template_redaksi');
        $this->actingAs($pengelola)->post('/admin/surat/jenis', $this->muatanSah([
            'template_redaksi' => "Halo {{\nnama}}.",
        ]))->assertSessionHasErrors('template_redaksi');
    }

    public function test_field_tambahan_tidak_sah_ditolak(): void
    {
        $pengelola = $this->pengelola();

        // Kunci di luar [a-z0-9_]+ tidak akan pernah cocok grammar
        // placeholder render.
        foreach (['Nama Tujuan', 'nama-tujuan', 'TUJUAN', ''] as $kunci) {
            $this->actingAs($pengelola)->post('/admin/surat/jenis', $this->muatanSah([
                'template_redaksi' => 'Halo {{nama}}.',
                'field_tambahan' => [
                    ['kunci' => $kunci, 'label' => 'Tujuan', 'tipe' => 'teks', 'wajib' => true],
                ],
            ]))->assertSessionHasErrors('field_tambahan.0.kunci');
        }

        // Kunci ganda dalam satu jenis.
        $this->actingAs($pengelola)->post('/admin/surat/jenis', $this->muatanSah([
            'field_tambahan' => [
                ['kunci' => 'tujuan', 'label' => 'Tujuan', 'tipe' => 'teks', 'wajib' => true],
                ['kunci' => 'tujuan', 'label' => 'Tujuan lain', 'tipe' => 'teks', 'wajib' => true],
            ],
        ]))->assertSessionHasErrors('field_tambahan');

        // Tipe di luar teks/tanggal/angka.
        $this->actingAs($pengelola)->post('/admin/surat/jenis', $this->muatanSah([
            'field_tambahan' => [
                ['kunci' => 'tujuan', 'label' => 'Tujuan', 'tipe' => 'berkas', 'wajib' => true],
            ],
        ]))->assertSessionHasErrors('field_tambahan.0.tipe');

        // Field yang dirujuk redaksi wajib diisi, agar surat tidak
        // tercetak dengan lubang kosong.
        $respons = $this->actingAs($pengelola)->post('/admin/surat/jenis', $this->muatanSah([
            'field_tambahan' => [
                ['kunci' => 'tujuan', 'label' => 'Tujuan bepergian', 'tipe' => 'teks', 'wajib' => false],
            ],
        ]));
        $respons->assertSessionHasErrors('field_tambahan');
        $this->assertStringContainsString(
            'wajib',
            session('errors')->first('field_tambahan'),
        );
    }

    public function test_validasi_dasar_dan_nama_ganda_ditolak(): void
    {
        $pengelola = $this->pengelola();
        KatalogJenisSurat::sinkronkan();

        $this->actingAs($pengelola)->post('/admin/surat/jenis', $this->muatanSah(['nama' => '']))
            ->assertSessionHasErrors('nama');
        $this->actingAs($pengelola)->post('/admin/surat/jenis', $this->muatanSah(['kode_klasifikasi' => '']))
            ->assertSessionHasErrors('kode_klasifikasi');
        $this->actingAs($pengelola)->post('/admin/surat/jenis', $this->muatanSah(['template_redaksi' => '']))
            ->assertSessionHasErrors('template_redaksi');
        // Nama sama dengan jenis yang ada (beda huruf besar saja).
        $this->actingAs($pengelola)->post('/admin/surat/jenis', $this->muatanSah([
            'nama' => 'surat keterangan domisili',
        ]))->assertSessionHasErrors('nama');
    }

    public function test_ubah_jenis_baku_mengunci_izinkan_nonaktif_dan_kunci_baku(): void
    {
        $pengelola = $this->pengelola();
        KatalogJenisSurat::sinkronkan();
        $kematian = JenisSurat::where('kunci_baku', 'kematian')->firstOrFail();
        $domisili = JenisSurat::where('kunci_baku', 'domisili')->firstOrFail();

        // Redaksi/kode/nama jenis baku boleh diubah admin, tetapi
        // izinkan_nonaktif dan kunci_baku terkunci di server walau
        // kiriman formulir memalsukannya.
        $this->actingAs($pengelola)->put("/admin/surat/jenis/{$kematian->id}", [
            'nama' => 'Surat Keterangan Kematian',
            'kode_klasifikasi' => '474.1',
            'template_redaksi' => $kematian->template_redaksi,
            'field_tambahan' => $kematian->field_tambahan,
            'izinkan_nonaktif' => false,
            'kunci_baku' => 'domisili',
            'aktif' => true,
            'urutan' => $kematian->urutan,
        ])->assertRedirect('/admin/surat/jenis')->assertSessionHasNoErrors();

        $kematian->refresh();
        $this->assertSame('474.1', $kematian->kode_klasifikasi);
        $this->assertTrue($kematian->izinkan_nonaktif);
        $this->assertSame('kematian', $kematian->kunci_baku);
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'jenis_surat_diubah', 'model_id' => $kematian->id,
        ]);

        $this->actingAs($pengelola)->put("/admin/surat/jenis/{$domisili->id}", [
            'nama' => 'Surat Keterangan Domisili',
            'kode_klasifikasi' => '470',
            'template_redaksi' => $domisili->template_redaksi,
            'field_tambahan' => [],
            'izinkan_nonaktif' => true,
            'kunci_baku' => null,
            'aktif' => true,
            'urutan' => $domisili->urutan,
        ])->assertSessionHasNoErrors();
        $domisili->refresh();
        $this->assertFalse($domisili->izinkan_nonaktif);
        $this->assertSame('domisili', $domisili->kunci_baku);
    }

    public function test_hapus_jenis_baku_mencatat_tombstone(): void
    {
        $pengelola = $this->pengelola();
        KatalogJenisSurat::sinkronkan();
        $umum = JenisSurat::where('kunci_baku', 'umum')->firstOrFail();

        $this->actingAs($pengelola)->delete("/admin/surat/jenis/{$umum->id}")
            ->assertRedirect('/admin/surat/jenis')->assertSessionHasNoErrors();

        $this->assertNull(JenisSurat::find($umum->id));
        $this->assertDatabaseHas('jenis_surat_baku_terhapus', ['kunci_baku' => 'umum']);
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'jenis_surat_dihapus', 'model_id' => $umum->id,
        ]);

        // Sinkronisasi update/restore tidak menghidupkannya lagi.
        KatalogJenisSurat::sinkronkan();
        $this->assertNull(JenisSurat::where('kunci_baku', 'umum')->first());
        $this->assertSame(7, JenisSurat::count());
    }

    public function test_jenis_terpakai_hanya_bisa_dinonaktifkan(): void
    {
        $pengelola = $this->pengelola();
        KatalogJenisSurat::sinkronkan();
        $domisili = JenisSurat::where('kunci_baku', 'domisili')->firstOrFail();
        $this->buatSurat($domisili, $pengelola);

        $respons = $this->actingAs($pengelola)->delete("/admin/surat/jenis/{$domisili->id}");
        $respons->assertSessionHasErrors('jenis');
        $this->assertStringContainsString(
            'Nonaktifkan saja',
            session('errors')->first('jenis'),
        );
        $this->assertNotNull(JenisSurat::find($domisili->id));
        $this->assertDatabaseMissing('jenis_surat_baku_terhapus', ['kunci_baku' => 'domisili']);

        $this->actingAs($pengelola)->post("/admin/surat/jenis/{$domisili->id}/nonaktifkan")
            ->assertRedirect('/admin/surat/jenis')->assertSessionHasNoErrors();
        $this->assertFalse($domisili->fresh()->aktif);
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'jenis_surat_dinonaktifkan', 'model_id' => $domisili->id,
        ]);

        $this->actingAs($pengelola)->post("/admin/surat/jenis/{$domisili->id}/aktifkan")
            ->assertSessionHasNoErrors();
        $this->assertTrue($domisili->fresh()->aktif);
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'jenis_surat_diaktifkan', 'model_id' => $domisili->id,
        ]);
    }

    public function test_hapus_jenis_buatan_belum_terpakai_tanpa_tombstone(): void
    {
        $pengelola = $this->pengelola();
        $this->actingAs($pengelola)->post('/admin/surat/jenis', $this->muatanSah())
            ->assertSessionHasNoErrors();
        $jenis = JenisSurat::where('nama', 'Surat Keterangan Bepergian')->firstOrFail();

        $this->actingAs($pengelola)->delete("/admin/surat/jenis/{$jenis->id}")
            ->assertSessionHasNoErrors();
        $this->assertNull(JenisSurat::find($jenis->id));
        $this->assertDatabaseCount('jenis_surat_baku_terhapus', 0);
    }

    public function test_ubah_label_dan_tipe_field_tanpa_ganti_kunci_tercatat_audit(): void
    {
        $pengelola = $this->pengelola();
        $this->actingAs($pengelola)->post('/admin/surat/jenis', $this->muatanSah())
            ->assertSessionHasNoErrors();
        $jenis = JenisSurat::where('nama', 'Surat Keterangan Bepergian')->firstOrFail();

        // Kunci tetap 'tujuan', hanya label dan tipe yang berubah:
        // tetap perubahan nyata dan wajib masuk audit.
        $this->actingAs($pengelola)->put("/admin/surat/jenis/{$jenis->id}", $this->muatanSah([
            'field_tambahan' => [
                ['kunci' => 'tujuan', 'label' => 'Kota tujuan', 'tipe' => 'angka', 'wajib' => true],
            ],
        ]))->assertSessionHasNoErrors();

        $audit = AuditLog::where('aksi', 'jenis_surat_diubah')
            ->where('model_id', $jenis->id)->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame('Tujuan bepergian', $audit->perubahan['field_tambahan'][0][0]['label']);
        $this->assertSame('Kota tujuan', $audit->perubahan['field_tambahan'][1][0]['label']);
        $this->assertSame('angka', $audit->perubahan['field_tambahan'][1][0]['tipe']);
    }

    public function test_put_tanpa_aktif_dan_izinkan_nonaktif_mempertahankan_nilai_saat_ini(): void
    {
        $pengelola = $this->pengelola();

        // Store tanpa kedua kolom: default aktif true, izinkan false.
        $muatan = $this->muatanSah();
        unset($muatan['aktif'], $muatan['izinkan_nonaktif']);
        $this->actingAs($pengelola)->post('/admin/surat/jenis', $muatan)
            ->assertSessionHasNoErrors();
        $jenis = JenisSurat::where('nama', 'Surat Keterangan Bepergian')->firstOrFail();
        $this->assertTrue($jenis->aktif);
        $this->assertFalse($jenis->izinkan_nonaktif);

        // Jenis buatan dinonaktifkan dan diizinkan untuk nonaktif,
        // lalu PUT tanpa kedua kolom tidak boleh mengubah keduanya.
        $jenis->update(['aktif' => false, 'izinkan_nonaktif' => true]);
        $this->actingAs($pengelola)->put("/admin/surat/jenis/{$jenis->id}", $muatan)
            ->assertSessionHasNoErrors();
        $jenis->refresh();
        $this->assertFalse($jenis->aktif);
        $this->assertTrue($jenis->izinkan_nonaktif);
    }

    public function test_hapus_gagal_fk_atomik_tanpa_tombstone_dan_audit(): void
    {
        $pengelola = $this->pengelola();
        KatalogJenisSurat::sinkronkan();
        $umum = JenisSurat::where('kunci_baku', 'umum')->firstOrFail();

        // Simulasikan balapan: surat terbit memakai jenis ini tepat
        // sesudah pemeriksaan jumlah, sehingga delete menabrak FK
        // restrict. Tombstone dan audit tidak boleh tertinggal.
        JenisSurat::deleting(function (JenisSurat $jenis) use ($pengelola): void {
            $this->buatSurat($jenis, $pengelola);
        });

        $respons = $this->actingAs($pengelola)->delete("/admin/surat/jenis/{$umum->id}");
        $respons->assertSessionHasErrors('jenis');
        $this->assertStringContainsString(
            'Nonaktifkan saja',
            session('errors')->first('jenis'),
        );
        $this->assertNotNull(JenisSurat::find($umum->id));
        $this->assertDatabaseMissing('jenis_surat_baku_terhapus', ['kunci_baku' => 'umum']);
        $this->assertDatabaseMissing('audit_log', [
            'aksi' => 'jenis_surat_dihapus', 'model_id' => $umum->id,
        ]);
    }
}
