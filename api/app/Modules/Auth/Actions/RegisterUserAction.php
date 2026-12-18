<?php

namespace App\Modules\Auth\Actions;

use App\Models\User;

final readonly class RegisterUserAction
{
    /**
     * @param array{name:string, email:string, password:string} $data
     */
    public function execute(array $data): User
    {
        if (config('auth.lock_registration_after_first_user') && User::count() > 0) {
            abort(403, 'Public registration is currently disabled on this instance.');
        }

        return User::query()->create($data);
    }
}
