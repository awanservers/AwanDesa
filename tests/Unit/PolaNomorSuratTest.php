<?php

namespace Tests\Unit;

use App\Support\PolaNomorSurat;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class PolaNomorSuratTest extends TestCase
{
    public function test_pola_bawaan_menghasilkan_contoh_brief(): void
    {
        $hasil = PolaNomorSurat::format(
            '{kode}/{nomor_urut}/{kode_desa}/{bulan_romawi}/{tahun}',
            [
                'kode' => '470',
                'nomor_urut' => 1,
                'kode_desa' => 'Ds-Psm',
                'bulan' => 12,
                'tahun' => 2026,
            ],
        );

        $this->assertSame('470/001/Ds-Psm/XII/2026', $hasil);
    }

    public function test_nomor_urut_padding_tiga_digit_dan_lebih_tidak_dipotong(): void
    {
        $this->assertSame(
            '042',
            PolaNomorSurat::format('{nomor_urut}', ['nomor_urut' => 42]),
        );
        $this->assertSame(
            '1000',
            PolaNomorSurat::format('{nomor_urut}', ['nomor_urut' => 1000]),
        );
    }

    public function test_bulan_romawi_semua_bulan(): void
    {
        $harap = [
            1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V',
            6 => 'VI', 7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X',
            11 => 'XI', 12 => 'XII',
        ];
        foreach ($harap as $bulan => $romawi) {
            $this->assertSame($romawi, PolaNomorSurat::bulanRomawi($bulan));
        }
    }

    public function test_bulan_romawi_dan_tahun_bisa_dari_tanggal(): void
    {
        $hasil = PolaNomorSurat::format(
            '{nomor_urut}/{bulan_romawi}/{tahun}',
            ['nomor_urut' => 7, 'tanggal' => new DateTimeImmutable('2026-02-03')],
        );

        $this->assertSame('007/II/2026', $hasil);
    }

    public function test_bulan_di_luar_rentang_ditolak(): void
    {
        $this->expectException(InvalidArgumentException::class);
        PolaNomorSurat::bulanRomawi(13);
    }

    public function test_validasi_pola_sah(): void
    {
        $this->assertNull(PolaNomorSurat::validasi(
            '{kode}/{nomor_urut}/{kode_desa}/{bulan_romawi}/{tahun}',
        ));
        $this->assertNull(PolaNomorSurat::validasi(
            'No. {kode}/{nomor_urut}/{tahun}',
        ));
    }

    public function test_validasi_mewajibkan_kode_dan_tahun(): void
    {
        // Tanpa {kode}/{tahun} nomor lengkap bisa dobel antar
        // kode klasifikasi atau antar tahun (penghitung per
        // kode per tahun).
        $tanpaKode = PolaNomorSurat::validasi('{nomor_urut}/{tahun}');
        $this->assertNotNull($tanpaKode);
        $this->assertStringContainsString('{kode}', $tanpaKode);

        $tanpaTahun = PolaNomorSurat::validasi('{kode}/{nomor_urut}');
        $this->assertNotNull($tanpaTahun);
        $this->assertStringContainsString('{tahun}', $tanpaTahun);

        $this->assertNotNull(PolaNomorSurat::validasi('No. {nomor_urut}'));
    }

    public function test_validasi_menolak_tanpa_nomor_urut(): void
    {
        $pesan = PolaNomorSurat::validasi('{kode}/{tahun}');
        $this->assertNotNull($pesan);
        $this->assertStringContainsString('{nomor_urut}', $pesan);

        $this->assertNotNull(PolaNomorSurat::validasi('470/001/2026'));
        $this->assertNotNull(PolaNomorSurat::validasi(''));
        $this->assertNotNull(PolaNomorSurat::validasi('   '));
    }

    public function test_validasi_menolak_penanda_asing(): void
    {
        $pesan = PolaNomorSurat::validasi('{nomor_urut}/{bulan}');
        $this->assertNotNull($pesan);
        $this->assertStringContainsString('{bulan}', $pesan);

        // Huruf besar / berjarak bukan penanda yang dikenal.
        $this->assertNotNull(PolaNomorSurat::validasi('{Nomor_Urut}'));
        $this->assertNotNull(PolaNomorSurat::validasi('{ nomor_urut }'));
        $this->assertNotNull(PolaNomorSurat::validasi('{nomor_urut}/{}'));
    }

    public function test_validasi_menolak_penanda_tak_seimbang(): void
    {
        $this->assertNotNull(PolaNomorSurat::validasi('{nomor_urut'));
        $this->assertNotNull(PolaNomorSurat::validasi('nomor_urut}'));
        $this->assertNotNull(PolaNomorSurat::validasi('{{nomor_urut}}'));
        $this->assertNotNull(PolaNomorSurat::validasi('{nomor_urut}/{tahun'));
    }
}
