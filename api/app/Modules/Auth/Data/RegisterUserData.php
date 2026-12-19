<?php

namespace App\Modules\Auth\Data;

use SensitiveParameter;

final readonly class RegisterUserData
{
    public function __construct(
        public string $name,
        public string $email,
        #[SensitiveParameter]
        public string $password,
    ) {}

    /**
     * @param array{name:string, email:string, password:string} $validated
     */
    public static function fromArray(array $validated): self
    {
        return new self(
            name: $validated['name'],
            email: $validated['email'],
            password: $validated['password'],
        );
    }
}
