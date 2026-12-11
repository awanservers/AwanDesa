{{--
    Form pengaduan warga publik (v0.4.0 task 3). Arah desain
    mengikuti layout publik (antislop DURING, ENERGY 1 / RHYTHM 2 /
    MOTION 1): form satu kolom ringkas di kartu putih, keterangan
    privasi di samping pada desktop dan menumpuk di HP, satu aksen
    hijau desa, tanpa garis aksen kiri dan tanpa blok kosong.
    Pengaduan tidak tampil publik; nama dan HP hanya untuk panel
    berizin.
--}}
@extends('publik.layout')

@php
    $namaDesa = $desa?->nama_desa ? 'Desa '.$desa->nama_desa : 'Website Desa';
@endphp

@section('judul', 'Pengaduan Warga '.$namaDesa)
@section('deskripsi', 'Sampaikan pengaduan tentang infrastruktur, kebersihan, keamanan, atau pelayanan '.$namaDesa.'. Pengaduan tidak ditampilkan di website.')

@push('gaya')
<style>
    .pengaduan-susun {
        display: grid; grid-template-columns: minmax(0, 680px) minmax(0, 320px);
        gap: 28px; align-items: start; margin-top: 32px;
    }
    .pengaduan-kartu {
        background: #ffffff; border: 1px solid var(--garis);
        border-radius: 16px; box-shadow: var(--bayang-kartu);
        padding: 26px;
    }
    .pengaduan-sukses, .pengaduan-galat-umum {
        margin: 0 0 22px; padding: 14px 18px; border-radius: 12px;
        border: 1px solid; font-size: 15.5px;
    }
    .pengaduan-sukses {
        background: var(--aksen-muda); border-color: #b9d2be;
        color: var(--aksen-gelap); font-weight: 600;
    }
    .pengaduan-galat-umum {
        background: #fdf1f1; border-color: #e5b4b4; color: #7c1d1d;
        font-weight: 600;
    }
    .isian { margin-bottom: 20px; scroll-margin-top: var(--ruang-gulir); }
    .isian label {
        display: block; margin-bottom: 7px; font-weight: 700;
        color: var(--navy);
    }
    .isian .wajib { color: #b3261e; }
    .isian .petunjuk {
        margin: 0 0 7px; font-size: 14px; color: var(--tinta-lembut);
    }
    .isian input[type="text"], .isian input[type="tel"],
    .isian select, .isian textarea {
        display: block; width: 100%; min-height: 50px;
        padding: 11px 14px; font: inherit; font-size: 16px;
        color: var(--tinta); background: #ffffff;
        border: 1px solid #aebbae; border-radius: 10px;
    }
    .isian textarea { min-height: 150px; resize: vertical; }
    .isian input[type="file"] {
        display: block; width: 100%; min-height: 50px;
        padding: 11px 14px; font: inherit; font-size: 15px;
        color: var(--tinta); background: var(--latar);
        border: 1px dashed #aebbae; border-radius: 10px; cursor: pointer;
    }
    .isian input:focus-visible, .isian select:focus-visible,
    .isian textarea:focus-visible {
        outline: 3px solid var(--aksen); outline-offset: 1px;
        border-color: var(--aksen);
    }
    .isian [aria-invalid="true"] { border-color: #b3261e; }
    .isian .galat {
        margin: 7px 0 0; font-size: 14.5px; font-weight: 600;
        color: #b3261e;
    }
    .isian-dua {
        display: grid; grid-template-columns: 1fr 1fr; gap: 0 18px;
    }
    .jebakan {
        position: absolute; left: -9999px; width: 1px; height: 1px;
        overflow: hidden;
    }
    .turnstile-wadah { margin-bottom: 20px; max-width: 100%; }
    .turnstile-gagal { margin: 8px 0 0; font-weight: 600; color: #b3261e; }
    .pengaduan-kirim {
        display: inline-flex; align-items: center; justify-content: center;
        min-height: 54px; padding: 13px 30px; border: 0;
        border-radius: 10px; background: var(--aksen); color: #ffffff;
        font: inherit; font-size: 16.5px; font-weight: 700;
        cursor: pointer;
    }
    .pengaduan-kirim:hover { background: var(--aksen-gelap); }
    .pengaduan-kirim:active { background: var(--aksen-gelap); }
    .pengaduan-kirim:disabled {
        background: #8fa596; cursor: not-allowed;
    }
    .pengaduan-catatan h2 {
        margin: 0 0 14px; font-size: 19px; color: var(--navy);
        font-family: Georgia, "Times New Roman", serif;
    }
    .pengaduan-catatan ul {
        margin: 0; padding: 0; list-style: none;
        display: grid; gap: 14px;
    }
    .pengaduan-catatan li {
        background: #ffffff; border: 1px solid var(--garis);
        border-radius: 14px; padding: 16px 18px; font-size: 15px;
    }
    .pengaduan-catatan strong { color: var(--navy); }
    .pengaduan-catatan p { margin: 4px 0 0; color: var(--tinta-lembut); }
    .pengaduan-catatan .tautan-kontak {
        display: inline-flex; align-items: center; min-height: 44px;
        font-weight: 700;
    }
    @media (max-width: 900px) {
        .pengaduan-susun { grid-template-columns: 1fr; }
    }
    @media (max-width: 560px) {
        .pengaduan-kartu { padding: 20px 16px; }
        .isian-dua { grid-template-columns: 1fr; }
        .pengaduan-kirim { width: 100%; }
    }
</style>
@endpush

@section('isi')
    <section class="wadah kepala-halaman" aria-labelledby="judul-pengaduan">
        <h1 id="judul-pengaduan">Pengaduan Warga</h1>
        <p class="pengantar">
            Sampaikan keluhan atau laporan tentang keadaan di {{ $namaDesa }}.
            Pengaduan Anda tidak ditampilkan di website ini.
        </p>
    </section>

    <div class="wadah pengaduan-susun">
        <div class="pengaduan-kartu">
            @if (session('sukses'))
                <p class="pengaduan-sukses" role="status">{{ session('sukses') }}</p>
            @endif
            @error('pengaduan')
                <p class="pengaduan-galat-umum" role="alert">{{ $message }}</p>
            @enderror

            {{-- novalidate: pesan galat wajib tampil sebaris dari
                 server (Bahasa Indonesia per kolom), bukan gelembung
                 bawaan peramban yang menghalangi kirim. --}}
            <form method="post" action="{{ route('publik.pengaduan.kirim') }}"
                enctype="multipart/form-data" id="form-pengaduan" novalidate>
                @csrf

                <div class="isian-dua">
                    <div class="isian">
                        <label for="nama">Nama lengkap <span class="wajib" aria-hidden="true">*</span></label>
                        <input type="text" id="nama" name="nama" required maxlength="100"
                            autocomplete="name" value="{{ old('nama') }}"
                            @error('nama') aria-invalid="true" aria-describedby="galat-nama" @enderror>
                        @error('nama') <p class="galat" id="galat-nama">{{ $message }}</p> @enderror
                    </div>

                    <div class="isian">
                        <label for="hp">Nomor HP <span class="wajib" aria-hidden="true">*</span></label>
                        <p class="petunjuk" id="petunjuk-hp">Untuk petugas menghubungi Anda kembali.</p>
                        <input type="tel" id="hp" name="hp" required maxlength="20"
                            inputmode="tel" autocomplete="tel" placeholder="Contoh: 0812 3456 7890"
                            value="{{ old('hp') }}"
                            aria-describedby="petunjuk-hp{{ $errors->has('hp') ? ' galat-hp' : '' }}"
                            @error('hp') aria-invalid="true" @enderror>
                        @error('hp') <p class="galat" id="galat-hp">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="isian">
                    <label for="kategori">Kategori <span class="wajib" aria-hidden="true">*</span></label>
                    <select id="kategori" name="kategori" required
                        @error('kategori') aria-invalid="true" aria-describedby="galat-kategori" @enderror>
                        <option value="">Pilih kategori</option>
                        @foreach ($kategori as $slug => $label)
                            <option value="{{ $slug }}" @selected(old('kategori') === $slug)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('kategori') <p class="galat" id="galat-kategori">{{ $message }}</p> @enderror
                </div>

                <div class="isian">
                    <label for="judul">Judul pengaduan <span class="wajib" aria-hidden="true">*</span></label>
                    <input type="text" id="judul" name="judul" required maxlength="200"
                        placeholder="Contoh: Lampu jalan mati di RT 3"
                        value="{{ old('judul') }}"
                        @error('judul') aria-invalid="true" aria-describedby="galat-judul" @enderror>
                    @error('judul') <p class="galat" id="galat-judul">{{ $message }}</p> @enderror
                </div>

                <div class="isian">
                    <label for="isi">Isi pengaduan <span class="wajib" aria-hidden="true">*</span></label>
                    <p class="petunjuk" id="petunjuk-isi">
                        Jelaskan kejadiannya dan lokasinya agar petugas mudah menindaklanjuti. Tulis sebagai teks biasa; tanda atau kode yang Anda tulis tampil sebagai teks dan tidak dijalankan.
                    </p>
                    <textarea id="isi" name="isi" required maxlength="5000"
                        aria-describedby="petunjuk-isi{{ $errors->has('isi') ? ' galat-isi' : '' }}"
                        @error('isi') aria-invalid="true" @enderror>{{ old('isi') }}</textarea>
                    @error('isi') <p class="galat" id="galat-isi">{{ $message }}</p> @enderror
                </div>

                <div class="isian">
                    <label for="foto">Foto lampiran</label>
                    <p class="petunjuk" id="petunjuk-foto">
                        Opsional, maksimal 5 MB (JPG, PNG, atau WebP).
                        Data lokasi pada foto dihapus otomatis sebelum disimpan.
                    </p>
                    <input type="file" id="foto" name="foto"
                        accept="image/jpeg,image/png,image/webp"
                        aria-describedby="petunjuk-foto{{ $errors->has('foto') ? ' galat-foto' : '' }}"
                        @error('foto') aria-invalid="true" @enderror>
                    @error('foto') <p class="galat" id="galat-foto">{{ $message }}</p> @enderror
                </div>

                {{-- Honeypot anti spam: manusia tidak melihat dan
                     tidak mengisi kolom ini. --}}
                <div class="jebakan" aria-hidden="true">
                    <label for="alamat_web">Alamat web</label>
                    <input type="text" id="alamat_web" name="alamat_web"
                        tabindex="-1" autocomplete="off">
                </div>

                @if ($turnstile_site_key)
                    @include('publik.partials.turnstile', [
                        'siteKey' => $turnstile_site_key,
                        'aksi' => 'pengaduan',
                    ])
                    @error('cf-turnstile-response')
                        <p class="galat" role="alert" style="margin:-12px 0 20px;font-weight:600;color:#b3261e">{{ $message }}</p>
                    @enderror
                @endif

                <button type="submit" class="pengaduan-kirim" id="tombol-kirim">
                    Kirim pengaduan
                </button>
            </form>
        </div>

        <aside class="pengaduan-catatan" aria-labelledby="catatan-pengaduan">
            <h2 id="catatan-pengaduan">Yang perlu diketahui</h2>
            <ul>
                <li>
                    <strong>Tidak tampil di website</strong>
                    <p>Isi pengaduan, nama, dan nomor HP Anda tidak diterbitkan
                        dan tidak dapat dilihat pengunjung lain.</p>
                </li>
                <li>
                    <strong>Dihubungi petugas</strong>
                    <p>Nama dan nomor HP hanya dilihat petugas desa yang berwenang,
                        untuk menindaklanjuti dan menghubungi Anda kembali.</p>
                </li>
                <li>
                    <strong>Foto membantu</strong>
                    <p>Foto keadaan di lokasi membantu petugas menilai laporan.
                        Foto disimpan tertutup, bukan di galeri publik.</p>
                </li>
                <li>
                    <strong>Perlu bicara langsung?</strong>
                    <p>Datang atau hubungi kantor desa pada jam layanan.</p>
                    <a class="tautan-kontak" href="{{ route('publik.kontak') }}">Kontak kantor desa</a>
                </li>
            </ul>
        </aside>
    </div>

    <script>
        // Cegah kirim ganda saat koneksi lambat; tanpa skrip ini
        // form tetap jalan dan batas server tetap berlaku.
        // Isian penting (kategori, judul, isi) disimpan sebagai draf
        // sesi peramban ini saja, paling lama 30 menit: bila kiriman
        // terhalang di luar aplikasi (mis. halaman galat hosting) dan
        // warga kembali ke form, isiannya pulih dan tidak perlu
        // mengetik ulang. Nama dan nomor HP tidak ikut disimpan
        // (mudah diisi ulang, tidak perlu tertinggal di peramban
        // bersama), foto juga tidak. Draf kedaluwarsa atau format
        // lama dibersihkan; draf juga dibersihkan setelah pengaduan
        // berhasil terkirim.
        (function () {
            var form = document.getElementById('form-pengaduan');
            var tombol = document.getElementById('tombol-kirim');
            if (!form || !tombol) return;
            var kunci = 'draf-pengaduan';
            var kolom = ['kategori', 'judul', 'isi'];
            var masaDraf = 30 * 60 * 1000;
            @if (session('sukses'))
                try { sessionStorage.removeItem(kunci); } catch (e) {}
            @else
                try {
                    var draf = JSON.parse(sessionStorage.getItem(kunci) || 'null');
                    if (draf && typeof draf.kedaluwarsa === 'number'
                        && draf.kedaluwarsa > Date.now()) {
                        kolom.forEach(function (nama) {
                            var el = form.elements[nama];
                            // Isian lama dari server (galat validasi)
                            // menang atas draf sesi.
                            if (el && !el.value && typeof draf[nama] === 'string') {
                                el.value = draf[nama];
                            }
                        });
                    } else if (draf) {
                        // Kedaluwarsa atau format lama (mungkin memuat
                        // nama/HP): bersihkan, jangan dipulihkan.
                        sessionStorage.removeItem(kunci);
                    }
                } catch (e) {}
                form.addEventListener('input', function () {
                    try {
                        var isi = { kedaluwarsa: Date.now() + masaDraf };
                        kolom.forEach(function (nama) {
                            var el = form.elements[nama];
                            if (el) isi[nama] = el.value;
                        });
                        sessionStorage.setItem(kunci, JSON.stringify(isi));
                    } catch (e) {}
                });
            @endif
            form.addEventListener('submit', function () {
                tombol.disabled = true;
                tombol.textContent = 'Mengirim...';
            });
        })();
    </script>
@endsection
