<?php

namespace Database\Factories;

use App\Models\PerangkatDesa;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PerangkatDesa>
 */
class PerangkatDesaFactory extends Factory
{
    /**
     * Bawaan jabatan boleh banyak agar beberapa factory sekaligus
     * tidak bertabrakan pada aturan jabatan tunggal aktif.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'jabatan' => 'Staf',
            'jabatan_tunggal' => false,
            'nama' => fake()->name(),
            'mulai' => '2025-01-01',
            'selesai' => null,
            'status' => 'aktif',
            'urutan' => 0,
            'versi' => 1,
        ];
    }

    public function kepalaDesaAktif(): static
    {
        return $this->state(fn (): array => [
            'jabatan' => 'Kepala Desa',
            'jabatan_tunggal' => true,
            'status' => 'aktif',
            'urutan' => 1,
        ]);
    }

    public function sekretarisDesaAktif(): static
    {
        return $this->state(fn (): array => [
            'jabatan' => 'Sekretaris Desa',
            'jabatan_tunggal' => true,
            'status' => 'aktif',
            'urutan' => 2,
        ]);
    }

    public function nonaktif(): static
    {
        return $this->state(fn (): array => [
            'status' => 'nonaktif',
            'selesai' => '2024-12-31',
        ]);
    }
}
