<?php

namespace App\Modules\Ledger\Validation;

use App\Models\Ledger;
use Illuminate\Validation\Rule;

/**
 * Validation rules for approving or rejecting pending proposals in bulk.
 * Shared by the REST FormRequest and the MCP tool.
 */
final class PendingTransactionReviewRules
{
    /**
     * @return array<string, mixed>
     */
    public static function batch(?Ledger $ledger): array
    {
        return [
            'pending_transaction_ids' => ['required', 'array', 'min:1', 'max:100'],
            'pending_transaction_ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('pending_transactions', 'id')->where('ledger_id', $ledger?->id),
            ],
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
