<?php

namespace Database\Factories;

use App\Models\KategoriReferensi;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<KategoriReferensi>
 */
class KategoriReferensiFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $nama = fake()->unique()->words(2, true);

        return [
            'jenis' => 'agama',
            'kode' => Str::slug($nama),
            'nama' => Str::title($nama),
            'urutan' => 99,
            'aktif' => true,
        ];
    }
}
