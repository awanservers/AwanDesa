<?php

use App\Http\Controllers\Auth\KonfirmasiKataSandiController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PemulihanAdminController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FaviconController;
use App\Http\Controllers\ImportPendudukController;
use App\Http\Controllers\InstallerController;
use App\Http\Controllers\InventarisController;
use App\Http\Controllers\JenisSuratController;
use App\Http\Controllers\KeluargaController;
use App\Http\Controllers\Konten\AgendaController;
use App\Http\Controllers\Konten\ArtikelController;
use App\Http\Controllers\Konten\GaleriController;
use App\Http\Controllers\Konten\KategoriArtikelController;
use App\Http\Controllers\Konten\PengumumanController;
use App\Http\Controllers\Konten\SambutanController;
use App\Http\Controllers\PendudukController;
use App\Http\Controllers\PengaduanController;
use App\Http\Controllers\Pengaturan\AkunController;
use App\Http\Controllers\Pengaturan\KategoriController;
use App\Http\Controllers\Pengaturan\LogAktivitasController;
use App\Http\Controllers\Pengaturan\TemaController;
use App\Http\Controllers\PengaturanDesaController;
use App\Http\Controllers\PerangkatDesaController;
use App\Http\Controllers\PeristiwaController;
use App\Http\Controllers\Publik\AgendaController as AgendaPublikController;
use App\Http\Controllers\Publik\ArtikelController as ArtikelPublikController;
use App\Http\Controllers\Publik\BerandaController;
use App\Http\Controllers\Publik\GaleriController as GaleriPublikController;
use App\Http\Controllers\Publik\KontakController as KontakPublikController;
use App\Http\Controllers\Publik\PengaduanController as PengaduanPublikController;
use App\Http\Controllers\Publik\PengumumanController as PengumumanPublikController;
use App\Http\Controllers\Publik\ProfilController;
use App\Http\Controllers\Publik\SitemapController;
use App\Http\Controllers\Publik\StatistikController as StatistikPublikController;
use App\Http\Controllers\StatistikController;
use App\Http\Controllers\SuratController;
use App\Http\Controllers\UpdateController;
use App\Http\Controllers\VerifikasiSuratController;
use App\Http\Controllers\WilayahController;
use App\Support\AlamatPanelLama;
use App\Support\HalamanTidakDitemukan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Website publik desa (fase 3) di akar, tanpa login. Beranda penuh
// sejak task 5; profil/artikel/galeri sejak task 6; agenda/
// pengumuman/statistik/kontak/sitemap sejak task 7. Rute /statistik
// publik ini mengambil alih alamat lama panel; statistik panel
// tetap di /admin/statistik. Sebelum terpasang, InstallerBootstrap
// mengarahkan rute publik ke /install.
// Favicon dinamis dari logo desa / ikon AwanDesa bawaan.
Route::get('/favicon.ico', [FaviconController::class, 'ico'])->name('favicon.ico');
Route::get('/ikon/favicon-{ukuran}.png', [FaviconController::class, 'png'])
    ->whereNumber('ukuran')->name('favicon.png');
Route::get('/ikon/apple-touch-icon.png', fn () => app(FaviconController::class)->png(request(), 180))
    ->name('favicon.apple');
Route::get('/', BerandaController::class)->name('publik.beranda');
Route::get('/profil', ProfilController::class)->name('publik.profil');
// Foto perangkat aktif saja; berkasnya tetap di disk privat.
Route::get('/profil/perangkat/{perangkat}/foto', [ProfilController::class, 'fotoPerangkat'])
    ->whereNumber('perangkat')
    ->name('publik.profil.foto-perangkat');
Route::get('/artikel', [ArtikelPublikController::class, 'index'])
    ->name('publik.artikel');
Route::get('/artikel/{slug}', [ArtikelPublikController::class, 'show'])
    ->where('slug', '[a-z0-9-]+')
    ->name('publik.artikel.detail');
Route::get('/galeri', GaleriPublikController::class)->name('publik.galeri');
Route::get('/agenda', AgendaPublikController::class)->name('publik.agenda');
Route::get('/pengumuman', PengumumanPublikController::class)
    ->name('publik.pengumuman');
Route::get('/statistik', StatistikPublikController::class)
    ->name('publik.statistik');
Route::get('/kontak', KontakPublikController::class)->name('publik.kontak');
// Form pengaduan warga (v0.4.0): kiriman tidak tampil publik,
// dibatasi per IP + nomor HP; captcha Turnstile bila aktif.
Route::get('/pengaduan', [PengaduanPublikController::class, 'index'])
    ->name('publik.pengaduan');
Route::post('/pengaduan', [PengaduanPublikController::class, 'store'])
    ->middleware('throttle:pengaduan')
    ->name('publik.pengaduan.kirim');
// Hanya URL publik terbit; robots.txt melarang /admin dan login.
Route::get('/sitemap.xml', SitemapController::class)->name('publik.sitemap');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');

    // Pemulihan admin: hanya aktif bila berkas token ada (lihat
    // PemulihanAdminController); tanpa berkas menjawab 404.
    Route::get('/pemulihan-admin', [PemulihanAdminController::class, 'create'])
        ->name('pemulihan-admin');
    Route::post('/pemulihan-admin', [PemulihanAdminController::class, 'store'])
        ->middleware('throttle:pemulihan')
        ->name('pemulihan-admin.store');
});

// Panel admin di bawah /admin (fase 3); nama rute dipertahankan agar
// tautan berbasis nama rute tidak putus. /login, /pemulihan-admin,
// /install, dan /verifikasi/{kode} tetap di tempatnya.
Route::middleware('auth')->prefix('admin')->group(function (): void {
    // Dashboard ringkasan desa untuk pemegang statistik.lihat;
    // pengguna lain melihat beranda biasa (DashboardController).
    Route::get('/', [DashboardController::class, 'index'])->name('beranda');
    Route::get('/statistik', [StatistikController::class, 'index'])
        ->middleware('can:statistik.lihat')->name('statistik.index');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    // Konfirmasi kata sandi untuk aksi sensitif (middleware
    // password.confirm mengarahkan ke rute bernama password.confirm).
    Route::get('/konfirmasi-kata-sandi', [KonfirmasiKataSandiController::class, 'create'])
        ->name('password.confirm');
    Route::post('/konfirmasi-kata-sandi', [KonfirmasiKataSandiController::class, 'store'])
        ->middleware('throttle:login')->name('password.confirm.store');
    Route::patch('/pengaturan/tema', TemaController::class)->name('pengaturan.tema');

    // Pengelolaan akun hanya untuk admin.
    Route::middleware('admin')->group(function (): void {
        Route::get('/pengaturan/akun', [AkunController::class, 'index'])
            ->name('pengaturan.akun.index');
        Route::post('/pengaturan/akun', [AkunController::class, 'store'])
            ->name('pengaturan.akun.store');
        Route::put('/pengaturan/akun/{user}', [AkunController::class, 'update'])
            ->name('pengaturan.akun.update');
        // Cabut token aplikasi HP akun mana pun (tab Aplikasi HP).
        Route::delete('/pengaturan/akun/token/{token}', [AkunController::class, 'cabutToken'])
            ->name('pengaturan.akun.token.cabut');

        // Backup/restore dan update manual hanya admin. Backup dibuat
        // per potongan request berantai, tanpa queue worker.
        Route::get('/pengaturan/backup', [BackupController::class, 'index'])
            ->name('pengaturan.backup.index');
        Route::post('/pengaturan/backup', [BackupController::class, 'store'])
            ->middleware('throttle:10,1')->name('pengaturan.backup.store');
        Route::post('/pengaturan/backup/{pekerjaan}/potongan', [BackupController::class, 'potongan'])
            ->middleware('throttle:potongan-backup')->name('pengaturan.backup.potongan');
        Route::delete('/pengaturan/backup/{pekerjaan}', [BackupController::class, 'batalkan'])
            ->name('pengaturan.backup.batalkan');
        Route::get('/pengaturan/backup/{nama}/unduh', [BackupController::class, 'unduh'])
            ->middleware(['throttle:unduh-backup', 'password.confirm'])->name('pengaturan.backup.unduh');
        Route::delete('/pengaturan/backup/berkas/{nama}', [BackupController::class, 'hapus'])
            ->name('pengaturan.backup.hapus');
        Route::post('/pengaturan/backup/restore', [BackupController::class, 'restore'])
            ->middleware(['throttle:5,1', 'password.confirm'])->name('pengaturan.backup.restore');
        Route::get('/pengaturan/update', [UpdateController::class, 'index'])
            ->name('pengaturan.update.index');
        Route::post('/pengaturan/update', [UpdateController::class, 'store'])
            ->middleware(['throttle:5,1', 'password.confirm'])->name('pengaturan.update.store');

        // Log aktivitas dari audit_log: hanya admin, hanya baca,
        // tidak ada rute ubah/hapus.
        Route::get('/pengaturan/log-aktivitas', [LogAktivitasController::class, 'index'])
            ->name('pengaturan.log-aktivitas.index');
    });

    // Identitas desa: lihat dan ubah izin terpisah.
    Route::get('/pengaturan/desa', [PengaturanDesaController::class, 'index'])
        ->middleware('can:pengaturan.lihat')
        ->name('pengaturan.desa.index');
    // POST dan PUT sama-sama diterima: unggah logo memakai multipart,
    // yang tidak dapat dibaca PHP pada permintaan PUT murni.
    Route::match(['post', 'put'], '/pengaturan/desa', [PengaturanDesaController::class, 'update'])
        ->middleware('can:pengaturan.ubah')
        ->name('pengaturan.desa.update');

    // Kategori master penduduk: izin kategori tersendiri
    // (kategori.lihat/ubah), bukan pengaturan.lihat, agar
    // Operator Website tidak ikut membuka data master penduduk.
    // Hapus permanen hanya kategori yang belum dipakai; terpakai
    // cukup dinonaktifkan (controller).
    Route::get('/pengaturan/kategori', [KategoriController::class, 'index'])
        ->middleware('can:kategori.lihat')
        ->name('pengaturan.kategori.index');
    Route::post('/pengaturan/kategori', [KategoriController::class, 'store'])
        ->middleware('can:kategori.ubah')
        ->name('pengaturan.kategori.store');
    Route::put('/pengaturan/kategori/{kategori}', [KategoriController::class, 'update'])
        ->middleware('can:kategori.ubah')
        ->name('pengaturan.kategori.update');
    Route::post('/pengaturan/kategori/{kategori}/nonaktifkan', [KategoriController::class, 'nonaktifkan'])
        ->middleware('can:kategori.ubah')
        ->name('pengaturan.kategori.nonaktifkan');
    Route::post('/pengaturan/kategori/{kategori}/aktifkan', [KategoriController::class, 'aktifkan'])
        ->middleware('can:kategori.ubah')
        ->name('pengaturan.kategori.aktifkan');
    Route::delete('/pengaturan/kategori/{kategori}', [KategoriController::class, 'destroy'])
        ->middleware('can:kategori.ubah')
        ->name('pengaturan.kategori.destroy');

    // Wilayah berjenjang dusun, RW, RT; izin dicek per aksi.
    Route::get('/wilayah', [WilayahController::class, 'index'])
        ->middleware('can:wilayah.lihat')->name('wilayah.index');
    Route::post('/wilayah/dusun', [WilayahController::class, 'storeDusun'])
        ->middleware('can:wilayah.tambah')->name('wilayah.dusun.store');
    Route::put('/wilayah/dusun/{dusun}', [WilayahController::class, 'updateDusun'])
        ->middleware('can:wilayah.ubah')->name('wilayah.dusun.update');
    Route::delete('/wilayah/dusun/{dusun}', [WilayahController::class, 'destroyDusun'])
        ->middleware('can:wilayah.hapus')->name('wilayah.dusun.destroy');
    Route::post('/wilayah/rw', [WilayahController::class, 'storeRw'])
        ->middleware('can:wilayah.tambah')->name('wilayah.rw.store');
    Route::put('/wilayah/rw/{rw}', [WilayahController::class, 'updateRw'])
        ->middleware('can:wilayah.ubah')->name('wilayah.rw.update');
    Route::delete('/wilayah/rw/{rw}', [WilayahController::class, 'destroyRw'])
        ->middleware('can:wilayah.hapus')->name('wilayah.rw.destroy');
    Route::post('/wilayah/rt', [WilayahController::class, 'storeRt'])
        ->middleware('can:wilayah.tambah')->name('wilayah.rt.store');
    Route::put('/wilayah/rt/{rt}', [WilayahController::class, 'updateRt'])
        ->middleware('can:wilayah.ubah')->name('wilayah.rt.update');
    Route::delete('/wilayah/rt/{rt}', [WilayahController::class, 'destroyRt'])
        ->middleware('can:wilayah.hapus')->name('wilayah.rt.destroy');

    // Penduduk dan keluarga; izin dicek per aksi. Rute ekspor dan
    // tambah didaftarkan sebelum rute {penduduk} agar tidak tertangkap
    // sebagai id.
    Route::get('/penduduk', [PendudukController::class, 'index'])
        ->middleware('can:penduduk.lihat')->name('penduduk.index');
    // Pencarian NIK lengkap lewat POST agar nomor tidak masuk URL;
    // URL daftar hanya membawa token sesi acak (lihat CariNomor).
    Route::post('/penduduk/cari', [PendudukController::class, 'cari'])
        ->middleware(['can:penduduk.lihat', 'throttle:cari'])
        ->name('penduduk.cari');
    Route::get('/penduduk/cetak', [PendudukController::class, 'cetak'])
        ->middleware('can:penduduk.lihat')->name('penduduk.cetak');
    Route::get('/penduduk/ekspor', [PendudukController::class, 'ekspor'])
        ->middleware(['can:penduduk.ekspor', 'throttle:10,1'])
        ->name('penduduk.ekspor');
    Route::post('/penduduk/cari-keluarga', [PendudukController::class, 'cariKeluarga'])
        ->middleware('throttle:cari')->name('penduduk.cari-keluarga');
    // Import Excel penduduk: izin khusus, pratinjau sebelum eksekusi.
    // Didaftarkan sebelum rute {penduduk} agar tidak tertangkap id.
    Route::get('/penduduk/import', [ImportPendudukController::class, 'index'])
        ->middleware('can:penduduk.import')->name('penduduk.import');
    Route::get('/penduduk/import/template', [ImportPendudukController::class, 'template'])
        ->middleware('can:penduduk.import')->name('penduduk.import.template');
    Route::post('/penduduk/import', [ImportPendudukController::class, 'store'])
        ->middleware(['can:penduduk.import', 'throttle:10,1'])
        ->name('penduduk.import.store');
    Route::get('/penduduk/import/{importJob}', [ImportPendudukController::class, 'show'])
        ->middleware('can:penduduk.import')->name('penduduk.import.show');
    Route::post('/penduduk/import/{importJob}/jalankan', [ImportPendudukController::class, 'jalankan'])
        ->middleware('can:penduduk.import')->name('penduduk.import.jalankan');
    // Potongan dipanggil berantai oleh UI, tanpa queue worker.
    Route::post('/penduduk/import/{importJob}/potongan/{indeks}', [ImportPendudukController::class, 'potongan'])
        ->middleware(['can:penduduk.import', 'throttle:120,1'])
        ->whereNumber('indeks')->name('penduduk.import.potongan');
    Route::delete('/penduduk/import/{importJob}', [ImportPendudukController::class, 'destroy'])
        ->middleware('can:penduduk.import')->name('penduduk.import.destroy');
    Route::get('/penduduk/tambah', [PendudukController::class, 'create'])
        ->middleware('can:penduduk.tambah')->name('penduduk.create');
    Route::post('/penduduk', [PendudukController::class, 'store'])
        ->middleware('can:penduduk.tambah')->name('penduduk.store');
    Route::get('/penduduk/{penduduk}', [PendudukController::class, 'show'])
        ->middleware('can:penduduk.lihat')->name('penduduk.show');
    Route::get('/penduduk/{penduduk}/ubah', [PendudukController::class, 'edit'])
        ->middleware('can:penduduk.ubah')->name('penduduk.edit');
    // Foto di disk privat, hanya disajikan untuk izin penduduk.lihat.
    Route::get('/penduduk/{penduduk}/foto', [PendudukController::class, 'foto'])
        ->middleware('can:penduduk.lihat')->name('penduduk.foto');
    // POST ikut diterima untuk unggah foto multipart (PHP tidak
    // membaca berkas pada PATCH murni), sama seperti pengaturan desa.
    Route::match(['post', 'put', 'patch'], '/penduduk/{penduduk}', [PendudukController::class, 'update'])
        ->middleware('can:penduduk.ubah')->name('penduduk.update');
    Route::delete('/penduduk/{penduduk}', [PendudukController::class, 'destroy'])
        ->middleware('can:penduduk.hapus')->name('penduduk.destroy');
    // Peristiwa penduduk: riwayat berizin lihat, catat dan koreksi
    // berizin ubah; status aktif hanya berubah lewat jalur ini.
    Route::get('/penduduk/{penduduk}/peristiwa', [PeristiwaController::class, 'index'])
        ->middleware('can:penduduk.lihat')->name('penduduk.peristiwa');
    Route::post('/penduduk/{penduduk}/peristiwa', [PeristiwaController::class, 'store'])
        ->middleware('can:penduduk.ubah')->name('penduduk.peristiwa.store');
    Route::post('/penduduk/{penduduk}/peristiwa/{peristiwa}/koreksi', [PeristiwaController::class, 'koreksi'])
        ->middleware('can:penduduk.ubah')->name('penduduk.peristiwa.koreksi');

    Route::get('/keluarga', [KeluargaController::class, 'index'])
        ->middleware('can:keluarga.lihat')->name('keluarga.index');
    // Pencarian nomor KK lengkap lewat POST agar nomor tidak masuk
    // URL; URL daftar hanya membawa token sesi acak (CariNomor).
    Route::post('/keluarga/cari', [KeluargaController::class, 'cari'])
        ->middleware(['can:keluarga.lihat', 'throttle:cari'])
        ->name('keluarga.cari');
    Route::get('/keluarga/cetak', [KeluargaController::class, 'cetak'])
        ->middleware('can:keluarga.lihat')->name('keluarga.cetak');
    Route::post('/keluarga/cari-anggota', [KeluargaController::class, 'cariAnggota'])
        ->middleware('throttle:cari')->name('keluarga.cari-anggota');
    Route::get('/keluarga/tambah', [KeluargaController::class, 'create'])
        ->middleware('can:keluarga.tambah')->name('keluarga.create');
    Route::post('/keluarga', [KeluargaController::class, 'store'])
        ->middleware('can:keluarga.tambah')->name('keluarga.store');
    Route::get('/keluarga/{keluarga}', [KeluargaController::class, 'show'])
        ->middleware('can:keluarga.lihat')->name('keluarga.show');
    Route::get('/keluarga/{keluarga}/ubah', [KeluargaController::class, 'edit'])
        ->middleware('can:keluarga.ubah')->name('keluarga.edit');
    Route::match(['post', 'put', 'patch'], '/keluarga/{keluarga}', [KeluargaController::class, 'update'])
        ->middleware('can:keluarga.ubah')->name('keluarga.update');
    Route::delete('/keluarga/{keluarga}', [KeluargaController::class, 'destroy'])
        ->middleware('can:keluarga.hapus')->name('keluarga.destroy');

    // Perangkat desa; izin dicek per aksi. Rute cari-penduduk
    // didaftarkan sebelum rute {perangkat} agar tidak tertangkap id.
    Route::get('/perangkat', [PerangkatDesaController::class, 'index'])
        ->middleware('can:perangkat.lihat')->name('perangkat.index');
    Route::get('/perangkat/cetak', [PerangkatDesaController::class, 'cetak'])
        ->middleware('can:perangkat.lihat')->name('perangkat.cetak');
    Route::post('/perangkat/cari-penduduk', [PerangkatDesaController::class, 'cariPenduduk'])
        ->middleware('throttle:cari')->name('perangkat.cari-penduduk');
    Route::post('/perangkat', [PerangkatDesaController::class, 'store'])
        ->middleware('can:perangkat.tambah')->name('perangkat.store');
    // Foto di disk privat, hanya disajikan untuk izin perangkat.lihat.
    Route::get('/perangkat/{perangkat}/foto', [PerangkatDesaController::class, 'foto'])
        ->middleware('can:perangkat.lihat')->name('perangkat.foto');
    // POST ikut diterima untuk unggah foto multipart (PHP tidak
    // membaca berkas pada PUT murni), sama seperti penduduk.
    Route::match(['post', 'put', 'patch'], '/perangkat/{perangkat}', [PerangkatDesaController::class, 'update'])
        ->middleware('can:perangkat.ubah')->name('perangkat.update');
    Route::delete('/perangkat/{perangkat}', [PerangkatDesaController::class, 'destroy'])
        ->middleware('can:perangkat.hapus')->name('perangkat.destroy');

    // Arsip layanan surat: daftar dan detail snapshot berizin
    // surat.lihat, ekspor CSV berizin surat.ekspor, pembatalan
    // beralasan berizin surat.ubah. Rute ekspor didaftarkan sebelum
    // {surat} dan id dibatasi angka agar tidak tertangkap kata lain.
    Route::get('/surat', [SuratController::class, 'index'])
        ->middleware('can:surat.lihat')->name('surat.index');
    Route::get('/surat/ekspor', [SuratController::class, 'ekspor'])
        ->middleware('can:surat.ekspor')->name('surat.ekspor');
    Route::get('/surat/{surat}', [SuratController::class, 'show'])
        ->whereNumber('surat')
        ->middleware('can:surat.lihat')->name('surat.show');
    Route::post('/surat/{surat}/batal', [SuratController::class, 'batal'])
        ->whereNumber('surat')
        ->middleware('can:surat.ubah')->name('surat.batal');

    // Buat surat layanan operator: semua aksi berizin surat.tambah.
    // Pratinjau POST merender tanpa menyimpan/membakar nomor;
    // pencarian penduduk anti-oracle dibatasi throttle:cari dan
    // khusus pemegang penduduk.lihat (sumber tercatat memang
    // wajib izin itu, ditegakkan SuratController).
    Route::middleware('can:surat.tambah')->group(function (): void {
        Route::get('/surat/buat', [SuratController::class, 'create'])
            ->name('surat.buat');
        Route::post('/surat/cari-penduduk', [SuratController::class, 'cariPenduduk'])
            ->middleware(['can:penduduk.lihat', 'throttle:cari'])
            ->name('surat.cari-penduduk');
        Route::post('/surat/pratinjau', [SuratController::class, 'pratinjau'])
            ->middleware('throttle:cari')->name('surat.pratinjau');
        Route::post('/surat', [SuratController::class, 'store'])
            ->name('surat.store');
    });

    // Cetak surat dari snapshot beku: cukup surat.lihat, termasuk
    // cetak ulang arsip. Penerbit tanpa izin lihat tidak diarahkan
    // ke sini setelah terbit (lihat SuratController::store).
    Route::get('/surat/{surat}/cetak', [SuratController::class, 'cetak'])
        ->whereNumber('surat')
        ->middleware('can:surat.lihat')->name('surat.cetak');

    // Kelola jenis surat layanan operator: semua aksi berizin
    // surat.ubah. Rute tambah didaftarkan sebelum {jenis} agar tidak
    // tertangkap sebagai id.
    Route::middleware('can:surat.ubah')->group(function (): void {
        Route::get('/surat/jenis', [JenisSuratController::class, 'index'])
            ->name('surat.jenis.index');
        Route::get('/surat/jenis/tambah', [JenisSuratController::class, 'create'])
            ->name('surat.jenis.create');
        Route::post('/surat/jenis', [JenisSuratController::class, 'store'])
            ->name('surat.jenis.store');
        Route::get('/surat/jenis/{jenis}/ubah', [JenisSuratController::class, 'edit'])
            ->name('surat.jenis.edit');
        Route::put('/surat/jenis/{jenis}', [JenisSuratController::class, 'update'])
            ->name('surat.jenis.update');
        Route::post('/surat/jenis/{jenis}/nonaktifkan', [JenisSuratController::class, 'nonaktifkan'])
            ->name('surat.jenis.nonaktifkan');
        Route::post('/surat/jenis/{jenis}/aktifkan', [JenisSuratController::class, 'aktifkan'])
            ->name('surat.jenis.aktifkan');
        Route::delete('/surat/jenis/{jenis}', [JenisSuratController::class, 'destroy'])
            ->name('surat.jenis.destroy');
    });

    // Konten website publik: artikel dan kategori artikel (fase 3).
    // Izin modul konten dicek per aksi; rute tambah didaftarkan
    // sebelum {artikel} agar tidak tertangkap sebagai id.
    Route::get('/konten/artikel', [ArtikelController::class, 'index'])
        ->middleware('can:konten.lihat')->name('konten.artikel.index');
    Route::get('/konten/artikel/tambah', [ArtikelController::class, 'create'])
        ->middleware('can:konten.tambah')->name('konten.artikel.create');
    Route::post('/konten/artikel', [ArtikelController::class, 'store'])
        ->middleware('can:konten.tambah')->name('konten.artikel.store');
    Route::get('/konten/artikel/{artikel}/ubah', [ArtikelController::class, 'edit'])
        ->middleware('can:konten.ubah')->name('konten.artikel.edit');
    // POST ikut diterima untuk unggah foto sampul multipart (PHP
    // tidak membaca berkas pada PUT murni), sama seperti penduduk.
    Route::match(['post', 'put', 'patch'], '/konten/artikel/{artikel}', [ArtikelController::class, 'update'])
        ->middleware('can:konten.ubah')->name('konten.artikel.update');
    Route::delete('/konten/artikel/{artikel}', [ArtikelController::class, 'destroy'])
        ->middleware('can:konten.hapus')->name('konten.artikel.destroy');

    Route::get('/konten/kategori', [KategoriArtikelController::class, 'index'])
        ->middleware('can:konten.lihat')->name('konten.kategori.index');
    Route::post('/konten/kategori', [KategoriArtikelController::class, 'store'])
        ->middleware('can:konten.tambah')->name('konten.kategori.store');
    Route::put('/konten/kategori/{kategori}', [KategoriArtikelController::class, 'update'])
        ->middleware('can:konten.ubah')->name('konten.kategori.update');
    Route::delete('/konten/kategori/{kategori}', [KategoriArtikelController::class, 'destroy'])
        ->middleware('can:konten.hapus')->name('konten.kategori.destroy');

    // Galeri, agenda, pengumuman: pola izin per aksi yang sama.
    // POST ikut diterima pada ubah galeri untuk unggah foto
    // multipart, sama seperti artikel.
    Route::get('/konten/galeri', [GaleriController::class, 'index'])
        ->middleware('can:konten.lihat')->name('konten.galeri.index');
    Route::get('/konten/galeri/tambah', [GaleriController::class, 'create'])
        ->middleware('can:konten.tambah')->name('konten.galeri.create');
    Route::post('/konten/galeri', [GaleriController::class, 'store'])
        ->middleware('can:konten.tambah')->name('konten.galeri.store');
    Route::get('/konten/galeri/{galeri}/ubah', [GaleriController::class, 'edit'])
        ->middleware('can:konten.ubah')->name('konten.galeri.edit');
    Route::match(['post', 'put', 'patch'], '/konten/galeri/{galeri}', [GaleriController::class, 'update'])
        ->middleware('can:konten.ubah')->name('konten.galeri.update');
    Route::delete('/konten/galeri/{galeri}', [GaleriController::class, 'destroy'])
        ->middleware('can:konten.hapus')->name('konten.galeri.destroy');

    Route::get('/konten/agenda', [AgendaController::class, 'index'])
        ->middleware('can:konten.lihat')->name('konten.agenda.index');
    Route::get('/konten/agenda/tambah', [AgendaController::class, 'create'])
        ->middleware('can:konten.tambah')->name('konten.agenda.create');
    Route::post('/konten/agenda', [AgendaController::class, 'store'])
        ->middleware('can:konten.tambah')->name('konten.agenda.store');
    Route::get('/konten/agenda/{agenda}/ubah', [AgendaController::class, 'edit'])
        ->middleware('can:konten.ubah')->name('konten.agenda.edit');
    Route::match(['put', 'patch'], '/konten/agenda/{agenda}', [AgendaController::class, 'update'])
        ->middleware('can:konten.ubah')->name('konten.agenda.update');
    Route::delete('/konten/agenda/{agenda}', [AgendaController::class, 'destroy'])
        ->middleware('can:konten.hapus')->name('konten.agenda.destroy');

    Route::get('/konten/pengumuman', [PengumumanController::class, 'index'])
        ->middleware('can:konten.lihat')->name('konten.pengumuman.index');
    Route::get('/konten/pengumuman/tambah', [PengumumanController::class, 'create'])
        ->middleware('can:konten.tambah')->name('konten.pengumuman.create');
    Route::post('/konten/pengumuman', [PengumumanController::class, 'store'])
        ->middleware('can:konten.tambah')->name('konten.pengumuman.store');
    Route::get('/konten/pengumuman/{pengumuman}/ubah', [PengumumanController::class, 'edit'])
        ->middleware('can:konten.ubah')->name('konten.pengumuman.edit');
    Route::match(['put', 'patch'], '/konten/pengumuman/{pengumuman}', [PengumumanController::class, 'update'])
        ->middleware('can:konten.ubah')->name('konten.pengumuman.update');
    Route::delete('/konten/pengumuman/{pengumuman}', [PengumumanController::class, 'destroy'])
        ->middleware('can:konten.hapus')->name('konten.pengumuman.destroy');

    // Pengaduan warga (v0.4.0): daftar dan detail berizin
    // pengaduan.lihat, foto lampiran privat lewat rute berizin yang
    // sama, ubah status/catatan berizin pengaduan.ubah. Id dibatasi
    // angka agar tidak tertangkap kata lain.
    Route::get('/pengaduan', [PengaduanController::class, 'index'])
        ->middleware('can:pengaduan.lihat')->name('pengaduan.index');
    Route::get('/pengaduan/cetak', [PengaduanController::class, 'cetak'])
        ->middleware('can:pengaduan.lihat')->name('pengaduan.cetak');
    Route::get('/pengaduan/{pengaduan}', [PengaduanController::class, 'show'])
        ->whereNumber('pengaduan')
        ->middleware('can:pengaduan.lihat')->name('pengaduan.show');
    Route::get('/pengaduan/{pengaduan}/foto', [PengaduanController::class, 'foto'])
        ->whereNumber('pengaduan')
        ->middleware('can:pengaduan.lihat')->name('pengaduan.foto');
    Route::match(['put', 'patch'], '/pengaduan/{pengaduan}', [PengaduanController::class, 'update'])
        ->whereNumber('pengaduan')
        ->middleware('can:pengaduan.ubah')->name('pengaduan.update');
    Route::delete('/pengaduan/{pengaduan}', [PengaduanController::class, 'destroy'])
        ->whereNumber('pengaduan')
        ->middleware('can:pengaduan.hapus')->name('pengaduan.destroy');

    // Inventaris aset desa (v0.5.0): panel saja, tidak ada rute
    // publik. Daftar/detail/foto/cetak laporan berizin
    // inventaris.lihat, tambah berizin tambah, ubah dan
    // menghapuskan berizin ubah, hapus permanen berizin hapus,
    // ekspor CSV hasil saring berizin inventaris.ekspor (throttle
    // pola ekspor penduduk). Rute tambah/ekspor/cetak sebelum
    // {aset} dan id dibatasi angka. POST ikut diterima pada ubah
    // untuk unggah foto multipart, sama seperti penduduk/perangkat.
    Route::get('/inventaris', [InventarisController::class, 'index'])
        ->middleware('can:inventaris.lihat')->name('inventaris.index');
    Route::get('/inventaris/ekspor', [InventarisController::class, 'ekspor'])
        ->middleware(['can:inventaris.ekspor', 'throttle:10,1'])
        ->name('inventaris.ekspor');
    Route::get('/inventaris/cetak', [InventarisController::class, 'cetak'])
        ->middleware('can:inventaris.lihat')->name('inventaris.cetak');
    Route::get('/inventaris/label', [InventarisController::class, 'label'])
        ->middleware('can:inventaris.lihat')->name('inventaris.label');
    Route::get('/inventaris/{aset}/label', [InventarisController::class, 'labelSatu'])
        ->whereNumber('aset')
        ->middleware('can:inventaris.lihat')->name('inventaris.label-satu');
    Route::get('/inventaris/tambah', [InventarisController::class, 'create'])
        ->middleware('can:inventaris.tambah')->name('inventaris.create');
    Route::post('/inventaris', [InventarisController::class, 'store'])
        ->middleware('can:inventaris.tambah')->name('inventaris.store');
    Route::get('/inventaris/{aset}', [InventarisController::class, 'show'])
        ->whereNumber('aset')
        ->middleware('can:inventaris.lihat')->name('inventaris.show');
    Route::get('/inventaris/{aset}/ubah', [InventarisController::class, 'edit'])
        ->whereNumber('aset')
        ->middleware('can:inventaris.ubah')->name('inventaris.edit');
    Route::match(['post', 'put', 'patch'], '/inventaris/{aset}', [InventarisController::class, 'update'])
        ->whereNumber('aset')
        ->middleware('can:inventaris.ubah')->name('inventaris.update');
    Route::post('/inventaris/{aset}/hapuskan', [InventarisController::class, 'hapuskan'])
        ->whereNumber('aset')
        ->middleware('can:inventaris.ubah')->name('inventaris.hapuskan');
    Route::post('/inventaris/{aset}/pulihkan', [InventarisController::class, 'pulihkan'])
        ->whereNumber('aset')
        ->middleware('can:inventaris.ubah')->name('inventaris.pulihkan');
    // Peminjaman aset ke warga (v0.7.0): pinjamkan dan catat
    // pengembalian berizin inventaris.ubah yang sama.
    Route::post('/inventaris/{aset}/pinjamkan', [InventarisController::class, 'pinjamkan'])
        ->whereNumber('aset')
        ->middleware('can:inventaris.ubah')->name('inventaris.pinjamkan');
    Route::post('/inventaris/{aset}/peminjaman/{peminjaman}/kembalikan', [InventarisController::class, 'kembalikan'])
        ->whereNumber(['aset', 'peminjaman'])
        ->middleware('can:inventaris.ubah')->name('inventaris.kembalikan');
    Route::get('/inventaris/{aset}/foto', [InventarisController::class, 'foto'])
        ->whereNumber('aset')
        ->middleware('can:inventaris.lihat')->name('inventaris.foto');
    Route::delete('/inventaris/{aset}', [InventarisController::class, 'destroy'])
        ->whereNumber('aset')
        ->middleware('can:inventaris.hapus')->name('inventaris.destroy');

    // Sambutan + foto sampul beranda: satu halaman pengaturan,
    // menyimpan adalah aksi ubah. POST untuk unggah foto multipart.
    Route::get('/konten/sambutan', [SambutanController::class, 'index'])
        ->middleware('can:konten.lihat')->name('konten.sambutan.index');
    Route::post('/konten/sambutan', [SambutanController::class, 'update'])
        ->middleware('can:konten.ubah')->name('konten.sambutan.update');
});

// Alamat panel lama (sebelum fase 3 panel di akar) mengalihkan ke
// padanannya di /admin agar bookmark operator tidak putus, termasuk
// path berparameter dan query string. GET memakai 301; metode lain
// 308 agar metode dan isi permintaan dipertahankan. Pengalihan ini
// tidak membuka data: padanannya tetap di balik middleware auth,
// dan tamu yang mengikutinya diarahkan login dengan tujuan alamat
// barunya. /statistik tidak lagi dialihkan: sejak task 5 ia
// halaman statistik publik, panelnya di /admin/statistik.
foreach (AlamatPanelLama::SEGMEN as $segmenLama) {
    Route::any(
        "/{$segmenLama}/{sisa?}",
        function (Request $request, ?string $sisa = null) use ($segmenLama) {
            $tujuan = '/admin/'.$segmenLama.($sisa ? '/'.$sisa : '');
            $query = $request->getQueryString();
            if ($query !== null && $query !== '') {
                $tujuan .= '?'.$query;
            }

            $status = in_array($request->method(), ['GET', 'HEAD'], true)
                ? 301
                : 308;

            return redirect($tujuan, $status);
        }
    )->where('sisa', '.*');
}

// Verifikasi keaslian surat untuk publik: tujuan QR di kaki surat
// cetak, tanpa login. Kode opsional dan bebas garis miring agar kode
// rusak format apa pun menjawab halaman tidak ditemukan yang sama,
// bukan 404 bawaan yang berbeda. Sebelum terpasang,
// InstallerBootstrap mengarahkan rute ini ke /install seperti rute
// lain; sesudah terpasang ia tidak mengganggunya.
Route::get('/verifikasi/{kode?}', VerifikasiSuratController::class)
    ->where('kode', '.*')
    ->middleware('throttle:verifikasi')
    ->name('verifikasi-surat');

// Installer sekali jalan; terkunci permanen (403) setelah terpasang.
// CSRF bawaan grup web tetap aktif, POST dibatasi throttle:installer.
Route::get('/install', [InstallerController::class, 'index'])->name('installer');
Route::post('/install/token', [InstallerController::class, 'token'])
    ->middleware('throttle:installer')
    ->name('installer.token');
Route::post('/install/tes-database', [InstallerController::class, 'tesDatabase'])
    ->middleware('throttle:installer')
    ->name('installer.tes-database');
Route::post('/install', [InstallerController::class, 'store'])
    ->middleware('throttle:installer')
    ->name('installer.store');

// Alamat yang tidak dikenal: halaman 404 bermerek AwanDesa (bukan
// bawaan Laravel berbahasa Inggris). Rute fallback melewati grup web,
// jadi sesi dan status login terbaca untuk jalan pulang yang tepat.
// Sebelum terpasang, InstallerBootstrap tetap mengarahkan ke /install.
Route::fallback(function (Request $request) {
    // Permintaan JSON tetap 404 JSON bawaan, bukan halaman.
    abort_if($request->expectsJson(), 404);

    return HalamanTidakDitemukan::respons($request);
});
