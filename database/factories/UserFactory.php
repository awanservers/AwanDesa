<?php

namespace Database\Factories;

use App\Models\User;
use App\Support\KatalogIzin;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'username' => fake()->unique()->userName(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function admin(): static
    {
        return $this->denganPeran('admin');
    }

    public function operator(): static
    {
        return $this->denganPeran('operator');
    }

    public function denganPeran(string $peran): static
    {
        return $this->afterCreating(function (User $user) use ($peran): void {
            $user->sinkronPeran($peran);
        });
    }

    /**
     * Operator dengan izin langsung tertentu.
     *
     * @param  list<string>  $izin
     */
    public function operatorDenganIzin(array $izin): static
    {
        return $this->operator()->afterCreating(function (User $user) use ($izin): void {
            $user->sinkronIzin($izin);
        });
    }

    /** Operator yang memegang semua izin katalog kecuali satu izin. */
    public function operatorTanpaIzin(string $izin): static
    {
        $semua = array_values(array_diff(KatalogIzin::semua(), [$izin]));

        return $this->operatorDenganIzin($semua);
    }
}
