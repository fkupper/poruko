<?php

namespace Tests\Feature\Mcp;

use App\Enums\McpTokenAbility;
use App\Http\Middleware\AuthenticateMcp;
use App\Models\McpActionLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use stdClass;
use Tests\Concerns\CreatesMcpLedger;
use Tests\TestCase;

#[Group('mcp')]
#[CoversClass(AuthenticateMcp::class)]
class McpHttpAuthTest extends TestCase
{
    use CreatesMcpLedger;
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function initializePayload(): array
    {
        return [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => [
                'protocolVersion' => '2025-03-26',
                'capabilities' => [],
                'clientInfo' => [
                    'name' => 'phpunit',
                    'version' => '1.0.0',
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function rpc(string $method, array $params = []): array
    {
        return [
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => $method,
            'params' => $params === [] ? new stdClass() : $params,
        ];
    }

    public function testMcpKeyCanInitializeTheServer(): void
    {
        [, $user] = $this->createMcpLedger();
        $plain = $user->createToken('Cursor', [McpTokenAbility::Mcp->value], now()->addDay())->plainTextToken;

        $this->withToken($plain)
            ->postJson('/mcp/poruko', $this->initializePayload())
            ->assertOk()
            ->assertJsonPath('result.serverInfo.name', 'Poruko Ledger');
    }

    /**
     * @return array<string, array{0: list<string>}>
     */
    public static function nonMcpAbilities(): array
    {
        return [
            'login token' => [['*']],
            'login token that also lists mcp' => [['*', 'mcp']],
            'mcp plus another ability' => [['mcp', 'issue-2fa']],
            '2fa challenge token' => [['issue-2fa']],
        ];
    }

    /**
     * @param list<string> $abilities
     */
    #[DataProvider('nonMcpAbilities')]
    public function testOnlyDedicatedMcpKeysAreAccepted(array $abilities): void
    {
        [, $user] = $this->createMcpLedger();
        $plain = $user->createToken('not-an-mcp-key', $abilities)->plainTextToken;

        $this->withToken($plain)
            ->postJson('/mcp/poruko', $this->initializePayload())
            ->assertForbidden();
    }

    public function testExpiredMcpKeyIsRejected(): void
    {
        [, $user] = $this->createMcpLedger();
        $plain = $user->createToken('Cursor', [McpTokenAbility::Mcp->value], now()->subMinute())->plainTextToken;

        $this->withToken($plain)
            ->postJson('/mcp/poruko', $this->initializePayload())
            ->assertUnauthorized();
    }

    public function testRevokedMcpKeyIsRejected(): void
    {
        [, $user] = $this->createMcpLedger();
        $token = $user->createToken('Cursor', [McpTokenAbility::Mcp->value], now()->addDay());
        $token->accessToken->delete();

        $this->withToken($token->plainTextToken)
            ->postJson('/mcp/poruko', $this->initializePayload())
            ->assertUnauthorized();
    }

    public function testMissingTokenIsUnauthorized(): void
    {
        $this->postJson('/mcp/poruko', $this->initializePayload())
            ->assertUnauthorized();
    }

    public function testGarbageTokenIsUnauthorized(): void
    {
        $this->withToken('1|not-a-real-token')
            ->postJson('/mcp/poruko', $this->initializePayload())
            ->assertUnauthorized();
    }

    public function testCredentialsInTheQueryStringAreIgnored(): void
    {
        [, $user] = $this->createMcpLedger();
        $token = $user->createToken('Inspector', [McpTokenAbility::Mcp->value], now()->addDay());

        $this->postJson('/mcp/poruko?mcp_token=' . $token->accessToken->id, $this->initializePayload())
            ->assertUnauthorized();
        $this->postJson('/mcp/poruko?token=' . urlencode($token->plainTextToken), $this->initializePayload())
            ->assertUnauthorized();
    }

    public function testHumanOnlyToolsAreNotExposed(): void
    {
        [, $user] = $this->createMcpLedger();
        $plain = $user->createToken('Cursor', [McpTokenAbility::Mcp->value], now()->addDay())->plainTextToken;

        $response = $this->withToken($plain)
            ->postJson('/mcp/poruko', $this->rpc('tools/list'))
            ->assertOk();

        /** @var list<array{name: string}> $tools */
        $tools = $response->json('result.tools');
        $names = array_column($tools, 'name');

        $this->assertContains('propose-transaction', $names);
        $this->assertNotContains('approve-pending-transactions', $names);
        $this->assertNotContains('update-mcp-settings', $names);
        $this->assertNotContains('render-pending-approvals-ui', $names);
        $this->assertNotContains('render-transaction-inspection-ui', $names);
    }

    public function testActionLogRecordsWhichKeyActed(): void
    {
        [$ledger, $user] = $this->createMcpLedger();
        $token = $user->createToken('Cursor', [McpTokenAbility::Mcp->value], now()->addDay());

        $this->withToken($token->plainTextToken)
            ->postJson('/mcp/poruko', $this->rpc('tools/call', [
                'name' => 'list-accounts',
                'arguments' => ['ledger_id' => $ledger->id],
            ]))
            ->assertOk();

        $log = McpActionLog::query()->where('tool_name', 'list-accounts')->firstOrFail();
        $this->assertSame($token->accessToken->id, $log->access_token_id);
        $this->assertSame('ok', $log->response_status);
    }
}
