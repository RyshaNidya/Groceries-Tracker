<?php

namespace App\Models;

use App\Enums\Dimension;
use Illuminate\Database\Eloquent\Model;

class Unit extends Model
{
    protected $fillable = ['code', 'name', 'dimension', 'factor'];

    protected function casts(): array
    {
        return [
            'dimension' => Dimension::class,
            'factor' => 'float',
        ];
    }
}