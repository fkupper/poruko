<?php

namespace App\Modules\Ledger\Actions;

use App\Enums\AccountType;
use App\Enums\DeleteAccountResult;
use App\Models\Account;
use App\Models\RecurringTransaction;
use App\Modules\Ledger\Data\PersonalAccountOwnerData;
use App\Modules\Ledger\Queries\PersonalAccountQuery;

final readonly class DeleteAccountAction
{
    public function __construct(
        private readonly PersonalAccountQuery $personalAccountQuery,
    ) {}

    public function execute(Account $account): DeleteAccountResult
    {
        if ($account->type === AccountType::UserFunding && $account->owner_id !== null) {
            if ($this->personalAccountQuery->isMain($account)) {
                return DeleteAccountResult::MainPersonalAccount;
            }

            if ($this->personalAccountQuery->countPersonalForOwnerInLedger(new PersonalAccountOwnerData(
                ledgerId: $account->ledger_id,
                ownerId: $account->owner_id,
            )) === 1) {
                return DeleteAccountResult::LastPersonalAccount;
            }
        }

        $isAttached = RecurringTransaction::query()
            ->active()
            ->where(function ($query) use ($account) {
                $query->where('payer_account_id', $account->id)
                    ->orWhere('destination_account_id', $account->id);
            })->exists();

        if ($isAttached) {
            return DeleteAccountResult::AttachedToProcess;
        }

        $account->delete();

        return DeleteAccountResult::Deleted;
    }
}
