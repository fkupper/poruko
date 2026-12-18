<?php

namespace App\Modules\Ledger\Validation;

/**
 * Validation rules for replacing a member's active financial profile.
 * Shared by the REST FormRequest and the MCP tool.
 */
final class FinancialProfileRules
{
    /**
     * @return array<string, mixed>
     */
    public static function update(): array
    {
        return [
            'incomes' => ['required', 'array', 'min:1'],
            'incomes.*.description' => ['required', 'string', 'max:255'],
            'incomes.*.amount' => ['required', 'integer', 'min:0'],
            'deductions' => ['present', 'array'],
            'deductions.*.description' => ['required', 'string', 'max:255'],
            'deductions.*.amount' => ['required', 'integer', 'min:0'],
        ];
    }
}
