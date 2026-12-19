<?php

namespace App\Modules\Ledger\Data;

final readonly class UpdateAccountData
{
    public function __construct(
        public ?string $name = null,
        public ?int $baseBudget = null,
        public ?string $code = null,
        public ?int $currentFunds = null,
    ) {}

    /**
     * @param array<string, mixed> $validated
     */
    public static function fromArray(array $validated): self
    {
        $baseBudgetRaw = $validated['base_budget'] ?? $validated['balance'] ?? null;

        return new self(
            name: isset($validated['name']) ? (string) $validated['name'] : null,
            baseBudget: $baseBudgetRaw !== null ? (int) $baseBudgetRaw : null,
            code: isset($validated['code']) ? (string) $validated['code'] : null,
            currentFunds: isset($validated['current_funds']) ? (int) $validated['current_funds'] : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [];

        if ($this->name !== null) {
            $data['name'] = $this->name;
        }

        if ($this->baseBudget !== null) {
            $data['base_budget'] = $this->baseBudget;
        }

        if ($this->code !== null) {
            $data['code'] = $this->code;
        }

        return $data;
    }
}
