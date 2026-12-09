<?php

namespace Database\Factories;

use App\Models\Dusun;
use App\Models\Rw;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Rw>
 */
class RwFactory extends Factory
{
    /**
     * Urutan nama RW; sequence sendiri agar tidak berbagi pool unik
     * faker dengan factory lain dan tidak tabrakan dalam satu dusun.
     */
    protected static int $urutan = 0;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'dusun_id' => Dusun::factory(),
            'nama' => str_pad((string) ++static::$urutan, 3, '0', STR_PAD_LEFT),
        ];
    }
}
