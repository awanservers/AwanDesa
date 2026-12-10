<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
        @include('partials.favicon')
    <meta name="robots" content="noindex, nofollow">
    <title>Verifikasi Surat — AwanDesa</title>
    {{-- Blade mandiri tanpa aset build, sama seperti halaman installer,
         tetapi terang: halaman ini dibuka warga dari QR surat cetak. --}}
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body {
            margin: 0; padding: 32px 16px 48px;
            background: #eef1ee; color: #1c2420;
            font-family: "Segoe UI", system-ui, -apple-system, Roboto, "Helvetica Neue", Arial, sans-serif;
            line-height: 1.55;
        }
        .wadah { max-width: 560px; margin: 0 auto; }
        header { margin-bottom: 18px; }
        .merek {
            display: flex; align-items: center; gap: 10px;
            margin-bottom: 18px;
        }
        .merek-tanda {
            display: flex; align-items: center; justify-content: center;
            width: 38px; height: 38px; border-radius: 9px;
            background: #16283f; color: #7dd3d8;
            font-size: 20px; font-weight: 800; line-height: 1;
        }
        .merek-nama { font-size: 19px; font-weight: 800; color: #16283f; line-height: 1.2; }
        .merek-sub { font-size: 13px; color: #43524a; }
        h1 { margin: 0 0 4px; font-size: 24px; letter-spacing: -.01em; }
        .pengantar { margin: 0; color: #43524a; }
        .kartu {
            background: #ffffff; border: 1px solid #cfd8d1;
            border-top: 4px solid #1e6b3c; border-radius: 10px;
            padding: 22px;
        }
        .status {
            border: 1px solid; border-radius: 8px;
            padding: 12px 14px; margin-bottom: 18px;
        }
        .status p { margin: 4px 0 0; }
        .status strong { font-size: 17px; }
        .status-terbit { background: #e7f4ea; border-color: #2e7d46; color: #14532d; }
        .status-dibatalkan { background: #fbeae8; border-color: #b3261e; color: #7a1a14; }
        .status-tidak-ditemukan { background: #fdf3e3; border-color: #b07d10; color: #5f4300; }
        dl { margin: 0; }
        .baris { padding: 10px 0; border-top: 1px solid #e3e9e4; }
        .baris:first-child { border-top: 0; padding-top: 0; }
        .baris:last-child { padding-bottom: 0; }
        dt { color: #43524a; font-size: 13.5px; }
        dd { margin: 2px 0 0; font-weight: 600; overflow-wrap: anywhere; }
        .form-kode { margin-top: 18px; padding-top: 18px; border-top: 1px solid #e3e9e4; }
        .form-kode label { display: block; font-weight: 600; margin-bottom: 6px; }
        .form-kode .baris-form { display: flex; gap: 8px; flex-wrap: wrap; }
        .form-kode input {
            flex: 1 1 220px; min-height: 44px; padding: 10px 12px;
            border: 1px solid #b9c4bb; border-radius: 8px; font: inherit;
        }
        .form-kode button {
            min-height: 44px; padding: 10px 18px; border: 0; border-radius: 8px;
            background: #1e6b3c; color: #ffffff; font: inherit; font-weight: 700;
            cursor: pointer;
        }
        footer { margin-top: 18px; color: #43524a; font-size: 14px; }
        footer p { margin: 0; }
        @media (min-width: 480px) {
            .baris { display: grid; grid-template-columns: 150px 1fr; gap: 12px; }
            dd { margin-top: 0; }
        }
    </style>
</head>
<body>
<div class="wadah">
    <header>
        <div class="merek">
            <span class="merek-tanda" aria-hidden="true">A</span>
            <span>
                <span class="merek-nama">AwanDesa</span><br>
                <span class="merek-sub">Sistem informasi desa</span>
            </span>
        </div>
        <h1>Verifikasi keaslian surat</h1>
        <p class="pengantar">Halaman ini menunjukkan apakah surat desa yang Anda pegang tercatat diterbitkan.</p>
    </header>

    <main class="kartu">
        @if ($surat === null)
            <div class="status status-tidak-ditemukan" role="alert">
                <strong>Surat tidak ditemukan.</strong>
                <p>Kode verifikasi pada surat tidak dikenal. Pindai ulang QR di kaki surat, atau periksa kembali kode yang tercetak. Jika tetap tidak ditemukan, hubungi kantor desa penerbit.</p>
            </div>
        @else
            @if ($surat['terbit'])
                <div class="status status-terbit">
                    <strong>Status: Terbit</strong>
                    <p>Surat ini tercatat diterbitkan oleh desa berikut.</p>
                </div>
            @else
                <div class="status status-dibatalkan" role="alert">
                    <strong>Status: Dibatalkan</strong>
                    <p>Surat ini sudah dibatalkan dan tidak berlaku lagi.</p>
                </div>
            @endif

            <dl>
                <div class="baris">
                    <dt>Nama desa</dt>
                    <dd>{{ $surat['nama_desa'] !== '' ? $surat['nama_desa'] : '-' }}</dd>
                </div>
                <div class="baris">
                    <dt>Jenis surat</dt>
                    <dd>{{ $surat['jenis'] !== '' ? $surat['jenis'] : '-' }}</dd>
                </div>
                <div class="baris">
                    <dt>Nomor surat</dt>
                    <dd>{{ $surat['nomor'] !== '' ? $surat['nomor'] : '-' }}</dd>
                </div>
                <div class="baris">
                    <dt>Tanggal terbit</dt>
                    <dd>{{ $surat['tanggal'] !== '' ? $surat['tanggal'] : '-' }}</dd>
                </div>
                <div class="baris">
                    <dt>Nama warga</dt>
                    <dd>{{ $surat['nama_warga'] !== '' ? $surat['nama_warga'] : '-' }}</dd>
                </div>
            </dl>
        @endif

        <form class="form-kode" method="get" action="{{ route('verifikasi-surat') }}">
            <label for="kode">Periksa surat lain</label>
            <div class="baris-form">
                <input id="kode" name="kode" type="text" autocomplete="off"
                       placeholder="Ketik kode verifikasi di kaki surat">
                <button type="submit">Periksa</button>
            </div>
        </form>
    </main>

    <footer>
        <p>Data yang ditampilkan hanya ringkasan surat. Jika data di halaman ini tidak sama dengan surat yang Anda pegang, hubungi kantor desa penerbit.</p>
        <p style="margin-top: 8px;">Halaman verifikasi resmi AwanDesa.</p>
    </footer>
</div>
</body>
</html>
