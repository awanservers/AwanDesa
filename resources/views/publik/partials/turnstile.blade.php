{{--
    Widget captcha Cloudflare Turnstile untuk halaman publik Blade
    (v0.4.0). Pasangan Blade dari komponen React
    resources/js/components/turnstile.tsx: halaman publik mandiri
    tanpa aset build, jadi pola render explicit yang sama ditulis
    di sini. Token masuk ke input tersembunyi cf-turnstile-response
    dan diverifikasi server oleh TurnstileService; token
    kedaluwarsa/gagal dikosongkan lagi. Hanya dirender pemanggil
    bila captcha aktif ($siteKey terisi).
    Parameter: $siteKey, $aksi (label dashboard, mis. pengaduan).
--}}
<div class="turnstile-wadah">
    <div id="turnstile-widget" style="min-height:65px"></div>
    <input type="hidden" name="cf-turnstile-response" id="cf-turnstile-response" value="">
    <p class="turnstile-gagal" id="turnstile-gagal" role="alert" hidden>
        Kotak captcha gagal dimuat. Periksa koneksi internet Anda, lalu muat ulang halaman ini.
    </p>
</div>
<script>
    (function () {
        var wadah = document.getElementById('turnstile-widget');
        var token = document.getElementById('cf-turnstile-response');
        var gagal = document.getElementById('turnstile-gagal');
        if (!wadah || !token) return;
        function render() {
            if (!window.turnstile) { gagal.hidden = false; return; }
            window.turnstile.render(wadah, {
                sitekey: @json($siteKey),
                action: @json($aksi ?? 'pengaduan'),
                language: 'id',
                theme: 'light',
                size: 'flexible',
                callback: function (nilai) { token.value = nilai; },
                'expired-callback': function () { token.value = ''; },
                'error-callback': function () { token.value = ''; }
            });
        }
        if (window.turnstile) { render(); return; }
        var skrip = document.createElement('script');
        skrip.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
        skrip.async = true;
        skrip.defer = true;
        skrip.onload = render;
        skrip.onerror = function () { gagal.hidden = false; };
        document.head.appendChild(skrip);
    })();
</script>
