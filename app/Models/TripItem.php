<?php

namespace App\Models;

use App\Services\UnitPriceCalculator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

class TripItem extends Model
{
    protected $fillable = [
        'trip_id', 'product_id', 'brand', 'quantity', 'size', 'unit_id',
        'total_price', 'is_promo', 'normal_price', 'note',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'size' => 'float',
            'base_quantity' => 'float',
            'unit_price' => 'float',
            'total_price' => 'integer',
            'normal_price' => 'integer',
            'is_promo' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Hitung otomatis tiap simpan, supaya tidak mungkin lupa di form mana pun
        static::saving(function (TripItem $item) {
            $item->loadMissing('product', 'unit');

            if ($item->product->dimension !== $item->unit->dimension) {
                throw new InvalidArgumentException(
                    "Satuan {$item->unit->code} tidak cocok dengan produk {$item->product->name}."
                );
            }

            $result = app(UnitPriceCalculator::class)->calculate(
                (float) $item->quantity,
                (float) $item->size,
                $item->unit,
                (int) $item->total_price,
            );

            $item->base_quantity = $result['base_quantity'];
            $item->unit_price = $result['unit_price'];
        });
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}