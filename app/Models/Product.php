<?php

namespace App\Models;

use App\Enums\Dimension;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $fillable = ['name', 'category_id', 'dimension', 'default_unit_id'];

    protected function casts(): array
    {
        return ['dimension' => Dimension::class];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function defaultUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'default_unit_id');
    }

    public function tripItems(): HasMany
    {
        return $this->hasMany(TripItem::class);
    }
}