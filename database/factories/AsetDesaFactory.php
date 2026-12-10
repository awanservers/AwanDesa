<?php

namespace Database\Factories;

use App\Models\AsetDesa;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AsetDesa> */
class AsetDesaFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'kode' => 'AST-'.fake()->unique()->numerify('######'),
            'nama' => fake()->randomElement([
                'Laptop kantor desa', 'Meja kerja', 'Kursi plastik',
                'Motor dinas', 'Tanah kas desa', 'Balai desa',
                'Printer kantor', 'Tenda kerucut', 'Sound system',
                'Lemari arsip',
            ]),
            'kategori' => fake()->randomElement(array_keys(AsetDesa::KATEGORI)),
            // Pencatatan konsisten dengan kategori dan jumlah:
            // kategori terkunci selalu satuan, massal hanya
            // peralatan_mesin/aset_tetap_lainnya, dan jumlah
            // lebih dari 1 hanya pada pencatatan massal.
            'pencatatan' => function (array $atribut): string {
                if (in_array(
                    $atribut['kategori'] ?? '',
                    AsetDesa::KATEGORI_TERKUNCI_SATUAN,
                    true,
                )) {
                    return AsetDesa::PENCATATAN_SATUAN;
                }
                if (is_int($atribut['jumlah'] ?? null)
                    && $atribut['jumlah'] > 1) {
                    return AsetDesa::PENCATATAN_MASSAL;
                }

                return fake()->randomElement(
                    array_keys(AsetDesa::PENCATATAN),
                );
            },
            'jumlah' => fn (array $atribut): int => ($atribut['pencatatan'] ?? null)
                === AsetDesa::PENCATATAN_MASSAL
                ? fake()->numberBetween(2, 50) : 1,
            'satuan' => fake()->randomElement(['unit', 'set', 'bidang', 'buah']),
            'kondisi' => fake()->randomElement(array_keys(AsetDesa::KONDISI)),
            'lokasi' => fake()->randomElement([
                'Kantor desa', 'Balai desa', 'Gudang desa', 'Dusun Krajan',
            ]),
            'penanggung_jawab' => fake()->name(),
            'tahun_perolehan' => fake()->numberBetween(2015, 2026),
            'sumber_perolehan' => fake()->randomElement([
                'APBDes', 'Hibah', 'Bantuan kabupaten', 'Swadaya',
            ]),
            'nilai_perolehan' => fake()->numberBetween(1, 500) * 100000,
            'foto_path' => null,
            'keterangan' => null,
            'status' => AsetDesa::STATUS_AKTIF,
            'alasan_penghapusan' => null,
            'tanggal_penghapusan' => null,
        ];
    }

    /** Aset yang sudah dihapuskan, lengkap alasan dan tanggalnya. */
    public function dihapuskan(): static
    {
        return $this->state(fn (): array => [
            'status' => AsetDesa::STATUS_DIHAPUSKAN,
            'alasan_penghapusan' => 'Rusak berat dan tidak dapat diperbaiki.',
            'tanggal_penghapusan' => fake()->date(),
        ]);
    }
}
