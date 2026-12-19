<?php

namespace App\Modules\Ledger\Data;

final readonly class SettlementIndexFiltersData
{
    public function __construct(
        public int $limit = 12,
    ) {}
}
