<?php

namespace App\Models\Core;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Demo model backing the sh-tailwind skill examples (tables / forms / actions).
 */
#[Fillable(['name', 'price', 'active'])]
class Widget extends Model
{
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'active' => 'boolean',
        ];
    }
}
