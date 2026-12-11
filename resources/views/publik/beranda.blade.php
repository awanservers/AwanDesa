{{--
    Beranda publik: sampul, sambutan, statistik gabungan, artikel
    terbaru, agenda terdekat, pengumuman aktif, galeri pilihan.
    Komposisi sengaja bervariasi (RHYTHM 2): hero dua kolom,
    sambutan serif, kartu angka ringkas, artikel utama besar lalu
    daftar baris, agenda dan pengumuman berdampingan, galeri
    grid seragam. Keadaan kosong jujur di tiap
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
    /* Hero sampul penuh: foto memenuhi latar, teks di atasnya,
       header floating melayang di atas hero (margin negatif
       sebesar tinggi header). Tanpa foto: latar hijau desa
       polos hijau desa, tinggi lebih ringkas, bukan
       kotak placeholder raksasa pucat. */
    .sampul {
        position: relative; overflow: hidden; isolation: isolate;
        margin-top: calc(-1 * var(--tinggi-kepala));
        background: var(--aksen-gelap); color: #ffffff;
    }
    .sampul-foto {
        position: absolute; inset: 0; width: 100%; height: 100%;
        object-fit: cover; z-index: -2;
    }
    .sampul::after {
        content: ""; position: absolute; inset: 0; z-index: -1;
        background: linear-gradient(100deg, rgba(10, 38, 22, .88) 0%, rgba(10, 38, 22, .62) 52%, rgba(10, 38, 22, .18) 100%);
    }
    .sampul.tanpa-foto::after { background: var(--aksen-gelap); }
    .sampul-isi {
        display: flex; flex-direction: column; justify-content: flex-end;
        min-height: clamp(430px, 62vh, 580px);
        padding-top: calc(var(--tinggi-kepala) + 48px); padding-bottom: 52px;
    }
    .sampul.tanpa-foto .sampul-isi { min-height: clamp(360px, 48vh, 460px); }
    .sampul .wilayah-atas {
        margin: 0 0 14px; font-weight: 700; color: #cdeeda;
        text-transform: uppercase; letter-spacing: .07em; font-size: 13px;
    }
    .sampul h1 {
        margin: 0 0 14px; font-family: Georgia, "Times New Roman", serif;
        font-size: clamp(36px, 5.5vw, 58px); line-height: 1.1; color: #ffffff;
        letter-spacing: -.01em; overflow-wrap: break-word; max-width: 19ch;
        text-shadow: 0 2px 18px rgba(0,0,0,.35);
    }
    .sampul .pengantar {
        margin: 0 0 26px; font-size: 18px; color: #eef6ef; max-width: 52ch;
        text-shadow: 0 1px 10px rgba(0,0,0,.4);
    }
    .sampul-aksi { display: flex; flex-wrap: wrap; gap: 12px; }
    .tombol {
        display: inline-flex; align-items: center; min-height: 50px;
        padding: 11px 22px; border-radius: 10px; font-weight: 700;
        text-decoration: none; border: 2px solid transparent;
    }
    .tombol-utama { background: #ffffff; color: var(--aksen-gelap); }
    .tombol-utama:hover { background: var(--aksen-muda); color: var(--aksen-gelap); }
    .tombol-kedua { background: rgba(255,255,255,.12); color: #ffffff; border-color: rgba(255,255,255,.65); }
    .tombol-kedua:hover { background: rgba(255,255,255,.22); color: #ffffff; }
    .sampul a:focus-visible { outline-color: #ffffff; }

    .sambutan-kartu {
        background: #ffffff; border: 1px solid var(--garis);
        border-radius: 18px; box-shadow: var(--bayang-kartu);
        padding: 30px 34px; position: relative; overflow: hidden;
    }
    .sambutan-isi { display: grid; grid-template-columns: 220px 1fr; gap: 32px; position: relative; }
    .sambutan-isi h2 { margin: 0; font-size: 25px; color: var(--navy); line-height: 1.3; }
    .sambutan-teks {
        margin: 0; font-family: Georgia, "Times New Roman", serif;
        font-size: 20px; line-height: 1.65; white-space: pre-line;
    }
    .sambutan-nama { margin: 16px 0 0; font-weight: 700; color: var(--aksen-gelap); }
    .sambutan-jabatan { margin: 0; color: var(--tinta-lembut); font-size: 14px; }

    /* Statistik ringkas: kartu angka putih kecil menyatu halaman
       terang, bukan blok warna penuh selebar layar. */
    .statistik-kisi {
        display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px;
    }
    .angka-satu {
        background: #ffffff; border: 1px solid var(--garis);
        border-radius: 12px; box-shadow: var(--bayang-kartu);
        padding: 20px 22px;
    }
    .angka-satu .nilai {
        display: block; font-size: clamp(28px, 3.5vw, 38px); font-weight: 800;
        line-height: 1.1; color: var(--aksen-gelap);
        font-variant-numeric: tabular-nums;
    }
    .angka-satu .label {
        display: block; margin-top: 6px; color: var(--navy); font-weight: 700;
    }
    .angka-satu .rincian {
        display: block; margin-top: 2px; color: var(--tinta-lembut); font-size: 14px;
    }
    .statistik-catatan {
        margin: 14px 0 0; color: var(--tinta-lembut); font-size: 14px;
    }
    .statistik-catatan a { font-weight: 700; }

    .artikel-utama {
        display: grid; grid-template-columns: 1.2fr 1fr; gap: 36px;
        background: #ffffff; border: 1px solid var(--garis);
        border-radius: 18px; box-shadow: var(--bayang-kartu);
        padding: 28px; margin-bottom: 20px; align-items: center;
    }
    .artikel-utama img {
        display: block; width: 100%; height: auto; aspect-ratio: 16 / 10;
        object-fit: cover; border-radius: 12px;
    }
    .artikel-utama h3 { margin: 8px 0 10px; font-size: 28px; line-height: 1.32; color: var(--navy); }
    .artikel-utama h3 a { color: inherit; text-decoration: none; }
    .artikel-utama h3 a:hover { color: var(--aksen-gelap); text-decoration: underline; }
    .artikel-utama p { margin: 0; color: var(--tinta-lembut); line-height: 1.65; }
    .artikel-utama .waktu { margin-bottom: 10px; }
    /* Kategori kecil di atas judul, hierarki dari ukuran dan
       jarak, bukan pill atau garis aksen. */
    .kategori {
        font-weight: 700; color: var(--aksen); font-size: 12.5px;
        text-transform: uppercase; letter-spacing: .06em;
    }
    .artikel-baris {
        display: grid; grid-template-columns: 200px 1fr; gap: 26px;
        background: #ffffff; border: 1px solid var(--garis);
        border-radius: 16px; box-shadow: var(--bayang-kartu);
        padding: 22px 24px; margin-bottom: 16px; align-items: center;
    }
    .artikel-baris img {
        display: block; width: 100%; height: auto; aspect-ratio: 16 / 10;
        object-fit: cover; border-radius: 10px;
    }
    .artikel-baris h3 { margin: 6px 0 8px; font-size: 20px; line-height: 1.38; color: var(--navy); }
    .artikel-baris h3 a { color: inherit; text-decoration: none; }
    .artikel-baris h3 a:hover { color: var(--aksen-gelap); text-decoration: underline; }
    .artikel-baris p { margin: 0; color: var(--tinta-lembut); line-height: 1.65; }
    .artikel-baris .waktu { margin-bottom: 8px; }
    /* Artikel tanpa foto sampul tampil teks saja selebar bacaan,
       bukan kotak kosong besar. */
    .artikel-utama.tanpa-gambar { grid-template-columns: 1fr; }
    .artikel-baris.tanpa-gambar { grid-template-columns: 1fr; }

    .dua-kolom { display: grid; grid-template-columns: 1fr 1.25fr; gap: 44px; }
    /* Agenda/pengumuman berlencana tanggal (v0.3.5): daftar bersih
       satu kartu, baris dipisah garis halus, lencana tanggal
       kecil hijau muda di kiri. Bukan kartu-kartu bertumpuk. */
    .daftar {
        margin: 0; padding: 6px 20px; list-style: none;
        background: #ffffff; border: 1px solid var(--garis);
        border-radius: 16px; box-shadow: var(--bayang-kartu);
    }
    .daftar li {
        display: grid; grid-template-columns: 54px 1fr; gap: 16px;
        padding: 16px 0; align-items: start;
    }
    .daftar li + li { border-top: 1px solid var(--garis); }
    .lencana-tanggal {
        display: flex; flex-direction: column; align-items: center;
        justify-content: center; width: 54px; min-height: 58px;
        padding: 7px 2px 6px; border-radius: 12px;
        background: var(--aksen-muda); color: var(--aksen-gelap);
        line-height: 1.1; text-align: center;
    }
    .lencana-angka { font-size: 21px; font-weight: 800; font-variant-numeric: tabular-nums; }
    .lencana-bulan {
        font-size: 11.5px; font-weight: 700;
        text-transform: uppercase; letter-spacing: .07em;
    }
    .lencana-ikon svg {
        width: 24px; height: 24px; fill: none; stroke: currentColor;
        stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round;
    }
    .daftar h3 { margin: 1px 0 5px; font-size: 18px; line-height: 1.38; color: var(--navy); }
    .daftar p { margin: 0; color: var(--tinta-lembut); line-height: 1.6; }
    .daftar .waktu { margin-bottom: 5px; }
    .daftar .lokasi { font-weight: 600; color: var(--tinta); }

    /* Blok ajakan layanan sebelum footer: hijau desa gelap
       membulat di dalam wadah, teks kiri, jam layanan dan tombol
       kontak kanan. Ringkas, bukan blok raksasa. */
    .ajakan-layanan {
        margin-top: 52px; background: #123f27; color: #e6f0e8;
        border-radius: 20px; padding: 34px 38px;
        display: grid; grid-template-columns: 1.5fr 1fr; gap: 24px 44px;
        align-items: center;
    }
    .ajakan-layanan h2 {
        margin: 0 0 10px; color: #ffffff; font-size: 27px;
        line-height: 1.25; letter-spacing: -.01em;
    }
    .ajakan-layanan p { margin: 0; line-height: 1.65; max-width: 52ch; }
    .ajakan-aksi { display: grid; gap: 14px; justify-items: end; text-align: right; }
    .ajakan-jam { margin: 0; font-size: 15px; }
    .ajakan-jam strong { color: #ffffff; display: block; font-size: 16px; }
    .ajakan-layanan .tombol-utama { min-height: 48px; }
    .ajakan-layanan a:focus-visible { outline-color: #ffffff; }

    @media (max-width: 820px) {
        .sampul-isi { padding-bottom: 38px; }
        .sambutan-kartu { padding: 24px 22px; }
        .sambutan-isi { grid-template-columns: 1fr; gap: 14px; }
        .statistik-kisi { grid-template-columns: repeat(2, 1fr); }
        .artikel-utama { grid-template-columns: 1fr; }
        .artikel-baris { grid-template-columns: 120px 1fr; gap: 18px; padding: 18px; }
        .dua-kolom { grid-template-columns: 1fr; gap: 8px; }
        .ajakan-layanan { grid-template-columns: 1fr; padding: 28px 24px; }
        .ajakan-aksi { justify-items: start; text-align: left; }
    }
    @media (max-width: 420px) {
        .artikel-baris { grid-template-columns: 1fr; }
    }
</style>
@endpush

@section('isi')
    <section class="sampul{{ $sampul_url ? '' : ' tanpa-foto' }}" aria-labelledby="judul-beranda">
        @if ($sampul_url)
            <img class="sampul-foto" src="{{ $sampul_url }}" alt=""
                width="1600" height="1000" fetchpriority="high">
        @endif
        <div class="wadah sampul-isi">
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
    </section>

    {{-- Sambutan kepala masa jabatan lewat disembunyikan utuh,
         bukan ditampilkan sebagai "belum diisi". --}}
    @unless ($sambutan_kepala_disembunyikan ?? false)
    <section class="bagian" aria-labelledby="judul-sambutan">
        <div class="wadah">
          <div class="@if ($desa?->sambutan_kepala_desa) sambutan-kartu @endif">
            <div class="sambutan-isi">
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
          </div>
        </div>
    </section>
    @endunless

    <section class="bagian" aria-labelledby="judul-statistik">
        <div class="wadah">
            <div class="kepala-bagian">
                <h2 id="judul-statistik">Statistik Ringkas</h2>
                <a class="tautan-semua" href="{{ route('publik.statistik') }}">Statistik lengkap</a>
            </div>
            <div class="statistik-kisi">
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
            </div>
            @if ($statistik['total_penduduk'] === 0)
                <p class="statistik-catatan">Data kependudukan belum diisi operator, angka di atas masih nol.</p>
            @else
                <p class="statistik-catatan">Angka gabungan penduduk aktif. Rincian per dusun dan kelompok umur ada di halaman <a href="{{ route('publik.statistik') }}">Statistik</a>.</p>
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
                            <span class="lencana-tanggal" aria-hidden="true">
                                <span class="lencana-angka">{{ $satu['lencana']['angka'] }}</span>
                                <span class="lencana-bulan">{{ $satu['lencana']['bulan'] }}</span>
                            </span>
                            <div>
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
                            </div>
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
                            @if ($satu['lencana'])
                                <span class="lencana-tanggal" aria-hidden="true">
                                    <span class="lencana-angka">{{ $satu['lencana']['angka'] }}</span>
                                    <span class="lencana-bulan">{{ $satu['lencana']['bulan'] }}</span>
                                </span>
                            @else
                                <span class="lencana-tanggal lencana-ikon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24"><path d="M4 11v3l11 5V6L4 11z"/><path d="M7 14.5V19a2 2 0 0 0 4 0v-3"/></svg>
                                </span>
                            @endif
                            <div>
                                @if ($satu['mulai'] || $satu['berakhir'])
                                    <p class="waktu">
                                        @if ($satu['mulai']) Berlaku mulai {{ $satu['mulai'] }} WIB. @endif
                                        @if ($satu['berakhir']) Berakhir {{ $satu['berakhir'] }} WIB. @endif
                                    </p>
                                @endif
                                <h3>{{ $satu['judul'] }}</h3>
                                <p>{{ $satu['isi'] }}</p>
                            </div>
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
            @endif
        </div>
    </section>

    <section class="wadah" aria-labelledby="judul-ajakan-layanan">
        <div class="ajakan-layanan">
            <div>
                <h2 id="judul-ajakan-layanan">Butuh layanan administrasi desa?</h2>
                <p>
                    Surat keterangan, kependudukan, dan layanan warga lainnya
                    dilayani di balai desa. Datang langsung atau hubungi kami
                    dulu agar berkas yang perlu dibawa jelas.
                </p>
            </div>
            <div class="ajakan-aksi">
                @if ($desa?->jam_layanan)
                    <p class="ajakan-jam">
                        Jam layanan
                        <strong>{{ $desa->jam_layanan }}</strong>
                    </p>
                @endif
                <a class="tombol tombol-utama" href="{{ route('publik.kontak') }}">Hubungi kantor desa</a>
            </div>
        </div>
    </section>
@endsection
