<?php

namespace App\Modules\Ledger\Services;

use App\Models\Ledger;
use App\Modules\Ledger\Exceptions\DateInSettledPeriodException;

/**
 * Every write to a space's ledger takes the space lock first, so it cannot interleave with
 * a settlement being executed, and then checks its date against the settled cycles.
 * Call these inside the write's database transaction.
 */
final readonly class LedgerWriteLock
{
    public function __construct(
        private SettlementCycleService $settlementCycleService,
    ) {}

    public function lock(int $ledgerId): Ledger
    {
        /** @var Ledger $ledger */
        return Ledger::query()->whereKey($ledgerId)->lockForUpdate()->firstOrFail();
    }

    /**
     * @throws DateInSettledPeriodException when the date falls in a settled cycle
     */
    public function lockForDate(int $ledgerId, string $date): Ledger
    {
        $ledger = $this->lock($ledgerId);
        $this->settlementCycleService->assertDateIsOpen($ledger, $date);

        return $ledger;
    }
}
