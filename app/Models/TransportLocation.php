<?php

namespace App\Models;

use App\Enums\TransportLocationType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'type', 'roles', 'address', 'is_active'])]
class TransportLocation extends Model
{
    protected $hidden = ['client_id'];

    protected static function booted(): void
    {
        static::saving(function (TransportLocation $location): void {
            $roles = $location->roles ?? [$location->type->value];
            $location->roles = $roles;
            if (! in_array($location->type?->value, $roles, true)) {
                $location->type = $roles[0];
            }
        });
    }

    public function scopeWithRoles(Builder $query, TransportLocationType ...$roles): void
    {
        $query->where(function (Builder $query) use ($roles): void {
            foreach ($roles as $role) {
                $query->orWhereJsonContains('roles', $role->value);
            }
        });
    }

    public function scopeClearancePickups(Builder $query): void
    {
        $query->withRoles(...array_values(array_filter(
            TransportLocationType::cases(),
            fn (TransportLocationType $role) => $role->clearanceRoute() !== null,
        )));
    }

    public function hasRole(TransportLocationType $role): bool
    {
        return in_array($role->value, $this->roles ?? [], true);
    }

    protected function casts(): array
    {
        return ['type' => TransportLocationType::class, 'roles' => 'array', 'is_active' => 'boolean'];
    }
}
