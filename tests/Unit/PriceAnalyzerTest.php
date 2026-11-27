<?php

use App\Services\PriceAnalyzer;

test('status harga', function (float $last, float $min, float $avg, int $count, ?string $expected) {
    expect((new PriceAnalyzer)->status($last, $min, $avg, $count))->toBe($expected);
})->with([
    'data kurang dari 3' => [10000, 9000, 10000, 2, null],
    'terendah' => [9000, 9000, 10000, 5, 'lowest'],
    'murah' => [9400, 9000, 10000, 5, 'good'],
    'normal' => [10000, 9000, 10000, 5, 'normal'],
    'mahal' => [11500, 9000, 10000, 5, 'high'],
]);