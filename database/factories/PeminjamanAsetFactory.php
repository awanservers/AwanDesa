<?php

namespace Database\Factories;

use App\Models\AsetDesa;
use App\Models\PeminjamanAset;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PeminjamanAset> */
class PeminjamanAsetFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'aset_desa_id' => AsetDesa::factory(),
            'nama_peminjam' => fake()->name(),
            'nomor_hp' => '08'.fake()->numerify('##########'),
            'jumlah' => 1,
            'tanggal_pinjam' => now()->subDays(2)->format('Y-m-d'),
            'tanggal_rencana_kembali' => now()->addDays(5)->format('Y-m-d'),
            'tanggal_kembali' => null,
            'kondisi_kembali' => null,
            'keperluan' => 'Acara warga.',
            'catatan_kembali' => null,
        ];
    }

    /** Peminjaman yang sudah kembali. */
    public function kembali(): static
    {
        return $this->state(fn (): array => [
            'tanggal_kembali' => now()->format('Y-m-d'),
            'kondisi_kembali' => AsetDesa::KONDISI_BAIK,
        ]);
    }
}
