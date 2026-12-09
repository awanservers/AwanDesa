<?php

namespace Database\Factories;

use App\Models\Pengumuman;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Pengumuman> */
class PengumumanFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'judul' => fake()->sentence(3),
            'isi' => fake()->paragraph(),
            'mulai_tampil_pada' => null,
            'berakhir_tampil_pada' => null,
        ];
    }
}
