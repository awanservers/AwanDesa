<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<style>
    /* Cermin halaman Cetak panel (Surat/Cetak.tsx) varian print:
       margin @page 15mm 18mm, jarak dirapatkan agar surat baku
       pas satu halaman A4 (area cetak 267mm), huruf isi 11,5pt
       tidak dikecilkan. */
    @page { margin: 15mm 18mm; }
    body { font-family: DejaVu Sans, sans-serif; color: #000; font-size: 11.5pt; line-height: 1.3; margin: 0; }
    .kop-tabel { width: 100%; border-collapse: collapse; }
    .kop-tabel td { vertical-align: middle; padding: 0; }
    .kop-logo { width: 72px; }
    .kop-logo img { width: 72px; height: 72px; }
    .kop-teks { text-align: center; }
    .kop-teks p { margin: 0; line-height: 1.2; }
    .kop-kabupaten { font-size: 11pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.5pt; }
    .kop-kecamatan { font-size: 11pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.5pt; }
    .kop-desa { font-size: 14pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.5pt; }
    .kop-kontak { font-size: 10.5pt; }
    .garis-tebal { height: 3px; background: #000; margin-top: 6px; }
    .garis-tipis { height: 1px; background: #000; margin-top: 2px; }
    h2.judul { text-align: center; font-size: 13.5pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.5pt; text-decoration: underline; margin: 10px 0 0; }
    .nomor { text-align: center; font-size: 10.5pt; margin: 4px 0 0; }
    .stempel-batal { text-align: center; margin: 6px 0 0; }
    .stempel-batal span { display: inline-block; border: 3px solid #b91c1c; border-radius: 4px; padding: 2px 16px; color: #b91c1c; font-size: 12pt; font-weight: bold; letter-spacing: 2pt; text-transform: uppercase; }
    .stempel-batal small { display: block; font-size: 9pt; font-weight: bold; letter-spacing: normal; text-transform: none; }
    .watermark { position: absolute; top: 42%; left: 0; width: 100%; text-align: center; font-size: 54pt; font-weight: bold; letter-spacing: 6pt; text-transform: uppercase; color: #f6d5d5; }
    /* Isi surat: sama aturan .isi-surat panel (rata kiri, tabel
       identitas label:titik dua:nilai sejajar satu kolom).
       Tanpa table-layout: fixed panel: dompdf meratakan lebar
       kolom pada mode fixed (label dan titik dua masing-masing
       selebar sepertiga tabel) sehingga kolom nilai terjepit,
       nilai membungkus 2-3 baris, dan surat baku meluber ke
       halaman 2. Lebar persen di bawah memberi kolom nilai
       ruang yang sama seperti panel. */
    .isi-surat { margin-top: 10px; text-align: left; word-wrap: break-word; }
    .isi-surat > p { margin: 0 0 6pt; text-align: left; }
    .isi-surat > p:last-child, .isi-surat > table:last-child { margin-bottom: 0; }
    .isi-surat > table.tabel-identitas { width: 100%; margin-bottom: 6pt; border-collapse: collapse; text-align: left; }
    .isi-surat > p + table.tabel-identitas { margin-top: -3pt; }
    .isi-surat .tabel-identitas th, .isi-surat .tabel-identitas td { padding: 0; vertical-align: top; }
    .isi-surat .tabel-identitas th { width: 28%; font-weight: normal; text-align: left; white-space: nowrap; }
    .isi-surat .tabel-identitas td:first-of-type { width: 4%; padding-right: 2mm; padding-left: 2mm; }
    .ttd { margin-top: 12px; margin-left: 55%; }
    .ttd p { margin: 0; }
    .ttd .ruang { height: 44px; }
    .ttd .nama { font-weight: bold; text-decoration: underline; }
    .kaki { margin-top: 12px; }
    .kaki-tabel { border-collapse: collapse; }
    .kaki-tabel td { vertical-align: bottom; padding: 0; }
    .kaki-qr { width: 16mm; padding-right: 12px; }
    .kaki-qr img { width: 16mm; height: 16mm; }
    .kaki-teks { font-size: 9pt; line-height: 1.35; }
    .kaki-teks p { margin: 0; }
    .mono { font-family: DejaVu Sans Mono, monospace; word-wrap: break-word; }
</style>
</head>
<body>
    @if ($status === 'dibatalkan')
        <div class="watermark">Dibatalkan</div>
    @endif

    <table class="kop-tabel">
        <tr>
            @if (!empty($logo_data_uri))
                <td class="kop-logo"><img src="{{ $logo_data_uri }}" alt=""></td>
            @endif
            <td class="kop-teks">
                @if (!empty($kop['kabupaten']))
                    <p class="kop-kabupaten">Pemerintah Kabupaten {{ $kop['kabupaten'] }}</p>
                @endif
                @if (!empty($kop['kecamatan']))
                    <p class="kop-kecamatan">Kecamatan {{ $kop['kecamatan'] }}</p>
                @endif
                <p class="kop-desa">Desa {{ $kop['nama_desa'] ?? '' }}</p>
                @php
                    $alamat = collect([
                        $kop['alamat'] ?? null,
                        !empty($kop['kode_pos']) ? 'Kode Pos '.$kop['kode_pos'] : null,
                    ])->filter(fn ($b) => trim((string) $b) !== '')->implode(', ');
                    $kontak = collect([
                        !empty($kop['telepon']) ? 'Telepon '.$kop['telepon'] : null,
                        $kop['email'] ?? null,
                        $kop['website'] ?? null,
                    ])->filter(fn ($b) => trim((string) $b) !== '')->implode(', ');
                @endphp
                @if ($alamat !== '')
                    <p class="kop-kontak">{{ $alamat }}</p>
                @endif
                @if ($kontak !== '')
                    <p class="kop-kontak">{{ $kontak }}</p>
                @endif
            </td>
            @if (!empty($logo_data_uri))
                <td class="kop-logo"></td>
            @endif
        </tr>
    </table>
    <div class="garis-tebal"></div>
    <div class="garis-tipis"></div>

    <h2 class="judul">{{ $jenis_nama }}</h2>
    <p class="nomor">Nomor: {{ $nomor_lengkap }}</p>

    @if ($status === 'dibatalkan')
        <p class="stempel-batal">
            <span>Dibatalkan
                @if (!empty($alasan_batal))
                    <small>Alasan: {{ $alasan_batal }}</small>
                @endif
            </span>
        </p>
    @endif

    {{-- isi_html snapshot hasil RenderSurat server: template dan
         nilai isian selalu di-escape di sana saat surat terbit. --}}
    <div class="isi-surat">{!! $isi_html !!}</div>

    <div class="ttd">
        <p>{{ $kop['nama_desa'] ?? 'Desa' }}, {{ $tanggal_label }}</p>
        @if (!empty($penandatangan['keterangan']))
            <p>{{ $penandatangan['keterangan'] }}</p>
        @endif
        <p>{{ $penandatangan['jabatan'] }}</p>
        <div class="ruang"></div>
        <p class="nama">{{ $penandatangan['nama'] }}</p>
    </div>

    <div class="kaki">
        <table class="kaki-tabel">
            <tr>
                @if (!empty($qr_data_uri))
                    <td class="kaki-qr"><img src="{{ $qr_data_uri }}" alt=""></td>
                @endif
                <td class="kaki-teks">
                    <p>Verifikasi keaslian surat ini dengan memindai QR atau membuka alamat berikut:</p>
                    <p class="mono">{{ $url_verifikasi }}</p>
                    <p>Kode verifikasi: <span class="mono">{{ $kode_verifikasi }}</span></p>
                    @if (empty($qr_data_uri))
                        <p>QR tidak dapat dibuat di server ini; gunakan alamat dan kode di atas.</p>
                    @endif
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
