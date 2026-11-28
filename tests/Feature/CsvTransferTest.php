<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Models\Trip;
use App\Models\TripItem;
use App\Models\Unit;
use App\Services\CsvTransfer;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function seedOneTrip(): void
{
    $category = Category::create(['name' => 'Sembako']);
    $product = Product::create(['name' => 'Beras', 'category_id' => $category->id, 'dimension' => 'weight']);
    $store = Store::create(['name' => 'Toko A', 'branch' => 'Pusat']);
    $trip = Trip::create(['store_id' => $store->id, 'shopped_at' => '2026-11-01', 'note' => 'tes']);

    $trip->items()->create([
        'product_id' => $product->id,
        'quantity' => 1,
        'size' => 5,
        'unit_id' => Unit::where('code', 'kg')->value('id'),
        'total_price' => 70000,
    ]);
}

function exportToFile(CsvTransfer $service): string
{
    ob_start();
    $service->export()->sendContent();
    $path = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($path, ob_get_clean());

    return $path;
}

beforeEach(function () {
    $this->seed(UnitSeeder::class);
});

test('ekspor lalu impor mengembalikan data yang sama', function () {
    seedOneTrip();
    $service = new CsvTransfer;
    $path = exportToFile($service);

    Trip::query()->delete();
    expect(TripItem::count())->toBe(0);

    $parsed = $service->parse($path);
    expect($parsed['errors'])->toBeEmpty()
        ->and($parsed['stats']['trips'])->toBe(1);

    $service->import($parsed['groups']);

    expect(Trip::count())->toBe(1)
        ->and(Store::count())->toBe(1)
        ->and(TripItem::first()->unit_price)->toEqual(14000.0);
});

test('impor ulang file yang sama tidak menggandakan data', function () {
    seedOneTrip();
    $service = new CsvTransfer;
    $path = exportToFile($service);

    $parsed = $service->parse($path);
    expect($parsed['stats']['duplicates'])->toBe(1);

    $result = $service->import($parsed['groups']);

    expect($result['trips'])->toBe(0)
        ->and($result['skipped'])->toBe(1)
        ->and(Trip::count())->toBe(1);
});

test('baris bermasalah dilaporkan dengan nomor barisnya', function () {
    $path = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($path, "tanggal;toko;kategori;produk;jumlah;ukuran;satuan;total_harga\n2026-11-01;Toko A;Sembako;Beras;1;5;xyz;70000\n");

    $parsed = (new CsvTransfer)->parse($path);

    expect($parsed['errors'])->not->toBeEmpty()
        ->and($parsed['errors'][0])->toContain('Baris 2');
});