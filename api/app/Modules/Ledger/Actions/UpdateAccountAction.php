<?php

namespace App\Modules\Ledger\Actions;

use App\Enums\PostingDirection;
use App\Models\Account;
use App\Modules\Ledger\Data\UpdateAccountData;

final readonly class UpdateAccountAction
{
    public function execute(Account $account, UpdateAccountData $data): Account
    {
        $updatePayload = $data->toArray();

        if ($data->currentFunds !== null) {
            // Sum the postings here rather than trusting attributes the caller may
            // not have loaded: a route-bound account carries no posting totals.
            $credits = (int) $account->postings()->where('direction', PostingDirection::Credit->value)->sum('amount');
            $debits = (int) $account->postings()->where('direction', PostingDirection::Debit->value)->sum('amount');
            $postingsEffect = $account->balanceFromPostings($credits, $debits) - $account->base_budget;

            $updatePayload['base_budget'] = $data->currentFunds - $postingsEffect;
        }

        $account->update($updatePayload);

        // Return it with its posting totals so the caller shows the real balance.
        return $account->refresh()
            ->loadSum(['postings as total_credits' => fn ($query) => $query->where('direction', PostingDirection::Credit->value)], 'amount')
            ->loadSum(['postings as total_debits' => fn ($query) => $query->where('direction', PostingDirection::Debit->value)], 'amount');
    }
}
