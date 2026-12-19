<?php

namespace App\Modules\Ledger\Actions;

use App\Enums\PendingTransactionKind;
use App\Enums\PendingTransactionStatus;
use App\Enums\TransactionSource;
use App\Enums\TransactionType;
use App\Models\Account;
use App\Models\Ledger;
use App\Models\PendingTransaction;
use App\Models\Transaction;
use App\Models\User;
use App\Modules\Ledger\Data\PostManualTransactionData;
use App\Modules\Ledger\Data\PostTransferData;
use App\Modules\Ledger\Data\ReviewPendingTransactionsData;
use App\Modules\Ledger\Exceptions\PendingTransactionReviewException;
use App\Modules\Ledger\Services\TransferRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final readonly class ApprovePendingTransactionsAction
{
    public function __construct(
        private PostManualTransactionAction $postManualTransactionAction,
        private PostTransferAction $postTransferAction,
        private TransferRules $transferRules,
    ) {}

    /**
     * @return Collection<int, Transaction>
     */
    public function execute(Ledger $ledger, User $reviewer, ReviewPendingTransactionsData $data): Collection
    {
        $pendingTransactionIds = $data->pendingTransactionIds;

        if (!$ledger->users()->whereKey($reviewer->id)->exists()) {
            throw new PendingTransactionReviewException('Only active ledger members may approve transactions.');
        }

        return DB::transaction(function () use ($ledger, $reviewer, $pendingTransactionIds): Collection {
            $pendingTransactions = PendingTransaction::query()
                ->where('ledger_id', $ledger->id)
                ->whereIn('id', $pendingTransactionIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($pendingTransactions->count() !== count($pendingTransactionIds)) {
                throw new PendingTransactionReviewException('One or more pending transactions do not belong to this ledger.');
            }

            $activeLedgerUserIds = array_map(
                'intval',
                $ledger->users()->pluck('users.id')->all(),
            );

            return collect($pendingTransactionIds)
                ->map(function (int $pendingTransactionId) use ($ledger, $activeLedgerUserIds, $pendingTransactions, $reviewer): Transaction {
                    /** @var PendingTransaction $pendingTransaction */
                    $pendingTransaction = $pendingTransactions->get($pendingTransactionId);

                    if ($pendingTransaction->status === PendingTransactionStatus::Approved) {
                        if ($pendingTransaction->committed_transaction_id === null) {
                            throw new PendingTransactionReviewException('The approved transaction no longer has a committed ledger transaction.');
                        }

                        $committedTransaction = Transaction::query()->find($pendingTransaction->committed_transaction_id);

                        if (!$committedTransaction instanceof Transaction) {
                            throw new PendingTransactionReviewException('The approved transaction no longer has a committed ledger transaction.');
                        }

                        return $committedTransaction;
                    }

                    if ($pendingTransaction->status !== PendingTransactionStatus::Pending) {
                        throw new PendingTransactionReviewException('Rejected transactions cannot be approved.');
                    }

                    if ($pendingTransaction->kind === PendingTransactionKind::Transfer) {
                        return $this->confirmTransfer($ledger, $reviewer, $pendingTransaction);
                    }

                    if (
                        $pendingTransaction->payer_account_id === null
                        || $pendingTransaction->destination_account_id === null
                        || $pendingTransaction->suggested_amount === null
                        || $pendingTransaction->suggested_split_rule === null
                        || $pendingTransaction->date === null
                    ) {
                        throw new PendingTransactionReviewException(
                            "Pending transaction {$pendingTransaction->id} is missing required posting details.",
                        );
                    }

                    /** @var list<array{user_id:int, share?:int}> $participants */
                    $participants = [];

                    foreach ($pendingTransaction->suggested_participants ?? [] as $participant) {
                        if (!isset($participant['user_id'])) {
                            throw new PendingTransactionReviewException(
                                "Pending transaction {$pendingTransaction->id} contains an invalid participant.",
                            );
                        }

                        $normalizedParticipant = ['user_id' => (int) $participant['user_id']];

                        if (isset($participant['share'])) {
                            $normalizedParticipant['share'] = (int) $participant['share'];
                        }

                        $participants[] = $normalizedParticipant;
                    }

                    $participantUserIds = array_values(array_unique(array_column($participants, 'user_id')));

                    if (
                        in_array(0, $participantUserIds, true)
                        || array_diff($participantUserIds, $activeLedgerUserIds) !== []
                    ) {
                        throw new PendingTransactionReviewException(
                            "Pending transaction {$pendingTransaction->id} contains a participant who is not an active ledger member.",
                        );
                    }

                    $sourceMetadata = array_filter([
                        'pending_transaction_id' => $pendingTransaction->id,
                        'proposed_by_user_id' => $pendingTransaction->user_id,
                        'confidence' => $pendingTransaction->confidence,
                        'rationale' => $pendingTransaction->rationale,
                    ], static fn (mixed $value): bool => $value !== null);

                    if ($pendingTransaction->source === TransactionSource::AiImport) {
                        $sourceMetadata = [
                            ...$sourceMetadata,
                            ...array_filter([
                                'statement_import_id' => $pendingTransaction->raw_data['statement_import_id'] ?? null,
                                'statement_import_entry_id' => $pendingTransaction->raw_data['statement_import_entry_id'] ?? null,
                                'external_transaction_id' => $pendingTransaction->raw_data['external_transaction_id'] ?? null,
                            ], static fn (mixed $value): bool => $value !== null),
                        ];
                    }

                    $transaction = $this->postManualTransactionAction->execute(
                        new PostManualTransactionData(
                            ledgerId: $pendingTransaction->ledger_id,
                            payerAccountId: $pendingTransaction->payer_account_id,
                            destinationAccountId: $pendingTransaction->destination_account_id,
                            amount: $pendingTransaction->suggested_amount,
                            splitRule: $pendingTransaction->suggested_split_rule->value,
                            participants: $participants,
                            date: $pendingTransaction->date->toDateString(),
                            description: $pendingTransaction->suggested_description,
                            type: TransactionType::Manual->value,
                            source: $pendingTransaction->source->value,
                            sourceMetadata: $sourceMetadata,
                        ),
                    );

                    $pendingTransaction->update([
                        'status' => PendingTransactionStatus::Approved,
                        'reviewed_by_user_id' => $reviewer->id,
                        'reviewed_at' => now(),
                        'rejection_reason' => null,
                        'committed_transaction_id' => $transaction->id,
                    ]);

                    return $transaction;
                })
                ->values();
        });
    }

    /**
     * Only the member receiving the transfer can confirm it. If its cycle was settled while it
     * waited, it is dated today so it lands in the open cycle instead of a closed one.
     */
    private function confirmTransfer(Ledger $ledger, User $reviewer, PendingTransaction $pendingTransaction): Transaction
    {
        $from = $pendingTransaction->payer_account_id !== null
            ? Account::query()->where('ledger_id', $ledger->id)->find($pendingTransaction->payer_account_id)
            : null;
        $to = $pendingTransaction->destination_account_id !== null
            ? Account::query()->where('ledger_id', $ledger->id)->find($pendingTransaction->destination_account_id)
            : null;

        if (!$from instanceof Account || !$to instanceof Account || $pendingTransaction->suggested_amount === null) {
            throw new PendingTransactionReviewException(
                "Pending transfer {$pendingTransaction->id} is missing required posting details.",
            );
        }

        if ($to->owner_id !== $reviewer->id) {
            throw new PendingTransactionReviewException('Only the member receiving a transfer can confirm it.');
        }

        // Lock order matches recording a transfer and executing a settlement.
        Ledger::query()->whereKey($ledger->id)->lockForUpdate()->firstOrFail();

        $timezone = $ledger->settlement_timezone ?? 'UTC';
        $date = $pendingTransaction->date?->toDateString() ?? CarbonImmutable::now($timezone)->toDateString();

        if ($this->transferRules->isDateInSettledCycle($ledger, $date)) {
            $date = CarbonImmutable::now($timezone)->toDateString();
        }

        $transaction = $this->postTransferAction->execute(new PostTransferData(
            from: $from,
            to: $to,
            amount: $pendingTransaction->suggested_amount,
            date: $date,
            description: $pendingTransaction->suggested_description ?? "Transfer from {$from->name} to {$to->name}",
            // Same key as the request that recorded it, so a retry of that request finds this transfer.
            idempotencyKey: $pendingTransaction->idempotency_key,
            sourceMetadata: [
                'pending_transaction_id' => $pendingTransaction->id,
                'recorded_by_user_id' => $pendingTransaction->user_id,
                'confirmed_by_user_id' => $reviewer->id,
            ],
        ));

        $pendingTransaction->update([
            'status' => PendingTransactionStatus::Approved,
            'reviewed_by_user_id' => $reviewer->id,
            'reviewed_at' => now(),
            'rejection_reason' => null,
            'committed_transaction_id' => $transaction->id,
        ]);

        return $transaction;
    }
}
