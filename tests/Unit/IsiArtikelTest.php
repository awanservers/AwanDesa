<?php

namespace Tests\Unit;

use App\Support\IsiArtikel;
use PHPUnit\Framework\TestCase;

/**
 * Isi artikel publik: teks operator di-escape dulu, baru penanda
 * penekanan sederhana (**tebal**, *miring*) menjadi HTML. HTML
 * mentah dari operator tidak pernah lolos.
 */
class IsiArtikelTest extends TestCase
{
    public function test_paragraf_dipisah_baris_kosong_dan_baris_tunggal_jadi_br(): void
    {
        $html = IsiArtikel::render("Paragraf satu.\nMasih satu.\n\nParagraf dua.");

        $this->assertSame(
            "<p>Paragraf satu.<br>\nMasih satu.</p>\n<p>Paragraf dua.</p>",
            $html);
    }

    public function test_html_mentah_diescape_bukan_dirender(): void
    {
        $html = IsiArtikel::render('<script>alert(1)</script> <b>tebal</b>');

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_penanda_tebal_dan_miring_dirender_setelah_escape(): void
    {
        $html = IsiArtikel::render('Ini **sangat penting** dan *perlu dicatat*.');

        $this->assertSame(
            '<p>Ini <strong>sangat penting</strong> dan <em>perlu dicatat</em>.</p>',
            $html);
    }

    public function test_penanda_tidak_tertutup_tetap_teks_biasa(): void
    {
        $html = IsiArtikel::render('Harga **belum final dan *catatan');

        $this->assertStringNotContainsString('<strong>', $html);
        $this->assertStringNotContainsString('<em>', $html);
        $this->assertStringContainsString('**belum final', $html);
    }

    public function test_isi_kosong_menghasilkan_string_kosong(): void
    {
        $this->assertSame('', IsiArtikel::render(null));
        $this->assertSame('', IsiArtikel::render("  \n\n  "));
    }
}
