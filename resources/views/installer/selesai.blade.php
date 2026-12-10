<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
        @include('partials.favicon')
    <meta name="robots" content="noindex, nofollow">
    <title>AwanDesa Terpasang</title>
    <style>
        :root { color-scheme: dark; }
        * { box-sizing: border-box; }
        body {
            margin: 0; padding: 48px 16px 64px;
            background: radial-gradient(1100px 520px at 50% -10%, #0b2b4d 0%, #050f1f 55%, #030a17 100%);
            color: #e2e8f0;
            font-family: "Segoe UI", system-ui, -apple-system, Roboto, "Helvetica Neue", Arial, sans-serif;
            line-height: 1.6;
        }
        .wadah { max-width: 640px; margin: 0 auto; text-align: center; }
        .logo {
            display: inline-flex; align-items: center; justify-content: center;
            width: 64px; height: 64px; border-radius: 20px; font-size: 32px; font-weight: 800;
            color: #052e22; background: linear-gradient(135deg, #34d399, #2dd4bf);
            box-shadow: 0 10px 30px rgba(52, 211, 153, .35);
        }
        h1 { margin: 18px 0 6px; font-size: 30px; letter-spacing: -.02em; }
        .subjudul { margin: 0 0 26px; color: #94a3b8; }
        .kartu {
            background: rgba(8, 25, 47, .88); border: 1px solid #1e3a5f; border-radius: 20px;
            padding: 28px; text-align: left; box-shadow: 0 24px 60px rgba(0, 0, 0, .45);
        }
        .kartu p { margin: 0 0 14px; }
        code {
            background: #06182e; border: 1px solid #1e3a5f; border-radius: 8px;
            padding: 2px 8px; color: #67e8f9; font-size: 14px;
        }
        .tombol {
            display: inline-block; margin-top: 10px; padding: 13px 26px; border-radius: 12px;
            font-size: 16px; font-weight: 700; text-decoration: none; color: #04222e;
            background: linear-gradient(135deg, #22d3ee, #2dd4bf);
        }
        .catatan { color: #94a3b8; font-size: 14px; }
        .peringatan-captcha { color: #fde68a; background: rgba(251, 191, 36, .12); border: 1px solid #b45309; border-radius: 12px; padding: 12px 16px; }
        .langkah { display: flex; flex-wrap: wrap; gap: 8px; justify-content: center; margin: 0 0 22px; padding: 0; list-style: none; }
        .langkah li {
            padding: 7px 14px; border-radius: 999px; font-size: 13.5px; font-weight: 600;
            color: #67e8f9; background: rgba(15, 42, 74, .65); border: 1px solid #155e75;
        }
        .langkah li.aktif { color: #052e22; background: linear-gradient(135deg, #34d399, #2dd4bf); border-color: transparent; }
    </style>
</head>
<body>
<div class="wadah">
    <span class="logo">&#10003;</span>
    <h1>Selesai &mdash; AwanDesa terpasang</h1>
    <p class="subjudul">Desa {{ $namaDesa }} siap memakai AwanDesa.</p>

    <ol class="langkah">
        <li>1. Periksa server</li>
        <li>2. Database</li>
        <li>3. Identitas desa</li>
        <li>4. Akun admin</li>
        <li class="aktif">5. Selesai</li>
    </ol>

    <div class="kartu">
        <p>Username admin: <code>{{ $username }}</code></p>
        <p>Masuk dengan username tersebut dan kata sandi yang baru dibuat. Catat username ini; halaman ini tidak tampil lagi.</p>
        @if (!empty($peringatanCaptcha))
            <p class="peringatan-captcha" role="alert">{{ $peringatanCaptcha }}</p>
        @endif
        <p class="catatan">
            Installer sekarang terkunci permanen. Berkas
            <code>storage/app/terpasang.lock</code> jangan dihapus &mdash; berkas itu
            menjaga installer tetap terkunci. Simpan kata sandi admin di tempat aman.
        </p>
        <a class="tombol" href="{{ route('login', [], false) }}">Masuk ke AwanDesa</a>
    </div>
</div>
</body>
</html>
