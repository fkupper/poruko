<?php

namespace App\Modules\Ledger\Data;

/**
 * Names a settlement cycle by its last day (Y-m-d).
 */
final readonly class SettlementPeriodEndData
{
    public function __construct(
        public string $periodEnd,
    ) {}
}
