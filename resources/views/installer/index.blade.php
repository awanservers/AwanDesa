<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
        @include('partials.favicon')
    <meta name="robots" content="noindex, nofollow">
    <title>Pasang AwanDesa</title>
    {{-- Blade mandiri tanpa aset build: installer harus jalan sebelum
         aplikasi terpasang, jadi CSS/JS ditulis langsung di halaman ini. --}}
    <style>
        :root { color-scheme: dark; }
        * { box-sizing: border-box; }
        body {
            margin: 0; padding: 32px 16px 64px;
            background: radial-gradient(1100px 520px at 50% -10%, #0b2b4d 0%, #050f1f 55%, #030a17 100%);
            color: #e2e8f0;
            font-family: "Segoe UI", system-ui, -apple-system, Roboto, "Helvetica Neue", Arial, sans-serif;
            line-height: 1.55;
        }
        .wadah { max-width: 860px; margin: 0 auto; }
        .merek { text-align: center; margin-bottom: 8px; }
        .merek .logo {
            display: inline-flex; align-items: center; justify-content: center;
            width: 54px; height: 54px; border-radius: 16px; font-size: 26px; font-weight: 800;
            color: #04222e; background: linear-gradient(135deg, #22d3ee, #2dd4bf);
            box-shadow: 0 10px 30px rgba(34, 211, 238, .35);
        }
        h1 { margin: 14px 0 4px; font-size: 30px; letter-spacing: -.02em; }
        .subjudul { margin: 0 0 26px; color: #94a3b8; text-align: center; }
        .langkah {
            display: flex; flex-wrap: wrap; gap: 8px; justify-content: center;
            margin: 0 0 22px; padding: 0; list-style: none;
        }
        .langkah li {
            padding: 7px 14px; border-radius: 999px; font-size: 13.5px; font-weight: 600;
            color: #94a3b8; background: rgba(15, 42, 74, .65); border: 1px solid #1e3a5f;
        }
        .langkah li.aktif { color: #04222e; background: linear-gradient(135deg, #22d3ee, #2dd4bf); border-color: transparent; }
        .langkah li.selesai { color: #67e8f9; border-color: #155e75; }
        .kartu {
            background: rgba(8, 25, 47, .88); border: 1px solid #1e3a5f; border-radius: 20px;
            padding: 28px; margin-bottom: 20px; box-shadow: 0 24px 60px rgba(0, 0, 0, .45);
        }
        .kartu h2 { margin: 0 0 6px; font-size: 21px; }
        .kartu .keterangan { margin: 0 0 20px; color: #94a3b8; font-size: 14.5px; }
        html.js .panel { display: none; }
        html.js .panel.tampil { display: block; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th, td { text-align: left; padding: 10px 8px; border-bottom: 1px solid #16304f; vertical-align: top; }
        th { color: #7dd3fc; font-size: 12.5px; text-transform: uppercase; letter-spacing: .06em; }
        .lencana {
            display: inline-block; padding: 2px 10px; border-radius: 999px;
            font-size: 12px; font-weight: 700; white-space: nowrap;
        }
        .lulus { color: #052e22; background: #34d399; }
        .peringatan { color: #3a2a02; background: #fbbf24; }
        .gagal { color: #3b0a0a; background: #f87171; }
        .cara { color: #94a3b8; font-size: 13px; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        @media (max-width: 640px) { .grid { grid-template-columns: 1fr; } .kartu { padding: 20px; } }
        .kolom-penuh { grid-column: 1 / -1; }
        label { display: block; font-size: 13.5px; font-weight: 600; margin-bottom: 6px; color: #cbd5e1; }
        label .opsional { color: #64748b; font-weight: 400; }
        input {
            width: 100%; padding: 11px 13px; border-radius: 12px; font-size: 15px;
            color: #f1f5f9; background: #06182e; border: 1px solid #1e3a5f; outline: none;
        }
        input:focus { border-color: #22d3ee; box-shadow: 0 0 0 3px rgba(34, 211, 238, .25); }
        .bantuan { margin: 6px 0 0; font-size: 13px; color: #64748b; }
        .salah { margin: 6px 0 0; font-size: 13px; color: #fca5a5; }
        .tombol-baris { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 24px; }
        .tombol-baris .spacer { flex: 1; }
        button, .tombol {
            padding: 12px 22px; border-radius: 12px; border: 1px solid #1e3a5f; cursor: pointer;
            font-size: 15px; font-weight: 700; color: #e2e8f0; background: #0b2440;
            text-decoration: none; display: inline-block;
        }
        button:hover, .tombol:hover { border-color: #22d3ee; }
        button.utama, .tombol.utama {
            color: #04222e; border-color: transparent;
            background: linear-gradient(135deg, #22d3ee, #2dd4bf);
        }
        button:disabled { opacity: .45; cursor: not-allowed; }
        .kotak-salah, .kotak-info, .kotak-oke {
            border-radius: 14px; padding: 14px 18px; margin-bottom: 20px; font-size: 14.5px;
        }
        .kotak-salah { background: rgba(127, 29, 29, .35); border: 1px solid #991b1b; color: #fecaca; }
        .kotak-info { background: rgba(12, 74, 110, .35); border: 1px solid #155e75; color: #bae6fd; }
        .kotak-oke { background: rgba(6, 78, 59, .35); border: 1px solid #065f46; color: #a7f3d0; }
        .kotak-salah ul { margin: 6px 0 0; padding-left: 20px; }
        .hasil-tes { margin-top: 16px; display: none; }
        .hasil-tes.tampil { display: block; }
        .kaki { text-align: center; color: #475569; font-size: 13px; margin-top: 8px; }
    </style>
</head>
<body>
<div class="wadah">
    <div class="merek"><span class="logo">A</span></div>
    <h1 style="text-align:center">Pasang AwanDesa</h1>
    <p class="subjudul">Sistem Informasi Desa &mdash; pemasangan sekali jalan untuk hosting cPanel/DirectAdmin/aaPanel.</p>

    <ol class="langkah" id="navigasi-langkah">
        <li data-nav="1" class="aktif">1. Periksa server</li>
        <li data-nav="2">2. Database</li>
        <li data-nav="3">3. Identitas desa</li>
        <li data-nav="4">4. Akun admin</li>
        <li data-nav="5">5. Selesai</li>
    </ol>

    @if ($errors->any())
        <div class="kotak-salah" role="alert">
            <strong>Pemasangan belum dapat dilanjutkan.</strong>
            <ul>
                @foreach ($errors->all() as $pesan)
                    <li>{{ $pesan }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('installer.store', [], false) }}" id="form-installer" novalidate>
        @csrf

        {{-- Langkah 1: periksa server --}}
        <section class="kartu panel tampil" data-panel="1">
            <h2>Periksa server</h2>
            <p class="keterangan">
                Syarat hosting diperiksa satu per satu. Item bertanda
                <span class="lencana gagal">Gagal</span> wajib diperbaiki dulu;
                <span class="lencana peringatan">Peringatan</span> boleh dilanjutkan
                tetapi sebaiknya diperbaiki.
            </p>
            <table>
                <thead>
                    <tr><th>Pemeriksaan</th><th>Status</th><th>Saat ini</th><th>Syarat &amp; cara memperbaiki</th></tr>
                </thead>
                <tbody>
                    @foreach ($pemeriksaan as $item)
                        <tr>
                            <td><strong>{{ $item['nama'] }}</strong></td>
                            <td>
                                <span class="lencana {{ $item['status'] }}">
                                    {{ ['lulus' => 'Lulus', 'peringatan' => 'Peringatan', 'gagal' => 'Gagal'][$item['status']] }}
                                </span>
                            </td>
                            <td>{{ $item['nilai'] }}</td>
                            <td>
                                {{ $item['syarat'] }}
                                @if ($item['status'] !== 'lulus')
                                    <div class="cara">{{ $item['cara'] }}</div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @unless ($kritisLulus)
                <div class="kotak-salah" style="margin-top:18px">
                    Ada syarat wajib yang belum terpenuhi. Perbaiki item bertanda
                    Gagal mengikuti petunjuknya, lalu muat ulang halaman ini.
                </div>
            @endunless
            <div class="tombol-baris">
                <span class="spacer"></span>
                <button type="button" class="utama" data-lanjut="2" @disabled(! $kritisLulus)>Lanjut ke database</button>
            </div>
        </section>

        {{-- Langkah 2: database --}}
        <section class="kartu panel" data-panel="2">
            <h2>Database</h2>
            <p class="keterangan">
                Buat database dan user database di panel hosting
                (cPanel/DirectAdmin/aaPanel, menu database MySQL/MariaDB),
                tambahkan user ke database dengan hak <strong>All Privileges</strong>,
                lalu isi datanya di sini. Kata sandi database tidak pernah ditampilkan kembali.
            </p>
            <div class="grid">
                <div>
                    <label for="db_host">Host database</label>
                    <input id="db_host" name="db_host" value="{{ old('db_host', 'localhost') }}" required autocomplete="off">
                    <p class="bantuan">Biasanya <code>localhost</code>.</p>
                    @error('db_host') <p class="salah">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="db_port">Port</label>
                    <input id="db_port" name="db_port" type="number" min="1" max="65535" value="{{ old('db_port', 3306) }}" required>
                    @error('db_port') <p class="salah">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="db_nama">Nama database</label>
                    <input id="db_nama" name="db_nama" value="{{ old('db_nama') }}" required autocomplete="off" placeholder="mis. desaku_awandesa">
                    @error('db_nama') <p class="salah">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="db_username">Username database</label>
                    <input id="db_username" name="db_username" value="{{ old('db_username') }}" required autocomplete="off" placeholder="mis. desaku_admin">
                    @error('db_username') <p class="salah">{{ $message }}</p> @enderror
                </div>
                <div class="kolom-penuh">
                    <label for="db_password">Kata sandi database</label>
                    <input id="db_password" name="db_password" type="password" autocomplete="new-password">
                    @error('db_password') <p class="salah">{{ $message }}</p> @enderror
                </div>
            </div>
            <div class="grid" style="margin-top:16px">
                <div class="kolom-penuh">
                    <label for="app_url">Alamat aplikasi (domain desa)</label>
                    <input id="app_url" name="app_url" type="url" value="{{ $appUrlAwal }}" required>
                    <p class="bantuan">Konfirmasi alamat resmi aplikasi, misalnya https://desa.example.id. Alamat ini disimpan sebagai APP_URL.</p>
                    @error('app_url') <p class="salah">{{ $message }}</p> @enderror
                </div>
            </div>
            <div id="hasil-tes" class="hasil-tes" role="status"></div>
            <div class="tombol-baris">
                <button type="button" data-kembali="1">Kembali</button>
                <button type="button" id="tombol-tes">Tes koneksi</button>
                <span class="spacer"></span>
                <button type="button" class="utama" data-lanjut="3">Lanjut ke identitas desa</button>
            </div>
        </section>

        {{-- Langkah 3: identitas desa --}}
        <section class="kartu panel" data-panel="3">
            <h2>Identitas desa</h2>
            <p class="keterangan">Identitas ini tampil di aplikasi dan kop surat; masih dapat diubah nanti di Pengaturan.</p>
            <div class="grid">
                <div>
                    <label for="nama_desa">Nama desa</label>
                    <input id="nama_desa" name="nama_desa" value="{{ old('nama_desa') }}" required>
                    @error('nama_desa') <p class="salah">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="kecamatan">Kecamatan</label>
                    <input id="kecamatan" name="kecamatan" value="{{ old('kecamatan') }}" required>
                    @error('kecamatan') <p class="salah">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="kabupaten">Kabupaten/Kota</label>
                    <input id="kabupaten" name="kabupaten" value="{{ old('kabupaten') }}" required>
                    @error('kabupaten') <p class="salah">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="provinsi">Provinsi</label>
                    <input id="provinsi" name="provinsi" value="{{ old('provinsi') }}" required>
                    @error('provinsi') <p class="salah">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="kode_wilayah">Kode wilayah <span class="opsional">(opsional)</span></label>
                    <input id="kode_wilayah" name="kode_wilayah" value="{{ old('kode_wilayah') }}" placeholder="mis. 32.01.01.2001">
                    @error('kode_wilayah') <p class="salah">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="nama_kepala_desa">Nama kepala desa <span class="opsional">(opsional)</span></label>
                    <input id="nama_kepala_desa" name="nama_kepala_desa" value="{{ old('nama_kepala_desa') }}">
                    @error('nama_kepala_desa') <p class="salah">{{ $message }}</p> @enderror
                </div>
                <div class="kolom-penuh">
                    <label for="alamat">Alamat kantor desa <span class="opsional">(opsional)</span></label>
                    <input id="alamat" name="alamat" value="{{ old('alamat') }}">
                    @error('alamat') <p class="salah">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="telepon">Telepon <span class="opsional">(opsional)</span></label>
                    <input id="telepon" name="telepon" value="{{ old('telepon') }}">
                    @error('telepon') <p class="salah">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="email_desa">Email desa <span class="opsional">(opsional)</span></label>
                    <input id="email_desa" name="email_desa" type="email" value="{{ old('email_desa') }}">
                    @error('email_desa') <p class="salah">{{ $message }}</p> @enderror
                </div>
                <div class="kolom-penuh">
                    <label for="website">Website <span class="opsional">(opsional)</span></label>
                    <input id="website" name="website" type="url" value="{{ old('website') }}" placeholder="https://">
                    @error('website') <p class="salah">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="turnstile_site_key">Site key captcha Turnstile <span class="opsional">(opsional)</span></label>
                    <input id="turnstile_site_key" name="turnstile_site_key" value="{{ old('turnstile_site_key') }}" autocomplete="off">
                    <p class="bantuan">Dari dashboard Cloudflare Turnstile. Kosongkan site key dan secret key untuk tanpa captcha; dapat diisi nanti di Pengaturan Desa.</p>
                    @error('turnstile_site_key') <p class="salah">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="turnstile_secret_key">Secret key captcha Turnstile <span class="opsional">(opsional)</span></label>
                    <input id="turnstile_secret_key" name="turnstile_secret_key" type="password" autocomplete="new-password">
                    <p class="bantuan">Tersimpan terenkripsi dan tidak pernah ditampilkan kembali.</p>
                    @error('turnstile_secret_key') <p class="salah">{{ $message }}</p> @enderror
                </div>
            </div>
            <div class="tombol-baris">
                <button type="button" data-kembali="2">Kembali</button>
                <span class="spacer"></span>
                <button type="button" class="utama" data-lanjut="4">Lanjut ke akun admin</button>
            </div>
        </section>

        {{-- Langkah 4: akun admin pertama --}}
        <section class="kartu panel" data-panel="4">
            <h2>Akun admin pertama</h2>
            <p class="keterangan">
                Akun ini memegang seluruh izin. Simpan kata sandinya di tempat aman;
                kata sandi minimal 10 karakter.
            </p>
            <div class="grid">
                <div>
                    <label for="admin_nama">Nama tampil</label>
                    <input id="admin_nama" name="admin_nama" value="{{ old('admin_nama') }}" required autocomplete="name">
                    @error('admin_nama') <p class="salah">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="admin_username">Username</label>
                    <input id="admin_username" name="admin_username" value="{{ old('admin_username') }}" required autocomplete="username">
                    <p class="bantuan">Huruf kecil, angka, titik, garis bawah, tanda hubung.</p>
                    @error('admin_username') <p class="salah">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="admin_password">Kata sandi</label>
                    <input id="admin_password" name="admin_password" type="password" required minlength="10" autocomplete="new-password">
                    @error('admin_password') <p class="salah">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="admin_password_confirmation">Ulangi kata sandi</label>
                    <input id="admin_password_confirmation" name="admin_password_confirmation" type="password" required minlength="10" autocomplete="new-password">
                </div>
            </div>
            <div class="kotak-info" style="margin-top:20px">
                Menekan <strong>Pasang sekarang</strong> akan menulis berkas .env,
                membuat tabel database, mengisi peran dan izin, membuat akun admin,
                memusnahkan berkas token pemasangan, lalu mengunci installer ini permanen.
            </div>
            <div class="tombol-baris">
                <button type="button" data-kembali="3">Kembali</button>
                <span class="spacer"></span>
                <button type="submit" class="utama" id="tombol-pasang" @disabled(! $kritisLulus)>Pasang sekarang</button>
            </div>
        </section>
    </form>

    <p class="kaki">AwanDesa &mdash; installer terkunci permanen setelah pemasangan selesai.</p>
</div>

<script>
    document.documentElement.classList.add('js');

    var panelAwal = {{ $panelAwal }};

    function tampilkanPanel(nomor) {
        document.querySelectorAll('.panel').forEach(function (panel) {
            panel.classList.toggle('tampil', panel.dataset.panel === String(nomor));
        });
        document.querySelectorAll('#navigasi-langkah li').forEach(function (item) {
            var n = Number(item.dataset.nav);
            item.classList.toggle('aktif', n === nomor);
            item.classList.toggle('selesai', n < nomor);
        });
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function panelValid(nomor) {
        var panel = document.querySelector('[data-panel="' + nomor + '"]');
        var masukan = panel.querySelectorAll('input[required]');
        for (var i = 0; i < masukan.length; i++) {
            if (!masukan[i].checkValidity()) {
                masukan[i].reportValidity();
                return false;
            }
        }
        return true;
    }

    document.querySelectorAll('[data-lanjut]').forEach(function (tombol) {
        tombol.addEventListener('click', function () {
            var tujuan = Number(tombol.dataset.lanjut);
            if (panelValid(tujuan - 1)) tampilkanPanel(tujuan);
        });
    });
    document.querySelectorAll('[data-kembali]').forEach(function (tombol) {
        tombol.addEventListener('click', function () {
            tampilkanPanel(Number(tombol.dataset.kembali));
        });
    });

    document.getElementById('tombol-tes').addEventListener('click', function () {
        var tombol = this;
        var hasil = document.getElementById('hasil-tes');
        if (!panelValid(2)) return;

        tombol.disabled = true;
        tombol.textContent = 'Menghubungi database...';
        hasil.className = 'hasil-tes tampil kotak-info';
        hasil.textContent = 'Sedang mengetes koneksi database...';

        var data = new FormData();
        ['db_host', 'db_port', 'db_nama', 'db_username', 'db_password'].forEach(function (nama) {
            data.append(nama, document.getElementById(nama).value);
        });
        data.append('_token', document.querySelector('input[name="_token"]').value);

        fetch(@json(route('installer.tes-database', [], false)), {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: data
        }).then(function (respons) {
            return respons.json().catch(function () { return {}; }).then(function (json) {
                return { status: respons.status, json: json };
            });
        }).then(function (r) {
            var pesan = r.json.pesan;
            if (!pesan && r.json.errors) {
                pesan = Object.values(r.json.errors).flat().join(' ');
            }
            if (r.status === 429) pesan = 'Terlalu banyak percobaan. Tunggu satu menit lalu coba lagi.';
            if (r.status === 403) pesan = 'AwanDesa sudah terpasang; installer terkunci permanen.';
            hasil.className = 'hasil-tes tampil ' + (r.json.ok ? 'kotak-oke' : 'kotak-salah');
            hasil.textContent = pesan || 'Tes koneksi gagal. Periksa kembali isian database.';
        }).catch(function () {
            hasil.className = 'hasil-tes tampil kotak-salah';
            hasil.textContent = 'Tes koneksi tidak sampai ke server aplikasi. Periksa koneksi internet Anda lalu coba lagi; isian database belum tentu salah.';
        }).finally(function () {
            tombol.disabled = false;
            tombol.textContent = 'Tes koneksi';
        });
    });

    document.getElementById('form-installer').addEventListener('submit', function () {
        var tombol = document.getElementById('tombol-pasang');
        tombol.disabled = true;
        tombol.textContent = 'Memasang, mohon tunggu...';
    });

    tampilkanPanel(panelAwal);
</script>
</body>
</html>
