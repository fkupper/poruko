<?php

namespace Tests\Feature\Api;

use App\Enums\AccountType;
use App\Enums\TransactionType;
use App\Models\Account;
use App\Models\Ledger;
use App\Models\Settlement;
use App\Models\Transaction;
use App\Models\User;
use App\Modules\Ledger\Actions\ExecuteSettlementAction;
use App\Modules\Ledger\Actions\PostManualTransactionAction;
use App\Modules\Ledger\Data\PostManualTransactionData;
use App\Modules\Ledger\Data\SettlementPeriodEndData;
use App\Modules\Ledger\Exceptions\DateInSettledPeriodException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Nothing may be recorded in a settled cycle, and settling a cycle twice posts once.
 */
class SettledPeriodTest extends TestCase
{
    use RefreshDatabase;

    private Ledger $ledger;

    private User $admin;

    private Account $adminMain;

    private Account $expense;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ledger = Ledger::factory()->create([
            'settlement_mode' => 'direct_p2p',
            'settlement_timezone' => 'UTC',
            'settlement_cutoff_day' => 1,
            'settlement_cutoff_time' => '00:00:00',
        ]);
        $this->admin = User::factory()->create(['name' => 'Admin']);
        $member = User::factory()->create(['name' => 'Member']);
        $this->ledger->users()->attach($this->admin->id, ['role' => 'admin']);
        setPermissionsTeamId($this->ledger->id);
        $this->admin->assignRole('Admin');
        $this->ledger->users()->attach($member->id, ['role' => 'member']);
        setPermissionsTeamId($this->ledger->id);
        $member->assignRole('Member');

        $this->adminMain = Account::query()->findOrFail(
            DB::table('ledger_user')
                ->where('ledger_id', $this->ledger->id)
                ->where('user_id', $this->admin->id)
                ->value('main_personal_account_id'),
        );
        $this->expense = Account::factory()->create([
            'ledger_id' => $this->ledger->id,
            'owner_id' => null,
            'type' => AccountType::SpaceExpense->value,
        ]);
    }

    public function testRestRefusesExpenseDatedInSettledMonth(): void
    {
        $this->record(10000, '2026-03-10');
        $this->settle('2026-03-31');

        Sanctum::actingAs($this->admin, ['*']);

        $this->postJson("/api/ledgers/{$this->ledger->id}/transactions", $this->payload(500, '2026-03-15'))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Transactions up to 2026-03-31 are already settled. Date this one after 2026-03-31.');

        $this->assertSame(1, Transaction::query()->where('type', TransactionType::Manual->value)->count());
    }

    public function testLaterMonthsStillSettleAfterARefusedBackdatedExpense(): void
    {
        $this->record(10000, '2026-03-10');
        $this->settle('2026-03-31');

        Sanctum::actingAs($this->admin, ['*']);
        $this->postJson("/api/ledgers/{$this->ledger->id}/transactions", $this->payload(500, '2026-03-15'))
            ->assertUnprocessable();

        $this->record(2000, '2026-04-10');
        $april = $this->settle('2026-04-30');

        $this->assertNotNull($april->executed_at);
    }

    public function testRefusesDatesBeforeAnEarlierSettledMonthWithoutItsOwnSettlement(): void
    {
        // April is settled while nothing was recorded in March, so March has no settlement
        // row. A March date must still be refused, or it would block May.
        $this->record(2000, '2026-04-10');
        $this->settle('2026-04-30');

        $this->expectException(DateInSettledPeriodException::class);
        $this->record(500, '2026-03-20');
    }

    public function testEditCannotMoveAnExpenseIntoASettledMonth(): void
    {
        $this->record(10000, '2026-03-10');
        $this->settle('2026-03-31');
        $april = $this->record(2000, '2026-04-10');

        Sanctum::actingAs($this->admin, ['*']);

        $this->patchJson(
            "/api/ledgers/{$this->ledger->id}/transactions/{$april->id}",
            $this->payload(2000, '2026-03-31'),
        )->assertUnprocessable();

        $this->assertSame('2026-04-10', $april->fresh()?->date?->toDateString());
    }

    public function testExpenseStuckInSettledMonthCanBeMovedToAnOpenMonth(): void
    {
        $this->record(10000, '2026-03-10');
        $this->settle('2026-03-31');

        // An entry recorded in March before this rule existed: unsettled, dated in a settled month.
        $stuck = Transaction::query()->create([
            'ledger_id' => $this->ledger->id,
            'payer_account_id' => $this->adminMain->id,
            'destination_account_id' => $this->expense->id,
            'amount' => 500,
            'type' => TransactionType::Manual->value,
            'split_rule' => 'equal',
            'participants' => [],
            'description' => 'Backdated',
            'date' => '2026-03-15',
        ]);

        Sanctum::actingAs($this->admin, ['*']);

        $this->patchJson(
            "/api/ledgers/{$this->ledger->id}/transactions/{$stuck->id}",
            $this->payload(500, '2026-04-01'),
        )->assertOk();

        $this->assertNotNull($this->settle('2026-04-30')->executed_at);
        $this->assertNotNull($stuck->fresh()?->settlement_id);
    }

    public function testSettlingTheSameMonthTwicePostsTransfersOnce(): void
    {
        $this->record(10000, '2026-03-10');

        $first = $this->settle('2026-03-31');
        $second = $this->settle('2026-03-31');

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Settlement::query()->where('ledger_id', $this->ledger->id)->count());
        $this->assertSame(1, Transaction::query()->where('type', TransactionType::Settlement->value)->count());
    }

    public function testConfirmingTwiceThroughRestPostsTransfersOnce(): void
    {
        $this->ledger->update(['settlement_auto_execute_enabled' => false]);
        $this->record(10000, '2026-03-10');

        Sanctum::actingAs($this->admin, ['*']);

        $url = "/api/ledgers/{$this->ledger->id}/settlements/2026-03-31/confirm";
        $this->postJson($url, ['period_end' => '2026-03-31'])->assertSuccessful();
        $this->postJson($url, ['period_end' => '2026-03-31'])->assertSuccessful();

        $this->assertSame(1, Transaction::query()->where('type', TransactionType::Settlement->value)->count());
    }

    private function record(int $amount, string $date): Transaction
    {
        return app(PostManualTransactionAction::class)->execute(PostManualTransactionData::fromArray([
            ...$this->payload($amount, $date),
            'ledger_id' => $this->ledger->id,
            'type' => TransactionType::Manual->value,
            'description' => 'Groceries',
        ]));
    }

    private function settle(string $periodEnd): Settlement
    {
        return app(ExecuteSettlementAction::class)->execute($this->ledger, new SettlementPeriodEndData(periodEnd: $periodEnd));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(int $amount, string $date): array
    {
        return [
            'payer_account_id' => $this->adminMain->id,
            'destination_account_id' => $this->expense->id,
            'amount' => $amount,
            'date' => $date,
            'split_rule' => 'equal',
            'participants' => [],
        ];
    }
}
