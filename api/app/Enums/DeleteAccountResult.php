<?php

namespace App\Enums;

enum DeleteAccountResult
{
    case Deleted;
    case MainPersonalAccount;
    case LastPersonalAccount;
    case AttachedToProcess;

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
        };
    }
}
