<?php

namespace App\Modules\Ledger\Data;

/**
 * Which pending transactions a reviewer approves or rejects, and why (rejections only).
 */
final readonly class ReviewPendingTransactionsData
{
    /**
     * @param list<int> $pendingTransactionIds
     */
    public function __construct(
        public array $pendingTransactionIds,
        public ?string $reason = null,
    ) {}
}
