<?php

namespace App\Support;

use App\Models\Permission;
use App\Models\Role;

/**
 * Katalog tunggal peran dan izin (pola modul.aksi).
 *
 * Semua izin yang dikenal aplikasi didefinisikan di sini; seeder, gate,
 * halaman Akun, dan validasi membaca dari katalog ini agar tidak ada
 * daftar izin kedua yang bisa menyimpang.
 */
class KatalogIzin
{
    /**
     * Modul => [label modul, [aksi => label aksi]].
     *
     * @var array<string, array{label: string, aksi: array<string, string>, belum_aktif?: bool, khusus_admin?: bool}>
     */
    public const MODUL = [
        'penduduk' => [
            'label' => 'Penduduk',
            'aksi' => [
                'lihat' => 'Lihat',
                'tambah' => 'Tambah',
                'ubah' => 'Ubah',
                'hapus' => 'Hapus',
                'ekspor' => 'Ekspor',
                'import' => 'Import',
            ],
        ],
        'keluarga' => [
            'label' => 'Keluarga',
            'aksi' => [
                'lihat' => 'Lihat',
                'tambah' => 'Tambah',
                'ubah' => 'Ubah',
                'hapus' => 'Hapus',
            ],
        ],
        'wilayah' => [
            'label' => 'Wilayah',
            'aksi' => [
                'lihat' => 'Lihat',
                'tambah' => 'Tambah',
                'ubah' => 'Ubah',
                'hapus' => 'Hapus',
            ],
        ],
        'perangkat' => [
            'label' => 'Perangkat Desa',
            'aksi' => [
                'lihat' => 'Lihat',
                'tambah' => 'Tambah',
                'ubah' => 'Ubah',
                'hapus' => 'Hapus',
            ],
        ],
        'statistik' => [
            'label' => 'Statistik',
            'aksi' => [
                'lihat' => 'Lihat',
            ],
        ],
        // Modul surat layanan operator (fase 2); izinnya disiapkan
        // sejak fase 1 agar paket operator-surat sudah bisa diberikan.
        'surat' => [
            'label' => 'Surat',
            'aksi' => [
                'lihat' => 'Lihat',
                'tambah' => 'Tambah',
                'ubah' => 'Ubah',
                'hapus' => 'Hapus',
                'ekspor' => 'Ekspor',
            ],
        ],
        // Modul konten website publik (fase 3): artikel, galeri,
        // agenda, pengumuman, sambutan, dan sampul beranda.
        'konten' => [
            'label' => 'Konten Website',
            'aksi' => [
                'lihat' => 'Lihat',
                'tambah' => 'Tambah',
                'ubah' => 'Ubah',
                'hapus' => 'Hapus',
            ],
        ],
        // Modul pengaduan warga (v0.4.0): pengaduan masuk dari form
        // publik; lihat (daftar/detail data pengadu), ubah
        // (status/catatan), dan hapus (membersihkan spam beserta
        // fotonya, tercatat di audit log).
        'pengaduan' => [
            'label' => 'Pengaduan Warga',
            'aksi' => [
                'lihat' => 'Lihat',
                'ubah' => 'Ubah',
                'hapus' => 'Hapus',
            ],
        ],
        // Modul inventaris aset desa (v0.5.0): panel saja, tidak
        // tampil publik dan nilai aset tidak diiklankan ke warga.
        // lihat (daftar/detail), tambah, ubah (termasuk
        // menghapuskan dengan alasan), hapus (permanen, tercatat
        // di audit log), dan ekspor (CSV hasil saring).
        'inventaris' => [
            'label' => 'Inventaris Aset Desa',
            'aksi' => [
                'lihat' => 'Lihat',
                'tambah' => 'Tambah',
                'ubah' => 'Ubah',
                'hapus' => 'Hapus',
                'ekspor' => 'Ekspor',
            ],
        ],
        // Kategori master penduduk (agama, pekerjaan, pendidikan,
        // dst): izin tersendiri, sengaja tidak mengikuti
        // pengaturan.lihat dan tidak masuk paket operator mana
        // pun. Sebelumnya Operator Website ikut melihat menu ini
        // hanya karena memegang pengaturan.lihat (QA akun
        // v0.7.4); sekarang hanya admin atau akun yang diberi
        // izin kategori secara manual oleh admin.
        'kategori' => [
            'label' => 'Kategori Master',
            'aksi' => [
                'lihat' => 'Lihat',
                'ubah' => 'Ubah',
            ],
        ],
        'pengaturan' => [
            'label' => 'Pengaturan Desa',
            'aksi' => [
                'lihat' => 'Lihat',
                'ubah' => 'Ubah',
            ],
        ],
        'akun' => [
            'label' => 'Akun Pengguna',
            // Rutenya khusus admin (middleware admin); izin ini tidak
            // ditawarkan/diberikan ke operator agar tidak menjadi
            // izin mati yang membingungkan.
            'khusus_admin' => true,
            'aksi' => [
                'lihat' => 'Lihat',
                'tambah' => 'Tambah',
                'ubah' => 'Ubah',
                'hapus' => 'Hapus',
            ],
        ],
        'backup' => [
            'label' => 'Cadangan Data',
            // Rutenya khusus admin (middleware admin); izin ini tidak
            // ditawarkan/diberikan ke operator agar tidak menjadi
            // izin mati yang membingungkan.
            'khusus_admin' => true,
            'aksi' => [
                'lihat' => 'Lihat',
                'buat' => 'Buat',
                'unduh' => 'Unduh',
                'pulihkan' => 'Pulihkan',
                'hapus' => 'Hapus',
            ],
        ],
        'update' => [
            'label' => 'Pembaruan Aplikasi',
            // Rutenya khusus admin (middleware admin); izin ini tidak
            // ditawarkan/diberikan ke operator agar tidak menjadi
            // izin mati yang membingungkan.
            'khusus_admin' => true,
            'aksi' => [
                'lihat' => 'Lihat',
                'jalankan' => 'Jalankan',
            ],
        ],
    ];

    /**
     * Peran => label. Admin memegang semua izin; operator polos tidak
     * memegang izin apa pun sampai diberi izin langsung atau paket.
     *
     * @var array<string, string>
     */
    public const PERAN = [
        'admin' => 'Admin',
        'operator' => 'Operator',
        'operator-kependudukan' => 'Operator Kependudukan',
        'operator-surat' => 'Operator Surat',
        'operator-website' => 'Operator Website',
        'operator-pengaduan' => 'Operator Pengaduan',
        'operator-inventaris' => 'Operator Inventaris',
    ];

    /**
     * Paket peran siap pakai => izin yang diberikannya.
     * Paket sengaja tidak memuat izin hapus data kependudukan dan izin
     * sensitif (akun, backup, update); itu tetap wilayah admin.
     *
     * @var array<string, list<string>>
     */
    public const PAKET = [
        'operator-kependudukan' => [
            'penduduk.lihat', 'penduduk.tambah', 'penduduk.ubah',
            'penduduk.ekspor', 'penduduk.import',
            'keluarga.lihat', 'keluarga.tambah', 'keluarga.ubah',
            'wilayah.lihat',
            'statistik.lihat',
        ],
        'operator-surat' => [
            'surat.lihat', 'surat.tambah', 'surat.ubah', 'surat.ekspor',
            'penduduk.lihat',
            'keluarga.lihat',
            'perangkat.lihat',
        ],
        // Paket operator konten website publik (fase 3). Peran ini
        // sudah ada sejak fase 1 sebagai penyiapan, jadi akun yang
        // sudah memegangnya langsung mendapat izin konten saat
        // sinkronisasi update berjalan. Hapus konten tetap admin,
        // mengikuti pola paket lain.
        'operator-website' => [
            'konten.lihat', 'konten.tambah', 'konten.ubah',
            'statistik.lihat',
            'pengaturan.lihat',
        ],
        // Paket operator pengaduan warga (v0.4.0). Peran baru,
        // sengaja tidak dititipkan ke paket peran lama: data
        // pengadu (nama/HP) sensitif, jadi akses hanya untuk akun
        // yang memang diberi peran ini oleh admin sesudah update,
        // bukan otomatis untuk pemegang peran lama.
        'operator-pengaduan' => [
            'pengaduan.lihat', 'pengaduan.ubah', 'pengaduan.hapus',
        ],
        // Paket operator inventaris aset desa (v0.5.0). Peran
        // baru, sengaja tidak dititipkan ke paket peran lama:
        // nilai aset sensitif, jadi akses hanya untuk akun yang
        // memang diberi peran ini oleh admin sesudah update,
        // bukan otomatis untuk pemegang peran lama. Hapus
        // permanen tidak masuk paket, tetap admin atau izin
        // manual mengikuti pola paket lain.
        'operator-inventaris' => [
            'inventaris.lihat', 'inventaris.tambah',
            'inventaris.ubah', 'inventaris.ekspor',
        ],
    ];

    /**
     * Semua nama izin dalam katalog.
     *
     * @return list<string>
     */
    public static function semua(): array
    {
        $izin = [];
        foreach (self::MODUL as $modul => $definisi) {
            foreach (array_keys($definisi['aksi']) as $aksi) {
                $izin[] = "{$modul}.{$aksi}";
            }
        }

        return $izin;
    }

    /**
     * @return list<string>
     */
    public static function peran(): array
    {
        return array_keys(self::PERAN);
    }

    public static function labelPeran(string $peran): string
    {
        return self::PERAN[$peran] ?? $peran;
    }

    /** Izin modul khusus admin; tidak pernah diberikan ke operator. */
    public static function khususAdmin(string $izin): bool
    {
        $modul = explode('.', $izin, 2)[0];

        return (bool) (self::MODUL[$modul]['khusus_admin'] ?? false);
    }

    /**
     * Katalog terkelompok untuk halaman Akun.
     *
     * @return list<array{modul: string, label: string, belum_aktif: bool, khusus_admin: bool, izin: list<array{nama: string, label: string}>}>
     */
    public static function terkelompok(): array
    {
        $hasil = [];
        foreach (self::MODUL as $modul => $definisi) {
            $izin = [];
            foreach ($definisi['aksi'] as $aksi => $label) {
                $izin[] = ['nama' => "{$modul}.{$aksi}", 'label' => $label];
            }
            $hasil[] = [
                'modul' => $modul,
                'label' => $definisi['label'],
                'belum_aktif' => (bool) ($definisi['belum_aktif'] ?? false),
                'khusus_admin' => (bool) ($definisi['khusus_admin'] ?? false),
                'izin' => $izin,
            ];
        }

        return $hasil;
    }

    /**
     * Paket siap pakai untuk halaman Akun.
     *
     * @return list<array{nama: string, label: string, izin: list<string>}>
     */
    public static function paket(): array
    {
        $hasil = [];
        foreach (self::PAKET as $nama => $izin) {
            $hasil[] = [
                'nama' => $nama,
                'label' => self::labelPeran($nama),
                'izin' => $izin,
            ];
        }

        return $hasil;
    }

    /**
     * Samakan tabel roles/permissions dengan katalog. Idempoten; aman
     * dijalankan berulang (seeder, factory, dan setelah update aplikasi
     * yang menambah izin baru). Izin di luar katalog (mis. izin mati
     * dari versi lama) dihapus beserta tautannya. $paksa melewati
     * penanda sekali-per-proses; wajib setelah restore/update yang
     * mengganti isi database di tengah permintaan yang sama.
     */
    public static function sinkronkan(bool $paksa = false): void
    {
        // Sekali per permintaan/proses aplikasi; katalog tidak berubah
        // di tengah permintaan. Jalur utama pemanggilan adalah seeder
        // (termasuk setelah update aplikasi) dan perubahan akun, bukan
        // setiap permintaan web.
        if (! $paksa && app()->bound('katalog-izin-sinkron')) {
            return;
        }

        // Jalur cepat: katalog di database sudah sama persis, lewati
        // penulisan agar pemanggilan berulang tetap murah.
        if (! $paksa && self::sudahSinkron()) {
            app()->instance('katalog-izin-sinkron', true);

            return;
        }

        foreach (self::semua() as $nama) {
            [$modul, $aksi] = explode('.', $nama, 2);
            Permission::updateOrCreate(
                ['name' => $nama],
                ['label' => self::MODUL[$modul]['label'].' — '.self::MODUL[$modul]['aksi'][$aksi]],
            );
        }
        Permission::query()->whereNotIn('name', self::semua())->delete();

        foreach (self::PERAN as $nama => $label) {
            $peran = Role::updateOrCreate(['name' => $nama], ['label' => $label]);

            if (isset(self::PAKET[$nama])) {
                $ids = Permission::whereIn('name', self::PAKET[$nama])->pluck('id');
                $peran->permissions()->sync($ids);
            }
        }

        app()->instance('katalog-izin-sinkron', true);
    }

    private static function sudahSinkron(): bool
    {
        $izinDb = Permission::query()->pluck('label', 'name')->all();
        if (count($izinDb) !== count(self::semua())) {
            return false;
        }
        foreach (self::MODUL as $modul => $definisi) {
            foreach ($definisi['aksi'] as $aksi => $label) {
                if (($izinDb["{$modul}.{$aksi}"] ?? null) !== $definisi['label'].' — '.$label) {
                    return false;
                }
            }
        }

        $peranDb = Role::query()->with('permissions')->get()->keyBy('name');
        if ($peranDb->count() !== count(self::PERAN)) {
            return false;
        }
        foreach (self::PERAN as $nama => $label) {
            $peran = $peranDb->get($nama);
            if ($peran === null || $peran->label !== $label) {
                return false;
            }
            $paketDb = $peran->permissions->pluck('name')->sort()->values()->all();
            $paket = self::PAKET[$nama] ?? [];
            sort($paket);
            if ($paketDb !== $paket) {
                return false;
            }
        }

        return true;
    }
}
