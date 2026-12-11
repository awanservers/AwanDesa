<?php

use App\Http\Controllers\Api\AgendaController;
use App\Http\Controllers\Api\ArtikelController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BerandaController;
use App\Http\Controllers\Api\GaleriController;
use App\Http\Controllers\Api\IdentitasController;
use App\Http\Controllers\Api\InventarisController;
use App\Http\Controllers\Api\KategoriArtikelController;
use App\Http\Controllers\Api\KeluargaController;
use App\Http\Controllers\Api\PendudukController;
use App\Http\Controllers\Api\PengaduanController;
use App\Http\Controllers\Api\PengumumanController;
use App\Http\Controllers\Api\PerangkatController;
use App\Http\Controllers\Api\PilihanController;
use App\Http\Controllers\Api\ProfilController;
use App\Http\Controllers\Api\SambutanController;
use App\Http\Controllers\Api\StatistikController;
use App\Http\Controllers\Api\SuratController;
use Illuminate\Support\Facades\Route;

/*
 * API aplikasi Android (docs/kontrak-api-android.md). Semua rute
 * di bawah /api/v1; versi terkunci di path agar app lama tetap
 * dilayani selama masa transisi (kontrak §9). Menu web-saja
 * (backup, log, update, akun, kategori master) sengaja tidak
 * punya endpoint di sini.
 */
Route::prefix('v1')->group(function (): void {
    // Publik: identitas desa untuk layar login (kontrak §2.1).
    Route::get('/identitas', IdentitasController::class)
        ->name('api.v1.identitas');

    // Login dibatasi throttle yang sama dengan login panel.
    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('api.v1.auth.login');

    Route::middleware(['auth:sanctum', 'api.aktif'])->group(function (): void {
        Route::get('/auth/saya', [AuthController::class, 'saya'])
            ->name('api.v1.auth.saya');
        Route::post('/auth/keluar', [AuthController::class, 'keluar'])
            ->name('api.v1.auth.keluar');
        Route::get('/auth/token', [AuthController::class, 'token'])
            ->name('api.v1.auth.token');
        Route::delete('/auth/token/{id}', [AuthController::class, 'cabutToken'])
            ->whereNumber('id')
            ->name('api.v1.auth.token.cabut');

        // Ganti dan konfirmasi sandi seketat login (kontrak §3).
        Route::post('/auth/ganti-sandi', [AuthController::class, 'gantiSandi'])
            ->middleware('throttle:login')
            ->name('api.v1.auth.ganti-sandi');
        Route::post('/auth/konfirmasi-sandi', [AuthController::class, 'konfirmasiSandi'])
            ->middleware('throttle:login')
            ->name('api.v1.auth.konfirmasi-sandi');

        Route::patch('/profil/tema', [ProfilController::class, 'tema'])
            ->name('api.v1.profil.tema');

        // Beranda info saja + notifikasi lonceng (kontrak §5.1).
        Route::get('/beranda', [BerandaController::class, 'beranda'])
            ->name('api.v1.beranda');
        Route::get('/notifikasi', [BerandaController::class, 'notifikasi'])
            ->name('api.v1.notifikasi');

        // Pilihan formulir bersama, baca saja (kontrak §6, §5.10):
        // mengelola kategori master dan wilayah tetap web saja.
        Route::get('/pilihan/kategori', [PilihanController::class, 'kategori'])
            ->name('api.v1.pilihan.kategori');
        Route::get('/wilayah', [PilihanController::class, 'wilayah'])
            ->name('api.v1.wilayah');

        // Penduduk inti (kontrak §5.2): izin per aksi sama panel,
        // cari nomor lengkap lewat POST body + throttle cari.
        // Cetak PDF + ekspor CSV 🔒 konfirmasi sandi; import
        // massal web saja. Rute cetak/ekspor sebelum {penduduk}.
        Route::get('/penduduk', [PendudukController::class, 'index'])
            ->middleware('izin.api:penduduk.lihat')
            ->name('api.v1.penduduk.index');
        Route::post('/penduduk/cari', [PendudukController::class, 'cari'])
            ->middleware(['izin.api:penduduk.lihat', 'throttle:cari'])
            ->name('api.v1.penduduk.cari');
        Route::post('/penduduk/cari-keluarga', [PendudukController::class, 'cariKeluarga'])
            ->middleware('throttle:cari')
            ->name('api.v1.penduduk.cari-keluarga');
        Route::get('/penduduk/cetak', [PendudukController::class, 'cetak'])
            ->middleware(['izin.api:penduduk.lihat', 'throttle:10,1'])
            ->name('api.v1.penduduk.cetak');
        Route::get('/penduduk/ekspor', [PendudukController::class, 'ekspor'])
            ->middleware([
                'izin.api:penduduk.ekspor', 'konfirmasi.sandi.api',
                'throttle:10,1',
            ])
            ->name('api.v1.penduduk.ekspor');
        Route::post('/penduduk', [PendudukController::class, 'store'])
            ->middleware('izin.api:penduduk.tambah')
            ->name('api.v1.penduduk.store');
        Route::get('/penduduk/{penduduk}', [PendudukController::class, 'show'])
            ->middleware('izin.api:penduduk.lihat')
            ->whereNumber('penduduk')
            ->name('api.v1.penduduk.show');
        Route::get('/penduduk/{penduduk}/foto', [PendudukController::class, 'foto'])
            ->middleware('izin.api:penduduk.lihat')
            ->whereNumber('penduduk')
            ->name('api.v1.penduduk.foto');
        // Multipart ganti foto dikirim app sebagai POST _method=PUT
        // (PHP tidak membaca berkas pada PUT murni), sama panel.
        Route::match(['put', 'patch'], '/penduduk/{penduduk}', [PendudukController::class, 'update'])
            ->middleware('izin.api:penduduk.ubah')
            ->whereNumber('penduduk')
            ->name('api.v1.penduduk.update');
        Route::delete('/penduduk/{penduduk}', [PendudukController::class, 'destroy'])
            ->middleware('izin.api:penduduk.hapus')
            ->whereNumber('penduduk')
            ->name('api.v1.penduduk.destroy');
        Route::get('/penduduk/{penduduk}/peristiwa', [PendudukController::class, 'peristiwaIndex'])
            ->middleware('izin.api:penduduk.lihat')
            ->whereNumber('penduduk')
            ->name('api.v1.penduduk.peristiwa.index');
        Route::post('/penduduk/{penduduk}/peristiwa', [PendudukController::class, 'peristiwaStore'])
            ->middleware('izin.api:penduduk.ubah')
            ->whereNumber('penduduk')
            ->name('api.v1.penduduk.peristiwa.store');
        Route::post('/penduduk/{penduduk}/peristiwa/{peristiwa}/koreksi', [PendudukController::class, 'peristiwaKoreksi'])
            ->middleware('izin.api:penduduk.ubah')
            ->whereNumber(['penduduk', 'peristiwa'])
            ->name('api.v1.penduduk.peristiwa.koreksi');

        // Keluarga lengkap (kontrak §5.3): izin per aksi sama
        // panel, cari nomor KK lengkap lewat POST body +
        // throttle cari. Rute cari/cetak sebelum {keluarga}.
        Route::get('/keluarga', [KeluargaController::class, 'index'])
            ->middleware('izin.api:keluarga.lihat')
            ->name('api.v1.keluarga.index');
        Route::post('/keluarga/cari', [KeluargaController::class, 'cari'])
            ->middleware(['izin.api:keluarga.lihat', 'throttle:cari'])
            ->name('api.v1.keluarga.cari');
        Route::get('/keluarga/cetak', [KeluargaController::class, 'cetak'])
            ->middleware(['izin.api:keluarga.lihat', 'throttle:10,1'])
            ->name('api.v1.keluarga.cetak');
        Route::post('/keluarga/cari-anggota', [KeluargaController::class, 'cariAnggota'])
            ->middleware('throttle:cari')
            ->name('api.v1.keluarga.cari-anggota');
        Route::post('/keluarga', [KeluargaController::class, 'store'])
            ->middleware('izin.api:keluarga.tambah')
            ->name('api.v1.keluarga.store');
        Route::get('/keluarga/{keluarga}', [KeluargaController::class, 'show'])
            ->middleware('izin.api:keluarga.lihat')
            ->whereNumber('keluarga')
            ->name('api.v1.keluarga.show');
        Route::match(['put', 'patch'], '/keluarga/{keluarga}', [KeluargaController::class, 'update'])
            ->middleware('izin.api:keluarga.ubah')
            ->whereNumber('keluarga')
            ->name('api.v1.keluarga.update');
        Route::delete('/keluarga/{keluarga}', [KeluargaController::class, 'destroy'])
            ->middleware('izin.api:keluarga.hapus')
            ->whereNumber('keluarga')
            ->name('api.v1.keluarga.destroy');

        // Perangkat Desa info saja (kontrak §5.4): daftar,
        // detail, foto. Tidak ada endpoint tulisnya; CRUD
        // perangkat hanya di panel web.
        Route::get('/perangkat', [PerangkatController::class, 'index'])
            ->middleware('izin.api:perangkat.lihat')
            ->name('api.v1.perangkat.index');
        Route::get('/perangkat/{perangkat}', [PerangkatController::class, 'show'])
            ->middleware('izin.api:perangkat.lihat')
            ->whereNumber('perangkat')
            ->name('api.v1.perangkat.show');
        Route::get('/perangkat/{perangkat}/foto', [PerangkatController::class, 'foto'])
            ->middleware('izin.api:perangkat.lihat')
            ->whereNumber('perangkat')
            ->name('api.v1.perangkat.foto');

        // Statistik info saja (kontrak §5.9), agregat panel
        // lewat StatistikService yang sama.
        Route::get('/statistik', [StatistikController::class, 'index'])
            ->middleware('izin.api:statistik.lihat')
            ->name('api.v1.statistik');

        // Surat (kontrak §5.5): buat, arsip, batal, ekspor,
        // cetak PDF. Jenis/template baca saja; mengelola jenis
        // tetap panel web, tanpa endpoint tulisnya. Rute kata
        // (formulir, ekspor) sebelum {surat} dan id dibatasi
        // angka agar tidak tertangkap kata lain.
        Route::get('/surat/formulir', [SuratController::class, 'formulir'])
            ->middleware('izin.api:surat.tambah')
            ->name('api.v1.surat.formulir');
        Route::post('/surat/cari-penduduk', [SuratController::class, 'cariPenduduk'])
            ->middleware([
                'izin.api:surat.tambah', 'izin.api:penduduk.lihat',
                'throttle:cari',
            ])
            ->name('api.v1.surat.cari-penduduk');
        Route::post('/surat/pratinjau', [SuratController::class, 'pratinjau'])
            ->middleware(['izin.api:surat.tambah', 'throttle:cari'])
            ->name('api.v1.surat.pratinjau');
        Route::post('/surat', [SuratController::class, 'store'])
            ->middleware('izin.api:surat.tambah')
            ->name('api.v1.surat.store');
        Route::get('/surat', [SuratController::class, 'index'])
            ->middleware('izin.api:surat.lihat')
            ->name('api.v1.surat.index');
        Route::get('/surat/ekspor', [SuratController::class, 'ekspor'])
            ->middleware(['izin.api:surat.ekspor', 'throttle:10,1'])
            ->name('api.v1.surat.ekspor');
        Route::get('/surat/{surat}', [SuratController::class, 'show'])
            ->whereNumber('surat')
            ->middleware('izin.api:surat.lihat')
            ->name('api.v1.surat.show');
        Route::post('/surat/{surat}/batal', [SuratController::class, 'batal'])
            ->whereNumber('surat')
            ->middleware('izin.api:surat.ubah')
            ->name('api.v1.surat.batal');
        Route::get('/surat/{surat}/cetak', [SuratController::class, 'cetak'])
            ->whereNumber('surat')
            ->middleware(['izin.api:surat.lihat', 'throttle:10,1'])
            ->name('api.v1.surat.cetak');

        // Pengaduan (kontrak §5.7): kelola saja, app tidak
        // membuat pengaduan (masuknya form publik web), jadi
        // tidak ada POST buat. Rute cetak sebelum {pengaduan}.
        Route::get('/pengaduan', [PengaduanController::class, 'index'])
            ->middleware('izin.api:pengaduan.lihat')
            ->name('api.v1.pengaduan.index');
        Route::get('/pengaduan/cetak', [PengaduanController::class, 'cetak'])
            ->middleware(['izin.api:pengaduan.lihat', 'throttle:10,1'])
            ->name('api.v1.pengaduan.cetak');
        Route::get('/pengaduan/{pengaduan}', [PengaduanController::class, 'show'])
            ->whereNumber('pengaduan')
            ->middleware('izin.api:pengaduan.lihat')
            ->name('api.v1.pengaduan.show');
        Route::get('/pengaduan/{pengaduan}/foto', [PengaduanController::class, 'foto'])
            ->whereNumber('pengaduan')
            ->middleware('izin.api:pengaduan.lihat')
            ->name('api.v1.pengaduan.foto');
        Route::match(['put', 'patch'], '/pengaduan/{pengaduan}', [PengaduanController::class, 'update'])
            ->whereNumber('pengaduan')
            ->middleware('izin.api:pengaduan.ubah')
            ->name('api.v1.pengaduan.update');
        Route::delete('/pengaduan/{pengaduan}', [PengaduanController::class, 'destroy'])
            ->whereNumber('pengaduan')
            ->middleware('izin.api:pengaduan.hapus')
            ->name('api.v1.pengaduan.destroy');

        // Inventaris (kontrak §5.8). Rute ekspor/cetak/label/kode sebelum
        // {aset}; hapus permanen 🔒 konfirmasi sandi.
        Route::get('/inventaris', [InventarisController::class, 'index'])
            ->middleware('izin.api:inventaris.lihat')
            ->name('api.v1.inventaris.index');
        Route::get('/inventaris/ekspor', [InventarisController::class, 'ekspor'])
            ->middleware(['izin.api:inventaris.ekspor', 'throttle:10,1'])
            ->name('api.v1.inventaris.ekspor');
        Route::get('/inventaris/cetak', [InventarisController::class, 'cetak'])
            ->middleware(['izin.api:inventaris.lihat', 'throttle:10,1'])
            ->name('api.v1.inventaris.cetak');
        Route::get('/inventaris/label', [InventarisController::class, 'label'])
            ->middleware(['izin.api:inventaris.lihat', 'throttle:10,1'])
            ->name('api.v1.inventaris.label');
        Route::get('/inventaris/kode/{kode}', [InventarisController::class, 'kode'])
            ->where('kode', '.+')
            ->middleware('izin.api:inventaris.lihat')
            ->name('api.v1.inventaris.kode');
        Route::post('/inventaris', [InventarisController::class, 'store'])
            ->middleware('izin.api:inventaris.tambah')
            ->name('api.v1.inventaris.store');
        Route::get('/inventaris/{aset}', [InventarisController::class, 'show'])
            ->whereNumber('aset')
            ->middleware('izin.api:inventaris.lihat')
            ->name('api.v1.inventaris.show');
        Route::match(['put', 'patch'], '/inventaris/{aset}', [InventarisController::class, 'update'])
            ->whereNumber('aset')
            ->middleware('izin.api:inventaris.ubah')
            ->name('api.v1.inventaris.update');
        Route::post('/inventaris/{aset}/hapuskan', [InventarisController::class, 'hapuskan'])
            ->whereNumber('aset')
            ->middleware('izin.api:inventaris.ubah')
            ->name('api.v1.inventaris.hapuskan');
        Route::post('/inventaris/{aset}/pulihkan', [InventarisController::class, 'pulihkan'])
            ->whereNumber('aset')
            ->middleware('izin.api:inventaris.ubah')
            ->name('api.v1.inventaris.pulihkan');
        Route::get('/inventaris/{aset}/label', [InventarisController::class, 'labelSatu'])
            ->whereNumber('aset')
            ->middleware(['izin.api:inventaris.lihat', 'throttle:10,1'])
            ->name('api.v1.inventaris.label-satu');
        Route::post('/inventaris/{aset}/pinjamkan', [InventarisController::class, 'pinjamkan'])
            ->whereNumber('aset')
            ->middleware('izin.api:inventaris.ubah')
            ->name('api.v1.inventaris.pinjamkan');
        Route::post(
            '/inventaris/{aset}/peminjaman/{peminjaman}/kembalikan',
            [InventarisController::class, 'kembalikan'],
        )
            ->whereNumber(['aset', 'peminjaman'])
            ->middleware('izin.api:inventaris.ubah')
            ->name('api.v1.inventaris.kembalikan');
        Route::get('/inventaris/{aset}/foto', [InventarisController::class, 'foto'])
            ->whereNumber('aset')
            ->middleware('izin.api:inventaris.lihat')
            ->name('api.v1.inventaris.foto');
        Route::delete('/inventaris/{aset}', [InventarisController::class, 'destroy'])
            ->whereNumber('aset')
            ->middleware(['izin.api:inventaris.hapus', 'konfirmasi.sandi.api'])
            ->name('api.v1.inventaris.destroy');

        // Konten artikel + kategori artikel (kontrak §5.6):
        // izin konten per aksi sama panel; sampul multipart
        // dikirim app sebagai POST _method=PUT saat ubah, sama
        // panel.
        Route::get('/konten/artikel', [ArtikelController::class, 'index'])
            ->middleware('izin.api:konten.lihat')
            ->name('api.v1.konten.artikel.index');
        Route::post('/konten/artikel', [ArtikelController::class, 'store'])
            ->middleware('izin.api:konten.tambah')
            ->name('api.v1.konten.artikel.store');
        Route::get('/konten/artikel/{artikel}', [ArtikelController::class, 'show'])
            ->whereNumber('artikel')
            ->middleware('izin.api:konten.lihat')
            ->name('api.v1.konten.artikel.show');
        Route::match(['put', 'patch'], '/konten/artikel/{artikel}', [ArtikelController::class, 'update'])
            ->whereNumber('artikel')
            ->middleware('izin.api:konten.ubah')
            ->name('api.v1.konten.artikel.update');
        Route::delete('/konten/artikel/{artikel}', [ArtikelController::class, 'destroy'])
            ->whereNumber('artikel')
            ->middleware('izin.api:konten.hapus')
            ->name('api.v1.konten.artikel.destroy');

        Route::get('/konten/kategori', [KategoriArtikelController::class, 'index'])
            ->middleware('izin.api:konten.lihat')
            ->name('api.v1.konten.kategori.index');
        Route::post('/konten/kategori', [KategoriArtikelController::class, 'store'])
            ->middleware('izin.api:konten.tambah')
            ->name('api.v1.konten.kategori.store');
        Route::get('/konten/kategori/{kategori}', [KategoriArtikelController::class, 'show'])
            ->whereNumber('kategori')
            ->middleware('izin.api:konten.lihat')
            ->name('api.v1.konten.kategori.show');
        Route::match(['put', 'patch'], '/konten/kategori/{kategori}', [KategoriArtikelController::class, 'update'])
            ->whereNumber('kategori')
            ->middleware('izin.api:konten.ubah')
            ->name('api.v1.konten.kategori.update');
        Route::delete('/konten/kategori/{kategori}', [KategoriArtikelController::class, 'destroy'])
            ->whereNumber('kategori')
            ->middleware('izin.api:konten.hapus')
            ->name('api.v1.konten.kategori.destroy');

        // Konten galeri + agenda (kontrak §5.6): izin konten per
        // aksi sama panel; foto galeri multipart dikirim app
        // sebagai POST _method=PUT saat ubah, sama panel.
        Route::get('/konten/galeri', [GaleriController::class, 'index'])
            ->middleware('izin.api:konten.lihat')
            ->name('api.v1.konten.galeri.index');
        Route::post('/konten/galeri', [GaleriController::class, 'store'])
            ->middleware('izin.api:konten.tambah')
            ->name('api.v1.konten.galeri.store');
        Route::get('/konten/galeri/{galeri}', [GaleriController::class, 'show'])
            ->whereNumber('galeri')
            ->middleware('izin.api:konten.lihat')
            ->name('api.v1.konten.galeri.show');
        Route::match(['put', 'patch'], '/konten/galeri/{galeri}', [GaleriController::class, 'update'])
            ->whereNumber('galeri')
            ->middleware('izin.api:konten.ubah')
            ->name('api.v1.konten.galeri.update');
        Route::delete('/konten/galeri/{galeri}', [GaleriController::class, 'destroy'])
            ->whereNumber('galeri')
            ->middleware('izin.api:konten.hapus')
            ->name('api.v1.konten.galeri.destroy');

        Route::get('/konten/agenda', [AgendaController::class, 'index'])
            ->middleware('izin.api:konten.lihat')
            ->name('api.v1.konten.agenda.index');
        Route::post('/konten/agenda', [AgendaController::class, 'store'])
            ->middleware('izin.api:konten.tambah')
            ->name('api.v1.konten.agenda.store');
        Route::get('/konten/agenda/{agenda}', [AgendaController::class, 'show'])
            ->whereNumber('agenda')
            ->middleware('izin.api:konten.lihat')
            ->name('api.v1.konten.agenda.show');
        Route::match(['put', 'patch'], '/konten/agenda/{agenda}', [AgendaController::class, 'update'])
            ->whereNumber('agenda')
            ->middleware('izin.api:konten.ubah')
            ->name('api.v1.konten.agenda.update');
        Route::delete('/konten/agenda/{agenda}', [AgendaController::class, 'destroy'])
            ->whereNumber('agenda')
            ->middleware('izin.api:konten.hapus')
            ->name('api.v1.konten.agenda.destroy');

        // Konten pengumuman + sambutan (kontrak §5.6): izin
        // konten per aksi sama panel. Sambutan termasuk foto
        // sampul beranda multipart pada POST simpan yang sama;
        // menyimpan sambutan adalah konten.ubah, bukan tambah.
        Route::get('/konten/pengumuman', [PengumumanController::class, 'index'])
            ->middleware('izin.api:konten.lihat')
            ->name('api.v1.konten.pengumuman.index');
        Route::post('/konten/pengumuman', [PengumumanController::class, 'store'])
            ->middleware('izin.api:konten.tambah')
            ->name('api.v1.konten.pengumuman.store');
        Route::get('/konten/pengumuman/{pengumuman}', [PengumumanController::class, 'show'])
            ->whereNumber('pengumuman')
            ->middleware('izin.api:konten.lihat')
            ->name('api.v1.konten.pengumuman.show');
        Route::match(['put', 'patch'], '/konten/pengumuman/{pengumuman}', [PengumumanController::class, 'update'])
            ->whereNumber('pengumuman')
            ->middleware('izin.api:konten.ubah')
            ->name('api.v1.konten.pengumuman.update');
        Route::delete('/konten/pengumuman/{pengumuman}', [PengumumanController::class, 'destroy'])
            ->whereNumber('pengumuman')
            ->middleware('izin.api:konten.hapus')
            ->name('api.v1.konten.pengumuman.destroy');

        Route::get('/konten/sambutan', [SambutanController::class, 'show'])
            ->middleware('izin.api:konten.lihat')
            ->name('api.v1.konten.sambutan.show');
        Route::post('/konten/sambutan', [SambutanController::class, 'store'])
            ->middleware('izin.api:konten.ubah')
            ->name('api.v1.konten.sambutan.store');
    });
});
