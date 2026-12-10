<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class CreatorSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        User::firstOrCreate(
            ['email' => 'creator@flipplay.com'],
            [
                'name' => 'Creator FlipPlay',
                'password' => Hash::make('password123'),
                'role' => 'creator',
            ]
        );

        User::firstOrCreate(
            ['email' => 'user@flipplay.com'],
            [
                'name' => 'User FlipPlay',
                'password' => Hash::make('password123'),
                'role' => 'user',
            ]
        );
    }
}
