# AwanDesa

Sistem Informasi Desa untuk satu desa: aplikasi web Laravel 12 + Inertia + React + TypeScript + Tailwind CSS (shadcn/ui), dirancang agar dapat dipasang terpisah di desa lain dan berjalan di shared hosting cPanel.

Fondasi aplikasi sedang dibangun; fitur layanan dan data desa ditambahkan bertahap.

## Menjalankan secara lokal

Butuh PHP 8.2+ dan Node 24.

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
npm ci
npm run build
php artisan serve
```

Untuk pengembangan frontend dengan hot-reload, jalankan `npm run dev` di terminal lain.

## Tes dan build

```bash
php artisan test
npm run typecheck
npm run build
```

## Deploy ke cPanel (tanpa Node/Composer di server)

Server cPanel tidak perlu Node maupun Composer: build dilakukan di komputer lokal atau CI, lalu hasilnya diunggah.

1. Di lokal/CI: `composer install --no-dev --optimize-autoloader` dan `npm ci && npm run build`.
2. Unggah seluruh folder aplikasi (termasuk `vendor/` dan `public/build/`) ke hosting; arahkan document root domain ke folder `public/`.
3. Salin `.env.example` menjadi `.env` di server, isi konfigurasi database dan `APP_URL`, set `APP_ENV=production` dan `APP_DEBUG=false`, lalu generate `APP_KEY` (misalnya dari lokal dengan `php artisan key:generate --show` dan tempel nilainya).
4. Pastikan folder `storage/` dan `bootstrap/cache/` dapat ditulis oleh server.
5. Jalankan migrasi database (lewat Terminal cPanel bila tersedia: `php artisan migrate --force`), atau impor skema yang sudah dibuat.
