<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['registration', 'transporter', 'is_active'])]
class Truck extends Model
{
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
