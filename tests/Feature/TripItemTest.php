<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Models\Trip;
use App\Models\Unit;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeTrip(): Trip
{
    return Trip::create([
        'store_id' => Store::create(['name' => 'Toko Uji'])->id,
        'shopped_at' => now(),
    ]);
}

function makeProduct(string $dimension = 'weight'): Product
{
    $category = Category::firstOrCreate(['name' => 'Uji']);

    return Product::create([
        'name' => 'Beras',
        'category_id' => $category->id,
        'dimension' => $dimension,
    ]);
}

beforeEach(function () {
    $this->seed(UnitSeeder::class);
});

test('harga per satuan dihitung otomatis saat item disimpan', function () {
    $item = makeTrip()->items()->create([
        'product_id' => makeProduct()->id,
        'quantity' => 1,
        'size' => 5,
        'unit_id' => Unit::where('code', 'kg')->value('id'),
        'total_price' => 70000,
    ]);

    expect($item->fresh()->unit_price)->toEqual(14000.0);
});

test('satuan beda dimensi ditolak', function () {
    makeTrip()->items()->create([
        'product_id' => makeProduct()->id,
        'quantity' => 1,
        'size' => 1,
        'unit_id' => Unit::where('code', 'l')->value('id'),
        'total_price' => 10000,
    ]);
})->throws(InvalidArgumentException::class);