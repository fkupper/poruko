<?php

namespace App\Modules\Ledger\Actions;

use App\Enums\PendingTransactionKind;
use App\Enums\PendingTransactionStatus;
use App\Enums\TransactionSource;
use App\Enums\TransactionSplitRule;
use App\Models\Account;
use App\Models\Ledger;
use App\Models\PendingTransaction;
use App\Models\Transaction;
use App\Models\User;
use App\Modules\Ledger\Data\PostTransferData;
use App\Modules\Ledger\Data\RecordTransferData;
use App\Modules\Ledger\Services\TransferRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records a transfer between members or with the pool. It is posted straight away, or, when
 * it goes into another member's personal account and the space asks for it, it waits in the
 * approval queue until that member confirms it.
 */
final readonly class RecordTransferAction
{
    public function __construct(
        private TransferRules $rules,
        private PostTransferAction $postTransferAction,
    ) {}

    /**
     * @return array{transaction: Transaction|null, pending_transaction: PendingTransaction|null}
     */
    public function execute(Ledger $ledger, User $actor, RecordTransferData $data): array
    {
        if ($data->amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => ['The transfer amount must be greater than zero.'],
            ]);
        }

        return DB::transaction(function () use ($ledger, $actor, $data): array {
            // Serialises with settlement execution and other transfers in this space.
            /** @var Ledger $ledger */
            $ledger = Ledger::query()->whereKey($ledger->id)->lockForUpdate()->firstOrFail();

            $from = Account::query()->where('ledger_id', $ledger->id)->find($data->fromAccountId);
            $to = Account::query()->where('ledger_id', $ledger->id)->find($data->toAccountId);

            if (!$from instanceof Account || !$to instanceof Account) {
                throw ValidationException::withMessages([
                    'from_account_id' => ['Both accounts must belong to this space.'],
                ]);
            }

            $this->rules->assertAccounts($ledger, $from, $to);
            $this->rules->assertMayUseSource($actor, $ledger, $from);

            $existing = $this->findExisting($ledger, $data->idempotencyKey);

            if ($existing !== null) {
                return $this->resolveRetry($existing, $data);
            }

            $timezone = $ledger->settlement_timezone ?? 'UTC';
            $today = CarbonImmutable::now($timezone)->toDateString();
            $date = $data->date !== null ? CarbonImmutable::parse($data->date, $timezone)->toDateString() : $today;

            if ($date > $today) {
                throw ValidationException::withMessages([
                    'date' => ['Transfers cannot be dated in the future.'],
                ]);
            }

            if ($this->rules->isDateInSettledCycle($ledger, $date)) {
                throw ValidationException::withMessages([
                    'date' => ['That settlement cycle is already closed. Date the transfer in an open cycle.'],
                ]);
            }

            $description = $data->description ?? "Transfer from {$from->name} to {$to->name}";

            if ($this->rules->needsRecipientConfirmation($ledger, $actor, $to)) {
                $pending = PendingTransaction::query()->create([
                    'ledger_id' => $ledger->id,
                    'user_id' => $actor->id,
                    'kind' => PendingTransactionKind::Transfer,
                    'idempotency_key' => $data->idempotencyKey,
                    'payer_account_id' => $from->id,
                    'destination_account_id' => $to->id,
                    'raw_data' => [],
                    'suggested_description' => $description,
                    'suggested_amount' => $data->amount,
                    'suggested_split_rule' => TransactionSplitRule::Individual,
                    'suggested_participants' => [],
                    'date' => $date,
                    'source' => TransactionSource::Manual,
                    'status' => PendingTransactionStatus::Pending,
                ]);

                return [
                    'transaction' => null,
                    'pending_transaction' => $pending->load(['proposer', 'payerAccount', 'destinationAccount']),
                ];
            }

            $transaction = $this->postTransferAction->execute(new PostTransferData(
                from: $from,
                to: $to,
                amount: $data->amount,
                date: $date,
                description: $description,
                idempotencyKey: $data->idempotencyKey,
                sourceMetadata: ['recorded_by_user_id' => $actor->id],
            ));

            return ['transaction' => $transaction, 'pending_transaction' => null];
        });
    }

    private function findExisting(Ledger $ledger, string $key): Transaction|PendingTransaction|null
    {
        return Transaction::query()->where('ledger_id', $ledger->id)->where('idempotency_key', $key)->first()
            ?? PendingTransaction::query()->where('ledger_id', $ledger->id)->where('idempotency_key', $key)->first();
    }

    /**
     * @return array{transaction: Transaction|null, pending_transaction: PendingTransaction|null}
     */
    private function resolveRetry(Transaction|PendingTransaction $existing, RecordTransferData $data): array
    {
        $amount = $existing instanceof Transaction ? $existing->amount : $existing->suggested_amount;

        if (
            $existing->payer_account_id !== $data->fromAccountId
            || $existing->destination_account_id !== $data->toAccountId
            || $amount !== $data->amount
        ) {
            throw ValidationException::withMessages([
                'idempotency_key' => ['This idempotency key was already used for a different transfer.'],
            ]);
        }

        if ($existing instanceof Transaction) {
            return [
                'transaction' => $existing->load(['payerAccount', 'destinationAccount', 'postings']),
                'pending_transaction' => null,
            ];
        }

        // A confirmed pending transfer answers with the transfer it became.
        if ($existing->committed_transaction_id !== null) {
            $committed = Transaction::query()->find($existing->committed_transaction_id);

            if ($committed instanceof Transaction) {
                return [
                    'transaction' => $committed->load(['payerAccount', 'destinationAccount', 'postings']),
                    'pending_transaction' => null,
                ];
            }
        }

        return [
            'transaction' => null,
            'pending_transaction' => $existing->load(['proposer', 'payerAccount', 'destinationAccount']),
        ];
    }
}
