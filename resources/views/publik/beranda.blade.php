{{--
    Beranda publik: sampul, sambutan, statistik gabungan, artikel
    terbaru, agenda terdekat, pengumuman aktif, galeri pilihan.
    Komposisi sengaja bervariasi (RHYTHM 2): hero dua kolom,
    sambutan serif, pita angka hijau, artikel utama besar lalu
    daftar baris, agenda dan pengumuman berdampingan, galeri
    dengan foto pertama lebih lebar. Keadaan kosong jujur di tiap
    bagian. Tautan judul artikel menuju detail per slug.
--}}
@extends('publik.layout')

@php
    $namaDesa = $desa?->nama_desa ? 'Desa '.$desa->nama_desa : 'Website Desa';
    $wilayah = collect([
        $desa?->kecamatan ? 'Kecamatan '.$desa->kecamatan : null,
        $desa?->kabupaten,
        $desa?->provinsi,
    ])->filter()->implode(', ');
    $angka = fn (int $n): string => number_format($n, 0, ',', '.');
@endphp

@section('judul', $namaDesa.($wilayah !== '' ? ', '.$wilayah : ''))
@section('deskripsi', 'Website resmi '.$namaDesa.($wilayah !== '' ? ', '.$wilayah : '').': profil desa, artikel, agenda, pengumuman, statistik, dan galeri kegiatan.')
@if ($sampul_url)
    @section('gambar_og', $sampul_url)
@endif

@push('gaya')
<style>
    .sampul { background: #ffffff; border-bottom: 1px solid var(--garis); }
    .sampul-isi {
        display: grid; grid-template-columns: 1fr 1.15fr; gap: 36px;
        align-items: center; padding-top: 40px; padding-bottom: 40px;
    }
    .sampul .wilayah-atas {
        margin: 0 0 10px; font-weight: 700; color: var(--aksen);
        text-transform: uppercase; letter-spacing: .06em; font-size: 13px;
    }
    .sampul h1 {
        margin: 0 0 14px; font-family: Georgia, "Times New Roman", serif;
        font-size: clamp(34px, 5vw, 52px); line-height: 1.12; color: var(--navy);
        letter-spacing: -.01em; overflow-wrap: break-word;
    }
    .sampul .pengantar { margin: 0 0 24px; font-size: 18px; color: var(--tinta-lembut); max-width: 46ch; }
    .sampul-aksi { display: flex; flex-wrap: wrap; gap: 12px; }
    .tombol {
        display: inline-flex; align-items: center; min-height: 48px;
        padding: 10px 20px; border-radius: 8px; font-weight: 700;
        text-decoration: none; border: 2px solid var(--aksen);
    }
    .tombol-utama { background: var(--aksen); color: #ffffff; }
    .tombol-utama:hover { background: var(--aksen-gelap); border-color: var(--aksen-gelap); color: #ffffff; }
    .tombol-kedua { background: #ffffff; color: var(--aksen-gelap); }
    .tombol-kedua:hover { background: var(--aksen-muda); color: var(--aksen-gelap); }
    .sampul figure { margin: 0; }
    .sampul figure img {
        display: block; width: 100%; height: auto; aspect-ratio: 4 / 3;
        object-fit: cover; border-radius: 14px;
    }
    .sampul-kosong {
        display: flex; flex-direction: column; justify-content: center; gap: 8px;
        aspect-ratio: 4 / 3; padding: 28px; border-radius: 14px;
        background: var(--aksen-muda); color: var(--aksen-gelap);
    }
    .sampul-kosong .nama {
        font-family: Georgia, "Times New Roman", serif;
        font-size: clamp(26px, 4vw, 38px); font-weight: 700; line-height: 1.15;
    }
    .sampul-kosong p { margin: 0; }

    .sambutan-isi { display: grid; grid-template-columns: 220px 1fr; gap: 32px; }
    .sambutan-isi h2 { margin: 0; font-size: 26px; color: var(--navy); line-height: 1.3; }
    .sambutan-teks {
        margin: 0; font-family: Georgia, "Times New Roman", serif;
        font-size: 20px; line-height: 1.65; white-space: pre-line;
    }
    .sambutan-nama { margin: 16px 0 0; font-weight: 700; color: var(--aksen-gelap); }
    .sambutan-jabatan { margin: 0; color: var(--tinta-lembut); font-size: 14px; }

    .pita-angka { margin-top: 48px; background: var(--aksen-gelap); color: #ffffff; }
    .pita-angka-isi {
        display: grid; grid-template-columns: repeat(4, 1fr); gap: 24px;
        padding-top: 32px; padding-bottom: 32px;
    }
    .angka-satu .nilai {
        display: block; font-size: clamp(30px, 4vw, 42px); font-weight: 800;
        line-height: 1.1; font-variant-numeric: tabular-nums;
    }
    .angka-satu .label { display: block; margin-top: 4px; color: #d9ead9; font-weight: 600; }
    .angka-satu .rincian { display: block; color: #d9ead9; font-size: 14px; }
    .pita-angka h2 {
        grid-column: 1 / -1; margin: 0; font-size: 26px; color: #ffffff;
    }
    .pita-angka .catatan {
        grid-column: 1 / -1; margin: 0; color: #d9ead9; font-size: 14px;
    }
    .pita-angka .catatan a { color: #ffffff; font-weight: 700; }
    /* Garis fokus global hijau gelap tidak terlihat di atas pita
       hijau gelap; di sini putih seperti footer. */
    .pita-angka a:focus-visible { outline-color: #ffffff; }

    .artikel-utama {
        display: grid; grid-template-columns: 1.2fr 1fr; gap: 28px;
        padding-bottom: 28px; border-bottom: 1px solid var(--garis);
    }
    .artikel-utama img {
        display: block; width: 100%; height: auto; aspect-ratio: 16 / 10;
        object-fit: cover; border-radius: 12px;
    }
    .artikel-utama h3 { margin: 6px 0 10px; font-size: 28px; line-height: 1.3; color: var(--navy); }
    .artikel-utama h3 a { color: inherit; text-decoration: none; }
    .artikel-utama h3 a:hover { color: var(--aksen-gelap); text-decoration: underline; }
    .artikel-utama p { margin: 0; color: var(--tinta-lembut); }
    .kategori { font-weight: 700; color: var(--aksen); font-size: 14px; }
    .artikel-baris {
        display: grid; grid-template-columns: 180px 1fr; gap: 20px;
        padding: 20px 0; border-bottom: 1px solid var(--garis);
    }
    .artikel-baris img {
        display: block; width: 100%; height: auto; aspect-ratio: 16 / 10;
        object-fit: cover; border-radius: 10px;
    }
    .artikel-baris h3 { margin: 4px 0 6px; font-size: 20px; line-height: 1.35; color: var(--navy); }
    .artikel-baris h3 a { color: inherit; text-decoration: none; }
    .artikel-baris h3 a:hover { color: var(--aksen-gelap); text-decoration: underline; }
    .artikel-baris p { margin: 0; color: var(--tinta-lembut); }
    /* Artikel tanpa foto sampul tampil teks saja selebar bacaan,
       bukan kotak kosong besar. */
    .artikel-utama.tanpa-gambar { grid-template-columns: 1fr; max-width: 760px; }
    .artikel-baris.tanpa-gambar { grid-template-columns: 1fr; }

    .dua-kolom { display: grid; grid-template-columns: 1fr 1.25fr; gap: 44px; }
    .daftar { margin: 0; padding: 0; list-style: none; }
    .daftar li { padding: 16px 0; border-bottom: 1px solid var(--garis); }
    .daftar li:first-child { padding-top: 0; }
    .daftar h3 { margin: 2px 0 6px; font-size: 19px; line-height: 1.35; color: var(--navy); }
    .daftar p { margin: 0; color: var(--tinta-lembut); }
    .daftar .lokasi { font-weight: 600; color: var(--tinta); }

    .galeri-isi {
        display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px;
    }
    .galeri-isi figure { margin: 0; }
    .galeri-isi figure:first-child { grid-column: span 2; grid-row: span 2; }
    .galeri-isi img {
        display: block; width: 100%; height: auto; aspect-ratio: 4 / 3;
        object-fit: cover; border-radius: 10px;
    }
    .galeri-isi figcaption {
        margin-top: 8px; font-size: 14px; color: var(--tinta-lembut);
    }

    @media (max-width: 820px) {
        .sampul-isi { grid-template-columns: 1fr; gap: 24px; padding-top: 28px; padding-bottom: 28px; }
        .sambutan-isi { grid-template-columns: 1fr; gap: 14px; }
        .pita-angka-isi { grid-template-columns: repeat(2, 1fr); }
        .artikel-utama { grid-template-columns: 1fr; }
        .artikel-baris { grid-template-columns: 120px 1fr; gap: 14px; }
        .dua-kolom { grid-template-columns: 1fr; gap: 8px; }
        .galeri-isi { grid-template-columns: repeat(2, 1fr); }
    }
    @media (max-width: 420px) {
        .artikel-baris { grid-template-columns: 1fr; }
        .galeri-isi { grid-template-columns: 1fr; }
        .galeri-isi figure:first-child { grid-column: auto; grid-row: auto; }
    }
</style>
@endpush

@section('isi')
    <section class="sampul" aria-labelledby="judul-beranda">
        <div class="wadah sampul-isi">
            <div>
                @if ($wilayah !== '')
                    <p class="wilayah-atas">{{ $wilayah }}</p>
                @endif
                <h1 id="judul-beranda">Selamat datang di {{ $namaDesa }}</h1>
                <p class="pengantar">
                    Website resmi pemerintah desa: profil, artikel kegiatan,
                    agenda, pengumuman, statistik, dan galeri foto desa.
                </p>
                <div class="sampul-aksi">
                    <a class="tombol tombol-utama" href="#pengumuman">Lihat pengumuman</a>
                    <a class="tombol tombol-kedua" href="{{ route('publik.profil') }}">Profil desa</a>
                </div>
            </div>
            <figure>
                @if ($sampul_url)
                    <img src="{{ $sampul_url }}" alt="Foto sampul {{ $namaDesa }}"
                        width="1200" height="900" fetchpriority="high">
                @else
                    <div class="sampul-kosong">
                        <span class="nama">{{ $namaDesa }}</span>
                        <p>Foto sampul beranda belum diunggah operator.</p>
                    </div>
                @endif
            </figure>
        </div>
    </section>

    <section class="bagian" aria-labelledby="judul-sambutan">
        <div class="wadah sambutan-isi">
            <h2 id="judul-sambutan">Sambutan Kepala Desa</h2>
            <div>
                @if ($desa?->sambutan_kepala_desa)
                    <p class="sambutan-teks">{{ $desa->sambutan_kepala_desa }}</p>
                    @if ($desa->nama_kepala_desa)
                        <p class="sambutan-nama">{{ $desa->nama_kepala_desa }}</p>
                        <p class="sambutan-jabatan">Kepala {{ $namaDesa }}</p>
                    @endif
                @else
                    <p class="kosong">Sambutan kepala desa belum diisi operator.</p>
                @endif
            </div>
        </div>
    </section>

    <section class="pita-angka" aria-labelledby="judul-statistik">
        <div class="wadah pita-angka-isi">
            <h2 id="judul-statistik">Statistik Ringkas</h2>
            <div class="angka-satu">
                <span class="nilai">{{ $angka($statistik['total_penduduk']) }}</span>
                <span class="label">Total penduduk</span>
                <span class="rincian">Laki-laki {{ $angka($statistik['laki_laki']) }}, perempuan {{ $angka($statistik['perempuan']) }}</span>
            </div>
            <div class="angka-satu">
                <span class="nilai">{{ $angka($statistik['total_keluarga']) }}</span>
                <span class="label">Keluarga</span>
            </div>
            <div class="angka-satu">
                <span class="nilai">{{ $angka($statistik['jumlah_dusun']) }}</span>
                <span class="label">Dusun</span>
            </div>
            <div class="angka-satu">
                <span class="nilai">{{ $angka($statistik['jumlah_rw']) }} / {{ $angka($statistik['jumlah_rt']) }}</span>
                <span class="label">RW / RT</span>
            </div>
            @if ($statistik['total_penduduk'] === 0)
                <p class="catatan">Data kependudukan belum diisi operator, angka di atas masih nol.</p>
            @else
                <p class="catatan">Angka gabungan penduduk aktif. Rincian per dusun dan kelompok umur ada di halaman <a href="{{ route('publik.statistik') }}">Statistik</a>.</p>
            @endif
        </div>
    </section>

    <section class="bagian" aria-labelledby="judul-artikel">
        <div class="wadah">
            <div class="kepala-bagian">
                <h2 id="judul-artikel">Artikel Terbaru</h2>
                <a class="tautan-semua" href="{{ route('publik.artikel') }}">Semua artikel</a>
            </div>
            @if ($artikel === [])
                <p class="kosong">Belum ada artikel terbit. Artikel kegiatan desa akan tampil di sini setelah diterbitkan operator.</p>
            @else
                @foreach ($artikel as $satu)
                    @if ($loop->first)
                        <article class="artikel-utama @if (! $satu['foto_url']) tanpa-gambar @endif">
                            @if ($satu['foto_url'])
                                <img src="{{ $satu['foto_url'] }}" alt=""
                                    width="960" height="600" loading="lazy">
                            @endif
                            <div>
                                @if ($satu['kategori'])
                                    <span class="kategori">{{ $satu['kategori'] }}</span>
                                @endif
                                <h3><a href="{{ route('publik.artikel.detail', $satu['slug']) }}">{{ $satu['judul'] }}</a></h3>
                                <p class="waktu">
                                    <time datetime="{{ $satu['terbit_iso'] }}">{{ $satu['terbit'] }} WIB</time>
                                </p>
                                <p>{{ $satu['ringkasan'] }}</p>
                            </div>
                        </article>
                    @else
                        <article class="artikel-baris @if (! $satu['foto_url']) tanpa-gambar @endif">
                            @if ($satu['foto_url'])
                                <img src="{{ $satu['foto_url'] }}" alt=""
                                    width="480" height="300" loading="lazy">
                            @endif
                            <div>
                                @if ($satu['kategori'])
                                    <span class="kategori">{{ $satu['kategori'] }}</span>
                                @endif
                                <h3><a href="{{ route('publik.artikel.detail', $satu['slug']) }}">{{ $satu['judul'] }}</a></h3>
                                <p class="waktu">
                                    <time datetime="{{ $satu['terbit_iso'] }}">{{ $satu['terbit'] }} WIB</time>
                                </p>
                                <p>{{ $satu['ringkasan'] }}</p>
                            </div>
                        </article>
                    @endif
                @endforeach
            @endif
        </div>
    </section>

    <div class="wadah dua-kolom">
        <section class="bagian" aria-labelledby="judul-agenda">
            <div class="kepala-bagian">
                <h2 id="judul-agenda">Agenda Terdekat</h2>
                <a class="tautan-semua" href="{{ route('publik.agenda') }}">Semua agenda</a>
            </div>
            @if ($agenda === [])
                <p class="kosong">Belum ada agenda mendatang.</p>
            @else
                <ul class="daftar">
                    @foreach ($agenda as $satu)
                        <li>
                            <p class="waktu">
                                <time datetime="{{ $satu['mulai_iso'] }}">{{ $satu['mulai'] }} WIB</time>
                                @if ($satu['selesai'])
                                    sampai {{ $satu['selesai'] }} WIB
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

        <section class="bagian" id="pengumuman" aria-labelledby="judul-pengumuman">
            <div class="kepala-bagian">
                <h2 id="judul-pengumuman">Pengumuman Aktif</h2>
                <a class="tautan-semua" href="{{ route('publik.pengumuman') }}">Semua pengumuman</a>
            </div>
            @if ($pengumuman === [])
                <p class="kosong">Belum ada pengumuman aktif.</p>
            @else
                <ul class="daftar">
                    @foreach ($pengumuman as $satu)
                        <li>
                            @if ($satu['mulai'] || $satu['berakhir'])
                                <p class="waktu">
                                    @if ($satu['mulai']) Berlaku mulai {{ $satu['mulai'] }} WIB. @endif
                                    @if ($satu['berakhir']) Berakhir {{ $satu['berakhir'] }} WIB. @endif
                                </p>
                            @endif
                            <h3>{{ $satu['judul'] }}</h3>
                            <p>{{ $satu['isi'] }}</p>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    <section class="bagian" aria-labelledby="judul-galeri">
        <div class="wadah">
            <div class="kepala-bagian">
                <h2 id="judul-galeri">Galeri Pilihan</h2>
                <a class="tautan-semua" href="{{ route('publik.galeri') }}">Semua foto</a>
            </div>
            @if ($galeri === [])
                <p class="kosong">Belum ada foto galeri. Foto kegiatan desa akan tampil di sini setelah diunggah operator.</p>
            @else
                <div class="galeri-isi">
                    @foreach ($galeri as $satu)
                        <figure>
                            {{-- Alt kosong bila keterangan ada: keterangan
                                 sudah tampil sebagai figcaption. --}}
                            <img src="{{ $satu['foto_url'] }}"
                                alt="{{ $satu['keterangan'] ? '' : 'Foto kegiatan desa' }}"
                                width="800" height="600" loading="lazy">
                            @if ($satu['keterangan'])
                                <figcaption>{{ $satu['keterangan'] }}</figcaption>
                            @endif
                        </figure>
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@endsection
