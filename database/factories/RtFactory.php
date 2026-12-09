<?php

namespace Database\Factories;

use App\Models\Rt;
use App\Models\Rw;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Rt>
 */
class RtFactory extends Factory
{
    /**
     * Urutan nama RT; sequence sendiri agar tidak berbagi pool unik
     * faker dengan factory lain dan tidak tabrakan dalam satu RW.
     */
    protected static int $urutan = 0;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'rw_id' => Rw::factory(),
            'nama' => str_pad((string) ++static::$urutan, 3, '0', STR_PAD_LEFT),
        ];
    }
}
