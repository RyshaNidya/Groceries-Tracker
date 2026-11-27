<?php

namespace App\Services;

use App\Models\Unit;
use InvalidArgumentException;

class UnitPriceCalculator
{
    /** @return array{base_quantity: float, unit_price: float} */
    public function calculate(float $quantity, float $size, Unit $unit, int $totalPrice): array
    {
        $baseQuantity = $quantity * $size * $unit->factor;

        if ($baseQuantity <= 0) {
            throw new InvalidArgumentException('Jumlah dan ukuran harus lebih dari 0.');
        }

        $unitPrice = $totalPrice / $baseQuantity * $unit->dimension->standardMultiplier();

        return [
            'base_quantity' => round($baseQuantity, 3),
            'unit_price' => round($unitPrice, 2),
        ];
    }
}