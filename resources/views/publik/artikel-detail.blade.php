{{--
    Detail artikel publik per slug: kolom utama artikel dan sidebar
    kanan (artikel terbaru berthumbnail bulat, daftar kategori),
    lalu Artikel Lainnya grid kartu di bawah. Di HP sidebar turun
    ke bawah artikel. Isi dirender IsiArtikel: teks operator
    di-escape dulu, baru penanda **tebal** dan *miring* menjadi
    markup, jadi {!! !!} di sini aman.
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
    .detail-kisi {
        display: grid; grid-template-columns: minmax(0, 1fr) 320px;
        gap: 44px; align-items: start;
    }
    .artikel-detail { min-width: 0; }
    .artikel-detail .kategori { font-weight: 700; color: var(--aksen); font-size: 14px; margin: 0; }
    .artikel-detail .kategori a { text-decoration: none; }
    .artikel-detail .kategori a:hover { text-decoration: underline; }
    .artikel-detail h1 {
        margin: 8px 0 12px; font-family: Georgia, "Times New Roman", serif;
        font-size: clamp(30px, 4vw, 42px); line-height: 1.18;
        color: var(--navy); letter-spacing: -.01em; overflow-wrap: break-word;
    }
    .meta-artikel {
        display: flex; flex-wrap: wrap; gap: 4px 14px;
        color: var(--tinta-lembut); font-size: 14px; margin: 0 0 18px;
    }
    .meta-artikel .penulis { font-weight: 700; color: var(--tinta); }
    .artikel-detail .ringkasan {
        margin: 0 0 20px; font-size: 19px; line-height: 1.6;
        color: var(--tinta-lembut);
    }
    .artikel-detail figure { margin: 24px 0; }
    .artikel-detail figure img {
        display: block; width: 100%; height: auto; aspect-ratio: 16 / 9;
        object-fit: cover; border-radius: 12px; box-shadow: var(--bayang-kartu);
    }
    .isi-artikel { font-size: 17px; line-height: 1.75; }
    .isi-artikel p { margin: 0 0 18px; overflow-wrap: break-word; }
    .isi-artikel p:last-child { margin-bottom: 0; }
    /* Strip penulis tipis: garis atas pemisah isi, avatar inisial
       sewarna aksen halaman, tanpa kotak bio besar. */
    .penulis-artikel {
        display: flex; align-items: center; gap: 14px;
        margin-top: 36px; padding-top: 20px;
        border-top: 1px solid var(--garis);
    }
    .penulis-artikel .avatar-penulis {
        flex: 0 0 auto; width: 48px; height: 48px; border-radius: 50%;
        display: flex; align-items: center; justify-content: center;
        background: var(--aksen-muda); color: var(--aksen-gelap);
        font-family: Georgia, "Times New Roman", serif;
        font-size: 20px; font-weight: 700;
    }
    .penulis-artikel .isi-penulis { min-width: 0; }
    .penulis-artikel .label-penulis {
        margin: 0; font-size: 12.5px; color: var(--tinta-lembut);
    }
    .penulis-artikel .nama-penulis {
        margin: 1px 0; font-weight: 700; color: var(--navy);
        overflow-wrap: break-word;
    }
    .penulis-artikel .jabatan-penulis {
        margin: 0; font-size: 14px; color: var(--tinta-lembut);
        overflow-wrap: break-word;
    }
    .kembali-artikel { margin-top: 20px; font-weight: 700; }
    .kembali-artikel a {
        display: inline-flex; align-items: center; min-height: 44px;
    }

    .samping-artikel { display: grid; gap: 28px; }
    .samping-kotak {
        background: #ffffff; border: 1px solid var(--garis);
        border-radius: 12px; box-shadow: var(--bayang-kartu);
        padding: 20px;
    }
    .samping-kotak h2 {
        margin: 0 0 14px; font-size: 18px; color: var(--navy);
        padding-bottom: 10px; border-bottom: 1px solid var(--garis);
    }
    .samping-daftar { margin: 0; padding: 0; list-style: none; display: grid; gap: 16px; }
    .samping-satu { display: grid; grid-template-columns: 56px 1fr; gap: 14px; align-items: center; }
    .samping-satu img, .samping-satu .tanpa-foto {
        width: 56px; height: 56px; border-radius: 50%; object-fit: cover;
        display: flex; align-items: center; justify-content: center;
        background: var(--aksen-muda); color: var(--aksen-gelap);
        font-family: Georgia, "Times New Roman", serif; font-weight: 700;
    }
    .samping-satu h3 { margin: 0; font-size: 15.5px; line-height: 1.4; color: var(--navy); }
    .samping-satu h3 a { color: inherit; text-decoration: none; }
    .samping-satu h3 a:hover { color: var(--aksen-gelap); text-decoration: underline; }
    .samping-satu .waktu { margin-top: 2px; font-size: 12.5px; }
    .kategori-daftar { margin: 0; padding: 0; list-style: none; }
    .kategori-daftar li { border-bottom: 1px solid var(--garis); }
    .kategori-daftar li:last-child { border-bottom: 0; }
    .kategori-daftar a {
        display: flex; justify-content: space-between; gap: 16px;
        align-items: center; min-height: 44px; padding: 6px 2px;
        color: var(--tinta); font-weight: 600; text-decoration: none;
    }
    .kategori-daftar a:hover { color: var(--aksen-gelap); }

    .artikel-lain-kisi {
        display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px;
        margin: 0; padding: 0; list-style: none;
    }
    .artikel-lain-kisi li {
        background: #ffffff; border: 1px solid var(--garis);
        border-radius: 12px; box-shadow: var(--bayang-kartu);
        overflow: hidden;
    }
    .artikel-lain-kisi img {
        display: block; width: 100%; height: auto; aspect-ratio: 16 / 10;
        object-fit: cover;
    }
    .artikel-lain-isi { padding: 16px 18px 18px; }
    .artikel-lain-kisi h3 { margin: 4px 0 6px; font-size: 18px; line-height: 1.35; color: var(--navy); }
    .artikel-lain-kisi h3 a { color: inherit; text-decoration: none; }
    .artikel-lain-kisi h3 a:hover { color: var(--aksen-gelap); text-decoration: underline; }
    .artikel-lain-kisi p { margin: 0; color: var(--tinta-lembut); font-size: 15px; }

    @media (max-width: 900px) {
        .detail-kisi { grid-template-columns: 1fr; gap: 36px; }
        .artikel-lain-kisi { grid-template-columns: 1fr; }
    }
</style>
@endpush

@section('isi')
    <div class="wadah kepala-halaman detail-kisi">
        <article class="artikel-detail" aria-labelledby="judul-artikel">
            @if ($artikel['kategori'])
                <p class="kategori">
                    <a href="{{ route('publik.artikel', ['kategori' => $artikel['kategori_slug']]) }}">{{ $artikel['kategori'] }}</a>
                </p>
            @endif
            <h1 id="judul-artikel">{{ $artikel['judul'] }}</h1>
            <p class="meta-artikel">
                <span class="penulis">{{ $artikel['penulis_nama'] ?? 'Pemerintah '.$namaDesa }}</span>
                <span>
                    <time datetime="{{ $artikel['terbit_iso'] }}">{{ $artikel['terbit'] }} WIB</time>
                </span>
                <span>{{ $artikel['menit_baca'] }} menit baca</span>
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
            @php
                $namaPenulis = $artikel['penulis_nama'] ?? 'Pemerintah '.$namaDesa;
                $barisPenulis = $artikel['penulis_nama'] === null
                    ? 'Portal resmi desa'
                    : ($artikel['penulis_jabatan']
                        ? $artikel['penulis_jabatan'].' · Pemerintah '.$namaDesa
                        : 'Pemerintah '.$namaDesa);
            @endphp
            <div class="penulis-artikel">
                <span class="avatar-penulis" aria-hidden="true">{{ mb_strtoupper(mb_substr($namaPenulis, 0, 1)) }}</span>
                <div class="isi-penulis">
                    <p class="label-penulis">Ditulis oleh</p>
                    <p class="nama-penulis">{{ $namaPenulis }}</p>
                    <p class="jabatan-penulis">{{ $barisPenulis }}</p>
                </div>
            </div>
            <p class="kembali-artikel">
                <a href="{{ route('publik.artikel') }}">&larr; Kembali ke daftar artikel</a>
            </p>
        </article>

        <aside class="samping-artikel" aria-label="Artikel terbaru dan kategori">
            @if ($artikel_terbaru !== [])
                <section class="samping-kotak" aria-labelledby="judul-terbaru">
                    <h2 id="judul-terbaru">Artikel Terbaru</h2>
                    <ul class="samping-daftar">
                        @foreach ($artikel_terbaru as $satu)
                            <li class="samping-satu">
                                @if ($satu['foto_url'])
                                    <img src="{{ $satu['foto_url'] }}" alt="" width="56" height="56" loading="lazy">
                                @else
                                    <span class="tanpa-foto" aria-hidden="true">{{ mb_strtoupper(mb_substr($satu['judul'], 0, 1)) }}</span>
                                @endif
                                <div>
                                    <h3><a href="{{ route('publik.artikel.detail', $satu['slug']) }}">{{ $satu['judul'] }}</a></h3>
                                    <p class="waktu">
                                        <time datetime="{{ $satu['terbit_iso'] }}">{{ $satu['terbit'] }} WIB</time>
                                    </p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($daftar_kategori !== [])
                <section class="samping-kotak" aria-labelledby="judul-kategori">
                    <h2 id="judul-kategori">Kategori</h2>
                    <ul class="kategori-daftar">
                        @foreach ($daftar_kategori as $kategori)
                            <li>
                                <a href="{{ route('publik.artikel', ['kategori' => $kategori['slug']]) }}">
                                    <span>{{ $kategori['nama'] }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </aside>
    </div>

    @if ($artikel_lain !== [])
        <section class="bagian" aria-labelledby="judul-artikel-lain">
            <div class="wadah">
                <div class="kepala-bagian">
                    <h2 id="judul-artikel-lain">Artikel Lainnya</h2>
                </div>
                <ul class="artikel-lain-kisi">
                    @foreach ($artikel_lain as $satu)
                        <li>
                            @if ($satu['foto_url'])
                                <img src="{{ $satu['foto_url'] }}" alt="" width="640" height="400" loading="lazy">
                            @endif
                            <div class="artikel-lain-isi">
                                <p class="waktu">
                                    <time datetime="{{ $satu['terbit_iso'] }}">{{ $satu['terbit'] }} WIB</time>
                                </p>
                                <h3><a href="{{ route('publik.artikel.detail', $satu['slug']) }}">{{ $satu['judul'] }}</a></h3>
                                <p>{{ $satu['ringkasan'] }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif
@endsection
