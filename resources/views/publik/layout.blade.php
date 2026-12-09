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
    ];
    // Navigasi bawah HP ala aplikasi (v0.3.2): empat menu utama
    // plus Lainnya; sisanya masuk lembar Lainnya.
    $navBawah = ['beranda', 'artikel', 'agenda', 'pengumuman'];
    $navLainnya = ['profil', 'galeri', 'statistik', 'kontak'];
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
            --bayang: 0 10px 30px rgba(22, 40, 63, .10);
            --bayang-kartu: 0 2px 10px rgba(22, 40, 63, .06);
            --tinggi-kepala: 92px;
        }
        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; }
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
            background: rgba(255, 255, 255, .94);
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
            padding: 7px 9px; border-radius: 999px;
            color: var(--tinta); font-weight: 600; font-size: 14.5px;
            text-decoration: none; white-space: nowrap;
        }
        nav.utama a:hover { background: var(--aksen-muda); color: var(--aksen-gelap); }
        nav.utama a[aria-current="page"] {
            background: var(--aksen); color: #ffffff;
        }
        @media (max-width: 1080px) {
            :root { --tinggi-kepala: 140px; }
            nav.utama { width: 100%; margin-left: 0; }
            nav.utama ul { justify-content: flex-start; }
        }
        /* Navigasi bawah HP ala aplikasi (v0.3.2): hanya tampil
           di layar sempit, desktop memakai menu header. */
        .nav-bawah { display: none; }
        @media (max-width: 760px) {
            :root { --tinggi-kepala: 72px; --tinggi-nav-bawah: 64px; }
            /* Ruang bawah agar bar tidak menutup footer/isi. */
            body { padding-bottom: calc(var(--tinggi-nav-bawah) + env(safe-area-inset-bottom)); }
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
            .lembar-lainnya .masuk-panel { grid-column: 1 / -1; }
            .lembar-lainnya .masuk-panel a {
                background: var(--navy); color: #ffffff; justify-content: center;
            }
        }
        @media print { .nav-bawah { display: none !important; } }

        main { display: block; flex: 1 0 auto; width: 100%; }
        section.bagian { padding: 40px 0 4px; }
        .kepala-bagian {
            display: flex; flex-wrap: wrap; align-items: baseline;
            gap: 4px 20px; margin-bottom: 18px;
        }
        .kepala-bagian h2 {
            margin: 0; font-size: 25px; line-height: 1.25; color: var(--navy);
            letter-spacing: -.01em; display: flex; align-items: center; gap: 12px;
        }
        .kepala-bagian h2::before {
            content: ""; width: 5px; height: 24px; border-radius: 3px;
            background: var(--aksen); flex: none;
        }
        .kepala-bagian .tautan-semua { margin-left: auto; font-weight: 600; }
        /* Keadaan kosong ringkas: satu baris catatan, bukan kotak
           besar makan tempat. */
        .kosong {
            margin: 0; padding: 13px 18px; border: 1px solid var(--garis);
            border-radius: 12px; background: #ffffff; color: var(--tinta-lembut);
            font-size: 15px;
        }
        .waktu { color: var(--tinta-lembut); font-size: 14px; }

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

        footer.situs {
            margin-top: 56px; background: var(--navy); color: #c7d2dc; flex: none;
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
                    <li class="masuk-panel">
                        <a href="{{ route('beranda') }}">Masuk panel</a>
                    </li>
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
</body>
</html>
