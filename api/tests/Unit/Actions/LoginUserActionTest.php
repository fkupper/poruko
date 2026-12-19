<?php

namespace Tests\Unit\Actions;

use App\Models\User;
use App\Modules\Auth\Actions\LoginUserAction;
use App\Modules\Auth\Data\LoginUserData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('auth')]
#[CoversClass(LoginUserAction::class)]
class LoginUserActionTest extends TestCase
{
    use RefreshDatabase;

    public function testReturnsUserWhenCredentialsAreValid(): void
    {
        $user = User::factory()->create([
            'email' => 'alice@example.com',
            'password' => 'password123',
        ]);

        $action = app(LoginUserAction::class);
        $result = $action->execute(LoginUserData::fromArray([
            'email' => 'alice@example.com',
            'password' => 'password123',
        ]));

        $this->assertNotNull($result);
        $this->assertSame($user->id, $result['user']->id);
        $this->assertFalse($result['two_factor']);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function testReturnsNullWhenPasswordIsWrong(): void
    {
        User::factory()->create([
            'email' => 'alice@example.com',
            'password' => 'password123',
        ]);

        $action = app(LoginUserAction::class);
        $result = $action->execute(LoginUserData::fromArray([
            'email' => 'alice@example.com',
            'password' => 'wrongpassword',
        ]));

        $this->assertNull($result);
    }

    public function testReturnsNullWhenEmailDoesNotExist(): void
    {
        $action = app(LoginUserAction::class);
        $result = $action->execute(LoginUserData::fromArray([
            'email' => 'nonexistent@example.com',
            'password' => 'anypassword',
        ]));

        $this->assertNull($result);
    }
}
