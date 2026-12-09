<?php

namespace App\Support;

use App\Models\KategoriReferensi as Kategori;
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

    public static function kode(string $nama): string
    {
        return Str::slug($nama);
    }

    /** Buat kategori awal yang belum ada; perubahan admin tidak ditimpa. */
    public static function sinkronkan(): void
    {
        foreach (self::BAKU as $jenis => $daftar) {
            foreach ($daftar as $urutan => $nama) {
                Kategori::firstOrCreate(
                    ['jenis' => $jenis, 'kode' => self::kode($nama)],
                    ['nama' => $nama, 'urutan' => $urutan + 1, 'aktif' => true],
                );
            }
        }
    }

    /** Ambil satu kategori baku, buat bila belum ada (untuk factory). */
    public static function ambil(string $jenis, string $nama): Kategori
    {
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
