<?php

namespace App\Support;

use App\Models\KategoriReferensi as Kategori;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Kategori master penduduk (agama, pendidikan, dan seterusnya).
 *
 * Nilai awal mengikuti kategori umum OpenSID, tetapi tersimpan sebagai
 * baris tabel referensi, bukan enum di kode, sehingga admin dapat
 * menyesuaikannya dan statistik tinggal mengelompokkan per baris ini.
 * Penyemaian idempoten dan tidak menimpa perubahan admin.
 */
class KategoriReferensi
{
    /** @var array<string, list<string>> jenis => nama kategori awal */
    public const BAKU = [
        'agama' => [
            'Islam', 'Kristen', 'Katolik', 'Hindu', 'Buddha', 'Konghucu',
            'Kepercayaan Lainnya',
        ],
        'pendidikan' => [
            'Tidak/Belum Sekolah', 'Belum Tamat SD/Sederajat',
            'Tamat SD/Sederajat', 'SLTP/Sederajat', 'SLTA/Sederajat',
            'Diploma I/II', 'Akademi/Diploma III/Sarjana Muda',
            'Diploma IV/Strata I', 'Strata II', 'Strata III',
        ],
        'pekerjaan' => [
            'Belum/Tidak Bekerja', 'Mengurus Rumah Tangga',
            'Pelajar/Mahasiswa', 'Pensiunan', 'Pegawai Negeri Sipil',
            'TNI', 'Kepolisian RI', 'Perangkat Desa', 'Kepala Desa',
            'Petani/Pekebun', 'Peternak', 'Nelayan/Perikanan',
            'Buruh Tani/Perkebunan', 'Buruh Nelayan/Perikanan',
            'Buruh Harian Lepas', 'Karyawan Swasta', 'Karyawan BUMN',
            'Karyawan BUMD', 'Karyawan Honorer', 'Wiraswasta',
            'Perdagangan', 'Pedagang', 'Industri', 'Konstruksi',
            'Transportasi', 'Sopir', 'Guru', 'Dosen', 'Dokter', 'Bidan',
            'Perawat', 'Apoteker', 'Tukang Batu', 'Tukang Kayu',
            'Tukang Listrik', 'Tukang Jahit', 'Tukang Cukur', 'Mekanik',
            'Seniman', 'Wartawan', 'Imam Masjid', 'Pendeta', 'Pastor',
            'Ustadz/Mubaligh', 'Pembantu Rumah Tangga', 'Lainnya',
        ],
        'status_perkawinan' => [
            'Belum Kawin', 'Kawin', 'Cerai Hidup', 'Cerai Mati',
        ],
        'hubungan_keluarga' => [
            'Kepala Keluarga', 'Suami', 'Istri', 'Anak', 'Menantu', 'Cucu',
            'Orang Tua', 'Mertua', 'Famili Lain', 'Pembantu', 'Lainnya',
        ],
        'golongan_darah' => [
            'A', 'B', 'AB', 'O', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-',
            'O+', 'O-', 'Tidak Tahu',
        ],
        'disabilitas' => [
            'Tidak Ada', 'Cacat Fisik', 'Cacat Netra/Buta',
            'Cacat Rungu/Wicara', 'Cacat Mental/Jiwa',
            'Cacat Fisik dan Mental', 'Cacat Lainnya',
        ],
        'status_domisili' => [
            'Tetap', 'Sementara', 'Tamu',
        ],
    ];

    /** @var array<string, string> jenis => label Bahasa Indonesia */
    public const LABEL = [
        'agama' => 'Agama',
        'pendidikan' => 'Pendidikan',
        'pekerjaan' => 'Pekerjaan',
        'status_perkawinan' => 'Status Perkawinan',
        'hubungan_keluarga' => 'Hubungan Keluarga',
        'golongan_darah' => 'Golongan Darah',
        'disabilitas' => 'Disabilitas',
        'status_domisili' => 'Status Domisili',
    ];

    /** @var array<string, string> jenis => kolom penduduk pemakainya */
    public const KOLOM_PENDUDUK = [
        'agama' => 'agama_id',
        'pendidikan' => 'pendidikan_id',
        'pekerjaan' => 'pekerjaan_id',
        'status_perkawinan' => 'status_perkawinan_id',
        'hubungan_keluarga' => 'hubungan_keluarga_id',
        'golongan_darah' => 'golongan_darah_id',
        'disabilitas' => 'disabilitas_id',
        'status_domisili' => 'status_domisili_id',
    ];

    /**
     * Berapa baris penduduk (termasuk terhapus lunak, karena FK
     * restrict) memakai kategori ini. Kategori terpakai tidak boleh
     * dihapus permanen, hanya dinonaktifkan.
     */
    public static function jumlahTerpakai(Kategori $kategori): int
    {
        $kolom = self::KOLOM_PENDUDUK[$kategori->jenis] ?? null;
        if ($kolom === null) {
            return 0;
        }

        return DB::table('penduduk')->where($kolom, $kategori->id)->count();
    }

    public static function kode(string $nama): string
    {
        // Slug polos menyamakan "A+", "A-", dan "A" menjadi "a",
        // sehingga varian golongan darah +/- tidak pernah tercipta
        // dan urutan "Tidak Tahu" melompat dari 4 ke 13. Tanda di
        // akhir nama dikodekan agar kodenya berbeda.
        $nama = trim($nama);
        if (str_ends_with($nama, '+')) {
            return Str::slug(substr($nama, 0, -1)).'-plus';
        }
        if (str_ends_with($nama, '-')) {
            return Str::slug(substr($nama, 0, -1)).'-minus';
        }

        return Str::slug($nama);
    }

    /** Apakah kategori ini termasuk daftar baku jenisnya. */
    public static function baku(Kategori $kategori): bool
    {
        foreach (self::BAKU[$kategori->jenis] ?? [] as $nama) {
            if (self::kode($nama) === $kategori->kode) {
                return true;
            }
        }

        return false;
    }

    /**
     * Catat penghapusan keras kategori baku agar sinkronisasi
     * update/restore tidak menghidupkannya lagi.
     */
    public static function catatTerhapus(Kategori $kategori): void
    {
        if (! self::baku($kategori) || ! Schema::hasTable('kategori_baku_terhapus')) {
            return;
        }
        DB::table('kategori_baku_terhapus')->insertOrIgnore([
            'jenis' => $kategori->jenis,
            'kode' => $kategori->kode,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Admin membuat ulang kategori yang pernah dihapus: lupakan tombstone-nya. */
    public static function lupakanTerhapus(string $jenis, string $kode): void
    {
        if (Schema::hasTable('kategori_baku_terhapus')) {
            DB::table('kategori_baku_terhapus')
                ->where('jenis', $jenis)->where('kode', $kode)->delete();
        }
    }

    /** Buat kategori awal yang belum ada; perubahan admin tidak ditimpa. */
    public static function sinkronkan(): void
    {
        // Migrasi awal memanggil sinkronkan sebelum tabel tombstone
        // dibuat; pada tahap itu belum ada penghapusan yang dicatat.
        $terhapus = Schema::hasTable('kategori_baku_terhapus')
            ? DB::table('kategori_baku_terhapus')
                ->get(['jenis', 'kode'])
                ->map(fn ($baris): string => $baris->jenis.'|'.$baris->kode)
                ->flip()
            : collect();

        foreach (self::BAKU as $jenis => $daftar) {
            foreach ($daftar as $urutan => $nama) {
                $kode = self::kode($nama);
                if ($terhapus->has($jenis.'|'.$kode)) {
                    continue;
                }
                Kategori::firstOrCreate(
                    ['jenis' => $jenis, 'kode' => $kode],
                    ['nama' => $nama, 'urutan' => $urutan + 1, 'aktif' => true],
                );
            }
        }

    }

    /** Ambil satu kategori baku, buat bila belum ada (untuk factory). */
    public static function ambil(string $jenis, string $nama): Kategori
    {
        // Pembuatan eksplisit mengalahkan tombstone penghapusan lama.
        self::lupakanTerhapus($jenis, self::kode($nama));
        $urutan = array_search($nama, self::BAKU[$jenis] ?? [], true);

        return Kategori::firstOrCreate(
            ['jenis' => $jenis, 'kode' => self::kode($nama)],
            ['nama' => $nama, 'urutan' => ($urutan === false ? 99 : $urutan + 1), 'aktif' => true],
        );
    }

    /**
     * Pilihan kategori aktif per jenis untuk formulir dan filter.
     * Id pada $sertakan tetap dimuat walau nonaktif, agar nilai lama
     * pada data yang sedang diubah tidak hilang dari pilihan.
     *
     * @param  list<int>  $sertakan
     * @return array<string, list<array{id: int, nama: string}>>
     */
    public static function pilihan(array $sertakan = []): array
    {
        $hasil = [];
        foreach (array_keys(self::BAKU) as $jenis) {
            $hasil[$jenis] = Kategori::query()
                ->where('jenis', $jenis)
                ->where(fn ($query) => $query->where('aktif', true)
                    ->orWhereIn('id', $sertakan))
                ->orderBy('urutan')->orderBy('nama')
                ->get(['id', 'nama'])
                ->map(fn (Kategori $kategori): array => [
                    'id' => $kategori->id, 'nama' => $kategori->nama,
                ])->all();
        }

        return $hasil;
    }
}
