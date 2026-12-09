<?php

namespace Database\Factories;

use App\Models\Agenda;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Agenda> */
class AgendaFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'judul' => fake()->sentence(3),
            'mulai_pada' => now()->addDays(fake()->numberBetween(1, 30)),
            'selesai_pada' => null,
            'lokasi' => 'Balai Desa',
            'keterangan' => null,
        ];
    }
}
