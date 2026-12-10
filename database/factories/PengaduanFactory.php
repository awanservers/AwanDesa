<?php

namespace Database\Factories;

use App\Models\Pengaduan;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Pengaduan> */
class PengaduanFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'nama' => fake()->name(),
            'hp' => '+62812'.fake()->numerify('########'),
            'kategori' => fake()->randomElement(array_keys(Pengaduan::KATEGORI)),
            'judul' => fake()->sentence(3),
            'isi' => fake()->paragraph(),
            'foto_path' => null,
            'status' => Pengaduan::STATUS_BARU,
            'catatan_internal' => null,
        ];
    }
}
