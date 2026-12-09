{{--
    Kontak publik: hanya baris yang datanya terisi operator yang
    tampil; tautan peta pencarian alamat tanpa kunci API.
--}}
@extends('publik.layout')

@php
    $namaDesa = $desa?->nama_desa ? 'Desa '.$desa->nama_desa : 'Website Desa';
    $adaKontak = $alamat_lengkap || $telepon || $email || $jam_layanan;
@endphp

@section('judul', 'Kontak '.$namaDesa)
@section('deskripsi', 'Alamat, telepon, email, dan jam layanan kantor '.$namaDesa.'.')

@push('gaya')
<style>
    .kontak-daftar {
        margin: 32px 0 0; max-width: 680px; background: #ffffff;
        border: 1px solid var(--garis); border-radius: 16px;
        box-shadow: var(--bayang-kartu); padding: 6px 26px;
    }
    .kontak-daftar .baris {
        display: grid; grid-template-columns: 180px 1fr; gap: 4px 24px;
        padding: 16px 0; border-bottom: 1px solid var(--garis);
    }
    .kontak-daftar .baris:last-child { border-bottom: 0; }
    .kontak-daftar dt { font-weight: 700; color: var(--navy); }
    .kontak-daftar dd { margin: 0; overflow-wrap: break-word; }
    .kontak-daftar a { display: inline-flex; align-items: center; min-height: 32px; }
    .kontak-peta {
        display: inline-flex; align-items: center; min-height: 48px;
        margin-top: 28px; padding: 10px 20px; border-radius: 8px;
        font-weight: 700; text-decoration: none;
        background: var(--aksen); color: #ffffff;
    }
    .kontak-peta:hover { background: var(--aksen-gelap); color: #ffffff; }
    .kontak-kosong { margin-top: 28px; }
    @media (max-width: 560px) {
        .kontak-daftar .baris { grid-template-columns: 1fr; }
    }
</style>
@endpush

@section('isi')
    <section class="wadah kepala-halaman" aria-labelledby="judul-kontak">
        <h1 id="judul-kontak">Kontak {{ $namaDesa }}</h1>
        <p class="pengantar">Hubungi kantor desa melalui alamat dan kontak berikut.</p>
    </section>

    <div class="wadah">
        @if (! $adaKontak)
            <p class="kosong kontak-kosong">Alamat dan kontak kantor desa belum diisi operator.</p>
        @else
            <dl class="kontak-daftar">
                @if ($alamat_lengkap)
                    <div class="baris">
                        <dt>Alamat kantor desa</dt>
                        <dd>{{ $alamat_lengkap }}</dd>
                    </div>
                @endif
                @if ($telepon)
                    <div class="baris">
                        <dt>Telepon</dt>
                        <dd><a href="tel:{{ $telepon_tautan }}">{{ $telepon }}</a></dd>
                    </div>
                @endif
                @if ($email)
                    <div class="baris">
                        <dt>Email</dt>
                        <dd><a href="mailto:{{ $email }}">{{ $email }}</a></dd>
                    </div>
                @endif
                @if ($jam_layanan)
                    <div class="baris">
                        <dt>Jam layanan</dt>
                        <dd>{{ $jam_layanan }}</dd>
                    </div>
                @endif
            </dl>

            @if ($tautan_peta)
                <a class="kontak-peta" href="{{ $tautan_peta }}" target="_blank" rel="noopener">Lihat lokasi di peta</a>
            @endif
        @endif
    </div>
@endsection
