{{--
    Galeri publik modern: grid seragam, caption overlay, hover
    zoom, klik membuka lightbox. Gaya bersama di layout.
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
    .galeri-isi { margin-top: 28px; }
    .galeri-kosong { margin-top: 28px; }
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
                        <button type="button" data-lightbox="{{ $satu['foto_url'] }}"
                            data-keterangan="{{ $satu['keterangan'] ?? '' }}"
                            aria-label="Lihat foto besar{{ $satu['keterangan'] ? ': '.$satu['keterangan'] : '' }}">
                            <img src="{{ $satu['foto_url'] }}"
                                alt="{{ $satu['keterangan'] ? '' : 'Foto kegiatan desa' }}"
                                width="800" height="600" loading="lazy">
                        </button>
                        <figcaption>{{ $satu['keterangan'] ?? '' }}</figcaption>
                    </figure>
                @endforeach
            </div>

            @include('publik.paginasi')
        @endif
    </div>
@endsection
