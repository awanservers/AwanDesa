{{--
    Layout website publik desa (fase 3). Blade mandiri tanpa aset
    build agar ringan di shared hosting dan HP warga.

    Arah desain (antislop DURING, ENERGY 1 / RHYTHM 2 / MOTION 1):
    terang bersih, satu aksen hijau desa (#1e6b3c, sama dengan
    halaman publik sementara dan tombol masuk panel), tinta navy
    merek AwanDesa untuk teks dan footer. Serif hanya untuk nama
    desa dan sambutan agar terasa resmi tanpa dekorasi; badan teks
    font sistem agar tidak ada unduhan webfont. Tanpa gradien,
    tanpa bayangan melayang: hierarki dari ukuran, jarak, dan
    garis pemisah. Kontras teks lolos WCAG AA (terendah 6,5:1).

    Controller wajib meneruskan $desa, $logo_url, $halaman_aktif
    (KontrolerPublik::dataLayout) dan view anak mengisi section
    judul, deskripsi, isi; gambar_og opsional.
--}}
@php
    $namaDesa = $desa?->nama_desa ? 'Desa '.$desa->nama_desa : 'Website Desa';
    $wilayah = collect([
        $desa?->kecamatan ? 'Kecamatan '.$desa->kecamatan : null,
        $desa?->kabupaten,
        $desa?->provinsi,
    ])->filter()->implode(', ');
    $navigasi = [
        'beranda' => ['Beranda', route('publik.beranda')],
        'profil' => ['Profil', route('publik.profil')],
        'artikel' => ['Artikel', route('publik.artikel')],
        'galeri' => ['Galeri', route('publik.galeri')],
        'agenda' => ['Agenda', route('publik.agenda')],
        'pengumuman' => ['Pengumuman', route('publik.pengumuman')],
        'statistik' => ['Statistik', route('publik.statistik')],
        'kontak' => ['Kontak', route('publik.kontak')],
    ];
    $judulHalaman = trim($__env->yieldContent('judul'));
    $deskripsiHalaman = trim($__env->yieldContent('deskripsi'));
    // Tanpa gambar khusus halaman, logo desa jadi og:image agar
    // tautan yang dibagikan tetap bergambar.
    $gambarOg = trim($__env->yieldContent('gambar_og'))
        ?: ($logo_url ? url($logo_url) : '');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $judulHalaman !== '' ? $judulHalaman : $namaDesa }}</title>
    <meta name="description" content="{{ $deskripsiHalaman !== '' ? $deskripsiHalaman : 'Website resmi '.$namaDesa.($wilayah !== '' ? ', '.$wilayah : '').'.' }}">
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $namaDesa }}">
    <meta property="og:title" content="{{ $judulHalaman !== '' ? $judulHalaman : $namaDesa }}">
    <meta property="og:description" content="{{ $deskripsiHalaman !== '' ? $deskripsiHalaman : 'Website resmi '.$namaDesa.'.' }}">
    <meta property="og:url" content="{{ url()->current() }}">
    @if ($gambarOg !== '')
        <meta property="og:image" content="{{ $gambarOg }}">
    @endif
    <style>
        :root {
            color-scheme: light;
            --tinta: #1c2420;
            --tinta-lembut: #43524a;
            --aksen: #1e6b3c;
            --aksen-gelap: #14532d;
            --aksen-muda: #eef4ee;
            --navy: #16283f;
            --latar: #f7f8f6;
            --garis: #d8ded8;
        }
        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body {
            margin: 0; background: var(--latar); color: var(--tinta);
            font-family: "Segoe UI", system-ui, -apple-system, Roboto, "Helvetica Neue", Arial, sans-serif;
            font-size: 16px; line-height: 1.6;
        }
        img { max-width: 100%; }
        a { color: var(--aksen); cursor: pointer; }
        a:hover { color: var(--aksen-gelap); }
        a:focus-visible, button:focus-visible {
            outline: 3px solid var(--aksen-gelap); outline-offset: 2px;
            border-radius: 2px;
        }
        .lewati {
            position: absolute; left: 16px; top: -60px; z-index: 20;
            padding: 10px 16px; background: var(--navy); color: #ffffff;
            font-weight: 600; text-decoration: none; border-radius: 0 0 8px 8px;
        }
        .lewati:focus { top: 0; color: #ffffff; }
        .wadah { max-width: 1120px; margin: 0 auto; padding: 0 20px; }

        header.situs {
            background: #ffffff; border-bottom: 3px solid var(--aksen);
        }
        .kepala {
            display: flex; flex-wrap: wrap; align-items: center;
            gap: 8px 28px; padding-top: 14px; padding-bottom: 6px;
        }
        .identitas {
            display: flex; align-items: center; gap: 12px;
            text-decoration: none; color: var(--tinta); min-height: 44px;
        }
        .identitas img { width: 48px; height: 48px; object-fit: contain; }
        .identitas-tanda {
            display: flex; align-items: center; justify-content: center;
            width: 48px; height: 48px; border-radius: 10px; flex: none;
            background: var(--aksen-gelap); color: #ffffff;
            font-family: Georgia, "Times New Roman", serif;
            font-size: 24px; font-weight: 700; line-height: 1;
        }
        .identitas-nama {
            display: block; font-family: Georgia, "Times New Roman", serif;
            font-size: 22px; font-weight: 700; line-height: 1.15; color: var(--navy);
        }
        .identitas-wilayah { display: block; font-size: 13px; color: var(--tinta-lembut); }
        /* Navigasi selalu baris sendiri di bawah identitas: delapan
           menu tidak muat sebaris dengan nama desa yang panjang,
           dan baris penuh rata kiri terlihat disengaja di semua
           lebar layar. */
        nav.utama { width: 100%; }
        nav.utama ul {
            display: flex; flex-wrap: wrap; gap: 2px 4px;
            margin: 0; padding: 0; list-style: none;
        }
        nav.utama a {
            display: inline-flex; align-items: center; min-height: 44px;
            padding: 8px 12px; border-radius: 8px;
            color: var(--tinta); font-weight: 600; text-decoration: none;
        }
        nav.utama a:hover { background: var(--aksen-muda); color: var(--aksen-gelap); }
        nav.utama a[aria-current="page"] {
            background: var(--aksen); color: #ffffff;
        }

        main { display: block; }
        section.bagian { padding: 44px 0 8px; }
        .kepala-bagian {
            display: flex; flex-wrap: wrap; align-items: baseline;
            gap: 4px 20px; margin-bottom: 20px;
            border-bottom: 2px solid var(--garis); padding-bottom: 10px;
        }
        .kepala-bagian h2 {
            margin: 0; font-size: 26px; line-height: 1.25; color: var(--navy);
            letter-spacing: -.01em;
        }
        .kepala-bagian .tautan-semua { margin-left: auto; font-weight: 600; }
        .kosong {
            margin: 0; padding: 20px; border: 1px dashed var(--garis);
            border-radius: 10px; background: #ffffff; color: var(--tinta-lembut);
        }
        .waktu { color: var(--tinta-lembut); font-size: 14px; }

        /* Kepala halaman dalam (profil, artikel, galeri, dst):
           judul serif resmi dan pengantar singkat, tanpa hero
           besar seperti beranda. */
        .kepala-halaman { padding-top: 40px; }
        .kepala-halaman h1 {
            margin: 0 0 10px; font-family: Georgia, "Times New Roman", serif;
            font-size: clamp(30px, 4.5vw, 42px); line-height: 1.15;
            color: var(--navy); letter-spacing: -.01em;
            overflow-wrap: break-word;
        }
        .kepala-halaman .pengantar {
            margin: 0; font-size: 18px; color: var(--tinta-lembut);
            max-width: 62ch;
        }

        /* Paginasi daftar publik: target sentuh 44px, halaman aktif
           terisi aksen, tautan mati tidak ditampilkan sebagai
           tombol. */
        nav.paginasi { margin-top: 32px; }
        nav.paginasi ul {
            display: flex; flex-wrap: wrap; gap: 6px;
            margin: 0; padding: 0; list-style: none;
        }
        nav.paginasi a, nav.paginasi span {
            display: inline-flex; align-items: center; justify-content: center;
            min-width: 44px; min-height: 44px; padding: 8px 14px;
            border: 1px solid var(--garis); border-radius: 8px;
            background: #ffffff; font-weight: 600; text-decoration: none;
        }
        nav.paginasi a:hover { background: var(--aksen-muda); color: var(--aksen-gelap); }
        nav.paginasi a[aria-current="page"] {
            background: var(--aksen); border-color: var(--aksen); color: #ffffff;
        }
        nav.paginasi span { color: var(--tinta-lembut); }

        footer.situs {
            margin-top: 64px; background: var(--navy); color: #c7d2dc;
        }
        footer.situs a { color: #ffffff; }
        footer.situs a:focus-visible { outline-color: #ffffff; }
        .kaki {
            display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 28px;
            padding-top: 40px; padding-bottom: 32px;
        }
        .kaki h2 {
            margin: 0 0 10px; font-size: 17px; color: #ffffff;
            font-family: Georgia, "Times New Roman", serif;
        }
        .kaki p { margin: 0 0 6px; }
        .kaki ul { margin: 0; padding: 0; list-style: none; }
        .kaki li { margin-bottom: 4px; }
        .kaki a { display: inline-flex; align-items: center; min-height: 32px; }
        .kaki-bawah {
            border-top: 1px solid #2c4258; padding-top: 16px; padding-bottom: 24px;
            font-size: 14px; display: flex; flex-wrap: wrap; gap: 6px 24px;
        }
        .kaki-bawah p { margin: 0; }

        @media (max-width: 820px) {
            .kaki { grid-template-columns: 1fr; gap: 20px; }
            section.bagian { padding-top: 32px; }
        }
        @media (prefers-reduced-motion: reduce) {
            html { scroll-behavior: auto; }
        }
    </style>
    @stack('gaya')
</head>
<body>
    <a class="lewati" href="#isi">Lewati ke isi</a>

    <header class="situs">
        <div class="wadah kepala">
            <a class="identitas" href="{{ route('publik.beranda') }}">
                @if ($logo_url)
                    <img src="{{ $logo_url }}" alt="" width="48" height="48">
                @else
                    <span class="identitas-tanda" aria-hidden="true">{{ mb_strtoupper(mb_substr($desa?->nama_desa ?? 'D', 0, 1)) }}</span>
                @endif
                <span>
                    <span class="identitas-nama">{{ $namaDesa }}</span>
                    @if ($wilayah !== '')
                        <span class="identitas-wilayah">{{ $wilayah }}</span>
                    @endif
                </span>
            </a>

            <nav class="utama" aria-label="Navigasi utama">
                <ul>
                    @foreach ($navigasi as $kunci => [$label, $alamat])
                        <li>
                            <a href="{{ $alamat }}"
                                @if ($halaman_aktif === $kunci) aria-current="page" @endif>{{ $label }}</a>
                        </li>
                    @endforeach
                </ul>
            </nav>
        </div>
    </header>

    <main id="isi">
        @yield('isi')
    </main>

    <footer class="situs">
        <div class="wadah kaki">
            <div>
                <h2>{{ $namaDesa }}</h2>
                @if ($desa?->alamat)
                    <p>{{ $desa->alamat }}@if ($desa->kode_pos) {{ $desa->kode_pos }}@endif</p>
                @endif
                @if ($wilayah !== '')
                    <p>{{ $wilayah }}</p>
                @endif
                @if (! $desa?->alamat && $wilayah === '')
                    <p>Alamat kantor desa belum diisi operator.</p>
                @endif
            </div>
            <div>
                <h2>Kontak</h2>
                @if ($desa?->telepon || $desa?->email)
                    <ul>
                        @if ($desa->telepon)
                            <li><a href="tel:{{ preg_replace('/[^0-9+]/', '', $desa->telepon) }}">{{ $desa->telepon }}</a></li>
                        @endif
                        @if ($desa->email)
                            <li><a href="mailto:{{ $desa->email }}">{{ $desa->email }}</a></li>
                        @endif
                    </ul>
                @else
                    <p>Kontak kantor desa belum diisi operator.</p>
                @endif
            </div>
            <div>
                <h2>Layanan</h2>
                <ul>
                    <li><a href="{{ route('publik.pengumuman') }}">Pengumuman resmi</a></li>
                    <li><a href="{{ route('publik.agenda') }}">Agenda kegiatan</a></li>
                    <li><a href="{{ route('beranda') }}">Masuk panel admin</a></li>
                </ul>
            </div>
        </div>
        <div class="wadah kaki-bawah">
            <p>&copy; {{ now()->year }} Pemerintah {{ $namaDesa }}.</p>
            <p>Website desa dikelola dengan AwanDesa.</p>
        </div>
    </footer>
</body>
</html>
