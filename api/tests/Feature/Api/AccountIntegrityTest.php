<?php

namespace Tests\Feature\Api;

use App\Enums\AccountType;
use App\Models\Account;
use App\Models\Ledger;
use App\Models\User;
use App\Modules\Ledger\Actions\ExecuteSettlementAction;
use App\Modules\Ledger\Actions\PostManualTransactionAction;
use App\Modules\Ledger\Actions\PreviewSettlementAction;
use App\Modules\Ledger\Data\PostManualTransactionData;
use App\Modules\Ledger\Data\SettlementPeriodEndData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Editing or deleting an account must never change what a settlement counts.
 */
class AccountIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private Ledger $ledger;

    private User $admin;

    private User $member;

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
        $this->member = User::factory()->create(['name' => 'Member']);
        $this->ledger->users()->attach($this->admin->id, ['role' => 'admin']);
        setPermissionsTeamId($this->ledger->id);
        $this->admin->assignRole('Admin');
        $this->ledger->users()->attach($this->member->id, ['role' => 'member']);
        setPermissionsTeamId($this->ledger->id);
        $this->member->assignRole('Member');

        $this->expense = Account::factory()->create([
            'ledger_id' => $this->ledger->id,
            'owner_id' => null,
            'type' => AccountType::SpaceExpense->value,
        ]);
    }

    public function testMemberCannotReassignOwnerOrTypeOfOwnAccount(): void
    {
        $card = $this->fundingAccount($this->member);

        Sanctum::actingAs($this->member, ['*']);

        $this->patchJson($this->accountUrl($card), ['owner_id' => $this->admin->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['owner_id']);
        $this->patchJson($this->accountUrl($card), ['type' => AccountType::UserLiability->value])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type']);

        $card->refresh();
        $this->assertSame($this->member->id, $card->owner_id);
        $this->assertSame(AccountType::UserFunding, $card->type);
    }

    public function testAdminCannotReassignOwnerOrTypeEither(): void
    {
        $card = $this->fundingAccount($this->member);

        Sanctum::actingAs($this->admin, ['*']);

        $this->patchJson($this->accountUrl($card), ['owner_id' => $this->admin->id, 'type' => 'pool_asset'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['owner_id', 'type']);
    }

    public function testSettingCurrentFundsAccountsForExistingPostings(): void
    {
        $pool = Account::factory()->create([
            'ledger_id' => $this->ledger->id,
            'owner_id' => null,
            'type' => AccountType::PoolAsset->value,
            'base_budget' => 0,
        ]);
        $this->postExpense($pool, 3000, '2026-03-10');

        Sanctum::actingAs($this->admin, ['*']);

        $this->patchJson($this->accountUrl($pool), ['current_funds' => 10000])
            ->assertOk()
            ->assertJsonPath('data.balance', 10000);

        $row = collect($this->getJson("/api/ledgers/{$this->ledger->id}/accounts")->json('data'))
            ->firstWhere('id', $pool->id);
        $this->assertSame(10000, $row['balance']);
    }

    public function testSettingCurrentFundsOnFundingAccountWithPostings(): void
    {
        $card = $this->fundingAccount($this->admin);
        $this->postExpense($card, 2500, '2026-03-10');

        Sanctum::actingAs($this->admin, ['*']);

        $this->patchJson($this->accountUrl($card), ['current_funds' => 5000])
            ->assertOk()
            ->assertJsonPath('data.balance', 5000);
    }

    public function testCannotDeleteAccountWithUnsettledTransactions(): void
    {
        $card = $this->fundingAccount($this->admin);
        $this->postExpense($card, 10000, '2026-03-10');
        $before = $this->requiredTransfers('2026-03-31');

        Sanctum::actingAs($this->admin, ['*']);

        $this->deleteJson($this->accountUrl($card))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This account has transactions that are not settled yet. Delete or move them, or wait until their month is settled.');

        $this->assertNotSoftDeleted($card);
        $this->assertEquals($before, $this->requiredTransfers('2026-03-31'));
    }

    public function testDeletingAccountAfterSettlementKeepsItsPostingsInLaterPreviews(): void
    {
        $card = $this->fundingAccount($this->admin);
        $this->postExpense($card, 10000, '2026-03-10');
        app(ExecuteSettlementAction::class)->execute($this->ledger, new SettlementPeriodEndData(periodEnd: '2026-03-31'));
        $before = $this->preview('2026-03-31');

        Sanctum::actingAs($this->admin, ['*']);

        $this->deleteJson($this->accountUrl($card))->assertNoContent();

        $after = $this->preview('2026-03-31');
        $this->assertEquals($before['user_breakdowns'], $after['user_breakdowns']);
    }

    public function testDeletedAccountPostingsStillCountInSettlementPreview(): void
    {
        $card = $this->fundingAccount($this->admin);
        $this->postExpense($card, 10000, '2026-03-10');
        $before = $this->requiredTransfers('2026-03-31');

        // Accounts removed outside the API (or before this rule existed) must not drop out.
        $card->delete();

        $this->assertNotEmpty($before);
        $this->assertEquals($before, $this->requiredTransfers('2026-03-31'));
    }

    public function testCannotDeleteSystemAccounts(): void
    {
        $liabilityId = Account::query()
            ->where('ledger_id', $this->ledger->id)
            ->where('owner_id', $this->member->id)
            ->where('type', AccountType::UserLiability->value)
            ->value('id');
        $this->assertNotNull($liabilityId);

        Sanctum::actingAs($this->admin, ['*']);

        $this->deleteJson("/api/ledgers/{$this->ledger->id}/accounts/{$liabilityId}")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This account is managed by Poruko and cannot be deleted.');
    }

    private function fundingAccount(User $owner): Account
    {
        return Account::factory()->create([
            'ledger_id' => $this->ledger->id,
            'owner_id' => $owner->id,
            'type' => AccountType::UserFunding->value,
            'base_budget' => 0,
        ]);
    }

    private function postExpense(Account $payer, int $amount, string $date): void
    {
        app(PostManualTransactionAction::class)->execute(PostManualTransactionData::fromArray([
            'ledger_id' => $this->ledger->id,
            'payer_account_id' => $payer->id,
            'destination_account_id' => $this->expense->id,
            'amount' => $amount,
            'type' => 'manual',
            'split_rule' => 'equal',
            'participants' => [],
            'description' => 'Groceries',
            'date' => $date,
        ]));
    }

    private function accountUrl(Account $account): string
    {
        return "/api/ledgers/{$this->ledger->id}/accounts/{$account->id}";
    }

    /**
     * @return array<string, mixed>
     */
    private function preview(string $periodEnd): array
    {
        return app(PreviewSettlementAction::class)
            ->executeForPeriodEnd($this->ledger, new SettlementPeriodEndData(periodEnd: $periodEnd));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function requiredTransfers(string $periodEnd): array
    {
        return $this->preview($periodEnd)['required_transfers'];
    }
}
