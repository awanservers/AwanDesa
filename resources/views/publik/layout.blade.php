{{--
    Layout website publik desa (fase 3). Blade mandiri tanpa aset
    build agar ringan di shared hosting dan HP warga.

    Arah desain (antislop DURING, ENERGY 1 / RHYTHM 2 / MOTION 1):
    terang bersih, satu aksen hijau desa (#1e6b3c), tinta navy
    merek AwanDesa untuk teks dan footer. Serif hanya untuk nama
    desa dan sambutan agar terasa resmi; badan teks font sistem
    agar tidak ada unduhan webfont. Header floating membulat
    melayang di atas sampul (permintaan pengguna v0.3.1), kartu
    putih beradius dengan bayangan sangat halus, hierarki dari
    ukuran dan jarak. Kontras teks lolos WCAG AA.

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
        'pengaduan' => ['Pengaduan', route('publik.pengaduan')],
    ];
    // Navigasi bawah HP ala aplikasi (v0.3.2): empat menu utama
    // plus Lainnya; sisanya masuk lembar Lainnya.
    $navBawah = ['beranda', 'artikel', 'agenda', 'pengumuman'];
    $navLainnya = ['profil', 'galeri', 'statistik', 'kontak', 'pengaduan'];
    $lainnyaAktif = in_array($halaman_aktif, $navLainnya, true);
    $ikonBawah = [
        'beranda' => '<path d="M4 11 12 4l8 7"/><path d="M6 9.5V20h12V9.5"/><path d="M10 20v-5h4v5"/>',
        'artikel' => '<path d="M5 4h11v16H5z"/><path d="M16 8h3v10a2 2 0 0 1-2 2"/><path d="M8.5 8.5h4M8.5 12h4M8.5 15.5h4"/>',
        'agenda' => '<rect x="4" y="6" width="16" height="14" rx="2"/><path d="M4 11h16M8.5 3.5v4M15.5 3.5v4"/>',
        'pengumuman' => '<path d="M4 11v3l11 5V6L4 11z"/><path d="M7 14.5V19a2 2 0 0 0 4 0v-3"/>',
        'lainnya' => '<rect x="4.5" y="4.5" width="6.5" height="6.5" rx="1.5"/><rect x="13" y="4.5" width="6.5" height="6.5" rx="1.5"/><rect x="4.5" y="13" width="6.5" height="6.5" rx="1.5"/><rect x="13" y="13" width="6.5" height="6.5" rx="1.5"/>',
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
        @include('partials.favicon')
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
    {{-- Data terstruktur SEO (v0.3.5): BreadcrumbList, Article,
         WebSite/Organization dari SeoPublik. JSON_HEX_* membuat
         judul operator tidak bisa membobol </script>. --}}
    @foreach ($json_ld ?? [] as $blokLd)
        <script type="application/ld+json">{!! json_encode($blokLd, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
    @endforeach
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
            --bayang: 0 10px 30px rgba(22, 40, 63, .10);
            --bayang-kartu: 0 1px 4px rgba(22, 40, 63, .05);
            --tinggi-kepala: 92px;
            /* Ruang gulir di bawah header sticky agar judul, label,
               dan kolom yang difokuskan tidak tertutup header. */
            --ruang-gulir: 112px;
        }
        * { box-sizing: border-box; }
        html {
            scroll-behavior: smooth;
            scroll-padding-top: var(--ruang-gulir);
        }
        body {
            margin: 0; background: var(--latar); color: var(--tinta);
            display: flex; flex-direction: column; min-height: 100dvh;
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

        /* Header floating: pill membulat melayang sticky di atas
           isi dan sampul beranda, bayangan halus, latar putih
           hampir opak dengan blur ringan. */
        header.situs {
            position: sticky; top: 0; z-index: 50;
            padding: 12px 20px 0; pointer-events: none;
        }
        .kepala {
            pointer-events: auto;
            max-width: 1120px; margin: 0 auto;
            display: flex; flex-wrap: wrap; align-items: center;
            gap: 4px 20px; padding: 10px 18px;
            background: #ffffff;
            -webkit-backdrop-filter: blur(10px); backdrop-filter: blur(10px);
            border: 1px solid rgba(216, 222, 216, .9);
            border-radius: 18px; box-shadow: var(--bayang);
        }
        .identitas {
            display: flex; align-items: center; gap: 11px; flex: none;
            text-decoration: none; color: var(--tinta); min-height: 44px;
        }
        .identitas img { width: 44px; height: 44px; object-fit: contain; }
        .identitas-tanda {
            display: flex; align-items: center; justify-content: center;
            width: 44px; height: 44px; border-radius: 12px; flex: none;
            background: var(--aksen-gelap); color: #ffffff;
            font-family: Georgia, "Times New Roman", serif;
            font-size: 22px; font-weight: 700; line-height: 1;
        }
        .identitas-nama {
            display: block; font-family: Georgia, "Times New Roman", serif;
            font-size: 20px; font-weight: 700; line-height: 1.15; color: var(--navy);
        }
        .identitas-wilayah {
            display: block; font-size: 12.5px; color: var(--tinta-lembut);
            max-width: 290px; white-space: nowrap; overflow: hidden;
            text-overflow: ellipsis;
        }
        nav.utama { margin-left: auto; }
        nav.utama ul {
            display: flex; flex-wrap: wrap; gap: 2px;
            margin: 0; padding: 0; list-style: none;
        }
        nav.utama a {
            display: inline-flex; align-items: center; min-height: 40px;
            padding: 7px 10px; border-radius: 8px;
            color: var(--tinta); font-weight: 600; font-size: 14.5px;
            text-decoration: none; white-space: nowrap;
        }
        nav.utama a:hover { background: var(--aksen-muda); color: var(--aksen-gelap); }
        nav.utama a[aria-current="page"] {
            background: var(--aksen); color: #ffffff;
        }
        @media (max-width: 1080px) {
            :root { --tinggi-kepala: 140px; --ruang-gulir: 200px; }
            nav.utama { width: 100%; margin-left: 0; }
            nav.utama ul { justify-content: flex-start; }
        }
        /* Navigasi bawah HP ala aplikasi (v0.3.2): hanya tampil
           di layar sempit, desktop memakai menu header. */
        .nav-bawah { display: none; }
        @media (max-width: 760px) {
            :root { --tinggi-kepala: 72px; --ruang-gulir: 92px; --tinggi-nav-bawah: 64px; }
            /* Ruang bawah agar bar tidak menutup isi, aman notch.
               Footer disembunyikan di HP (v0.3.6): navigasi bawah
               ala aplikasi sudah menggantikan fungsinya. */
            body { padding-bottom: calc(var(--tinggi-nav-bawah) + env(safe-area-inset-bottom)); }
            footer.situs { display: none; }
            main { padding-bottom: 40px; }
            header.situs { padding: 8px 12px 0; }
            .kepala { padding: 8px 14px; border-radius: 16px; flex-wrap: nowrap; }
            .identitas { min-width: 0; }
            .identitas img, .identitas-tanda { width: 40px; height: 40px; }
            .identitas-nama {
                font-size: 18px; white-space: nowrap; overflow: hidden;
                text-overflow: ellipsis;
            }
            .identitas-wilayah { display: none; }
            nav.utama { display: none; }
            .nav-bawah {
                position: fixed; left: 0; right: 0; bottom: 0; z-index: 60;
                display: grid; grid-template-columns: repeat(5, 1fr);
                padding-bottom: env(safe-area-inset-bottom);
                background: rgba(255, 255, 255, .97);
                -webkit-backdrop-filter: blur(10px); backdrop-filter: blur(10px);
                border-top: 1px solid var(--garis);
                box-shadow: 0 -6px 24px rgba(22, 40, 63, .10);
            }
            .nav-bawah > a, .nav-bawah summary {
                display: flex; flex-direction: column; align-items: center;
                justify-content: center; gap: 2px;
                min-height: var(--tinggi-nav-bawah); padding: 6px 2px 8px;
                color: var(--tinta-lembut); font-size: 11.5px; font-weight: 600;
                line-height: 1.2; text-decoration: none; text-align: center;
                -webkit-tap-highlight-color: transparent;
            }
            .nav-bawah .ikon {
                display: inline-flex; padding: 3px 16px; border-radius: 999px;
            }
            .nav-bawah svg {
                width: 23px; height: 23px; fill: none; stroke: currentColor;
                stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round;
            }
            .nav-bawah a[aria-current="page"],
            .nav-bawah details.aktif summary,
            .nav-bawah details[open] summary { color: var(--aksen-gelap); }
            .nav-bawah a[aria-current="page"] .ikon,
            .nav-bawah details.aktif summary .ikon,
            .nav-bawah details[open] summary .ikon { background: var(--aksen-muda); }
            .nav-bawah summary { list-style: none; cursor: pointer; }
            .nav-bawah summary::-webkit-details-marker { display: none; }
            .nav-bawah summary:focus-visible { outline-offset: -3px; }
            /* Lembar Lainnya melayang di atas bar bawah. */
            .lembar-lainnya {
                position: fixed; left: 12px; right: 12px; z-index: 61;
                bottom: calc(var(--tinggi-nav-bawah) + env(safe-area-inset-bottom) + 12px);
                padding: 14px; background: #ffffff;
                border: 1px solid var(--garis); border-radius: 18px;
                box-shadow: var(--bayang);
            }
            .lembar-lainnya h2 {
                margin: 2px 4px 10px; font-size: 15px; color: var(--navy);
            }
            .lembar-lainnya ul {
                display: grid; grid-template-columns: 1fr 1fr; gap: 6px;
                margin: 0; padding: 0; list-style: none;
            }
            .lembar-lainnya a {
                display: flex; align-items: center; min-height: 48px;
                padding: 10px 14px; border-radius: 12px;
                background: var(--aksen-muda); color: var(--tinta);
                font-weight: 600; text-decoration: none;
            }
            .lembar-lainnya a[aria-current="page"] {
                background: var(--aksen); color: #ffffff;
            }
            /* Lima tujuan: yang terakhir (Pengaduan) melebar penuh
               agar grid tidak menyisakan lubang separuh. */
            .lembar-lainnya li:last-child { grid-column: span 2; }
        }

        /* Galeri modern bersama beranda dan halaman galeri: grid
           seragam tanpa kartu putih, caption overlay gradien bawah
           foto, hover zoom halus, klik membuka lightbox. */
        .galeri-isi {
            display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px;
        }
        .galeri-isi figure {
            margin: 0; position: relative; overflow: hidden;
            border-radius: 14px; aspect-ratio: 4 / 3; background: var(--aksen-muda);
        }
        .galeri-isi button {
            display: block; width: 100%; height: 100%; padding: 0;
            border: 0; background: none; cursor: zoom-in; text-align: left;
        }
        .galeri-isi img {
            display: block; width: 100%; height: 100%;
            object-fit: cover; transition: transform .45s ease;
        }
        .galeri-isi figure:hover img,
        .galeri-isi figure:focus-within img { transform: scale(1.06); }
        .galeri-isi figcaption {
            position: absolute; left: 0; right: 0; bottom: 0;
            padding: 34px 16px 13px; color: #ffffff; font-size: 14.5px;
            font-weight: 600; line-height: 1.45; pointer-events: none;
            background: linear-gradient(transparent, rgba(8, 24, 14, .82));
            display: -webkit-box; -webkit-line-clamp: 2;
            -webkit-box-orient: vertical; overflow: hidden;
        }
        .galeri-isi figcaption:empty { display: none; }
        @media (max-width: 820px) {
            .galeri-isi { grid-template-columns: repeat(2, 1fr); }
        }
        @media (max-width: 420px) {
            .galeri-isi { grid-template-columns: 1fr; }
        }
        @media (prefers-reduced-motion: reduce) {
            .galeri-isi img { transition: none; }
            .galeri-isi figure:hover img { transform: none; }
        }

        /* Lightbox foto galeri: dialog bawaan, tanpa library. */
        dialog.lightbox {
            border: 0; padding: 0; background: transparent;
            max-width: min(1080px, 94vw); width: 100%;
        }
        dialog.lightbox::backdrop { background: rgba(6, 18, 10, .88); }
        .lightbox-isi { position: relative; }
        .lightbox img {
            display: block; width: 100%; max-height: 82dvh;
            object-fit: contain; border-radius: 12px; background: #000;
        }
        .lightbox figcaption {
            color: #ffffff; text-align: center; padding: 14px 48px 4px;
            font-size: 15px;
        }
        .lightbox button {
            position: absolute; top: 50%; transform: translateY(-50%);
            width: 46px; height: 46px; border-radius: 50%; border: 0;
            background: rgba(255,255,255,.92); color: var(--navy);
            font-size: 22px; cursor: pointer; line-height: 1;
        }
        .lightbox .sebelum { left: 12px; }
        .lightbox .sesudah { right: 12px; }
        .lightbox .tutup {
            top: 12px; right: 12px; transform: none;
        }

        @media print { .nav-bawah { display: none !important; } }

        main { display: block; flex: 1 0 auto; width: 100%; }
        main, .kepala-halaman, section.bagian { scroll-margin-top: var(--ruang-gulir); }

        /* Breadcrumb halaman dalam: satu baris teks kecil bersih,
           pemisah chevron, halaman saat ini tidak ditautkan.
           Tanpa pill/garis aksen (antislop). */
        nav.remah-roti { padding-top: 24px; font-size: 13.5px; }
        nav.remah-roti ol {
            display: flex; flex-wrap: wrap; align-items: baseline;
            gap: 2px 8px; margin: 0; padding: 0; list-style: none;
            color: var(--tinta-lembut);
        }
        nav.remah-roti li {
            display: inline-flex; align-items: baseline; gap: 8px;
            min-width: 0;
        }
        nav.remah-roti a {
            color: var(--tinta-lembut); font-weight: 600;
            text-decoration: none; white-space: nowrap;
        }
        nav.remah-roti a:hover {
            color: var(--aksen-gelap); text-decoration: underline;
        }
        nav.remah-roti .pemisah { color: #8fa596; font-weight: 700; }
        nav.remah-roti [aria-current="page"] {
            color: var(--tinta); font-weight: 600;
            overflow-wrap: anywhere;
        }
        /* Kepala halaman sesudah breadcrumb tidak perlu jarak
           atas sebesar halaman tanpa breadcrumb. */
        nav.remah-roti ~ .kepala-halaman { padding-top: 14px; }
        section.bagian { padding: 40px 0 4px; }
        .kepala-bagian {
            display: flex; flex-wrap: wrap; align-items: baseline;
            gap: 4px 20px; margin-bottom: 18px;
        }
        .kepala-bagian h2 {
            margin: 0; font-size: 25px; line-height: 1.25; color: var(--navy);
            letter-spacing: -.01em;
        }
        .kepala-bagian .tautan-semua { margin-left: auto; font-weight: 600; }
        /* Keadaan kosong ringkas: satu baris catatan, bukan kotak
           besar makan tempat. */
        .kosong {
            margin: 0; padding: 13px 18px; border: 1px solid var(--garis);
            border-radius: 12px; background: #ffffff; color: var(--tinta-lembut);
            font-size: 15px;
        }
        /* Tanggal sebagai label kecil rapi, hierarki dari tipografi,
           bukan garis aksen atau pill. */
        .waktu {
            margin: 0; color: var(--aksen-gelap); font-size: 13px;
            font-weight: 700; letter-spacing: .02em;
            font-variant-numeric: tabular-nums;
        }

        /* Kepala halaman dalam (profil, artikel, galeri, dst):
           judul serif resmi dan pengantar singkat, tanpa hero
           besar seperti beranda. */
        .kepala-halaman { padding-top: 36px; }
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

        /* Footer hijau desa gelap ringkas (pilihan pengguna
           v0.3.4): penutup halaman yang jelas beda dari isi terang,
           teks putih kontras, tautan tanpa garis bawah (hover
           saja), jarak proporsional, bukan blok raksasa kosong. */
        footer.situs {
            margin-top: 48px; background: #123f27; color: #d9e7dc;
            flex: none; font-size: 15px;
        }
        .kaki {
            display: grid;
            grid-template-columns: 1.7fr 1fr 1fr 1.3fr;
            gap: 24px 40px;
            padding-top: 34px; padding-bottom: 24px;
        }
        .kaki-identitas { display: flex; gap: 14px; align-items: flex-start; }
        .kaki-identitas img {
            width: 48px; height: 48px; object-fit: contain; flex: none;
            background: #ffffff; border-radius: 10px; padding: 4px;
        }
        .kaki-identitas .identitas-tanda {
            width: 48px; height: 48px;
            background: rgba(255, 255, 255, .14);
            border: 1px solid rgba(255, 255, 255, .35);
        }
        .kaki h2 {
            margin: 0 0 8px; font-size: 16px; color: #ffffff;
            font-family: Georgia, "Times New Roman", serif;
        }
        .kaki p { margin: 0 0 4px; }
        .kaki ul { margin: 0; padding: 0; list-style: none; }
        .kaki li { margin-bottom: 2px; }
        .kaki a {
            display: inline-flex; align-items: center; min-height: 30px;
            color: #d9e7dc; text-decoration: none;
        }
        .kaki a:hover { color: #ffffff; text-decoration: underline; }
        .kaki a:focus-visible { outline-color: #ffffff; }
        /* Ikon kontak footer: garis bersih sejajar teks. */
        .kaki-kontak li {
            display: flex; gap: 10px; align-items: flex-start;
            margin-bottom: 8px; line-height: 1.5;
        }
        .kaki-kontak svg {
            width: 18px; height: 18px; flex: none; margin-top: 2px;
            fill: none; stroke: #9fd3ae; stroke-width: 1.8;
            stroke-linecap: round; stroke-linejoin: round;
        }
        .kaki-kontak a { min-height: 0; }
        .kaki-bawah {
            border-top: 1px solid rgba(255, 255, 255, .18);
            color: #b9cfbe;
            padding-top: 12px; padding-bottom: 16px;
            font-size: 13.5px; display: flex; flex-wrap: wrap;
            gap: 4px 24px; justify-content: space-between;
        }
        .kaki-bawah p { margin: 0; }

        @media (max-width: 980px) {
            .kaki { grid-template-columns: 1fr 1fr; }
        }
        @media (max-width: 560px) {
            .kaki { grid-template-columns: 1fr; gap: 20px; padding-top: 28px; }
        }
        @media (max-width: 820px) {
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
        <div class="kepala">
            <a class="identitas" href="{{ route('publik.beranda') }}">
                @if ($logo_url)
                    <img src="{{ $logo_url }}" alt="" width="44" height="44">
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
        @if (! empty($remah_roti))
            <nav class="remah-roti wadah" aria-label="Breadcrumb">
                <ol>
                    @foreach ($remah_roti as $satu)
                        <li>
                            @if (! $loop->last)
                                <a href="{{ $satu['url'] }}">{{ $satu['nama'] }}</a>
                                <span class="pemisah" aria-hidden="true">&rsaquo;</span>
                            @else
                                <span aria-current="page">{{ $satu['nama'] }}</span>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </nav>
        @endif
        @yield('isi')
    </main>

    <footer class="situs">
        <div class="wadah kaki">
            <div class="kaki-identitas">
                @if ($logo_url)
                    <img src="{{ $logo_url }}" alt="" width="44" height="44">
                @else
                    <span class="identitas-tanda" aria-hidden="true">{{ mb_strtoupper(mb_substr($desa?->nama_desa ?? 'D', 0, 1)) }}</span>
                @endif
                <div>
                    <h2>{{ $namaDesa }}</h2>
                    <p>Portal informasi dan layanan resmi pemerintah desa untuk warga.</p>
                    <p>Berita desa, pengumuman resmi, agenda kegiatan, dan informasi layanan warga dalam satu tempat.</p>
                </div>
            </div>
            <nav aria-label="Tautan cepat">
                <h2>Tautan Cepat</h2>
                <ul>
                    <li><a href="{{ route('publik.profil') }}">Profil desa</a></li>
                    <li><a href="{{ route('publik.artikel') }}">Artikel</a></li>
                    <li><a href="{{ route('publik.galeri') }}">Galeri</a></li>
                    <li><a href="{{ route('publik.statistik') }}">Statistik desa</a></li>
                </ul>
            </nav>
            <nav aria-label="Layanan desa">
                <h2>Layanan Desa</h2>
                <ul>
                    <li><a href="{{ route('publik.pengumuman') }}">Pengumuman resmi</a></li>
                    <li><a href="{{ route('publik.agenda') }}">Agenda kegiatan</a></li>
                    <li><a href="{{ route('publik.kontak') }}">Kontak dan jam layanan</a></li>
                    <li><a href="{{ route('publik.pengaduan') }}">Pengaduan warga</a></li>
                </ul>
            </nav>
            <div class="kaki-kontak">
                <h2>Kontak Kantor Desa</h2>
                <ul>
                    @if ($desa?->alamat)
                        <li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-7-5.5-7-11a7 7 0 0 1 14 0c0 5.5-7 11-7 11z"/><circle cx="12" cy="10" r="2.6"/></svg><span>{{ $desa->alamat }}@if ($desa->kode_pos) {{ $desa->kode_pos }}@endif</span></li>
                    @endif
                    @if ($desa?->telepon)
                        <li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a12 12 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/></svg><a href="tel:{{ preg_replace('/[^0-9+]/', '', $desa->telepon) }}">{{ $desa->telepon }}</a></li>
                    @endif
                    @if ($desa?->email)
                        <li><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg><a href="mailto:{{ $desa->email }}">{{ $desa->email }}</a></li>
                    @endif
                    @if ($desa?->jam_layanan)
                        <li><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.5 2"/></svg><span>Jam layanan: {{ $desa->jam_layanan }}</span></li>
                    @endif
                </ul>
                @if (! $desa?->alamat && ! $desa?->telepon && ! $desa?->email && ! $desa?->jam_layanan)
                    <p>Kontak kantor desa belum diisi operator.</p>
                @endif
            </div>
        </div>
        <div class="wadah kaki-bawah">
            <p>&copy; {{ now()->year }} Pemerintah {{ $namaDesa }}. Portal resmi Pemerintah {{ $namaDesa }}.</p>
            <p>Website desa dikelola dengan AwanDesa.</p>
        </div>
    </footer>

    {{-- Navigasi bawah HP: empat menu utama + Lainnya (details
         bawaan, jalan tanpa JavaScript). --}}
    <nav class="nav-bawah" aria-label="Navigasi bawah">
        @foreach ($navBawah as $kunci)
            <a href="{{ $navigasi[$kunci][1] }}"
                @if ($halaman_aktif === $kunci) aria-current="page" @endif>
                <span class="ikon" aria-hidden="true">
                    <svg viewBox="0 0 24 24">{!! $ikonBawah[$kunci] !!}</svg>
                </span>
                <span>{{ $navigasi[$kunci][0] }}</span>
            </a>
        @endforeach
        <details class="lainnya{{ $lainnyaAktif ? ' aktif' : '' }}" id="menu-lainnya">
            <summary aria-haspopup="true">
                <span class="ikon" aria-hidden="true">
                    <svg viewBox="0 0 24 24">{!! $ikonBawah['lainnya'] !!}</svg>
                </span>
                <span>Lainnya</span>
            </summary>
            <div class="lembar-lainnya">
                <h2>Menu lainnya</h2>
                <ul>
                    @foreach ($navLainnya as $kunci)
                        <li>
                            <a href="{{ $navigasi[$kunci][1] }}"
                                @if ($halaman_aktif === $kunci) aria-current="page" @endif>{{ $navigasi[$kunci][0] }}</a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </details>
    </nav>
    <script>
        // Pengerasan kecil lembar Lainnya: Esc dan ketuk di luar
        // menutup; tanpa skrip ini details tetap jalan sendiri.
        (function () {
            var menu = document.getElementById('menu-lainnya');
            if (!menu) return;
            document.addEventListener('click', function (e) {
                if (menu.open && !menu.contains(e.target)) menu.open = false;
            });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && menu.open) {
                    menu.open = false;
                    menu.querySelector('summary').focus();
                }
            });
        })();
    </script>

    <dialog class="lightbox" id="lightbox-galeri" aria-label="Foto galeri besar">
        <figure class="lightbox-isi" style="margin:0">
            <img alt="">
            <figcaption></figcaption>
            <button type="button" class="sebelum" aria-label="Foto sebelumnya">&larr;</button>
            <button type="button" class="sesudah" aria-label="Foto sesudahnya">&rarr;</button>
            <button type="button" class="tutup" aria-label="Tutup">&times;</button>
        </figure>
    </dialog>
    <script>
        // Lightbox galeri ringan: klik foto membuka besar, tombol
        // dan panah keyboard sebelum/sesudah, Esc menutup (bawaan
        // dialog), klik latar menutup.
        (function () {
            var tombol = Array.prototype.slice.call(
                document.querySelectorAll('[data-lightbox]'));
            var kotak = document.getElementById('lightbox-galeri');
            if (!tombol.length || !kotak || !kotak.showModal) return;
            var gambar = kotak.querySelector('img');
            var keterangan = kotak.querySelector('figcaption');
            var indeks = 0;
            function tampil(i) {
                indeks = (i + tombol.length) % tombol.length;
                gambar.src = tombol[indeks].getAttribute('data-lightbox');
                keterangan.textContent =
                    tombol[indeks].getAttribute('data-keterangan') || '';
                gambar.alt = keterangan.textContent;
            }
            tombol.forEach(function (satu, i) {
                satu.addEventListener('click', function () {
                    tampil(i);
                    kotak.showModal();
                });
            });
            kotak.querySelector('.sebelum').addEventListener('click', function () { tampil(indeks - 1); });
            kotak.querySelector('.sesudah').addEventListener('click', function () { tampil(indeks + 1); });
            kotak.querySelector('.tutup').addEventListener('click', function () { kotak.close(); });
            kotak.addEventListener('click', function (e) {
                if (e.target === kotak) kotak.close();
            });
            document.addEventListener('keydown', function (e) {
                if (!kotak.open) return;
                if (e.key === 'ArrowLeft') tampil(indeks - 1);
                if (e.key === 'ArrowRight') tampil(indeks + 1);
            });
        })();
    </script>
</body>
</html>
