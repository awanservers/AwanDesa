<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        @include('partials.favicon')

        <title inertia>{{ config('app.name', 'AwanDesa') }}</title>

        {{-- Tetapkan tema sebelum halaman digambar agar tidak berkedip:
             preferensi akun bila login, lalu penyimpanan browser,
             lalu dark sebagai default. --}}
        <script>
            (function () {
                var temaAkun = @json(auth()->user()?->tema);
                var tema = temaAkun;
                if (tema !== 'light' && tema !== 'dark') {
                    try {
                        tema = window.localStorage.getItem('awandesa-tema');
                    } catch (e) {
                        tema = null;
                    }
                }
                if (tema !== 'light' && tema !== 'dark') {
                    tema = 'dark';
                }
                document.documentElement.classList.toggle('dark', tema === 'dark');
                document.documentElement.style.colorScheme = tema;
            })();
        </script>

        <link rel="preload" href="/fonts/plus-jakarta-sans-latin.woff2" as="font" type="font/woff2" crossorigin>

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx'])
        @inertiaHead
    </head>
    <body class="antialiased">
        @inertia
    </body>
</html>
