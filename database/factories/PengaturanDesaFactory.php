<?php

namespace Database\Factories;

use App\Models\PengaturanDesa;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PengaturanDesa>
 */
class PengaturanDesaFactory extends Factory
{
    /**
     * Identitas desa terisi tetapi belum terpasang; pakai state
     * terpasang() untuk desa yang sudah melewati wizard pemasangan.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nama_desa' => fake()->city(),
            'kecamatan' => fake()->city(),
            'kabupaten' => fake()->city(),
            'provinsi' => fake()->state(),
            'kode_wilayah' => fake()->numerify('##.##.##.####'),
            'alamat' => fake()->streetAddress(),
            'telepon' => fake()->phoneNumber(),
            'email' => fake()->safeEmail(),
            'website' => fake()->url(),
            'logo_path' => null,
            'nama_kepala_desa' => fake()->name(),
            'terpasang_at' => null,
            'versi_terpasang' => null,
        ];
    }

    public function terpasang(): static
    {
        return $this->state(fn (array $attributes): array => [
            'terpasang_at' => now(),
            'versi_terpasang' => '0.7.1',
        ]);
    }
}
