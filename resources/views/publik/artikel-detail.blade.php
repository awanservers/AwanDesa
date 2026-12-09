{{--
    Detail artikel publik per slug. Isi dirender IsiArtikel:
    teks operator di-escape dulu, baru penanda **tebal** dan
    *miring* menjadi markup, jadi {!! !!} di sini aman.
--}}
@extends('publik.layout')

@php
    $namaDesa = $desa?->nama_desa ? 'Desa '.$desa->nama_desa : 'Website Desa';
@endphp

@section('judul', $artikel['judul'].' | '.$namaDesa)
@section('deskripsi', $artikel['deskripsi'])
@if ($artikel['foto_url'])
    @section('gambar_og', $artikel['foto_url'])
@endif

@push('gaya')
<style>
    .artikel-detail { max-width: 780px; }
    .artikel-detail .kategori { font-weight: 700; color: var(--aksen); font-size: 14px; }
    .artikel-detail .kategori a { text-decoration: none; }
    .artikel-detail .kategori a:hover { text-decoration: underline; }
    .artikel-detail h1 {
        margin: 8px 0 12px; font-family: Georgia, "Times New Roman", serif;
        font-size: clamp(30px, 4.5vw, 44px); line-height: 1.18;
        color: var(--navy); letter-spacing: -.01em; overflow-wrap: break-word;
    }
    .artikel-detail .ringkasan {
        margin: 0 0 20px; font-size: 19px; line-height: 1.6;
        color: var(--tinta-lembut);
    }
    .artikel-detail figure { margin: 24px 0; }
    .artikel-detail figure img {
        display: block; width: 100%; height: auto; aspect-ratio: 16 / 9;
        object-fit: cover; border-radius: 16px; box-shadow: var(--bayang-kartu);
    }
    .isi-artikel { font-size: 17px; line-height: 1.75; }
    .isi-artikel p { margin: 0 0 18px; overflow-wrap: break-word; }
    .isi-artikel p:last-child { margin-bottom: 0; }
    .kembali-artikel { margin-top: 36px; font-weight: 700; }
    .kembali-artikel a {
        display: inline-flex; align-items: center; min-height: 44px;
    }

    .artikel-lain { margin-top: 8px; }
    .artikel-lain ul { margin: 0; padding: 0; list-style: none; display: grid; gap: 12px; }
    .artikel-lain li {
        background: #ffffff; border: 1px solid var(--garis);
        border-radius: 14px; box-shadow: var(--bayang-kartu); padding: 16px 18px;
    }
    .artikel-lain h3 { margin: 2px 0 6px; font-size: 19px; line-height: 1.35; color: var(--navy); }
    .artikel-lain h3 a { color: inherit; text-decoration: none; }
    .artikel-lain h3 a:hover { color: var(--aksen-gelap); text-decoration: underline; }
    .artikel-lain p { margin: 0; color: var(--tinta-lembut); }
</style>
@endpush

@section('isi')
    <article class="wadah kepala-halaman artikel-detail" aria-labelledby="judul-artikel">
        @if ($artikel['kategori'])
            <p class="kategori">
                <a href="{{ route('publik.artikel', ['kategori' => $artikel['kategori_slug']]) }}">{{ $artikel['kategori'] }}</a>
            </p>
        @endif
        <h1 id="judul-artikel">{{ $artikel['judul'] }}</h1>
        <p class="waktu">
            Diterbitkan
            <time datetime="{{ $artikel['terbit_iso'] }}">{{ $artikel['terbit'] }} WIB</time>
            oleh Pemerintah {{ $namaDesa }}.
        </p>
        @if ($artikel['ringkasan'])
            <p class="ringkasan">{{ $artikel['ringkasan'] }}</p>
        @endif
        @if ($artikel['foto_url'])
            <figure>
                <img src="{{ $artikel['foto_url'] }}" alt=""
                    width="1200" height="675" fetchpriority="high">
            </figure>
        @endif
        <div class="isi-artikel">
            {{-- Aman: IsiArtikel meng-escape teks operator sebelum
                 merender penanda penekanan sederhana. --}}
            {!! $artikel['isi_html'] !!}
        </div>
        <p class="kembali-artikel">
            <a href="{{ route('publik.artikel') }}">&larr; Kembali ke daftar artikel</a>
        </p>
    </article>

    @if ($artikel_lain !== [])
        <section class="bagian" aria-labelledby="judul-artikel-lain">
            <div class="wadah artikel-detail artikel-lain">
                <div class="kepala-bagian">
                    <h2 id="judul-artikel-lain">Artikel Lainnya</h2>
                </div>
                <ul>
                    @foreach ($artikel_lain as $satu)
                        <li>
                            <p class="waktu">
                                <time datetime="{{ $satu['terbit_iso'] }}">{{ $satu['terbit'] }} WIB</time>
                            </p>
                            <h3><a href="{{ route('publik.artikel.detail', $satu['slug']) }}">{{ $satu['judul'] }}</a></h3>
                            <p>{{ $satu['ringkasan'] }}</p>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif
@endsection
