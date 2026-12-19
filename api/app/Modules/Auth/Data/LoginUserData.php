<?php

namespace App\Modules\Auth\Data;

use SensitiveParameter;

final readonly class LoginUserData
{
    public function __construct(
        public string $email,
        #[SensitiveParameter]
        public string $password,
    ) {}

    /**
     * @param array{email:string, password:string} $validated
     */
    public static function fromArray(array $validated): self
    {
        return new self(
            email: $validated['email'],
            password: $validated['password'],
        );
    }
}
