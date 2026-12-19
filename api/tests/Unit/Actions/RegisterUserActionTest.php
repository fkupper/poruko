<?php

namespace Tests\Unit\Actions;

use App\Models\User;
use App\Modules\Auth\Actions\RegisterUserAction;
use App\Modules\Auth\Data\RegisterUserData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('auth')]
#[CoversClass(RegisterUserAction::class)]
class RegisterUserActionTest extends TestCase
{
    use RefreshDatabase;

    public function testCreatesUser(): void
    {
        $action = app(RegisterUserAction::class);
        $result = $action->execute(RegisterUserData::fromArray([
            'name' => 'Alice',
            'email' => 'alice@example.com',
            'password' => 'password123',
        ]));

        $this->assertInstanceOf(User::class, $result);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertSame('Alice', $result->name);
        $this->assertSame('alice@example.com', $result->email);

        $this->assertDatabaseHas('users', [
            'email' => 'alice@example.com',
        ]);

        $this->assertTrue(
            \Illuminate\Support\Facades\Hash::check('password123', $result->password),
            'Password should be hashed',
        );
    }
}
