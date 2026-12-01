<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Core\Department;
use Database\Factories\UserFactory;
use Iankibet\Shbackend\App\Repositories\RoleRepository;
use Iankibet\Shbackend\App\Traits\HasShPermission;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'phone', 'role', 'department_id', 'client_id', 'password', 'google_id', 'email_verified_at'])]
#[Hidden(['password', 'remember_token', 'google_id'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasShPermission, Notifiable, PasskeyAuthenticatable;

    /**
     * Roles. admin / super_admin get permissions from their department; staff
     * and client from the `roles` lists in the permission-module files.
     */
    public const ADMIN_ROLES = ['admin', 'super_admin'];

    public const ROLE_STAFF = 'staff';

    public const ROLE_CLIENT = 'client';

    /** Roles an admin can give from the Users screen (admins are added under Admins). */
    public const MANAGED_ROLES = [self::ROLE_STAFF, self::ROLE_CLIENT];

    public function isAdmin(): bool
    {
        return in_array($this->role, self::ADMIN_ROLES, true);
    }

    public function isStaff(): bool
    {
        return $this->role === self::ROLE_STAFF;
    }

    public function isClient(): bool
    {
        return $this->role === self::ROLE_CLIENT;
    }

    /** Admins and agent staff: the back office. */
    public function isBackOffice(): bool
    {
        return $this->isAdmin() || $this->isStaff();
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function withResolvedPermissions(): static
    {
        $permissions = RoleRepository::isDepartmentScopedUser($this)
            ? RoleRepository::getDepartmentPermissions($this->department_id)
            : RoleRepository::getRolePermissions($this->role);

        $this->setAttribute('permissions', array_values(array_unique($permissions)));

        return $this;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
