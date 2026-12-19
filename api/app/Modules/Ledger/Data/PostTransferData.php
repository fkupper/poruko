<?php

namespace App\Modules\Ledger\Data;

use App\Models\Account;

/**
 * A transfer that has passed every check and is ready to be written to the ledger.
 */
final readonly class PostTransferData
{
    /**
     * @param array<string, mixed> $sourceMetadata
     */
    public function __construct(
        public Account $from,
        public Account $to,
        public int $amount,
        public string $date,
        public string $description,
        public ?string $idempotencyKey = null,
        public array $sourceMetadata = [],
    ) {}
}
