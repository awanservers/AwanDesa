<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<style>
    @page { size: A4; margin: 10mm; }
    body { font-family: DejaVu Sans, sans-serif; color: #171717; font-size: 10pt; }
    table.label { width: 100%; border-collapse: separate; border-spacing: 4mm 3mm; }
    td.kartu { width: 33.33%; border: 0.6pt solid #737373; border-radius: 4pt;
               padding: 8pt; vertical-align: middle; }
    td.kosong { border: none; }
    .qr { width: 62pt; height: 62pt; float: left; margin-right: 8pt; }
    .desa { font-size: 8pt; color: #525252; }
    .kode { font-family: DejaVu Sans Mono, monospace; font-size: 11pt; font-weight: bold; }
    .nama { font-size: 10pt; }
    .rincian { font-size: 8pt; color: #525252; }
    .kosong-teks { font-size: 10pt; color: #525252; }
</style>
</head>
<body>
@if (count($aset) === 0)
    <p class="kosong-teks">Tidak ada aset aktif yang cocok dengan saringan.</p>
@else
    <table class="label">
        @foreach (array_chunk($aset, 3) as $baris)
            <tr>
                @foreach ($baris as $a)
                    <td class="kartu">
                        @if (! empty($a['qr_data_uri']))
                            <img class="qr" src="{{ $a['qr_data_uri'] }}" alt="QR {{ $a['kode'] }}">
                        @endif
                        <div class="desa">{{ $nama_desa }}</div>
                        <div class="kode">{{ $a['kode'] }}</div>
                        <div class="nama">{{ $a['nama'] }}</div>
                        <div class="rincian">{{ $a['kategori_label'] }}@if (! empty($a['pencatatan_label'])) · {{ $a['pencatatan_label'] }}@endif @if ($a['jumlah'] > 1) · {{ $a['jumlah'] }} {{ $a['satuan'] }} (kelompok)@endif</div>
                    </td>
                @endforeach
                @for ($i = count($baris); $i < 3; $i++)
                    <td class="kosong"></td>
                @endfor
            </tr>
        @endforeach
    </table>
@endif
</body>
</html>
