<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminSeeder extends Seeder
{
    /**
     * Seed khusus akun Admin RT 04 tanpa menghapus data lain.
     */
    public function run(): void
    {
        User::updateOrCreate(
            ['username' => 'adminrt'],
            [
                'password' => Hash::make('admin123'),
                'no_telp'  => '081234567890',
                'role'     => 'admin',
            ]
        );
    }
}
