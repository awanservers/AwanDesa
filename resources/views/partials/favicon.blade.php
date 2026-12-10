{{-- Favicon AwanDesa: logo desa bila ada, ikon bawaan bila belum.
     Sengaja tanpa tautan /favicon.ico: berkas statis lama di public/
     menimpa rute dinamis di Apache (RewriteCond !-f) dan paket update
     lama tidak membawanya, jadi tab menampilkan ikon putih lama.
     PNG dinamis /ikon/ tidak tertimpa berkas statis apa pun. --}}
<link rel="icon" type="image/png" sizes="48x48" href="/ikon/favicon-48.png?v=073">
<link rel="icon" type="image/png" sizes="32x32" href="/ikon/favicon-32.png?v=073">
<link rel="icon" type="image/png" sizes="16x16" href="/ikon/favicon-16.png?v=073">
<link rel="apple-touch-icon" sizes="180x180" href="/ikon/apple-touch-icon.png?v=073">
