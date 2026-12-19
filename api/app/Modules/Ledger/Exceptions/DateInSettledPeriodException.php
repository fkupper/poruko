<?php

namespace App\Modules\Ledger\Exceptions;

/**
 * A transaction was dated inside a settlement cycle that is already settled.
 */
class DateInSettledPeriodException extends InvalidLedgerPostingException
{
    public function __construct(string $lastSettledPeriodEnd)
    {
        parent::__construct(
            "Transactions up to {$lastSettledPeriodEnd} are already settled. Date this one after {$lastSettledPeriodEnd}.",
        );
    }
}
