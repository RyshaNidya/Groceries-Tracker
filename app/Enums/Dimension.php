<?php

namespace App\Enums;

enum Dimension: string
{
    case Weight = 'weight';
    case Volume = 'volume';
    case Count = 'count';

    /** Pengali dari satuan dasar (g, ml, pcs) ke satuan standar (kg, liter, pcs) */
    public function standardMultiplier(): int
    {
        return match ($this) {
            self::Weight, self::Volume => 1000,
            self::Count => 1,
        };
    }

    public function standardLabel(): string
    {
        return match ($this) {
            self::Weight => 'kg',
            self::Volume => 'liter',
            self::Count => 'pcs',
        };
    }
}