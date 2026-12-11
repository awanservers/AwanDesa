<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 12mm 14mm; }
    body { font-family: DejaVu Sans, sans-serif; color: #000; font-size: 10pt; }
    .kop { text-align: center; border-bottom: 3px double #000; padding-bottom: 8px; }
    .kop img { height: 64px; float: left; }
    .kop .desa { font-size: 16pt; font-weight: bold; text-transform: uppercase; }
    .kop .wilayah { font-size: 11pt; text-transform: uppercase; }
    .kop .kontak { font-size: 9pt; }
    h2 { text-align: center; font-size: 13pt; text-transform: uppercase; text-decoration: underline; margin: 18px 0 2px; }
    .saring { text-align: center; font-size: 9.5pt; margin: 0 0 14px; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 1px solid #444; padding: 4px 6px; vertical-align: top; }
    th { background: #eee; }
    .tengah { text-align: center; }
    .jumlah { margin-top: 10px; font-size: 9.5pt; }
    .ttd { float: right; margin-top: 28px; font-size: 11pt; }
    .ttd .ruang { height: 64px; }
    .ttd .nama { font-weight: bold; text-decoration: underline; }
</style>
</head>
<body>
    <div class="kop">
        @if (!empty($logo_data_uri))
            <img src="{{ $logo_data_uri }}" alt="">
        @endif
        <div class="wilayah">
            Pemerintah Kabupaten {{ $kop['kabupaten'] ?? '' }}
            @if (!empty($kop['kecamatan'])) · Kecamatan {{ $kop['kecamatan'] }} @endif
        </div>
        <div class="desa">{{ $kop['nama_desa'] ?? 'Desa' }}</div>
        <div class="kontak">
            {{ collect([$kop['alamat'] ?? null, $kop['telepon'] ?? null, $kop['email'] ?? null, $kop['website'] ?? null])->filter()->implode(' · ') }}
        </div>
    </div>

    <h2>{{ $judul }}</h2>
    <p class="saring">
        {{ count($saring) > 0 ? 'Hasil saring: '.implode(' · ', $saring) : 'Semua data' }} · {{ $tanggal_label }}
    </p>

    <table>
        <thead>
            <tr>
                <th class="tengah">No</th>
                @foreach ($kolom as $k)
                    <th class="{{ ($k['rata'] ?? '') === 'tengah' ? 'tengah' : '' }}">{{ $k['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($baris as $i => $b)
                <tr>
                    <td class="tengah">{{ $i + 1 }}</td>
                    @foreach ($kolom as $k)
                        <td class="{{ ($k['rata'] ?? '') === 'tengah' ? 'tengah' : '' }}">{{ $b[$k['kunci']] ?? '-' }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($kolom) + 1 }}" class="tengah">
                        Tidak ada data yang cocok dengan saring ini.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <p class="jumlah">Jumlah: {{ $keterangan_jumlah }}.</p>

    <div class="ttd">
        <div>{{ $kop['nama_desa'] ?? 'Desa' }}, {{ $tanggal_label }}</div>
        <div>{{ $penandatangan['jabatan'] }}</div>
        <div class="ruang"></div>
        <div class="nama">{{ $penandatangan['nama'] ?? '…………………………' }}</div>
    </div>
</body>
</html>
