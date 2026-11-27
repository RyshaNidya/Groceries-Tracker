<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $names = [
            'Sayur & Buah', 'Daging & Ikan', 'Telur & Susu', 'Beras & Sembako',
            'Bumbu & Minyak', 'Snack & Minuman', 'Rumah Tangga', 'Perawatan Diri', 'Lainnya',
        ];

        foreach ($names as $name) {
            Category::firstOrCreate(['name' => $name]);
        }
    }
}
