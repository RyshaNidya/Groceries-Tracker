<?php

use App\Enums\Dimension;
use App\Models\Unit;
use App\Services\UnitPriceCalculator;

function unit(string $code, Dimension $dim, float $factor): Unit
{
    return new Unit(['code' => $code, 'dimension' => $dim, 'factor' => $factor]);
}

test('beras 5 kg Rp70.000 = Rp14.000 per kg', function () {
    $r = (new UnitPriceCalculator)->calculate(1, 5, unit('kg', Dimension::Weight, 1000), 70000);
    expect($r['unit_price'])->toEqual(14000);
});

test('2 botol x 2 liter Rp80.000 = Rp20.000 per liter', function () {
    $r = (new UnitPriceCalculator)->calculate(2, 2, unit('l', Dimension::Volume, 1000), 80000);
    expect($r['unit_price'])->toEqual(20000);
});

test('500 ml Rp10.000 = Rp20.000 per liter', function () {
    $r = (new UnitPriceCalculator)->calculate(1, 500, unit('ml', Dimension::Volume, 1), 10000);
    expect($r['unit_price'])->toEqual(20000);
});

test('1 lusin Rp36.000 = Rp3.000 per pcs', function () {
    $r = (new UnitPriceCalculator)->calculate(1, 1, unit('lusin', Dimension::Count, 12), 36000);
    expect($r['unit_price'])->toEqual(3000);
});

test('ukuran nol ditolak', function () {
    (new UnitPriceCalculator)->calculate(1, 0, unit('kg', Dimension::Weight, 1000), 10000);
})->throws(InvalidArgumentException::class);