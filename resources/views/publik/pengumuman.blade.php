{{--
    Pengumuman publik: hanya yang aktif (controller lewat scope
    aktif()). Isi sudah di-escape IsiArtikel sebelum penanda
    penekanan aman dirender, jadi {!! !!} di sini aman.
--}}
@extends('publik.layout')

@php
    $namaDesa = $desa?->nama_desa ? 'Desa '.$desa->nama_desa : 'Website Desa';
@endphp

@section('judul', 'Pengumuman '.$namaDesa)
@section('deskripsi', 'Pengumuman resmi pemerintah '.$namaDesa.' yang sedang berlaku.')

@push('gaya')
<style>
    .pengumuman-daftar { margin: 28px 0 0; padding: 0; list-style: none; max-width: 820px; display: grid; gap: 14px; }
    .pengumuman-daftar li {
        background: #ffffff; border: 1px solid var(--garis);
        border-left: 5px solid var(--aksen); border-radius: 14px;
        box-shadow: var(--bayang-kartu); padding: 20px 22px;
    }
    .pengumuman-daftar h2 {
        margin: 4px 0 8px; font-size: 22px; line-height: 1.3;
        color: var(--navy); overflow-wrap: break-word;
    }
    .pengumuman-daftar .isi p { margin: 0 0 10px; }
    .pengumuman-daftar .isi p:last-child { margin-bottom: 0; }
    .pengumuman-kosong { margin-top: 28px; }
</style>
@endpush

@section('isi')
    <section class="wadah kepala-halaman" aria-labelledby="judul-pengumuman">
        <h1 id="judul-pengumuman">Pengumuman {{ $namaDesa }}</h1>
        <p class="pengantar">Pengumuman resmi pemerintah desa yang sedang berlaku.</p>
    </section>

    <div class="wadah">
        @if ($pengumuman === [])
            <p class="kosong pengumuman-kosong">Belum ada pengumuman aktif. Pengumuman resmi akan tampil di sini selama masa berlakunya.</p>
        @else
            <ul class="pengumuman-daftar">
                @foreach ($pengumuman as $satu)
                    <li>
                        @if ($satu['mulai'] || $satu['berakhir'])
                            <p class="waktu">
                                @if ($satu['mulai'])
                                    Berlaku mulai <time datetime="{{ $satu['mulai_iso'] }}">{{ $satu['mulai'] }} WIB</time>.
                                @endif
                                @if ($satu['berakhir'])
                                    Berakhir <time datetime="{{ $satu['berakhir_iso'] }}">{{ $satu['berakhir'] }} WIB</time>.
                                @endif
                            </p>
                        @endif
                        <h2>{{ $satu['judul'] }}</h2>
                        <div class="isi">{!! $satu['isi_html'] !!}</div>
                    </li>
                @endforeach
            </ul>

            @include('publik.paginasi')
        @endif
    </div>
@endsection
