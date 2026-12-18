<?php

namespace Tests\Feature\Api;

use App\Http\Controllers\Api\AuthController;
use App\Models\User;
use App\Modules\Auth\Services\WebSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('auth')]
#[Group('two-factor')]
#[CoversClass(AuthController::class)]
class TwoFactorAuthApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->fromWebApp();
    }

    public function testLoginWithTwoFactorDoesNotSignInYet(): void
    {
        $user = $this->seedUserWithTwoFactor();

        $this->passwordStep($user)
            ->assertOk()
            ->assertJsonPath('two_factor', true)
            ->assertJsonMissingPath('user')
            ->assertJsonMissingPath('token');

        $this->assertGuest('web');
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->getJson(route('ledgers.index'))->assertUnauthorized();
        $this->getJson(route('auth.me'))->assertUnauthorized();
    }

    public function testChallengeWithoutPasswordStepIsUnauthorized(): void
    {
        $this->postJson(route('auth.two-factor-challenge'), [
            'code' => '123456',
        ])->assertUnauthorized();
    }

    public function testInvalidCodeKeepsUserSignedOut(): void
    {
        $user = $this->seedUserWithTwoFactor();
        $this->mockVerify(false);

        $this->passwordStep($user)->assertOk();

        $this->postJson(route('auth.two-factor-challenge'), [
            'code' => '000000',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'The provided two factor authentication code was invalid.');

        $this->assertGuest('web');
    }

    public function testValidCodeSignsInWithSessionAndNoToken(): void
    {
        $user = $this->seedUserWithTwoFactor();
        $this->mockVerify(true);

        $this->passwordStep($user)->assertOk();

        $this->postJson(route('auth.two-factor-challenge'), [
            'code' => '123456',
        ])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonMissingPath('token');

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->getJson(route('ledgers.index'))->assertOk();
    }

    public function testPendingTwoFactorLoginExpires(): void
    {
        $user = $this->seedUserWithTwoFactor();
        $this->passwordStep($user)->assertOk();

        $this->travel(WebSessionService::PENDING_TWO_FACTOR_TTL + 1)->seconds();

        $this->postJson(route('auth.two-factor-challenge'), [
            'code' => '123456',
        ])->assertUnauthorized();
    }

    public function testValidRecoveryCodeWorksOnceAndReuseFails(): void
    {
        $recoveryCode = 'recovery-code-one';
        $user = $this->seedUserWithTwoFactor(recoveryCodes: [$recoveryCode, 'recovery-code-two']);

        $this->passwordStep($user)->assertOk();
        $this->postJson(route('auth.two-factor-challenge'), [
            'recovery_code' => $recoveryCode,
        ])->assertOk();

        $remaining = json_decode(decrypt($user->fresh()->two_factor_recovery_codes), true);
        $this->assertSame(['recovery-code-two'], $remaining);

        $this->postJson(route('auth.logout'))->assertOk();
        $this->passwordStep($user)->assertOk();

        $this->postJson(route('auth.two-factor-challenge'), [
            'recovery_code' => $recoveryCode,
        ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'The provided two factor authentication code was invalid.');
    }

    public function testChallengeWithEmptyBodyReturnsValidationErrors(): void
    {
        $user = $this->seedUserWithTwoFactor();
        $this->passwordStep($user)->assertOk();

        $this->postJson(route('auth.two-factor-challenge'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code', 'recovery_code']);
    }

    public function testEnforceTwoFactorBlocksProtectedRoutesButAllowsLogoutAndEnrollmentPaths(): void
    {
        Config::set('auth.enforce_2fa', true);

        $user = User::factory()->create([
            'password' => Hash::make('password123'),
            'two_factor_secret' => null,
        ]);

        $this->passwordStep($user)->assertOk();

        $this->getJson(route('ledgers.index'))
            ->assertForbidden()
            ->assertJsonPath('message', 'Two-factor authentication must be enabled.');

        $enableResponse = $this->postJson('/api/auth/user/two-factor-authentication');

        // Must not be blocked by EnforceTwoFactor (Fortify may still answer for its own reasons).
        $this->assertNotSame(
            'Two-factor authentication must be enabled.',
            $enableResponse->json('message'),
        );

        $this->postJson(route('auth.logout'))->assertOk();
    }

    private function passwordStep(User $user): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(route('auth.login'), [
            'email' => $user->email,
            'password' => 'password123',
        ]);
    }

    private function mockVerify(bool $valid): void
    {
        $this->mock(TwoFactorAuthenticationProvider::class, function ($mock) use ($valid): void {
            $mock->shouldReceive('verify')->andReturn($valid);
        });
    }

    /**
     * @param list<string> $recoveryCodes
     */
    private function seedUserWithTwoFactor(array $recoveryCodes = ['aaaa-bbbb', 'cccc-dddd']): User
    {
        return User::factory()->create([
            'password' => Hash::make('password123'),
            'two_factor_secret' => encrypt('test-secret'),
            'two_factor_recovery_codes' => encrypt(json_encode($recoveryCodes)),
            'two_factor_confirmed_at' => now(),
        ]);
    }
}
