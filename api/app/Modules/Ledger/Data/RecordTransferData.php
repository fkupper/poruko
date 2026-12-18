<?php

namespace App\Modules\Ledger\Data;

final readonly class RecordTransferData
{
    public function __construct(
        public int $fromAccountId,
        public int $toAccountId,
        public int $amount,
        public string $idempotencyKey,
        public ?string $date = null,
        public ?string $description = null,
    ) {}

    /**
     * @param array<string, mixed> $validated
     */
    public static function fromArray(array $validated): self
    {
        return new self(
            fromAccountId: (int) $validated['from_account_id'],
            toAccountId: (int) $validated['to_account_id'],
            amount: (int) $validated['amount'],
            idempotencyKey: (string) $validated['idempotency_key'],
            date: isset($validated['date']) ? (string) $validated['date'] : null,
            description: isset($validated['description']) && $validated['description'] !== ''
                ? (string) $validated['description']
                : null,
        );
    }
}
