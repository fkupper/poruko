<?php

namespace Tests\Feature\Api;

use App\Enums\AccountType;
use App\Enums\PendingTransactionKind;
use App\Enums\PendingTransactionStatus;
use App\Enums\PostingDirection;
use App\Enums\TransactionType;
use App\Http\Controllers\Api\TransferController;
use App\Models\Account;
use App\Models\Ledger;
use App\Models\PendingTransaction;
use App\Models\Settlement;
use App\Models\Transaction;
use App\Models\User;
use App\Modules\Ledger\Actions\RecordTransferAction;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('transfers')]
#[CoversClass(TransferController::class)]
#[CoversClass(RecordTransferAction::class)]
class TransferApiTest extends TestCase
{
    use RefreshDatabase;

    private Ledger $ledger;

    private User $admin;

    private User $bob;

    private User $clara;

    private Account $adminAccount;

    private Account $bobAccount;

    private Account $claraAccount;

    private Account $pool;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ledger = Ledger::factory()->create(['settlement_timezone' => 'UTC']);
        $this->admin = User::factory()->create();
        $this->bob = User::factory()->create();
        $this->clara = User::factory()->create();
        $this->ledger->users()->attach($this->admin->id, ['role' => 'admin']);
        $this->ledger->users()->attach($this->bob->id, ['role' => 'member']);
        $this->ledger->users()->attach($this->clara->id, ['role' => 'member']);
        setPermissionsTeamId($this->ledger->id);
        $this->admin->assignRole('Admin');
        $this->bob->assignRole('Member');
        $this->clara->assignRole('Member');

        $this->adminAccount = $this->fundingAccount($this->admin);
        $this->bobAccount = $this->fundingAccount($this->bob);
        $this->claraAccount = $this->fundingAccount($this->clara);
        $this->pool = Account::query()->where('ledger_id', $this->ledger->id)->where('type', AccountType::PoolAsset->value)->first()
            ?? Account::factory()->create([
                'ledger_id' => $this->ledger->id,
                'owner_id' => null,
                'type' => AccountType::PoolAsset,
            ]);
    }

    public function testMemberTransferToAnotherMemberWaitsForTheirConfirmation(): void
    {
        Sanctum::actingAs($this->bob, ['*']);

        $this->record($this->bobAccount, $this->claraAccount, 1_000)
            ->assertStatus(202)
            ->assertJsonPath('data.status', 'awaiting_confirmation')
            ->assertJsonPath('data.pending_transaction.kind', PendingTransactionKind::Transfer->value)
            ->assertJsonPath('data.pending_transaction.recipient_user_id', $this->clara->id);

        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseHas('pending_transactions', [
            'ledger_id' => $this->ledger->id,
            'kind' => PendingTransactionKind::Transfer->value,
            'status' => PendingTransactionStatus::Pending->value,
            'suggested_amount' => 1_000,
        ]);
    }

    public function testOnlyTheRecipientCanConfirmAndConfirmingPostsTheTransfer(): void
    {
        Sanctum::actingAs($this->bob, ['*']);
        $pendingId = (int) $this->record($this->bobAccount, $this->claraAccount, 1_000)->json('data.pending_transaction.id');
        $approve = "/api/ledgers/{$this->ledger->id}/pending-transactions/{$pendingId}/approve";

        // The payer cannot confirm their own claim, and neither can an admin.
        $this->postJson($approve)->assertUnprocessable()
            ->assertJsonPath('message', 'Only the member receiving a transfer can confirm it.');
        Sanctum::actingAs($this->admin, ['*']);
        $this->postJson($approve)->assertUnprocessable();
        $this->postJson("/api/ledgers/{$this->ledger->id}/pending-transactions/approve-batch", [
            'pending_transaction_ids' => [$pendingId],
        ])->assertUnprocessable();

        Sanctum::actingAs($this->clara, ['*']);
        $this->postJson($approve)
            ->assertOk()
            ->assertJsonPath('data.type', TransactionType::Transfer->value)
            ->assertJsonPath('data.amount', 1_000)
            ->assertJsonPath('data.source_metadata.confirmed_by_user_id', $this->clara->id);

        $transaction = Transaction::query()->sole();
        $this->assertSame($this->bobAccount->id, $transaction->payer_account_id);
        $this->assertSame($this->claraAccount->id, $transaction->destination_account_id);
        $this->assertPostings($transaction, $this->bobAccount, $this->claraAccount, 1_000);
    }

    public function testRecipientOrPayerCanRejectButNotAThirdMember(): void
    {
        Sanctum::actingAs($this->bob, ['*']);
        $pendingId = (int) $this->record($this->bobAccount, $this->claraAccount, 1_000)->json('data.pending_transaction.id');
        $reject = "/api/ledgers/{$this->ledger->id}/pending-transactions/{$pendingId}/reject";

        Sanctum::actingAs($this->admin, ['*']);
        $this->postJson($reject)->assertUnprocessable();

        Sanctum::actingAs($this->clara, ['*']);
        $this->postJson($reject, ['reason' => 'Never arrived'])->assertOk();

        $this->assertDatabaseHas('pending_transactions', [
            'id' => $pendingId,
            'status' => PendingTransactionStatus::Rejected->value,
        ]);
        $this->assertDatabaseCount('transactions', 0);
    }

    public function testPendingTransferCannotBeEdited(): void
    {
        Sanctum::actingAs($this->bob, ['*']);
        $pendingId = (int) $this->record($this->bobAccount, $this->claraAccount, 1_000)->json('data.pending_transaction.id');

        Sanctum::actingAs($this->clara, ['*']);
        $this->patchJson("/api/ledgers/{$this->ledger->id}/pending-transactions/{$pendingId}", ['amount' => 1])
            ->assertUnprocessable();
    }

    public function testTransferPostsDirectlyWhenTheSpaceDoesNotRequireConfirmation(): void
    {
        $this->ledger->update(['transfers_require_confirmation' => false]);
        Sanctum::actingAs($this->bob, ['*']);

        $this->record($this->bobAccount, $this->claraAccount, 2_500, description: 'Paid back for groceries')
            ->assertCreated()
            ->assertJsonPath('data.status', 'posted')
            ->assertJsonPath('data.transaction.type', TransactionType::Transfer->value)
            ->assertJsonPath('data.transaction.description', 'Paid back for groceries');

        $this->assertPostings(Transaction::query()->sole(), $this->bobAccount, $this->claraAccount, 2_500);
        $this->assertDatabaseCount('pending_transactions', 0);
    }

    public function testTransferIntoThePoolPostsDirectly(): void
    {
        Sanctum::actingAs($this->bob, ['*']);

        $this->record($this->bobAccount, $this->pool, 5_000)
            ->assertCreated()
            ->assertJsonPath('data.status', 'posted');

        $this->assertPostings(Transaction::query()->sole(), $this->bobAccount, $this->pool, 5_000);
    }

    public function testMemberCannotSendFromSomeoneElsesAccountOrFromThePool(): void
    {
        Sanctum::actingAs($this->bob, ['*']);

        $this->record($this->claraAccount, $this->bobAccount, 1_000)->assertForbidden();
        $this->record($this->pool, $this->bobAccount, 1_000)->assertForbidden();

        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('pending_transactions', 0);
    }

    public function testSettlementManagerCanSendFromThePool(): void
    {
        Sanctum::actingAs($this->admin, ['*']);

        // Pool into Bob's personal account still needs Bob's confirmation.
        $this->record($this->pool, $this->bobAccount, 1_000)->assertStatus(202);
        $this->record($this->pool, $this->adminAccount, 1_000)->assertCreated();
    }

    public function testOnlyMemberAndPoolAccountsCanTakePart(): void
    {
        $expense = Account::query()
            ->where('ledger_id', $this->ledger->id)
            ->where('type', AccountType::SpaceExpense->value)
            ->firstOrFail();
        $otherLedgerAccount = Account::factory()->create(['type' => AccountType::UserFunding]);
        Sanctum::actingAs($this->bob, ['*']);

        $this->record($this->bobAccount, $expense, 1_000)->assertJsonValidationErrors(['to_account_id']);
        $this->record($this->bobAccount, $otherLedgerAccount, 1_000)->assertJsonValidationErrors(['to_account_id']);
        $this->record($this->bobAccount, $this->bobAccount, 1_000)->assertJsonValidationErrors(['to_account_id']);
        $this->record($this->bobAccount, $this->pool, 0)->assertJsonValidationErrors(['amount']);
    }

    public function testRetryWithTheSameKeyDoesNotRecordTwice(): void
    {
        $this->ledger->update(['transfers_require_confirmation' => false]);
        Sanctum::actingAs($this->bob, ['*']);
        $key = (string) Str::uuid();

        $first = $this->record($this->bobAccount, $this->pool, 1_000, key: $key)->assertCreated();
        $this->record($this->bobAccount, $this->pool, 1_000, key: $key)
            ->assertCreated()
            ->assertJsonPath('data.transaction.id', $first->json('data.transaction.id'));
        $this->record($this->bobAccount, $this->pool, 2_000, key: $key)
            ->assertJsonValidationErrors(['idempotency_key']);

        $this->assertDatabaseCount('transactions', 1);
    }

    public function testRetryOfAPendingTransferReturnsItOrTheConfirmedTransfer(): void
    {
        Sanctum::actingAs($this->bob, ['*']);
        $key = (string) Str::uuid();
        $pendingId = (int) $this->record($this->bobAccount, $this->claraAccount, 1_000, key: $key)->json('data.pending_transaction.id');

        $this->record($this->bobAccount, $this->claraAccount, 1_000, key: $key)
            ->assertStatus(202)
            ->assertJsonPath('data.pending_transaction.id', $pendingId);

        Sanctum::actingAs($this->clara, ['*']);
        $this->postJson("/api/ledgers/{$this->ledger->id}/pending-transactions/{$pendingId}/approve")->assertOk();

        Sanctum::actingAs($this->bob, ['*']);
        $this->record($this->bobAccount, $this->claraAccount, 1_000, key: $key)
            ->assertCreated()
            ->assertJsonPath('data.status', 'posted');

        $this->assertDatabaseCount('transactions', 1);
        $this->assertSame(1, PendingTransaction::query()->count());
    }

    public function testTransferCannotBeDatedInASettledCycleOrTheFuture(): void
    {
        Settlement::query()->create([
            'ledger_id' => $this->ledger->id,
            'period_start' => '2026-01-01',
            'period_end' => '2026-01-31',
            'executed_at' => now(),
        ]);
        Sanctum::actingAs($this->bob, ['*']);

        $this->record($this->bobAccount, $this->pool, 1_000, date: '2026-01-15')
            ->assertJsonValidationErrors(['date']);
        $this->record($this->bobAccount, $this->pool, 1_000, date: CarbonImmutable::now('UTC')->addDays(2)->toDateString())
            ->assertJsonValidationErrors(['date']);
    }

    public function testConfirmingAfterTheCycleClosedDatesTheTransferToday(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-03-20 10:00', 'UTC'));
        Sanctum::actingAs($this->bob, ['*']);
        $pendingId = (int) $this->record($this->bobAccount, $this->claraAccount, 1_000)->json('data.pending_transaction.id');

        $this->travelTo(CarbonImmutable::parse('2026-04-03 10:00', 'UTC'));
        Settlement::query()->create([
            'ledger_id' => $this->ledger->id,
            'period_start' => '2026-03-01',
            'period_end' => '2026-03-31',
            'executed_at' => now(),
        ]);

        Sanctum::actingAs($this->clara, ['*']);
        $this->postJson("/api/ledgers/{$this->ledger->id}/pending-transactions/{$pendingId}/approve")->assertOk();

        $this->assertSame('2026-04-03', Transaction::query()->sole()->date->toDateString());
    }

    public function testTransferLowersTheSettlementSuggestion(): void
    {
        $this->ledger->update(['transfers_require_confirmation' => false]);
        Sanctum::actingAs($this->bob, ['*']);
        $this->record($this->bobAccount, $this->pool, 3_000)->assertCreated();

        $preview = $this->getJson("/api/ledgers/{$this->ledger->id}/settlements/preview")->assertOk();
        $bob = collect($preview->json('data.user_breakdowns'))->firstWhere('user_id', $this->bob->id);

        $this->assertSame(3_000, $bob['paid_out_of_pocket']);
    }

    public function testSpaceSettingDefaultsOnAndCanBeTurnedOffByASettlementManager(): void
    {
        Sanctum::actingAs($this->admin, ['*']);
        $created = $this->postJson('/api/ledgers', ['name' => 'New home'])->assertCreated();
        $this->assertTrue($created->json('data.transfers_require_confirmation'));

        $this->putJson("/api/ledgers/{$this->ledger->id}/settings", ['transfers_require_confirmation' => false])
            ->assertOk()
            ->assertJsonPath('data.transfers_require_confirmation', false);

        Sanctum::actingAs($this->bob, ['*']);
        $this->putJson("/api/ledgers/{$this->ledger->id}/settings", ['transfers_require_confirmation' => true])
            ->assertForbidden();
    }

    public function testPostedTransferCannotBeEditedAsAnExpense(): void
    {
        $this->ledger->update(['transfers_require_confirmation' => false]);
        Sanctum::actingAs($this->admin, ['*']);
        $id = (int) $this->record($this->adminAccount, $this->pool, 1_000)->json('data.transaction.id');
        $expense = Account::query()
            ->where('ledger_id', $this->ledger->id)
            ->where('type', AccountType::SpaceExpense->value)
            ->firstOrFail();

        $this->patchJson("/api/ledgers/{$this->ledger->id}/transactions/{$id}", [
            'payer_account_id' => $this->adminAccount->id,
            'destination_account_id' => $expense->id,
            'amount' => 1_000,
            'split_rule' => 'equal',
            'date' => CarbonImmutable::now('UTC')->toDateString(),
        ])->assertUnprocessable();

        $this->assertSame(TransactionType::Transfer, Transaction::query()->findOrFail($id)->type);
    }

    private function fundingAccount(User $owner): Account
    {
        return Account::factory()->create([
            'ledger_id' => $this->ledger->id,
            'owner_id' => $owner->id,
            'type' => AccountType::UserFunding,
        ]);
    }

    private function record(
        Account $from,
        Account $to,
        int $amount,
        ?string $key = null,
        ?string $date = null,
        ?string $description = null,
    ): \Illuminate\Testing\TestResponse {
        return $this->postJson("/api/ledgers/{$this->ledger->id}/transfers", array_filter([
            'from_account_id' => $from->id,
            'to_account_id' => $to->id,
            'amount' => $amount,
            'idempotency_key' => $key ?? (string) Str::uuid(),
            'date' => $date,
            'description' => $description,
        ], static fn (mixed $value): bool => $value !== null));
    }

    private function assertPostings(Transaction $transaction, Account $from, Account $to, int $amount): void
    {
        $postings = $transaction->postings()->get();
        $this->assertCount(2, $postings);
        $this->assertTrue($postings->contains(
            fn ($p) => $p->account_id === $from->id && $p->direction === PostingDirection::Credit && $p->amount === $amount,
        ));
        $this->assertTrue($postings->contains(
            fn ($p) => $p->account_id === $to->id && $p->direction === PostingDirection::Debit && $p->amount === $amount,
        ));
    }
}
