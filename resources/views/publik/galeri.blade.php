{{--
    Galeri publik: foto pertama selebar dua kolom, sisanya kisi
    tiga kolom, sama hierarkinya dengan galeri pilihan beranda.
    Keterangan menjadi figcaption; alt dikosongkan bila keterangan
    ada agar pembaca layar tidak mendengar teks yang sama dua kali.
--}}
@extends('publik.layout')

@php
    $namaDesa = $desa?->nama_desa ? 'Desa '.$desa->nama_desa : 'Website Desa';
@endphp

@section('judul', 'Galeri '.$namaDesa)
@section('deskripsi', 'Galeri foto kegiatan '.$namaDesa.'.')

@push('gaya')
<style>
    .galeri-isi {
        display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px;
        margin-top: 28px;
    }
    .galeri-isi figure {
        margin: 0; background: #ffffff; border: 1px solid var(--garis);
        border-radius: 14px; box-shadow: var(--bayang-kartu); padding: 8px 8px 4px;
    }
    .galeri-isi figure:first-child { grid-column: span 2; }
    .galeri-isi img {
        display: block; width: 100%; height: auto; aspect-ratio: 4 / 3;
        object-fit: cover; border-radius: 10px;
    }
    .galeri-isi figcaption {
        margin: 8px 4px 6px; font-size: 14px; color: var(--tinta-lembut);
    }
    .galeri-kosong { margin-top: 28px; }

    @media (max-width: 820px) {
        .galeri-isi { grid-template-columns: repeat(2, 1fr); }
    }
    @media (max-width: 420px) {
        .galeri-isi { grid-template-columns: 1fr; }
        .galeri-isi figure:first-child { grid-column: auto; }
    }
</style>
@endpush

@section('isi')
    <section class="wadah kepala-halaman" aria-labelledby="judul-galeri">
        <h1 id="judul-galeri">Galeri {{ $namaDesa }}</h1>
        <p class="pengantar">Foto kegiatan dan suasana {{ $namaDesa }}.</p>
    </section>

    <div class="wadah">
        @if ($galeri === [])
            <p class="kosong galeri-kosong">Belum ada foto galeri. Foto kegiatan desa akan tampil di sini setelah diunggah operator.</p>
        @else
            <div class="galeri-isi">
                @foreach ($galeri as $satu)
                    <figure>
                        <img src="{{ $satu['foto_url'] }}"
                            alt="{{ $satu['keterangan'] ? '' : 'Foto kegiatan desa' }}"
                            width="800" height="600" loading="lazy">
                        @if ($satu['keterangan'])
                            <figcaption>{{ $satu['keterangan'] }}</figcaption>
                        @endif
                    </figure>
                @endforeach
            </div>

            @include('publik.paginasi')
        @endif
    </div>
@endsection
