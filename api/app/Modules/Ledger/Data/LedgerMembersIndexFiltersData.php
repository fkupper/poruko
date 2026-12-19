<?php

namespace App\Modules\Ledger\Data;

/**
 * List a space's members with their shareable income as of `date` (Y-m-d).
 */
final readonly class LedgerMembersIndexFiltersData
{
    public function __construct(
        public string $date,
    ) {}
}
