<?php

namespace App\Modules\Auth\Actions;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

final readonly class LoginUserAction
{
    /**
     * Checks the credentials. Signing in is up to the caller (see WebSessionService).
     *
     * @param array{email:string, password:string} $credentials
     * @return array{user: User, two_factor: bool}|null
     */
    public function execute(array $credentials): ?array
    {
        $user = User::query()->where('email', $credentials['email'])->first();

        if (!$user instanceof User || !Hash::check($credentials['password'], $user->password)) {
            return null;
        }

        return [
            'user' => $user,
            'two_factor' => (bool) $user->two_factor_secret,
        ];
    }
}
