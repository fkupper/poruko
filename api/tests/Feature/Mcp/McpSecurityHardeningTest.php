<?php

namespace Tests\Feature\Mcp;

use App\Enums\AccountType;
use App\Enums\McpPostMode;
use App\Mcp\Servers\PorukoLedgerServer;
use App\Mcp\Tools\CreateRecurringBlueprintTool;
use App\Mcp\Tools\DeleteRecurringBlueprintTool;
use App\Mcp\Tools\DeleteTransactionTool;
use App\Mcp\Tools\GetFinancialProfileTool;
use App\Mcp\Tools\ListAccountsTool;
use App\Mcp\Tools\PostTransactionTool;
use App\Mcp\Tools\ProposeTransactionTool;
use App\Mcp\Tools\UpdateFinancialProfileTool;
use App\Mcp\Tools\UpdateRecurringBlueprintTool;
use App\Mcp\Tools\UpdateTransactionTool;
use App\Models\Account;
use App\Models\Ledger;
use App\Models\LedgerUser;
use App\Models\RecurringTransaction;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\CreatesMcpLedger;
use Tests\TestCase;

/**
 * Regression tests for the MCP security review: every id an agent sends must belong to
 * the space it acts in, agents act only on money the key owner controls, and members
 * who left a space lose MCP access to it.
 */
#[Group('mcp')]
class McpSecurityHardeningTest extends TestCase
{
    use CreatesMcpLedger;
    use RefreshDatabase;

    /**
     * @return array{0: Ledger, 1: Account, 2: Account}
     */
    private function otherLedgerWithAccounts(): array
    {
        $other = Ledger::factory()->create();
        $pool = Account::factory()->create([
            'ledger_id' => $other->id,
            'type' => AccountType::PoolAsset,
            'owner_id' => null,
        ]);
        $expense = Account::query()
            ->where('ledger_id', $other->id)
            ->where('type', AccountType::SpaceExpense->value)
            ->firstOrFail();

        return [$other, $pool, $expense];
    }

    public function testCannotPostWithAnAccountFromAnotherSpace(): void
    {
        [$ledger, $user, $payer] = $this->createMcpLedger(['post_mode' => McpPostMode::Direct->value]);
        [, $foreignPool, $foreignExpense] = $this->otherLedgerWithAccounts();

        PorukoLedgerServer::actingAs($user)->tool(PostTransactionTool::class, [
            'ledger_id' => $ledger->id,
            'payer_account_id' => $foreignPool->id,
            'destination_account_id' => $foreignExpense->id,
            'amount' => 1000,
            'date' => '2026-09-19',
            'split_rule' => 'equal',
        ])->assertHasErrors();

        PorukoLedgerServer::actingAs($user)->tool(ProposeTransactionTool::class, [
            'ledger_id' => $ledger->id,
            'payer_account_id' => $payer->id,
            'destination_account_id' => $foreignExpense->id,
            'amount' => 1000,
            'date' => '2026-09-19',
            'split_rule' => 'equal',
        ])->assertHasErrors();

        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('pending_transactions', 0);
    }

    public function testCannotSplitWithSomeoneOutsideTheSpace(): void
    {
        [$ledger, $user, $payer, $destination] = $this->createMcpLedger();
        $outsider = User::factory()->create();

        PorukoLedgerServer::actingAs($user)->tool(ProposeTransactionTool::class, [
            'ledger_id' => $ledger->id,
            'payer_account_id' => $payer->id,
            'destination_account_id' => $destination->id,
            'amount' => 1000,
            'date' => '2026-09-19',
            'split_rule' => 'equal',
            'participants' => [['user_id' => $user->id], ['user_id' => $outsider->id]],
        ])->assertHasErrors();

        $this->assertDatabaseCount('pending_transactions', 0);
    }

    public function testCannotCreateBlueprintWithAPoolAccountFromAnotherSpace(): void
    {
        [$ledger, $user, , $destination] = $this->createMcpLedger();
        [, $foreignPool] = $this->otherLedgerWithAccounts();

        PorukoLedgerServer::actingAs($user)->tool(CreateRecurringBlueprintTool::class, [
            'ledger_id' => $ledger->id,
            'payer_account_id' => $foreignPool->id,
            'destination_account_id' => $destination->id,
            'amount' => 5000,
            'split_rule' => 'equal',
            'start_date' => '2026-09-01',
            'frequency' => 'monthly',
        ])->assertHasErrors();

        $this->assertDatabaseCount('recurring_transactions', 0);
    }

    public function testAnnualBlueprintsUseTheRealFrequencyValue(): void
    {
        [$ledger, $user, $payer, $destination] = $this->createMcpLedger();

        PorukoLedgerServer::actingAs($user)->tool(CreateRecurringBlueprintTool::class, [
            'ledger_id' => $ledger->id,
            'payer_account_id' => $payer->id,
            'destination_account_id' => $destination->id,
            'amount' => 12000,
            'split_rule' => 'equal',
            'start_date' => '2026-09-01',
            'frequency' => 'annually',
        ])->assertOk();

        $this->assertDatabaseCount('recurring_transactions', 1);
    }

    public function testCannotChangeOrDeleteATransactionPaidFromAnotherMembersAccount(): void
    {
        // The actor is an admin and a participant, so the REST policy would allow this.
        [$ledger, $user, $payer, $destination, $peer, $peerPayer] = $this->createMcpLedger([
            'post_mode' => McpPostMode::Direct->value,
        ]);

        PorukoLedgerServer::actingAs($peer)->tool(PostTransactionTool::class, [
            'ledger_id' => $ledger->id,
            'payer_account_id' => $peerPayer->id,
            'destination_account_id' => $destination->id,
            'amount' => 3000,
            'description' => 'Peer dinner',
            'date' => '2026-09-19',
            'split_rule' => 'equal',
            'participants' => [['user_id' => $user->id], ['user_id' => $peer->id]],
        ])->assertOk();

        $transaction = Transaction::query()->firstOrFail();

        PorukoLedgerServer::actingAs($user)->tool(UpdateTransactionTool::class, [
            'ledger_id' => $ledger->id,
            'transaction_id' => $transaction->id,
            'payer_account_id' => $payer->id,
            'destination_account_id' => $destination->id,
            'amount' => 1,
            'date' => '2026-09-19',
            'split_rule' => 'equal',
            'participants' => [['user_id' => $user->id], ['user_id' => $peer->id]],
        ])->assertHasErrors([
            'You can only change records paid from your own personal account or a shared pool account.',
        ]);

        PorukoLedgerServer::actingAs($user)->tool(DeleteTransactionTool::class, [
            'ledger_id' => $ledger->id,
            'transaction_id' => $transaction->id,
        ])->assertHasErrors([
            'You can only change records paid from your own personal account or a shared pool account.',
        ]);

        $this->assertSame(3000, Transaction::query()->findOrFail($transaction->id)->amount);
    }

    public function testCannotChangeOrDeleteABlueprintPaidFromAnotherMembersAccount(): void
    {
        [$ledger, $user, , $destination, $peer, $peerPayer] = $this->createMcpLedger();

        PorukoLedgerServer::actingAs($peer)->tool(CreateRecurringBlueprintTool::class, [
            'ledger_id' => $ledger->id,
            'payer_account_id' => $peerPayer->id,
            'destination_account_id' => $destination->id,
            'amount' => 5000,
            'split_rule' => 'equal',
            'start_date' => '2026-09-01',
            'frequency' => 'monthly',
            'participants' => [['user_id' => $user->id], ['user_id' => $peer->id]],
        ])->assertOk();

        $blueprint = RecurringTransaction::query()->firstOrFail();

        PorukoLedgerServer::actingAs($user)->tool(UpdateRecurringBlueprintTool::class, [
            'ledger_id' => $ledger->id,
            'blueprint_id' => $blueprint->id,
            'amount' => 1,
        ])->assertHasErrors();

        PorukoLedgerServer::actingAs($user)->tool(DeleteRecurringBlueprintTool::class, [
            'ledger_id' => $ledger->id,
            'blueprint_id' => $blueprint->id,
        ])->assertHasErrors();

        $this->assertDatabaseHas('recurring_transactions', ['id' => $blueprint->id, 'deleted_at' => null]);
    }

    public function testFinancialProfileReadsAreLimitedToTheKeyOwner(): void
    {
        [$ledger, $user, , , $peer] = $this->createMcpLedger();

        PorukoLedgerServer::actingAs($peer)->tool(UpdateFinancialProfileTool::class, [
            'ledger_id' => $ledger->id,
            'incomes' => [['description' => 'Peer secret salary', 'amount' => 900000]],
            'deductions' => [],
        ])->assertOk();

        PorukoLedgerServer::actingAs($user)->tool(GetFinancialProfileTool::class, [
            'ledger_id' => $ledger->id,
            'user_id' => $peer->id,
        ])->assertOk()->assertDontSee('Peer secret salary');
    }

    public function testMemberWhoLeftTheSpaceLosesMcpAccess(): void
    {
        [$ledger, , , , $peer] = $this->createMcpLedger();

        LedgerUser::query()
            ->where('ledger_id', $ledger->id)
            ->where('user_id', $peer->id)
            ->firstOrFail()
            ->delete();

        PorukoLedgerServer::actingAs($peer)->tool(ListAccountsTool::class, [
            'ledger_id' => $ledger->id,
        ])->assertHasErrors();
    }
}
