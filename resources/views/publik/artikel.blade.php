{{--
    Daftar artikel publik berkategori dengan pagination. Artikel
    pertama halaman pertama tampil besar, sisanya baris ringkas,
    sama hierarkinya dengan artikel beranda. Saringan kategori
    berupa tautan biasa agar bekerja tanpa JavaScript.
--}}
@extends('publik.layout')

@php
    $namaDesa = $desa?->nama_desa ? 'Desa '.$desa->nama_desa : 'Website Desa';
    $judulDaftar = $kategori_aktif
        ? 'Artikel '.$kategori_aktif->nama.' '.$namaDesa
        : 'Artikel '.$namaDesa;
@endphp

@section('judul', $judulDaftar)
@section('deskripsi', $kategori_aktif
    ? 'Artikel kategori '.$kategori_aktif->nama.' dari '.$namaDesa.'.'
    : 'Artikel dan berita kegiatan '.$namaDesa.'.')

@push('gaya')
<style>
    .saringan-kategori { margin-top: 28px; }
    .saringan-kategori ul {
        display: flex; flex-wrap: nowrap; gap: 8px;
        margin: 0; padding: 2px 2px 6px; list-style: none;
        overflow-x: auto; scrollbar-width: none;
        -webkit-overflow-scrolling: touch;
    }
    .saringan-kategori ul::-webkit-scrollbar { display: none; }
    .saringan-kategori li { flex: 0 0 auto; }
    .saringan-kategori a {
        display: inline-flex; align-items: center; gap: 8px;
        min-height: 44px; padding: 8px 14px; border-radius: 8px;
        border: 1px solid var(--garis); background: #ffffff;
        color: var(--tinta); font-weight: 600; text-decoration: none; white-space: nowrap;
    }
    .saringan-kategori a:hover { background: var(--aksen-muda); color: var(--aksen-gelap); }
    .saringan-kategori a[aria-current="true"] {
        background: var(--aksen); border-color: var(--aksen); color: #ffffff;
    }

    .kategori { font-weight: 700; color: var(--aksen); font-size: 14px; }
    .artikel-utama {
        display: grid; grid-template-columns: 1.2fr 1fr; gap: 28px;
        background: #ffffff; border: 1px solid var(--garis);
        border-radius: 18px; box-shadow: var(--bayang-kartu);
        padding: 22px; margin: 24px 0 18px; align-items: center;
    }
    .artikel-utama img {
        display: block; width: 100%; height: auto; aspect-ratio: 16 / 10;
        object-fit: cover; border-radius: 12px;
    }
    .artikel-utama h2 { margin: 6px 0 10px; font-size: 30px; line-height: 1.3; color: var(--navy); }
    .artikel-utama h2 a, .artikel-baris h2 a { color: inherit; text-decoration: none; }
    .artikel-utama h2 a:hover, .artikel-baris h2 a:hover {
        color: var(--aksen-gelap); text-decoration: underline;
    }
    .artikel-utama p, .artikel-baris p { margin: 0; color: var(--tinta-lembut); }
    .artikel-utama.tanpa-gambar { grid-template-columns: 1fr; }
    .artikel-utama.tanpa-gambar > div, .artikel-baris.tanpa-gambar > div { max-width: 760px; }
    .artikel-baris {
        display: grid; grid-template-columns: 220px 1fr; gap: 22px;
        background: #ffffff; border: 1px solid var(--garis);
        border-radius: 16px; box-shadow: var(--bayang-kartu);
        padding: 16px; margin-bottom: 14px; align-items: center;
    }
    .artikel-baris img {
        display: block; width: 100%; height: auto; aspect-ratio: 16 / 10;
        object-fit: cover; border-radius: 10px;
    }
    .artikel-baris h2 { margin: 4px 0 6px; font-size: 21px; line-height: 1.35; color: var(--navy); }
    .artikel-baris.tanpa-gambar { grid-template-columns: 1fr; }
    .daftar-kosong { margin-top: 28px; }

    @media (max-width: 820px) {
        .artikel-utama { grid-template-columns: 1fr; }
        .artikel-baris { grid-template-columns: 140px 1fr; gap: 14px; }
    }
    @media (max-width: 420px) {
        .artikel-baris { grid-template-columns: 1fr; }
    }
</style>
@endpush

@section('isi')
    <section class="wadah kepala-halaman" aria-labelledby="judul-artikel">
        <h1 id="judul-artikel">{{ $kategori_aktif ? 'Artikel '.$kategori_aktif->nama : 'Artikel' }}</h1>
        <p class="pengantar">
            @if ($kategori_aktif)
                Artikel kategori {{ $kategori_aktif->nama }} dari {{ $namaDesa }},
                terbaru lebih dulu.
            @else
                Berita dan kegiatan {{ $namaDesa }}, terbaru lebih dulu.
            @endif
        </p>
    </section>

    <div class="wadah">
        @if ($daftar_kategori !== [])
            <nav class="saringan-kategori" aria-label="Saringan kategori artikel">
                <ul>
                    <li>
                        <a href="{{ route('publik.artikel') }}"
                            @if (! $kategori_aktif) aria-current="true" @endif>Semua artikel</a>
                    </li>
                    @foreach ($daftar_kategori as $satu)
                        <li>
                            <a href="{{ route('publik.artikel', ['kategori' => $satu['slug']]) }}"
                                @if ($kategori_aktif?->slug === $satu['slug']) aria-current="true" @endif>
                                {{ $satu['nama'] }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>
        @endif

        @if ($artikel === [])
            <p class="kosong daftar-kosong">
                @if ($kategori_aktif)
                    Belum ada artikel terbit pada kategori {{ $kategori_aktif->nama }}.
                    <a href="{{ route('publik.artikel') }}">Lihat semua artikel</a>.
                @else
                    Belum ada artikel terbit. Artikel kegiatan desa akan tampil
                    di sini setelah diterbitkan operator.
                @endif
            </p>
        @else
            @foreach ($artikel as $satu)
                @php $utama = $loop->first && $paginator->currentPage() === 1; @endphp
                <article class="{{ $utama ? 'artikel-utama' : 'artikel-baris' }} @if (! $satu['foto_url']) tanpa-gambar @endif">
                    @if ($satu['foto_url'])
                        <img src="{{ $satu['foto_url'] }}" alt=""
                            width="{{ $utama ? 960 : 480 }}" height="{{ $utama ? 600 : 300 }}"
                            loading="lazy">
                    @endif
                    <div>
                        @if ($satu['kategori'])
                            <span class="kategori">{{ $satu['kategori'] }}</span>
                        @endif
                        <h2><a href="{{ route('publik.artikel.detail', $satu['slug']) }}">{{ $satu['judul'] }}</a></h2>
                        <p class="waktu">
                            <time datetime="{{ $satu['terbit_iso'] }}">{{ $satu['terbit'] }} WIB</time>
                        </p>
                        <p>{{ $satu['ringkasan'] }}</p>
                    </div>
                </article>
            @endforeach

            @include('publik.paginasi')
        @endif
    </div>
@endsection
