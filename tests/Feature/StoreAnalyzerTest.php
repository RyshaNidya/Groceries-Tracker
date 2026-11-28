<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Models\Trip;
use App\Models\TripItem;
use App\Services\StoreAnalyzer;

function analyzerStore(int $id, string $name): Store
{
    return (new Store)->forceFill(['id' => $id, 'name' => $name]);
}

function analyzerProduct(int $id, string $name): Product
{
    $category = (new Category)->forceFill(['id' => 1, 'name' => 'Sembako']);

    return (new Product)
        ->forceFill(['id' => $id, 'name' => $name, 'category_id' => 1, 'dimension' => 'weight'])
        ->setRelation('category', $category);
}

function analyzerItem(Product $product, Store $store, int $total, float $baseQty, float $unitPrice): TripItem
{
    $trip = (new Trip)
        ->forceFill(['store_id' => $store->id, 'shopped_at' => '2026-11-01'])
        ->setRelation('store', $store);

    return (new TripItem)
        ->forceFill([
            'product_id' => $product->id,
            'total_price' => $total,
            'base_quantity' => $baseQty,
            'unit_price' => $unitPrice,
        ])
        ->setRelation('trip', $trip)
        ->setRelation('product', $product);
}

test('toko termurah, selisih, dan estimasi hemat dihitung benar', function () {
    $beras = analyzerProduct(1, 'Beras');
    $a = analyzerStore(1, 'Toko A');
    $b = analyzerStore(2, 'Toko B');

    // A: 5 kg Rp70.000 (14.000/kg). B: 5 kg Rp80.000 (16.000/kg)
    $r = (new StoreAnalyzer)->analyze(collect([
        analyzerItem($beras, $a, 70000, 5000, 14000),
        analyzerItem($beras, $b, 80000, 5000, 16000),
    ]));

    $stores = $r['categories']->first()['stores'];

    expect($stores->first()['store']->name)->toBe('Toko A')
        ->and($stores->first()['score'])->toEqualWithDelta(1.0, 0.0001)
        ->and($stores->last()['premium_pct'])->toEqualWithDelta(14.2857, 0.01)
        ->and($r['savings'])->toEqualWithDelta(10000, 0.01)
        ->and($r['products'])->toBe(1);
});

test('produk yang hanya dibeli di satu toko diabaikan', function () {
    $gula = analyzerProduct(2, 'Gula');

    $r = (new StoreAnalyzer)->analyze(collect([
        analyzerItem($gula, analyzerStore(1, 'Toko A'), 15000, 1000, 15000),
    ]));

    expect($r['products'])->toBe(0)
        ->and($r['categories'])->toHaveCount(0)
        ->and($r['savings'])->toEqual(0.0);
});