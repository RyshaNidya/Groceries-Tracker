<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Trip extends Model
{
    protected $fillable = ['store_id', 'shopped_at', 'note', 'receipt_path'];

    protected function casts(): array
    {
        return ['shopped_at' => 'date'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(TripItem::class);
    }

    /** Total dihitung dari item, tidak disimpan, supaya tidak pernah tidak sinkron */
    public function getTotalAttribute(): int
    {
        return (int) $this->items->sum('total_price');
    }
}