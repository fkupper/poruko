<?php

namespace App\Modules\Ledger\Actions;

use App\Models\Transaction;
use App\Modules\Ledger\Exceptions\InvalidLedgerPostingException;
use App\Modules\Ledger\Services\LedgerWriteLock;
use Illuminate\Support\Facades\DB;

final readonly class DeleteTransactionAction
{
    public function __construct(
        private LedgerWriteLock $ledgerWriteLock,
    ) {}

    public function execute(Transaction $transaction): void
    {
        DB::transaction(function () use ($transaction): void {
            // Under the space lock a settlement cannot claim the transaction while it is deleted.
            $this->ledgerWriteLock->lock($transaction->ledger_id);

            if ($transaction->newQuery()->whereKey($transaction->id)->value('settlement_id') !== null) {
                throw new InvalidLedgerPostingException('Cannot delete a transaction that has been settled.');
            }

            $transaction->postings()->delete();
            $transaction->delete();
        });
    }
}
