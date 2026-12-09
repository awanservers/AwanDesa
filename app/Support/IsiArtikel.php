<?php

namespace App\Support;

/**
 * Render isi artikel publik yang aman dari XSS tersimpan.
 *
 * Isi artikel adalah teks biasa dari operator: paragraf dipisah
 * baris kosong, penekanan sederhana ditulis **tebal** dan *miring*.
 * Seluruh teks di-escape terlebih dahulu, baru penanda penekanan
 * diganti tag strong/em, sehingga HTML mentah dari operator tidak
 * pernah menjadi markup. Penanda yang tidak tertutup tetap teks
 * biasa. Hasilnya aman ditampilkan dengan {!! !!} di Blade.
 */
class IsiArtikel
{
    public static function render(?string $isi): string
    {
        $isi = trim(str_replace(["\r\n", "\r"], "\n", (string) $isi));
        if ($isi === '') {
            return '';
        }

        $paragraf = preg_split('/\n[ \t]*\n/', $isi) ?: [];

        $html = [];
        foreach ($paragraf as $satu) {
            $satu = trim($satu);
            if ($satu === '') {
                continue;
            }

            // Escape dulu: sesudah ini satu-satunya tag yang dapat
            // muncul adalah strong/em/br dari penanda di bawah.
            $teks = e($satu);
            $teks = (string) preg_replace(
                '/\*\*(.+?)\*\*/s',
                '<strong>$1</strong>',
                $teks,
            );
            // Miring hanya dari bintang tunggal: sisa penanda tebal
            // yang tidak tertutup tidak dipasangkan menjadi miring.
            $teks = (string) preg_replace(
                '/(?<!\*)\*([^*\n]+?)\*(?!\*)/',
                '<em>$1</em>',
                $teks,
            );
            $teks = str_replace("\n", "<br>\n", $teks);

            $html[] = '<p>'.$teks.'</p>';
        }

        return implode("\n", $html);
    }
}
