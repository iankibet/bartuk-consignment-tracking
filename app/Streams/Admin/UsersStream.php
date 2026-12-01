<?php

namespace App\Streams\Admin;

use App\Models\User;
use App\Services\Notifier;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Staff and client logins. There is no self-registration: admins create
 * every account here (administrators are added under Admins).
 * A client login must belong to a client; staff logins never do.
 */
#[Permission('users')]
class UsersStream extends Stream
{
    #[Permission('users.list')]
    public function list(): Response
    {
        return User::query()
            ->leftJoin('clients', 'clients.id', '=', 'users.client_id')
            ->select([
                'users.id',
                'users.name',
                'users.email',
                'users.phone',
                'users.role',
                'users.client_id',
                'users.created_at',
                'clients.name as client',
            ])
            ->tableResponse(['users.name', 'users.email', 'users.phone', 'users.role', 'clients.name']);
    }

    /** @return array{status: string, user: User} */
    #[Permission('users.create')]
    public function create(): array
    {
        $data = $this->validated(new User, passwordRequired: true);
        $user = User::query()->create($data);

        ShRepository::storeLog('user_created', "Created {$user->role} login {$user->name}", $user);
        Notifier::send('welcome', $user, ['name' => $user->name]);

        return ['status' => 'success', 'user' => $user->fresh()];
    }

    /** @return array{status: string, user: User} */
    #[Permission('users.update')]
    public function update(?int $id = null): array
    {
        $id ??= request()->integer('id');
        $user = $this->findManaged($id);
        $data = $this->validated($user, passwordRequired: false);

        $user->update($data);
        ShRepository::storeLog('user_updated', "Updated {$user->role} login {$user->name}", $user);

        return ['status' => 'success', 'user' => $user->fresh()];
    }

    /** @return array{status: string, message: string} */
    #[Permission('users.reset_password')]
    public function resetPassword(?int $id = null): array
    {
        $id ??= request()->integer('id');
        $user = $this->findManaged($id);
        $data = Validator::validate(request()->all(), [
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user->update(['password' => $data['password']]);
        ShRepository::storeLog('user_password_reset', "Reset the password for {$user->name}", $user);

        return ['status' => 'success', 'message' => 'Password updated.'];
    }

    /** Only staff and client logins are managed here; admins are not. */
    private function findManaged(int $id): User
    {
        return User::query()->whereIn('role', User::MANAGED_ROLES)->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function validated(User $user, bool $passwordRequired): array
    {
        $data = Validator::validate(request()->all(), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30', Rule::unique('users', 'phone')->ignore($user->id)],
            'role' => ['required', Rule::in(User::MANAGED_ROLES)],
            'client_id' => [
                Rule::requiredIf(request()->input('role') === User::ROLE_CLIENT),
                'nullable', 'integer', Rule::exists('clients', 'id'),
            ],
            'password' => [$passwordRequired ? 'required' : 'nullable', 'string', 'min:8'],
        ], [
            'client_id.required' => 'Choose the client this login belongs to.',
        ]);

        // Staff are not tied to a client.
        if ($data['role'] === User::ROLE_STAFF) {
            $data['client_id'] = null;
        }
        if (empty($data['password'])) {
            unset($data['password']);
        }

        return $data;
    }
}
