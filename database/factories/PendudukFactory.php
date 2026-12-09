<?php

namespace Database\Factories;

use App\Models\Dusun;
use App\Models\Penduduk;
use App\Models\Rt;
use App\Models\Rw;
use App\Support\KategoriReferensi;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Penduduk>
 */
class PendudukFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $dusun = Dusun::factory()->create();
        $rw = Rw::factory()->create(['dusun_id' => $dusun->id]);
        $rt = Rt::factory()->create(['rw_id' => $rw->id]);

        return [
            'nik' => fake()->unique()->numerify('3201############'),
            'nama' => fake()->name(),
            'jenis_kelamin' => fake()->randomElement(['L', 'P']),
            'tempat_lahir' => fake()->city(),
            'tanggal_lahir' => fake()->dateTimeBetween('-70 years', '-1 years')->format('Y-m-d'),
            'agama_id' => KategoriReferensi::ambil('agama', 'Islam')->id,
            'pendidikan_id' => KategoriReferensi::ambil('pendidikan', 'SLTA/Sederajat')->id,
            'pekerjaan_id' => KategoriReferensi::ambil('pekerjaan', 'Petani/Pekebun')->id,
            'status_perkawinan_id' => KategoriReferensi::ambil('status_perkawinan', 'Kawin')->id,
            'hubungan_keluarga_id' => KategoriReferensi::ambil('hubungan_keluarga', 'Kepala Keluarga')->id,
            'status_domisili_id' => KategoriReferensi::ambil('status_domisili', 'Tetap')->id,
            'dusun_id' => $dusun->id,
            'rw_id' => $rw->id,
            'rt_id' => $rt->id,
            'status_aktif' => 'aktif',
            'versi' => 1,
        ];
    }

    public function aktif(): static
    {
        return $this->state(fn (): array => ['status_aktif' => 'aktif']);
    }

    public function meninggal(): static
    {
        return $this->state(fn (): array => ['status_aktif' => 'meninggal']);
    }

    public function pindah(): static
    {
        return $this->state(fn (): array => ['status_aktif' => 'pindah']);
    }
}
