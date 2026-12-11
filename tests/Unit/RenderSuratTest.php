<?php

namespace Tests\Unit;

use App\Support\KatalogJenisSurat;
use App\Support\RenderSurat;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class RenderSuratTest extends TestCase
{
    public function test_daftar_placeholder_sesuai_daftar_putih_brief(): void
    {
        $this->assertSame([
            'nama', 'nik', 'tempat_lahir', 'tanggal_lahir', 'umur',
            'jenis_kelamin', 'agama', 'pekerjaan', 'status_perkawinan',
            'alamat', 'dusun', 'rw', 'rt', 'keperluan', 'nama_desa',
            'kecamatan', 'kabupaten', 'tanggal_surat', 'nomor_surat',
            'nama_kepala_desa', 'hari_meninggal', 'hari_lahir_bayi',
            'pembuka_penandatangan',
        ], RenderSurat::daftarPlaceholder());
    }

    public function test_nilai_dan_template_berisi_html_ter_escape(): void
    {
        $hasil = RenderSurat::render(
            'Nama: {{nama}} <b>tebal</b>',
            ['nama' => '<script>alert("x")</script> & Budi'],
        );

        $this->assertSame(
            '<p>Nama: &lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;'
            .' &amp; Budi &lt;b&gt;tebal&lt;/b&gt;</p>',
            $hasil,
        );
        $this->assertStringNotContainsString('<script>', $hasil);
    }

    public function test_paragraf_dari_baris_kosong_dan_baris_tunggal_jadi_br(): void
    {
        $hasil = RenderSurat::render(
            "Pembuka {{nama_desa}}.\n\nNama: {{nama}}\nNIK: {{nik}}\n\nPenutup.",
            ['nama_desa' => 'Persemakmuran', 'nama' => 'Budi', 'nik' => '123'],
        );

        $this->assertSame(
            '<p>Pembuka Persemakmuran.</p>'
            .'<p>Nama: Budi<br>NIK: 123</p>'
            .'<p>Penutup.</p>',
            $hasil,
        );
    }

    public function test_placeholder_boleh_berjarak_dan_isian_tambahan_dirender(): void
    {
        $hasil = RenderSurat::render(
            'Usaha {{ isian_nama_usaha }} milik {{nama}}.',
            ['nama' => 'Budi', 'isian_nama_usaha' => 'Warung <Budi>'],
        );

        $this->assertSame('<p>Usaha Warung &lt;Budi&gt; milik Budi.</p>', $hasil);
    }

    public function test_placeholder_asing_tidak_diganti_walau_nilai_disediakan(): void
    {
        // Daftar putih: template tidak bisa menarik kunci di luar daftar.
        $hasil = RenderSurat::render(
            'Halo {{nama}}, sandi {{password}}.',
            ['nama' => 'Budi', 'password' => 'rahasia'],
        );

        $this->assertSame('<p>Halo Budi, sandi {{password}}.</p>', $hasil);
    }

    public function test_placeholder_tak_dikenal_terdeteksi(): void
    {
        $field = [
            ['kunci' => 'nama_usaha', 'label' => 'Nama usaha', 'tipe' => 'teks', 'wajib' => true],
        ];

        $this->assertSame(
            ['password', 'isian_tidak_ada', 'Nama'],
            RenderSurat::placeholderTakDikenal(
                '{{nama}} {{password}} {{isian_nama_usaha}} '
                .'{{isian_tidak_ada}} {{Nama}} {{password}}',
                $field,
            ),
        );
        // Field tambahan juga boleh diberikan sebagai daftar kunci polos.
        $this->assertSame(
            [],
            RenderSurat::placeholderTakDikenal(
                '{{nama}} {{isian_nama_usaha}}',
                ['nama_usaha'],
            ),
        );
    }

    public function test_placeholder_tak_seimbang_terdeteksi(): void
    {
        $this->assertNotSame(
            [],
            RenderSurat::placeholderTakDikenal('Halo {{nama}', []),
        );
        $this->assertNotSame(
            [],
            RenderSurat::placeholderTakDikenal('Halo nama}}', []),
        );
        $this->assertSame(
            [''],
            RenderSurat::placeholderTakDikenal('Halo {{}}', []),
        );
    }

    public function test_template_katalog_baku_tidak_punya_placeholder_asing(): void
    {
        foreach (KatalogJenisSurat::baku() as $jenis) {
            $this->assertSame(
                [],
                RenderSurat::placeholderTakDikenal(
                    $jenis['template_redaksi'],
                    $jenis['field_tambahan'],
                ),
                $jenis['kunci_baku'],
            );
        }
    }

    public function test_tanggal_indonesia_dari_string_dan_datetime(): void
    {
        $this->assertSame(
            '9 Desember 2026',
            RenderSurat::formatTanggalIndonesia('2026-12-09'),
        );
        $this->assertSame(
            '1 Januari 1990',
            RenderSurat::formatTanggalIndonesia(new DateTimeImmutable('1990-01-01')),
        );
        $this->assertSame('', RenderSurat::formatTanggalIndonesia(null));
        // Sudah terformat / tidak dikenal: diteruskan apa adanya.
        $this->assertSame(
            '9 Desember 2026',
            RenderSurat::formatTanggalIndonesia('9 Desember 2026'),
        );

        $hasil = RenderSurat::render(
            'Lahir {{tanggal_lahir}}, surat {{tanggal_surat}}, '
            .'bayi {{isian_tanggal_lahir_bayi}}.',
            [
                'tanggal_lahir' => '1990-01-01',
                'tanggal_surat' => new DateTimeImmutable('2026-12-09'),
                'isian_tanggal_lahir_bayi' => '2026-12-01',
            ],
        );
        $this->assertSame(
            '<p>Lahir 1 Januari 1990, surat 9 Desember 2026, '
            .'bayi 1 Desember 2026.</p>',
            $hasil,
        );
    }

    public function test_umur_dihitung_dari_tanggal_lahir_ke_tanggal_surat(): void
    {
        $this->assertSame(36, RenderSurat::hitungUmur('1990-01-01', '2026-12-09'));
        // Belum ulang tahun pada tanggal acuan.
        $this->assertSame(35, RenderSurat::hitungUmur('1990-12-10', '2026-12-09'));
        $this->assertSame(36, RenderSurat::hitungUmur('1990-12-09', '2026-12-09'));
        $this->assertNull(RenderSurat::hitungUmur(null, '2026-12-09'));
        $this->assertNull(RenderSurat::hitungUmur('2027-01-01', '2026-12-09'));
        $this->assertNull(RenderSurat::hitungUmur('bukan-tanggal', '2026-12-09'));

        $hasil = RenderSurat::render(
            'Umur: {{umur}} tahun',
            ['tanggal_lahir' => '1990-01-01', 'tanggal_surat' => '2026-12-09'],
        );
        $this->assertSame('<p>Umur: 36 tahun</p>', $hasil);

        // Umur eksplisit dari pemanggil tidak ditimpa hitungan.
        $hasil = RenderSurat::render(
            'Umur: {{umur}} tahun',
            [
                'umur' => 40,
                'tanggal_lahir' => '1990-01-01',
                'tanggal_surat' => '2026-12-09',
            ],
        );
        $this->assertSame('<p>Umur: 40 tahun</p>', $hasil);
    }

    public function test_baris_label_kosong_dihilangkan_bukan_menggantung(): void
    {
        // Sumber manual: agama/pekerjaan/status/umur bisa kosong.
        $template = implode("\n", [
            'Nama: {{nama}}',
            'Umur: {{umur}} tahun',
            'Agama: {{agama}}',
            'Pekerjaan: {{pekerjaan}}',
            'Status Perkawinan: {{status_perkawinan}}',
            'Alamat: {{alamat}}',
        ]);

        $hasil = RenderSurat::render($template, [
            'nama' => 'Budi',
            'alamat' => 'Jl. Merdeka 1',
        ]);

        $this->assertSame(
            '<p>Nama: Budi<br>Alamat: Jl. Merdeka 1</p>',
            $hasil,
        );
    }

    public function test_segmen_alamat_kosong_tidak_meninggalkan_koma_menggantung(): void
    {
        $template = 'Alamat: {{alamat}}, Dusun {{dusun}}, RT {{rt}} RW {{rw}}, '
            .'Desa {{nama_desa}}';

        $this->assertSame(
            '<p>Alamat: Jl. Merdeka 1, Desa Persemakmuran</p>',
            RenderSurat::render($template, [
                'alamat' => 'Jl. Merdeka 1',
                'nama_desa' => 'Persemakmuran',
            ]),
        );
        $this->assertSame(
            '<p>Alamat: Jl. Merdeka 1, Dusun Krajan, RT 003/RW 002, '
            .'Desa Persemakmuran</p>',
            RenderSurat::render($template, [
                'alamat' => 'Jl. Merdeka 1',
                'dusun' => 'Krajan',
                'rt' => '003',
                'rw' => '002',
                'nama_desa' => 'Persemakmuran',
            ]),
        );
        // Alamat kosong tetapi dusun ada: tidak ada koma setelah titik dua.
        $this->assertSame(
            '<p>Alamat: Dusun Krajan, Desa Persemakmuran</p>',
            RenderSurat::render($template, [
                'dusun' => 'Krajan',
                'nama_desa' => 'Persemakmuran',
            ]),
        );
    }

    public function test_tempat_lahir_kosong_tidak_meninggalkan_koma_di_awal(): void
    {
        $hasil = RenderSurat::render(
            'Tempat/Tanggal Lahir: {{tempat_lahir}}, {{tanggal_lahir}}',
            ['tanggal_lahir' => '1990-01-01'],
        );

        $this->assertSame(
            '<p>Tempat/Tanggal Lahir: 1 Januari 1990</p>',
            $hasil,
        );
    }

    public function test_template_kosong_dan_nilai_null(): void
    {
        $this->assertSame('', RenderSurat::render('', []));
        $this->assertSame('', RenderSurat::render("\n\n  \n", []));
        $this->assertSame(
            '<p>Halo.</p>',
            RenderSurat::render('Halo {{nama}}.', ['nama' => null]),
        );
    }

    public function test_placeholder_dengan_newline_ditolak_validator(): void
    {
        // Grammar validator harus sama persis dengan renderer:
        // placeholder lintas baris tidak diganti render, jadi
        // validator wajib menolaknya walau namanya dikenal.
        $this->assertSame(
            ['nama'],
            RenderSurat::placeholderTakDikenal("{{\nnama\n}}", []),
        );
        $this->assertStringNotContainsString(
            'Budi',
            RenderSurat::render("{{\nnama\n}}", ['nama' => 'Budi']),
        );
        // Spasi/tab sebaris tetap sah di kedua sisi.
        $this->assertSame(
            [],
            RenderSurat::placeholderTakDikenal("{{ \tnama\t }}", []),
        );
    }

    public function test_kunci_field_di_luar_grammar_ditolak_validator(): void
    {
        $field = [
            ['kunci' => 'NamaUsaha', 'label' => 'Nama usaha', 'tipe' => 'teks', 'wajib' => true],
            ['kunci' => 'nama-usaha', 'label' => 'Nama usaha', 'tipe' => 'teks', 'wajib' => true],
        ];

        $this->assertSame(
            ['isian_NamaUsaha', 'isian_nama-usaha'],
            RenderSurat::placeholderTakDikenal(
                '{{isian_NamaUsaha}} {{isian_nama-usaha}}',
                $field,
            ),
        );
        // Kunci sah [a-z0-9_]+ (termasuk berangka) tetap diterima.
        $this->assertSame(
            [],
            RenderSurat::placeholderTakDikenal(
                '{{isian_usaha_2}}',
                ['usaha_2'],
            ),
        );
    }

    public function test_utf8_tidak_valid_tidak_mengosongkan_nilai_dan_template(): void
    {
        $hasilNilai = RenderSurat::render(
            'Nama: {{nama}}',
            ['nama' => "Budi \xC3\x28"],
        );
        $this->assertStringContainsString('Budi', $hasilNilai);
        $this->assertStringContainsString("\u{FFFD}", $hasilNilai);

        $hasilTemplate = RenderSurat::render(
            "Halo \xC3\x28 {{nama}}",
            ['nama' => 'Budi'],
        );
        $this->assertStringContainsString('Budi', $hasilTemplate);
        $this->assertStringContainsString("\u{FFFD}", $hasilTemplate);
    }

    public function test_baris_alamat_semua_placeholder_kosong_dihilangkan(): void
    {
        $template = implode("\n", [
            'Nama: {{nama}}',
            'Alamat: {{alamat}}, Dusun {{dusun}}, RT {{rt}} RW {{rw}}, '
            .'Desa {{nama_desa}}',
        ]);

        $this->assertSame(
            '<p>Nama: Budi</p>',
            RenderSurat::render($template, ['nama' => 'Budi']),
        );
        // Baris label tanpa placeholder bukan baris kosong: tetap tampil.
        $this->assertSame(
            '<p>Kepala Desa:</p>',
            RenderSurat::render('Kepala Desa:', []),
        );
    }

    public function test_alamat_rt_rw_pakai_garis_miring_juga_template_lama(): void
    {
        // Template tersimpan lama memakai spasi; hasil render tetap
        // garis miring, termasuk bila salah satu kosong.
        $template = 'Alamat: {{alamat}}, Dusun {{dusun}}, RT {{rt}} RW {{rw}}, '
            .'Desa {{nama_desa}}';
        $dasar = ['alamat' => 'Jl. Merdeka 1', 'dusun' => 'Krajan',
            'nama_desa' => 'Persemakmuran'];

        $this->assertSame(
            '<p>Alamat: Jl. Merdeka 1, Dusun Krajan, RT 003/RW 002, '
            .'Desa Persemakmuran</p>',
            RenderSurat::render($template, [...$dasar, 'rt' => '003', 'rw' => '002']),
        );
        $this->assertSame(
            '<p>Alamat: Jl. Merdeka 1, Dusun Krajan, RW 002, '
            .'Desa Persemakmuran</p>',
            RenderSurat::render($template, [...$dasar, 'rw' => '002']),
        );
        $this->assertSame(
            '<p>Alamat: Jl. Merdeka 1, Dusun Krajan, RT 003, '
            .'Desa Persemakmuran</p>',
            RenderSurat::render($template, [...$dasar, 'rt' => '003']),
        );
    }

    public function test_rt_rw_keduanya_kosong_di_awal_baris_tidak_tersisa(): void
    {
        // Pasangan RT/RW di awal baris (tanpa koma/spasi di depan)
        // yang keduanya kosong hilang utuh, bukan menyisakan
        // "RT /RW" menggantung.
        $this->assertSame(
            '',
            RenderSurat::render('RT {{rt}}/RW {{rw}}', []),
        );
        $this->assertSame(
            '<p>Desa Persemakmuran</p>',
            RenderSurat::render(
                'RT {{rt}} RW {{rw}}, Desa {{nama_desa}}',
                ['nama_desa' => 'Persemakmuran'],
            ),
        );
    }

    public function test_rapikan_untuk_tampil_baris_label_jadi_tabel_snapshot_lama(): void
    {
        // Snapshot lama: paragraf baris label ber-<br> dan RT/RW spasi.
        $lama = '<p>Yang bertanda tangan menerangkan bahwa:</p>'
            .'<p>Nama: Budi<br>NIK: 123<br>'
            .'Tempat/Tanggal Lahir: Bogor, 1 Januari 1990<br>'
            .'Alamat: Jl. Merdeka 1, RT 003 RW 002, Desa Persemakmuran</p>'
            .'<p>Demikian surat ini dibuat.</p>';

        $hasil = RenderSurat::rapikanUntukTampil($lama);

        $this->assertStringContainsString(
            '<table class="tabel-identitas"><tbody>'
            .'<tr><th scope="row">Nama</th><td>:</td><td>Budi</td></tr>'
            .'<tr><th scope="row">NIK</th><td>:</td><td>123</td></tr>',
            $hasil,
        );
        $this->assertStringContainsString(
            '<th scope="row">Tempat/Tanggal Lahir</th><td>:</td>'
            .'<td>Bogor, 1 Januari 1990</td>',
            $hasil,
        );
        $this->assertStringContainsString('RT 003/RW 002', $hasil);
        $this->assertStringContainsString(
            '<p>Demikian surat ini dibuat.</p>',
            $hasil,
        );
        // Satu baris label tunggal bukan tabel.
        $this->assertSame(
            '<p>Catatan: dibuat berdasarkan keterangan.</p>',
            RenderSurat::rapikanUntukTampil(
                '<p>Catatan: dibuat berdasarkan keterangan.</p>',
            ),
        );
    }
}
