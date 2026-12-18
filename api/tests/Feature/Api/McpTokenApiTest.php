<?php

namespace Tests\Feature\Api;

use App\Enums\McpTokenAbility;
use App\Http\Controllers\Api\McpTokenController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('mcp')]
#[CoversClass(McpTokenController::class)]
class McpTokenApiTest extends TestCase
{
    use RefreshDatabase;

    public function testUserCanCreateListAndRevokeMcpKeys(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['*']);

        $create = $this->postJson('/api/mcp-tokens', ['name' => 'Cursor'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Cursor')
            ->assertJsonPath('meta.authorization_header', 'Authorization');

        $plain = $create->json('meta.token');
        $this->assertIsString($plain);
        $this->assertNotSame('', $plain);
        $this->assertStringContainsString('/mcp/poruko', (string) $create->json('meta.mcp_url'));
        $this->assertStringStartsWith('Bearer ' . $plain, (string) $create->json('meta.client_config.headers.Authorization'));
        $this->assertSame(
            'Bearer ' . $plain,
            $create->json('meta.client_config.cursor.mcpServers.poruko.headers.Authorization'),
        );
        $this->assertSame(
            'http',
            $create->json('meta.client_config.claude.mcpServers.poruko.type'),
        );
        $this->assertArrayNotHasKey('signed_url', (array) $create->json('meta'));
        $this->assertNotNull($create->json('data.expires_at'));

        $tokenId = $create->json('data.id');

        $this->getJson('/api/mcp-tokens')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $tokenId)
            ->assertJsonMissingPath('data.0.token')
            ->assertJsonMissingPath('meta.token');

        $this->deleteJson("/api/mcp-tokens/{$tokenId}")
            ->assertOk()
            ->assertJsonPath('message', 'MCP key revoked.');

        $this->getJson('/api/mcp-tokens')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function testSessionTokensAreNotListedAsMcpKeys(): void
    {
        $user = User::factory()->create();
        $user->createToken('api-token', ['*']);
        $user->createToken('Cursor', [McpTokenAbility::Mcp->value]);
        Sanctum::actingAs($user, ['*']);

        $this->getJson('/api/mcp-tokens')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Cursor');
    }

    public function testUserCannotRevokeAnotherUsersMcpKey(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $token = $owner->createToken('Cursor', [McpTokenAbility::Mcp->value])->accessToken;
        Sanctum::actingAs($stranger, ['*']);

        $this->deleteJson("/api/mcp-tokens/{$token->id}")
            ->assertNotFound();
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $token->id]);
    }

    public function testNameIsRequired(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        $this->postJson('/api/mcp-tokens', ['name' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }

    public function testKeysExpireAfterNinetyDaysByDefault(): void
    {
        $this->freezeSecond();
        Sanctum::actingAs(User::factory()->create(), ['*']);

        $this->postJson('/api/mcp-tokens', ['name' => 'Cursor'])
            ->assertCreated()
            ->assertJsonPath('data.expires_at', now()->addDays(90)->toISOString());
    }

    public function testExpiryCanBeShortenedButNotRemovedOrExtendedPastAYear(): void
    {
        $this->freezeSecond();
        Sanctum::actingAs(User::factory()->create(), ['*']);

        $this->postJson('/api/mcp-tokens', ['name' => 'Short', 'expires_in_days' => 7])
            ->assertCreated()
            ->assertJsonPath('data.expires_at', now()->addDays(7)->toISOString());

        $this->postJson('/api/mcp-tokens', ['name' => 'Too long', 'expires_in_days' => 366])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['expires_in_days']);
    }

    public function testActiveKeyCountIsCapped(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['*']);

        for ($i = 0; $i < 10; $i++) {
            $user->createToken("Key {$i}", [McpTokenAbility::Mcp->value], now()->addDay());
        }

        $this->postJson('/api/mcp-tokens', ['name' => 'One too many'])
            ->assertUnprocessable();
    }

    public function testSignedUrlEndpointIsGone(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('Inspector', [McpTokenAbility::Mcp->value])->accessToken;
        Sanctum::actingAs($user, ['*']);

        $this->postJson("/api/mcp-tokens/{$token->id}/signed-url")
            ->assertNotFound();
    }

    public function testMcpKeyCannotManageMcpKeys(): void
    {
        $user = User::factory()->create();
        $plain = $user->createToken('Cursor', [McpTokenAbility::Mcp->value])->plainTextToken;

        $this->withToken($plain)
            ->postJson('/api/mcp-tokens', ['name' => 'Escalated'])
            ->assertForbidden();
    }

    public function testMcpKeyCannotCallRestApi(): void
    {
        $user = User::factory()->create();
        $plain = $user->createToken('Cursor', [McpTokenAbility::Mcp->value])->plainTextToken;

        $this->withToken($plain)
            ->getJson('/api/ledgers')
            ->assertForbidden();
    }
}
