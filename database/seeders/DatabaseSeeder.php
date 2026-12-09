<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(PeranIzinSeeder::class);
        $this->call(KategoriReferensiSeeder::class);

        // Akun admin pertama hanya dibuat bila sandinya diberikan lewat
        // environment, agar tidak ada sandi bawaan yang dikenal publik.
        // Pemasangan di hosting mengisi AWANDESA_ADMIN_PASSWORD.
        $password = env('AWANDESA_ADMIN_PASSWORD');
        if (is_string($password) && $password !== '') {
            $admin = User::updateOrCreate(
                ['username' => strtolower(trim((string) env('AWANDESA_ADMIN_USERNAME', 'admin')))],
                [
                    'name' => env('AWANDESA_ADMIN_NAME', 'Admin Desa'),
                    'password' => $password,
                    'aktif' => true,
                ],
            );
            $admin->sinkronPeran('admin');
        }
    }
}
