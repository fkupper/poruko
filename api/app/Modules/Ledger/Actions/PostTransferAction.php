<?php

namespace App\Modules\Ledger\Actions;

use App\Enums\PostingDirection;
use App\Enums\TransactionSource;
use App\Enums\TransactionSplitRule;
use App\Enums\TransactionType;
use App\Models\Posting;
use App\Models\Transaction;
use App\Modules\Ledger\Data\PostTransferData;
use Carbon\CarbonImmutable;

/**
 * Writes a transfer to the ledger: money leaves one member or pool account and arrives in
 * another. Callers check permissions, confirmation and the settlement cycle first.
 *
 * The settlement preview reads these postings, so a transfer lowers (or raises) what the
 * cycle suggests right away: the payer's funding account is credited (they paid), and the
 * recipient's funding account is debited (they were paid back) or the pool grows.
 */
final readonly class PostTransferAction
{
    public function execute(PostTransferData $data): Transaction
    {
        $from = $data->from;
        $to = $data->to;
        $amount = $data->amount;

        $transaction = Transaction::query()->create([
            'ledger_id' => $from->ledger_id,
            'payer_account_id' => $from->id,
            'destination_account_id' => $to->id,
            'idempotency_key' => $data->idempotencyKey,
            'amount' => $amount,
            'type' => TransactionType::Transfer->value,
            'source' => TransactionSource::Manual->value,
            'source_metadata' => $data->sourceMetadata === [] ? null : $data->sourceMetadata,
            'split_rule' => TransactionSplitRule::Individual->value,
            'participants' => [],
            'description' => $data->description,
            'date' => $data->date,
        ]);

        $now = CarbonImmutable::now();
        Posting::query()->insert([
            [
                'transaction_id' => $transaction->id,
                'account_id' => $from->id,
                'direction' => PostingDirection::Credit->value,
                'amount' => $amount,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'transaction_id' => $transaction->id,
                'account_id' => $to->id,
                'direction' => PostingDirection::Debit->value,
                'amount' => $amount,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        return $transaction->load(['payerAccount', 'destinationAccount', 'postings']);
    }
}
