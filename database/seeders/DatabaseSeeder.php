<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        User::updateOrCreate(
            ['username' => 'didin'],
            [
                'name' => 'Didin Zakaria',
                'email' => 'didinzakaria123',
                'password' => Hash::make('123'),
            ]
        );

        $this->call(CategorySeeder::class);
    }
}