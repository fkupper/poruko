<?php

namespace App\Modules\Ledger\Data;

/**
 * A settlement cycle, from its first day to its last (both Y-m-d, inclusive).
 */
final readonly class SettlementPeriodData
{
    public function __construct(
        public string $periodStart,
        public string $periodEnd,
    ) {}

    /**
     * @param array{period_start:string, period_end:string} $period
     */
    public static function fromArray(array $period): self
    {
        return new self(
            periodStart: $period['period_start'],
            periodEnd: $period['period_end'],
        );
    }
}
