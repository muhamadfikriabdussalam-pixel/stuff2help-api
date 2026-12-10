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
        $this->call([
            KategoriBarangSeeder::class,
        ]);

        User::firstOrCreate(
            ['email' => 'admin@stuff2help.local'],
            [
                'nama' => 'Admin Stuff2Help',
                'username' => 'admin_s2h',
                'password' => 'password123',
                'role' => 'Admin',
                'no_hp' => '081234567890',
                'alamat' => 'Kantor Pusat Stuff2Help',
                'kota' => 'Jakarta',
                'is_verified' => true,
                'poin' => 0,
                'rating' => 0.00,
            ]
        );
    }
}
