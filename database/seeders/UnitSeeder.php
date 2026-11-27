<?php

namespace Database\Seeders;

use App\Models\Unit;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class UnitSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $units = [
            ['kg',    'Kilogram',            'weight', 1000],
            ['g',     'Gram',                'weight', 1],
            ['l',     'Liter',               'volume', 1000],
            ['ml',    'Mililiter',           'volume', 1],
            ['pcs',   'Pcs / butir / buah',  'count',  1],
            ['ikat',  'Ikat',                'count',  1],
            ['lusin', 'Lusin',               'count',  12],
        ];

        foreach ($units as [$code, $name, $dimension, $factor]) {
            Unit::updateOrCreate(
                ['code' => $code],
                ['name' => $name, 'dimension' => $dimension, 'factor' => $factor],
            );
        }
    }
}
