<?php

namespace App\Modules\Auth\Actions;

use App\Models\User;
use App\Modules\Auth\Data\RegisterUserData;

final readonly class RegisterUserAction
{
    public function execute(RegisterUserData $data): User
    {
        if (config('auth.lock_registration_after_first_user') && User::count() > 0) {
            abort(403, 'Public registration is currently disabled on this instance.');
        }

        return User::query()->create([
            'name' => $data->name,
            'email' => $data->email,
            'password' => $data->password,
        ]);
    }
}
