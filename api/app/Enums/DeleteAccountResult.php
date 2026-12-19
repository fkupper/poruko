<?php

namespace App\Enums;

enum DeleteAccountResult
{
    case Deleted;
    case MainPersonalAccount;
    case LastPersonalAccount;
    case AttachedToProcess;
    case SystemAccount;
    case HasUnsettledTransactions;

    /**
     * Why the account was not deleted, or null when it was.
     */
    public function failureMessage(): ?string
    {
        return match ($this) {
            self::Deleted => null,
            self::MainPersonalAccount => 'Cannot delete your main personal account.',
            self::LastPersonalAccount => 'Cannot delete your last personal account.',
            self::AttachedToProcess => 'Account cannot be deleted because it is attached to an active process.',
            self::SystemAccount => 'This account is managed by Poruko and cannot be deleted.',
            self::HasUnsettledTransactions => 'This account has transactions that are not settled yet. Delete or move them, or wait until their month is settled.',
        };
    }
}
