<?php

namespace Database\Factories;

use App\Models\Galeri;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Galeri> */
class GaleriFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'foto_path' => 'konten/galeri-'.fake()->unique()->numberBetween(1, 999999).'.jpg',
            'keterangan' => fake()->sentence(4),
            'urutan' => 0,
        ];
    }
}
