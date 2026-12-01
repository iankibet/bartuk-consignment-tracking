<?php

namespace App\Streams\Auth;

use App\Models\User;
use App\Services\GoogleIdentity;
use App\Services\Recaptcha;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Validate;
use Iankibet\Streamline\Stream;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class GuestStream extends Stream
{
    public function __construct(
        private readonly GoogleIdentity $googleIdentity,
        private readonly Recaptcha $recaptcha,
    ) {}

    /** @return array{status: string, token: string, user: User} */
    #[Validate([
        'email' => ['required', 'email'],
        'password' => ['required', 'string'],
    ])]
    public function login(): array
    {
        $this->recaptcha->verify(request()->input('recaptcha_token'), 'login');
        $credentials = $this->only('email', 'password');

        $user = User::query()->where('email', $credentials['email'])->first();

        if (! $user || ! $user->password || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Invalid email or password.'],
            ]);
        }

        $response = $this->authenticatedResponse($user);
        ShRepository::storeLog('user_login', "{$user->name} logged in", $user);

        return $response;
    }

    /** @return array{status: string, token: string, user: User} */
    #[Validate([
        'credential' => ['required', 'string'],
    ])]
    public function google(): array
    {
        $identity = $this->googleIdentity->verify($this->only('credential'));

        $user = User::query()
            ->where('google_id', $identity['sub'])
            ->orWhere('email', $identity['email'])
            ->first();

        // Accounts are created by admins (Users screen); Google only signs in an
        // existing account, matched by Google id or by the verified email.
        if (! $user) {
            throw ValidationException::withMessages([
                'credential' => ['No account uses this Google email. Ask an administrator to add you.'],
            ]);
        }

        if ($user->google_id && $user->google_id !== $identity['sub']) {
            throw ValidationException::withMessages([
                'credential' => ['This email is linked to another Google account.'],
            ]);
        }

        $user->forceFill([
            'google_id' => $identity['sub'],
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        $response = $this->authenticatedResponse($user);
        ShRepository::storeLog('google_login', "{$user->name} signed in with Google", $user);

        return $response;
    }

    /** @return array{status: string, token: string, user: User, has_passkeys: bool} */
    private function authenticatedResponse(User $user): array
    {
        return [
            'status' => 'success',
            'token' => $user->createToken('vue')->plainTextToken,
            'user' => $user,
            'has_passkeys' => $user->hasPasskeysEnabled(),
        ];
    }

    protected function response($data, $status = 200)
    {
        abort(response($data, $status));
    }
}
