<?php

namespace App\Modules\Ledger\Services;

use App\Enums\AccountType;
use App\Models\Account;
use App\Models\Ledger;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Business rules for transfers between members and the pool, shared by recording a
 * transfer and confirming one from the approval queue.
 */
final readonly class TransferRules
{
    public function __construct(
        private SettlementCycleService $settlementCycleService,
    ) {}

    public static function isTransferAccount(Account $account): bool
    {
        $type = $account->type instanceof AccountType ? $account->type : AccountType::from((string) $account->type);

        return $type === AccountType::UserFunding || $type === AccountType::PoolAsset;
    }

    public function assertAccounts(Ledger $ledger, Account $from, Account $to): void
    {
        if ($from->ledger_id !== $ledger->id || $to->ledger_id !== $ledger->id) {
            throw ValidationException::withMessages([
                'from_account_id' => ['Both accounts must belong to this space.'],
            ]);
        }

        if ($from->id === $to->id) {
            throw ValidationException::withMessages([
                'to_account_id' => ['The destination account must differ from the source account.'],
            ]);
        }

        if (!self::isTransferAccount($from) || !self::isTransferAccount($to)) {
            throw ValidationException::withMessages([
                'from_account_id' => ['Transfers move money between member accounts and the pool.'],
            ]);
        }
    }

    /**
     * Members record transfers from their own accounts. Moving money out of the pool or out of
     * another member's account needs settlement-manager rights.
     */
    public function assertMayUseSource(User $actor, Ledger $ledger, Account $from): void
    {
        if ($from->owner_id === $actor->id) {
            return;
        }

        if ($actor->can('manageSettlements', $ledger)) {
            return;
        }

        throw new AuthorizationException('You can only record transfers from your own accounts.');
    }

    /**
     * A transfer into another member's personal account changes what they are owed, so it
     * waits for them to confirm it when the space asks for that.
     */
    public function needsRecipientConfirmation(Ledger $ledger, User $actor, Account $to): bool
    {
        return $ledger->transfers_require_confirmation
            && $to->owner_id !== null
            && $to->owner_id !== $actor->id;
    }

    public function isDateInSettledCycle(Ledger $ledger, string $date): bool
    {
        $period = $this->settlementCycleService->resolvePeriodForDate($ledger, $date);

        return $ledger->settlements()
            ->where('period_end', $period['period_end'])
            ->whereNotNull('executed_at')
            ->exists();
    }
}
