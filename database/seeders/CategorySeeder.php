<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            // Pengeluaran
            ['name' => 'Makan & Minum', 'type' => 'expense', 'icon' => 'utensils', 'color' => '#f97316'],
            ['name' => 'Transportasi', 'type' => 'expense', 'icon' => 'car', 'color' => '#3b82f6'],
            ['name' => 'Belanja', 'type' => 'expense', 'icon' => 'shopping-bag', 'color' => '#ec4899'],
            ['name' => 'Tagihan & Utilitas', 'type' => 'expense', 'icon' => 'receipt', 'color' => '#ef4444'],
            ['name' => 'Hiburan', 'type' => 'expense', 'icon' => 'gamepad-2', 'color' => '#8b5cf6'],
            ['name' => 'Kesehatan', 'type' => 'expense', 'icon' => 'heart-pulse', 'color' => '#14b8a6'],
            ['name' => 'Lainnya', 'type' => 'expense', 'icon' => 'circle-ellipsis', 'color' => '#64748b'],

            // Pemasukan
            ['name' => 'Gaji', 'type' => 'income', 'icon' => 'banknote', 'color' => '#10b981'],
            ['name' => 'Bonus & Komisi', 'type' => 'income', 'icon' => 'gift', 'color' => '#22c55e'],
            ['name' => 'Usaha & Sampingan', 'type' => 'income', 'icon' => 'briefcase', 'color' => '#06b6d4'],
            ['name' => 'Lainnya', 'type' => 'income', 'icon' => 'circle-ellipsis', 'color' => '#64748b'],
        ];

        foreach ($categories as $item) {
            Category::updateOrCreate(
                ['user_id' => null, 'name' => $item['name'], 'type' => $item['type']],
                ['icon' => $item['icon'], 'color' => $item['color']]
            );
        }
    }
}
