<?php

use App\Models\Product;
use App\Models\ShoppingItem;
use App\Models\Store;
use App\Models\Trip;
use App\Models\TripItem;
use App\Services\ShoppingPlanner;

function plannerStore(int $id, string $name): Store
{
    return (new Store)->forceFill(['id' => $id, 'name' => $name]);
}

function plannerPrice(int $productId, Store $store, float $unitPrice, string $date = '2026-11-01', int $id = 1): TripItem
{
    $trip = (new Trip)
        ->forceFill(['store_id' => $store->id, 'shopped_at' => $date])
        ->setRelation('store', $store);

    return (new TripItem)
        ->forceFill(['id' => $id, 'product_id' => $productId, 'unit_price' => $unitPrice])
        ->setRelation('trip', $trip);
}

function plannerListItem(int $id, int $productId, float $qty): ShoppingItem
{
    $product = (new Product)->forceFill(['id' => $productId, 'name' => "Produk $productId"]);

    return (new ShoppingItem)
        ->forceFill(['id' => $id, 'product_id' => $productId, 'quantity' => $qty])
        ->setRelation('product', $product);
}

test('tiap item dipilihkan toko termurah dan total dihitung', function () {
    $a = plannerStore(1, 'Toko A');
    $b = plannerStore(2, 'Toko B');

    $r = (new ShoppingPlanner)->plan(
        collect([plannerListItem(1, 1, 2), plannerListItem(2, 2, 1)]),
        collect([
            plannerPrice(1, $a, 14000, id: 1),
            plannerPrice(1, $b, 16000, id: 2),
            plannerPrice(2, $b, 15000, id: 3),
        ]),
    );

    expect($r['by_store'])->toHaveCount(2)
        ->and($r['by_store']->first()['store']->name)->toBe('Toko A')
        ->and($r['by_store']->first()['subtotal'])->toBe(28000)
        ->and($r['total'])->toBe(43000)
        ->and($r['unpriced'])->toHaveCount(0);
});

test('memakai harga terakhir, bukan harga lama yang murah', function () {
    $a = plannerStore(1, 'Toko A');
    $b = plannerStore(2, 'Toko B');

    $r = (new ShoppingPlanner)->plan(
        collect([plannerListItem(1, 1, 1)]),
        collect([
            plannerPrice(1, $a, 10000, '2026-06-01', 1),
            plannerPrice(1, $a, 14000, '2026-11-01', 2),
            plannerPrice(1, $b, 12000, '2026-10-01', 3),
        ]),
    );

    expect($r['by_store']->first()['store']->name)->toBe('Toko B')
        ->and($r['total'])->toBe(12000);
});

test('pembatasan toko mengabaikan toko lain', function () {
    $a = plannerStore(1, 'Toko A');
    $b = plannerStore(2, 'Toko B');

    $r = (new ShoppingPlanner)->plan(
        collect([plannerListItem(1, 1, 2)]),
        collect([
            plannerPrice(1, $a, 14000, id: 1),
            plannerPrice(1, $b, 16000, id: 2),
        ]),
        [2],
    );

    expect($r['by_store']->first()['store']->name)->toBe('Toko B')
        ->and($r['total'])->toBe(32000);
});

test('produk tanpa data harga masuk daftar terpisah', function () {
    $r = (new ShoppingPlanner)->plan(
        collect([plannerListItem(1, 9, 1)]),
        collect(),
    );

    expect($r['unpriced'])->toHaveCount(1)
        ->and($r['by_store'])->toHaveCount(0)
        ->and($r['total'])->toBe(0);
});