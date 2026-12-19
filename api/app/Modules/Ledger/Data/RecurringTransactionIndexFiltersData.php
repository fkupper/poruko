<?php

namespace App\Modules\Ledger\Data;

final readonly class RecurringTransactionIndexFiltersData
{
    /**
     * @param string|null $status active, previous_version, deleted or all. Null falls back to $includeInactive.
     */
    public function __construct(
        public ?string $status = null,
        public bool $includeInactive = true,
    ) {}
}
