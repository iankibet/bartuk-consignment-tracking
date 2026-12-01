<?php

namespace App\Models;

use App\Models\Concerns\VisibleToClient;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An importer the clearing agent clears consignments for.
 */
#[Fillable(['name', 'kra_pin', 'contact_name', 'phone', 'email', 'address', 'report_emails', 'is_active'])]
class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use HasFactory, VisibleToClient;

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function clientKeyColumn(): string
    {
        return 'id';
    }

    protected function casts(): array
    {
        return [
            'report_emails' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
