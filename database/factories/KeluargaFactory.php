<?php

namespace Database\Factories;

use App\Models\Keluarga;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Keluarga>
 */
class KeluargaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nomor_kk' => fake()->unique()->numerify('3201############'),
            'alamat' => fake()->streetAddress(),
            'versi' => 1,
        ];
    }
}
