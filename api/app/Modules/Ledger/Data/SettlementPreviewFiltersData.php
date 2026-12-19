<?php

namespace App\Modules\Ledger\Data;

/**
 * Which cycle to preview: the one containing `date` (Y-m-d), or the next pending one when null.
 */
final readonly class SettlementPreviewFiltersData
{
    public function __construct(
        public ?string $date = null,
    ) {}
}
