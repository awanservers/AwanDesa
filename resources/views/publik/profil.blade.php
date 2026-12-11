{{--
    Profil publik: identitas desa dan perangkat aktif. Kepala desa
    tampil menonjol, perangkat lain kisi foto/nama/jabatan. Hanya
    nama, jabatan, foto yang tampil; data pribadi tidak lewat sini
    (ProfilController). Tanpa foto tampil inisial, bukan kotak kosong.
--}}
@extends('publik.layout')

@php
    $namaDesa = $desa?->nama_desa ? 'Desa '.$desa->nama_desa : 'Website Desa';
    $wilayah = collect([
        $desa?->kecamatan ? 'Kecamatan '.$desa->kecamatan : null,
        $desa?->kabupaten,
        $desa?->provinsi,
    ])->filter()->implode(', ');
    $identitas = array_filter([
        'Desa' => $desa?->nama_desa,
        'Kecamatan' => $desa?->kecamatan,
        'Kabupaten' => $desa?->kabupaten,
        'Provinsi' => $desa?->provinsi,
        'Alamat kantor' => $desa?->alamat
            ? $desa->alamat.($desa->kode_pos ? ' '.$desa->kode_pos : '')
            : null,
        'Telepon kantor' => $desa?->telepon,
        'Email' => $desa?->email,
    ]);
    $inisial = fn (string $nama): string => collect(preg_split('/\s+/', trim($nama)) ?: [])
        ->filter(fn (string $kata): bool => preg_match('/\p{L}/u', $kata) === 1)
        ->take(2)
        ->map(fn (string $kata): string => mb_strtoupper(mb_substr($kata, 0, 1)))
        ->implode('');
@endphp

@section('judul', 'Profil '.$namaDesa.($wilayah !== '' ? ', '.$wilayah : ''))
@section('deskripsi', 'Profil '.$namaDesa.($wilayah !== '' ? ', '.$wilayah : '').': identitas desa dan perangkat desa aktif.')

@push('gaya')
<style>
    .profil-identitas {
        display: grid; grid-template-columns: 400px 1fr; gap: 28px;
        align-items: stretch;
    }
    .identitas-desa {
        background: #ffffff; border: 1px solid var(--garis);
        border-radius: 16px; box-shadow: var(--bayang-kartu);
        padding: 8px 24px; height: 100%;
    }
    .identitas-desa dl { margin: 0; }
    .identitas-desa .baris {
        display: grid; grid-template-columns: 130px 1fr; gap: 16px;
        padding: 12px 0; border-bottom: 1px solid var(--garis);
    }
    .identitas-desa .baris:last-child { border-bottom: 0; }
    .identitas-desa dt { font-weight: 700; color: var(--aksen-gelap); }
    .identitas-desa dd { margin: 0; min-width: 0; overflow-wrap: anywhere; }
    .profil-teks {
        background: #ffffff; border: 1px solid var(--garis);
        border-radius: 16px; box-shadow: var(--bayang-kartu);
        padding: 24px 28px; height: 100%;
        display: flex; flex-direction: column; justify-content: center;
    }
    .profil-teks p { margin: 0 0 16px; max-width: 62ch; }
    .profil-teks p:last-child { margin-bottom: 0; }

    .kepala-desa {
        display: grid; grid-template-columns: 132px 1fr; gap: 26px;
        align-items: center; background: #ffffff;
        border: 1px solid var(--garis);
        border-radius: 18px; box-shadow: var(--bayang-kartu);
        padding: 26px 30px; margin-bottom: 24px;
    }
    .kepala-desa figure, .perangkat-satu figure { margin: 0; }
    .kepala-desa img {
        display: block; width: 132px; height: 132px;
        object-fit: cover; border-radius: 50%;
        border: 4px solid var(--aksen-muda);
    }
    .kepala-desa .inisial { width: 132px; height: 132px; border-radius: 50%; font-size: 44px; }
    .kepala-desa .jabatan {
        margin: 0 0 6px; font-weight: 700; color: var(--aksen);
        text-transform: uppercase; letter-spacing: .06em; font-size: 13px;
    }
    .kepala-desa h3 {
        margin: 0; font-family: Georgia, "Times New Roman", serif;
        font-size: clamp(26px, 3.5vw, 36px); line-height: 1.2; color: var(--navy);
    }
    .inisial {
        display: flex; align-items: center; justify-content: center;
        background: var(--aksen-gelap);
        color: #ffffff;
        font-family: Georgia, "Times New Roman", serif;
        font-weight: 700; line-height: 1;
    }

    .perangkat-kisi {
        display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px;
    }
    .perangkat-satu {
        background: #ffffff; border: 1px solid var(--garis);
        border-radius: 16px; box-shadow: var(--bayang-kartu);
        padding: 22px 16px; text-align: center;
    }
    .perangkat-satu img {
        display: block; width: 88px; height: 88px; object-fit: cover;
        border-radius: 50%; border: 3px solid var(--aksen-muda);
        margin: 0 auto 14px;
    }
    .perangkat-satu .inisial {
        width: 88px; height: 88px; border-radius: 50%;
        margin: 0 auto 14px; font-size: 30px;
    }
    .perangkat-satu h3 { margin: 0; font-size: 18px; line-height: 1.35; color: var(--navy); }
    .perangkat-satu p { margin: 2px 0 0; color: var(--tinta-lembut); font-size: 15px; }

    @media (max-width: 900px) {
        .profil-identitas { grid-template-columns: 1fr; gap: 24px; }
        .perangkat-kisi { grid-template-columns: repeat(3, 1fr); }
    }
    @media (max-width: 640px) {
        .kepala-desa { grid-template-columns: 96px 1fr; gap: 18px; padding: 20px; }
        .kepala-desa img, .kepala-desa .inisial { width: 96px; height: 96px; font-size: 34px; }
        .perangkat-kisi { grid-template-columns: repeat(2, 1fr); }
    }
    @media (max-width: 420px) {
        .identitas-desa .baris { grid-template-columns: 1fr; gap: 2px; }
        .kepala-desa { grid-template-columns: 84px 1fr; }
        .kepala-desa img, .kepala-desa .inisial { width: 84px; height: 84px; }
    }
</style>
@endpush

@section('isi')
    <section class="wadah kepala-halaman" aria-labelledby="judul-profil">
        <h1 id="judul-profil">Profil {{ $namaDesa }}</h1>
        <p class="pengantar">{{ 'Identitas desa dan perangkat desa yang sedang bertugas'
            .($wilayah !== '' ? ' di '.$wilayah : '').'.' }}</p>
    </section>

    <section class="bagian" aria-labelledby="judul-identitas">
        <div class="wadah">
            <div class="kepala-bagian">
                <h2 id="judul-identitas">Identitas Desa</h2>
            </div>
            <div class="profil-identitas">
                @if ($identitas !== [])
                    <div class="identitas-desa">
                        <dl>
                            @foreach ($identitas as $label => $nilai)
                                <div class="baris">
                                    <dt>{{ $label }}</dt>
                                    <dd>
                                        @if ($label === 'Telepon kantor')
                                            <a href="tel:{{ preg_replace('/[^0-9+]/', '', $nilai) }}">{{ $nilai }}</a>
                                        @elseif ($label === 'Email')
                                            <a href="mailto:{{ $nilai }}">{{ $nilai }}</a>
                                        @else
                                            {{ $nilai }}
                                        @endif
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    </div>
                @else
                    <p class="kosong">Identitas desa belum diisi operator.</p>
                @endif
                <div class="profil-teks">
                    @if ($desa?->sambutan_kepala_desa)
                        <p>{{ $desa->sambutan_kepala_desa }}</p>
                        @if ($desa->nama_kepala_desa)
                            <p><strong>{{ $desa->nama_kepala_desa }}</strong>, Kepala {{ $namaDesa }}.</p>
                        @endif
                    @elseif ($sambutan_kepala_disembunyikan ?? false)
                        <p>
                            Halaman ini memuat identitas {{ $namaDesa }} dan
                            perangkat desa yang masih menjabat.
                        </p>
                    @else
                        <p>
                            Halaman ini memuat identitas {{ $namaDesa }} dan
                            perangkat desa yang masih menjabat. Sambutan kepala desa dapat
                            dibaca di <a href="{{ route('publik.beranda') }}">beranda</a>.
                        </p>
                    @endif
                </div>
            </div>
        </div>
    </section>

    <section class="bagian" aria-labelledby="judul-perangkat">
        <div class="wadah">
            <div class="kepala-bagian">
                <h2 id="judul-perangkat">Perangkat Desa</h2>
            </div>
            @if (! $ada_perangkat)
                <p class="kosong">Belum ada perangkat desa yang masih menjabat dan tercatat. Nama dan jabatan perangkat akan tampil di sini setelah diisi operator.</p>
            @else
                @if ($kepala_desa)
                    <article class="kepala-desa">
                        <figure>
                            @if ($kepala_desa['foto_url'])
                                <img src="{{ $kepala_desa['foto_url'] }}" alt=""
                                    width="480" height="600" loading="lazy">
                            @else
                                <span class="inisial" aria-hidden="true">{{ $inisial($kepala_desa['nama']) }}</span>
                            @endif
                        </figure>
                        <div>
                            <p class="jabatan">{{ $kepala_desa['jabatan'] }}</p>
                            <h3>{{ $kepala_desa['nama'] }}</h3>
                        </div>
                    </article>
                @endif
                @if ($perangkat_lain !== [])
                    <div class="perangkat-kisi">
                        @foreach ($perangkat_lain as $satu)
                            <article class="perangkat-satu">
                                <figure>
                                    @if ($satu['foto_url'])
                                        <img src="{{ $satu['foto_url'] }}" alt=""
                                            width="480" height="600" loading="lazy">
                                    @else
                                        <span class="inisial" aria-hidden="true">{{ $inisial($satu['nama']) }}</span>
                                    @endif
                                </figure>
                                <h3>{{ $satu['nama'] }}</h3>
                                <p>{{ $satu['jabatan'] }}</p>
                            </article>
                        @endforeach
                    </div>
                @endif
            @endif
        </div>
    </section>
@endsection
