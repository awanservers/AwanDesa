{{--
    Agenda publik: mendatang/berlangsung lebih dulu, lampau di
    bawahnya dengan pagination. Daftar baris bergaris pemisah,
    bukan kartu seragam; hierarki dari judul bagian dan ukuran
    judul agenda.
--}}
@extends('publik.layout')

@php
    $namaDesa = $desa?->nama_desa ? 'Desa '.$desa->nama_desa : 'Website Desa';
@endphp

@section('judul', 'Agenda '.$namaDesa)
@section('deskripsi', 'Agenda kegiatan mendatang dan lampau '.$namaDesa.'.')

@push('gaya')
<style>
    .agenda-daftar { margin: 0; padding: 0; list-style: none; display: grid; gap: 12px; }
    .agenda-daftar li {
        background: #ffffff; border: 1px solid var(--garis);
        border-left: 5px solid var(--aksen); border-radius: 14px;
        box-shadow: var(--bayang-kartu); padding: 16px 18px;
    }
    .agenda-lampau li { border-left-color: var(--garis); }
    .agenda-daftar h3 {
        margin: 4px 0 6px; font-size: 20px; line-height: 1.3;
        color: var(--navy); overflow-wrap: break-word;
    }
    .agenda-daftar p { margin: 0 0 4px; max-width: 68ch; }
    .agenda-daftar .lokasi { color: var(--tinta-lembut); font-size: 14px; }
    .agenda-lampau h3 { font-size: 17px; color: var(--tinta); }
</style>
@endpush

@section('isi')
    <section class="wadah kepala-halaman" aria-labelledby="judul-agenda">
        <h1 id="judul-agenda">Agenda {{ $namaDesa }}</h1>
        <p class="pengantar">Kegiatan desa yang akan datang dan yang sudah terlaksana. Semua waktu dalam WIB.</p>
    </section>

    <section class="wadah bagian" aria-labelledby="judul-mendatang">
        <div class="kepala-bagian">
            <h2 id="judul-mendatang">Agenda Mendatang</h2>
        </div>
        @if ($mendatang === [])
            <p class="kosong">Belum ada agenda mendatang. Agenda kegiatan desa akan tampil di sini setelah dijadwalkan operator.</p>
        @else
            <ul class="agenda-daftar">
                @foreach ($mendatang as $satu)
                    <li>
                        <p class="waktu">
                            <time datetime="{{ $satu['mulai_iso'] }}">{{ $satu['mulai'] }} WIB</time>
                            @if ($satu['selesai'])
                                sampai <time datetime="{{ $satu['selesai_iso'] }}">{{ $satu['selesai'] }} WIB</time>
                            @endif
                        </p>
                        <h3>{{ $satu['judul'] }}</h3>
                        @if ($satu['lokasi'])
                            <p class="lokasi">{{ $satu['lokasi'] }}</p>
                        @endif
                        @if ($satu['keterangan'])
                            <p>{{ $satu['keterangan'] }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="wadah bagian" aria-labelledby="judul-lampau">
        <div class="kepala-bagian">
            <h2 id="judul-lampau">Agenda Lampau</h2>
        </div>
        @if ($lampau === [])
            <p class="kosong">Belum ada agenda lampau.</p>
        @else
            <ul class="agenda-daftar agenda-lampau">
                @foreach ($lampau as $satu)
                    <li>
                        <p class="waktu">
                            <time datetime="{{ $satu['mulai_iso'] }}">{{ $satu['mulai'] }} WIB</time>
                            @if ($satu['selesai'])
                                sampai <time datetime="{{ $satu['selesai_iso'] }}">{{ $satu['selesai'] }} WIB</time>
                            @endif
                        </p>
                        <h3>{{ $satu['judul'] }}</h3>
                        @if ($satu['lokasi'])
                            <p class="lokasi">{{ $satu['lokasi'] }}</p>
                        @endif
                        @if ($satu['keterangan'])
                            <p>{{ $satu['keterangan'] }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>

            @include('publik.paginasi')
        @endif
    </section>
@endsection
