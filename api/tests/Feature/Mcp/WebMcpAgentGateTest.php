<?php

namespace Tests\Feature\Mcp;

use App\Enums\TransactionSource;
use App\Models\McpActionLog;
use App\Models\PendingTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\CreatesMcpLedger;
use Tests\TestCase;

#[Group('mcp')]
class WebMcpAgentGateTest extends TestCase
{
    use CreatesMcpLedger;
    use RefreshDatabase;

    /**
     * @return array<string, string>
     */
    private function agentHeaders(string $tool = 'list-accounts'): array
    {
        return ['X-Poruko-Agent' => 'webmcp', 'X-Poruko-Agent-Tool' => $tool];
    }

    public function testAgentReadIsAllowedAndLogged(): void
    {
        [$ledger, $user] = $this->createMcpLedger();
        Sanctum::actingAs($user, ['*']);

        $this->getJson("/api/ledgers/{$ledger->id}/accounts", $this->agentHeaders())->assertOk();

        $log = McpActionLog::query()->sole();
        $this->assertSame('webmcp:list-accounts', $log->tool_name);
        $this->assertSame('ok', $log->response_status);
        $this->assertSame($user->id, $log->user_id);
    }

    public function testRequestsWithoutTheAgentHeaderAreUntouched(): void
    {
        [$ledger, $user] = $this->createMcpLedger(['enabled' => false]);
        Sanctum::actingAs($user, ['*']);

        $this->getJson("/api/ledgers/{$ledger->id}/accounts")->assertOk();
        $this->assertSame(0, McpActionLog::query()->count());
    }

    public function testAgentIsRefusedWhenMcpIsDisabled(): void
    {
        [$ledger, $user] = $this->createMcpLedger(['enabled' => false]);
        Sanctum::actingAs($user, ['*']);

        $this->getJson("/api/ledgers/{$ledger->id}/accounts", $this->agentHeaders())->assertForbidden();
        $this->assertSame('denied', McpActionLog::query()->sole()->response_status);
    }

    public function testAgentReadIsRefusedWhenReadIsOff(): void
    {
        [$ledger, $user] = $this->createMcpLedger(['read' => false]);
        Sanctum::actingAs($user, ['*']);

        $this->getJson("/api/ledgers/{$ledger->id}/transactions", $this->agentHeaders('list-transactions'))
            ->assertForbidden();
    }

    public function testAgentCannotUseEndpointsOutsideTheAllowlist(): void
    {
        [$ledger, $user, $payer, $destination] = $this->createMcpLedger();
        Sanctum::actingAs($user, ['*']);

        // Direct posting, settings and approvals are human-only even with every flag on.
        $this->postJson("/api/ledgers/{$ledger->id}/transactions", [
            'payer_account_id' => $payer->id,
            'destination_account_id' => $destination->id,
            'amount' => 100,
            'description' => 'x',
            'date' => '2026-09-19',
            'split_rule' => 'equal',
            'participants' => [['user_id' => $user->id]],
        ], $this->agentHeaders('post'))->assertForbidden();

        $this->putJson("/api/ledgers/{$ledger->id}/mcp-settings", [
            'mcp_allow_destructive' => true,
        ], $this->agentHeaders('settings'))->assertForbidden();

        $this->assertDatabaseCount('transactions', 0);
        $this->assertSame(2, McpActionLog::query()->where('response_status', 'denied')->count());
    }

    public function testAgentCanOnlyReadOwnFinancialProfile(): void
    {
        [$ledger, $user, , , $peer] = $this->createMcpLedger();
        Sanctum::actingAs($user, ['*']);

        $this->getJson(
            "/api/ledgers/{$ledger->id}/users/{$peer->id}/financial-profile/active",
            $this->agentHeaders('get-financial-profile'),
        )->assertForbidden();

        $this->assertNotSame(
            403,
            $this->getJson(
                "/api/ledgers/{$ledger->id}/users/{$user->id}/financial-profile/active",
                $this->agentHeaders('get-financial-profile'),
            )->getStatusCode(),
        );
    }

    public function testAgentProposalNeedsWriteFlag(): void
    {
        [$ledger, $user, $payer, $destination] = $this->createMcpLedger(['write' => false]);
        Sanctum::actingAs($user, ['*']);

        $this->postJson("/api/ledgers/{$ledger->id}/pending-transactions", [
            'payer_account_id' => $payer->id,
            'destination_account_id' => $destination->id,
            'amount' => 100,
            'description' => 'x',
            'date' => '2026-09-19',
            'split_rule' => 'equal',
            'participants' => [['user_id' => $user->id]],
        ], $this->agentHeaders('propose-transaction'))->assertForbidden();

        $this->assertSame(0, PendingTransaction::query()->count());
    }

    public function testProposeEndpointEnforcesWriteFlagEvenWithoutAgentHeader(): void
    {
        [$ledger, $user, $payer, $destination] = $this->createMcpLedger(['write' => false]);
        Sanctum::actingAs($user, ['*']);

        $this->postJson("/api/ledgers/{$ledger->id}/pending-transactions", [
            'payer_account_id' => $payer->id,
            'destination_account_id' => $destination->id,
            'amount' => 100,
            'description' => 'x',
            'date' => '2026-09-19',
            'split_rule' => 'equal',
            'participants' => [['user_id' => $user->id]],
        ])->assertForbidden();

        $this->assertSame(0, PendingTransaction::query()->count());
    }

    public function testAgentProposalIsQueuedAndLogged(): void
    {
        [$ledger, $user, $payer, $destination] = $this->createMcpLedger(['post_mode' => 'direct']);
        Sanctum::actingAs($user, ['*']);

        $this->postJson("/api/ledgers/{$ledger->id}/pending-transactions", [
            'payer_account_id' => $payer->id,
            'destination_account_id' => $destination->id,
            'amount' => 100,
            'description' => 'Coffee',
            'date' => '2026-09-19',
            'split_rule' => 'equal',
            'participants' => [['user_id' => $user->id]],
        ], $this->agentHeaders('propose-transaction'))
            ->assertCreated()
            ->assertJsonPath('data.source', TransactionSource::Mcp->value);

        // Direct post mode never applies to browser proposals.
        $this->assertDatabaseCount('transactions', 0);
        $this->assertSame('webmcp:propose-transaction', McpActionLog::query()->sole()->tool_name);
    }

    public function testProposalRejectsAccountsFromAnotherSpace(): void
    {
        [$ledger, $user, $payer] = $this->createMcpLedger();
        [, , , $foreignDestination] = $this->createMcpLedger();
        Sanctum::actingAs($user, ['*']);

        $this->postJson("/api/ledgers/{$ledger->id}/pending-transactions", [
            'payer_account_id' => $payer->id,
            'destination_account_id' => $foreignDestination->id,
            'amount' => 100,
            'description' => 'x',
            'date' => '2026-09-19',
            'split_rule' => 'equal',
            'participants' => [['user_id' => $user->id]],
        ], $this->agentHeaders('propose-transaction'))->assertUnprocessable();
    }

    public function testInvalidToolHeaderIsLoggedAsUnknown(): void
    {
        [$ledger, $user] = $this->createMcpLedger();
        Sanctum::actingAs($user, ['*']);

        $this->getJson("/api/ledgers/{$ledger->id}/accounts", $this->agentHeaders('<script>'))->assertOk();
        $this->assertSame('webmcp:unknown', McpActionLog::query()->sole()->tool_name);
    }
}
