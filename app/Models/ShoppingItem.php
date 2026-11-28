<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShoppingItem extends Model
{
    protected $fillable = [
            
        'product_id',
        'quantity',
        'is_checked'
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'is_checked' => 'boolean',
        ];
    }

    public function product(): BelongsTo {
        return $this->belongsTo(Product::class);
    }
}
