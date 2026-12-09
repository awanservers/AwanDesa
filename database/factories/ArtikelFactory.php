<?php

namespace Database\Factories;

use App\Models\Artikel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Artikel> */
class ArtikelFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $judul = fake()->unique()->sentence(4);

        return [
            'kategori_artikel_id' => null,
            'judul' => $judul,
            'slug' => Str::slug($judul),
            'ringkasan' => fake()->sentence(),
            'isi' => fake()->paragraphs(3, true),
            'foto_sampul_path' => null,
            'status' => Artikel::STATUS_DRAF,
            'diterbitkan_pada' => null,
        ];
    }

    public function terbit(): static
    {
        return $this->state(fn (): array => [
            'status' => Artikel::STATUS_TERBIT,
            'diterbitkan_pada' => now()->subDay(),
        ]);
    }
}
