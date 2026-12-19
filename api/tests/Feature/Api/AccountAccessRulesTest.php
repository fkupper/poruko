<?php

namespace Tests\Feature\Api;

use App\Enums\AccountType;
use App\Enums\TransactionType;
use App\Models\Account;
use App\Models\Ledger;
use App\Models\User;
use App\Modules\Ledger\Actions\PostManualTransactionAction;
use App\Modules\Ledger\Data\PostManualTransactionData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * REST applies the same payer and account-ownership rules as MCP.
 */
class AccountAccessRulesTest extends TestCase
{
    private const PAYER_MESSAGE = 'You can only pay from your own personal account or a shared pool account.';

    use RefreshDatabase;

    private Ledger $ledger;

    private User $admin;

    private User $member;

    private Account $adminMain;

    private Account $memberMain;

    private Account $expense;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ledger = Ledger::factory()->create();
        $this->admin = User::factory()->create();
        $this->member = User::factory()->create();
        $this->ledger->users()->attach($this->admin->id, ['role' => 'admin']);
        setPermissionsTeamId($this->ledger->id);
        $this->admin->assignRole('Admin');
        $this->ledger->users()->attach($this->member->id, ['role' => 'member']);
        setPermissionsTeamId($this->ledger->id);
        $this->member->assignRole('Member');

        $this->adminMain = $this->mainAccount($this->admin);
        $this->memberMain = $this->mainAccount($this->member);
        $this->expense = Account::factory()->create([
            'ledger_id' => $this->ledger->id,
            'owner_id' => null,
            'type' => AccountType::SpaceExpense->value,
        ]);
    }

    public function testMemberCannotPayFromAnotherMembersAccount(): void
    {
        Sanctum::actingAs($this->member, ['*']);

        $this->postJson($this->transactionsUrl(), $this->payload($this->adminMain))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payer_account_id' => self::PAYER_MESSAGE]);
    }

    public function testAdminCannotPayFromAnotherMembersAccountEither(): void
    {
        Sanctum::actingAs($this->admin, ['*']);

        $this->postJson($this->transactionsUrl(), $this->payload($this->memberMain))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payer_account_id' => self::PAYER_MESSAGE]);
    }

    public function testMemberCanPayFromOwnAccountAndPool(): void
    {
        $pool = Account::factory()->create([
            'ledger_id' => $this->ledger->id,
            'owner_id' => null,
            'type' => AccountType::PoolAsset->value,
        ]);

        Sanctum::actingAs($this->member, ['*']);

        $this->postJson($this->transactionsUrl(), $this->payload($this->memberMain))->assertCreated();
        $this->postJson($this->transactionsUrl(), $this->payload($pool))->assertCreated();
    }

    public function testExpenseAccountCannotBeThePayer(): void
    {
        Sanctum::actingAs($this->admin, ['*']);

        $this->postJson($this->transactionsUrl(), $this->payload($this->expense))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payer_account_id']);
    }

    public function testAdminCanEditMembersExpenseWithoutChangingThePayer(): void
    {
        $transaction = app(PostManualTransactionAction::class)->execute(PostManualTransactionData::fromArray([
            ...$this->payload($this->memberMain),
            'ledger_id' => $this->ledger->id,
            'type' => TransactionType::Manual->value,
            'description' => 'Groceries',
        ]));

        Sanctum::actingAs($this->admin, ['*']);

        $url = "{$this->transactionsUrl()}/{$transaction->id}";
        $this->patchJson($url, [...$this->payload($this->memberMain), 'amount' => 900])->assertOk();
        $this->patchJson($url, $this->payload($this->adminMain))->assertOk();

        // Moving it back onto the member's account is spending from their account again.
        $this->patchJson($url, $this->payload($this->memberMain))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payer_account_id' => self::PAYER_MESSAGE]);
    }

    public function testMemberCannotCreateBlueprintPaidFromAnotherMembersAccount(): void
    {
        Sanctum::actingAs($this->member, ['*']);

        $this->postJson("/api/ledgers/{$this->ledger->id}/recurring-transactions", [
            'payer_account_id' => $this->adminMain->id,
            'destination_account_id' => $this->expense->id,
            'amount' => 1000,
            'split_rule' => 'equal',
            'start_date' => '2026-03-01',
            'frequency' => 'monthly',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['payer_account_id' => self::PAYER_MESSAGE]);
    }

    public function testCannotCreatePersonalAccountForAnotherMember(): void
    {
        Sanctum::actingAs($this->member, ['*']);

        $this->postJson($this->accountsUrl(), ['name' => 'Card', 'type' => 'user_funding', 'owner_id' => $this->admin->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['owner_id' => 'You can only create personal accounts for yourself.']);
    }

    public function testCannotCreateSystemAccounts(): void
    {
        Sanctum::actingAs($this->admin, ['*']);

        foreach ([AccountType::UserLiability, AccountType::SplitClearing] as $type) {
            $this->postJson($this->accountsUrl(), ['name' => 'x', 'type' => $type->value])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['type']);
        }
    }

    public function testSharedAccountsHaveNoOwner(): void
    {
        Sanctum::actingAs($this->admin, ['*']);

        $this->postJson($this->accountsUrl(), ['name' => 'Pool', 'type' => 'pool_asset', 'owner_id' => $this->admin->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['owner_id' => 'Only personal accounts have an owner.']);

        $this->postJson($this->accountsUrl(), ['name' => 'Pool', 'type' => 'pool_asset'])
            ->assertCreated()
            ->assertJsonPath('data.owner_id', null);
    }

    public function testPersonalAccountDefaultsToTheCreator(): void
    {
        Sanctum::actingAs($this->member, ['*']);

        $this->postJson($this->accountsUrl(), ['name' => 'Card', 'type' => 'user_funding'])
            ->assertCreated()
            ->assertJsonPath('data.owner_id', $this->member->id);
    }

    private function mainAccount(User $user): Account
    {
        return Account::query()->findOrFail(
            DB::table('ledger_user')
                ->where('ledger_id', $this->ledger->id)
                ->where('user_id', $user->id)
                ->value('main_personal_account_id'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Account $payer): array
    {
        return [
            'payer_account_id' => $payer->id,
            'destination_account_id' => $this->expense->id,
            'amount' => 1000,
            'date' => now()->toDateString(),
            'split_rule' => 'equal',
            'participants' => [],
        ];
    }

    private function transactionsUrl(): string
    {
        return "/api/ledgers/{$this->ledger->id}/transactions";
    }

    private function accountsUrl(): string
    {
        return "/api/ledgers/{$this->ledger->id}/accounts";
    }
}
