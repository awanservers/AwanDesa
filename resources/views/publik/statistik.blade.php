{{--
    Statistik publik: hanya angka gabungan penduduk aktif dari
    controller (agregasi GROUP BY). Tabel per kategori dengan
    batang proporsi satu aksen; angka tetap terbaca tanpa batang
    (pembaca layar membaca tabelnya).
--}}
@extends('publik.layout')

@php
    $namaDesa = $desa?->nama_desa ? 'Desa '.$desa->nama_desa : 'Website Desa';
    $angka = fn (int $n): string => number_format($n, 0, ',', '.');
    $persen = fn (float $n): string => number_format($n, 1, ',', '.').'%';
    $ringkasan = [
        ['Total penduduk', $total_penduduk],
        ['Total keluarga', $total_keluarga],
        ['Dusun', $jumlah_dusun],
        ['RW', $jumlah_rw],
        ['RT', $jumlah_rt],
    ];
    $kategori = [
        ['judul' => 'Penduduk per Dusun', 'baris' => $per_dusun],
        ['judul' => 'Penduduk per Jenis Kelamin', 'baris' => $per_jenis_kelamin],
        ['judul' => 'Penduduk per Kelompok Umur', 'baris' => $per_umur],
    ];
@endphp

@section('judul', 'Statistik '.$namaDesa)
@section('deskripsi', 'Angka gabungan penduduk '.$namaDesa.': total, per dusun, jenis kelamin, dan kelompok umur.')

@push('gaya')
<style>
    .statistik-ringkasan {
        display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
        gap: 14px; margin: 32px 0 0;
    }
    .statistik-ringkasan p {
        background: #ffffff; border: 1px solid var(--garis);
        border-radius: 14px; box-shadow: var(--bayang-kartu);
        padding: 18px 20px;
    }
    .statistik-ringkasan .angka {
        display: block; font-size: 36px; font-weight: 700;
        line-height: 1.1; color: var(--navy);
    }
    .statistik-ringkasan .label { color: var(--tinta-lembut); font-size: 14px; }
    .statistik-tabel {
        width: 100%; border-collapse: collapse; max-width: 820px;
        background: #ffffff; border: 1px solid var(--garis);
        border-radius: 14px; box-shadow: var(--bayang-kartu);
    }
    .statistik-tabel th:first-child, .statistik-tabel td:first-child { padding-left: 18px; }
    .statistik-tabel th:last-child, .statistik-tabel td:last-child { padding-right: 18px; }
    .statistik-tabel th, .statistik-tabel td {
        padding: 10px 12px 10px 0; text-align: left;
        border-bottom: 1px solid var(--garis); vertical-align: middle;
    }
    .statistik-tabel th { font-weight: 600; }
    .statistik-tabel .jumlah { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .statistik-tabel .batang-sel { width: 38%; padding-right: 0; }
    .batang { display: block; height: 10px; background: var(--aksen-muda); border-radius: 5px; }
    .batang span { display: block; height: 100%; background: var(--aksen); border-radius: 5px; }
    .statistik-kosong { margin-top: 28px; }
    .statistik-ringkasan p { margin: 0; }
    .sr-only {
        position: absolute; width: 1px; height: 1px; overflow: hidden;
        clip: rect(0 0 0 0); white-space: nowrap;
    }
    .statistik-catatan { margin-top: 28px; color: var(--tinta-lembut); font-size: 14px; max-width: 68ch; }
    @media (max-width: 560px) {
        .statistik-tabel .batang-sel { display: none; }
    }
</style>
@endpush

@section('isi')
    <section class="wadah kepala-halaman" aria-labelledby="judul-statistik">
        <h1 id="judul-statistik">Statistik {{ $namaDesa }}</h1>
        <p class="pengantar">Angka gabungan penduduk yang tercatat aktif di desa. Data per warga tidak ditampilkan.</p>
    </section>

    <div class="wadah">
        @if ($total_penduduk === 0)
            <p class="kosong statistik-kosong">Belum ada data penduduk. Statistik akan tampil setelah operator mencatat penduduk desa.</p>
        @else
            <div class="statistik-ringkasan">
                @foreach ($ringkasan as [$label, $nilai])
                    <p>
                        <span class="angka">{{ $angka($nilai) }}</span>
                        <span class="label">{{ $label }}</span>
                    </p>
                @endforeach
            </div>

            @foreach ($kategori as $satu)
                <section class="bagian" aria-labelledby="judul-{{ \Illuminate\Support\Str::slug($satu['judul']) }}">
                    <div class="kepala-bagian">
                        <h2 id="judul-{{ \Illuminate\Support\Str::slug($satu['judul']) }}">{{ $satu['judul'] }}</h2>
                    </div>
                    <table class="statistik-tabel">
                        <thead>
                            <tr>
                                <th scope="col">Kelompok</th>
                                <th scope="col" class="jumlah">Jumlah</th>
                                <th scope="col" class="jumlah">Persen</th>
                                <th scope="col" class="batang-sel"><span class="sr-only">Proporsi</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($satu['baris'] as $baris)
                                <tr>
                                    <th scope="row">{{ $baris['label'] }}</th>
                                    <td class="jumlah">{{ $angka($baris['jumlah']) }}</td>
                                    <td class="jumlah">{{ $persen($baris['persen']) }}</td>
                                    <td class="batang-sel" aria-hidden="true">
                                        <span class="batang"><span style="width: {{ min(100, max(0, $baris['persen'])) }}%"></span></span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </section>
            @endforeach

            <p class="statistik-catatan">Angka dihitung dari penduduk berstatus aktif pada data kependudukan desa; kelompok umur per tanggal hari ini.</p>
        @endif
    </div>
@endsection
