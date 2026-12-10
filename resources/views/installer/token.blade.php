<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
        @include('partials.favicon')
    <meta name="robots" content="noindex, nofollow">
    <title>Token Pemasangan AwanDesa</title>
    {{-- Blade mandiri tanpa aset build, sama seperti halaman installer. --}}
    <style>
        :root { color-scheme: dark; }
        * { box-sizing: border-box; }
        body {
            margin: 0; padding: 40px 16px 64px;
            background: radial-gradient(1100px 520px at 50% -10%, #0b2b4d 0%, #050f1f 55%, #030a17 100%);
            color: #e2e8f0;
            font-family: "Segoe UI", system-ui, -apple-system, Roboto, "Helvetica Neue", Arial, sans-serif;
            line-height: 1.6;
        }
        .wadah { max-width: 680px; margin: 0 auto; }
        .merek { text-align: center; }
        .logo {
            display: inline-flex; align-items: center; justify-content: center;
            width: 54px; height: 54px; border-radius: 16px; font-size: 26px; font-weight: 800;
            color: #04222e; background: linear-gradient(135deg, #22d3ee, #2dd4bf);
            box-shadow: 0 10px 30px rgba(34, 211, 238, .35);
        }
        h1 { margin: 14px 0 4px; font-size: 28px; text-align: center; letter-spacing: -.02em; }
        .subjudul { margin: 0 0 26px; color: #94a3b8; text-align: center; }
        .kartu {
            background: rgba(8, 25, 47, .88); border: 1px solid #1e3a5f; border-radius: 20px;
            padding: 28px; box-shadow: 0 24px 60px rgba(0, 0, 0, .45);
        }
        .kartu h2 { margin: 0 0 10px; font-size: 19px; }
        ol { margin: 0 0 18px; padding-left: 22px; color: #cbd5e1; }
        li { margin-bottom: 8px; }
        code {
            background: #06182e; border: 1px solid #1e3a5f; border-radius: 8px;
            padding: 2px 8px; color: #67e8f9; font-size: 13.5px; word-break: break-all;
        }
        label { display: block; font-size: 13.5px; font-weight: 600; margin-bottom: 6px; color: #cbd5e1; }
        input {
            width: 100%; padding: 11px 13px; border-radius: 12px; font-size: 15px;
            color: #f1f5f9; background: #06182e; border: 1px solid #1e3a5f; outline: none;
        }
        input:focus { border-color: #22d3ee; box-shadow: 0 0 0 3px rgba(34, 211, 238, .25); }
        button {
            margin-top: 18px; padding: 12px 22px; border-radius: 12px; border: 0; cursor: pointer;
            font-size: 15px; font-weight: 700; color: #04222e;
            background: linear-gradient(135deg, #22d3ee, #2dd4bf);
        }
        .kotak-salah {
            border-radius: 14px; padding: 14px 18px; margin-bottom: 20px; font-size: 14.5px;
            background: rgba(127, 29, 29, .35); border: 1px solid #991b1b; color: #fecaca;
        }
        .catatan { color: #94a3b8; font-size: 14px; margin: 18px 0 0; }
    </style>
</head>
<body>
<div class="wadah">
    <div class="merek"><span class="logo">A</span></div>
    <h1>Token pemasangan</h1>
    <p class="subjudul">Installer AwanDesa hanya dapat dibuka oleh orang yang memegang akses File Manager hosting.</p>

    @if ($errors->any())
        <div class="kotak-salah" role="alert">
            @foreach ($errors->all() as $pesan)
                <div>{{ $pesan }}</div>
            @endforeach
        </div>
    @endif

    <div class="kartu">
        <h2>Cara membuat berkas token</h2>
        <ol>
            <li>Masuk panel hosting cPanel/DirectAdmin/aaPanel, buka <strong>File Manager</strong>, lalu masuk folder aplikasi AwanDesa.</li>
            <li>Buka folder <code>storage/app/</code> dan buat berkas baru bernama <code>token-pemasangan.txt</code>.</li>
            <li>Isi berkas itu dengan satu baris token acak minimal <strong>32 karakter</strong> (campuran huruf dan angka yang tidak mudah ditebak, misalnya hasil generator kata sandi). Jangan memakai kata sandi yang dipakai di tempat lain.</li>
            <li>Simpan berkas, lalu salin token yang sama ke kolom di bawah ini.</li>
        </ol>

        <form method="POST" action="{{ route('installer.token', [], false) }}">
            @csrf
            <label for="token">Token pemasangan</label>
            <input id="token" name="token" type="password" required autocomplete="off" autofocus>
            <button type="submit">Buka installer</button>
        </form>

        <p class="catatan">
            Token ini sekali pakai: berkas <code>storage/app/token-pemasangan.txt</code>
            dimusnahkan otomatis setelah pemasangan berhasil, dan installer
            terkunci permanen.
        </p>
    </div>
</div>
</body>
</html>
