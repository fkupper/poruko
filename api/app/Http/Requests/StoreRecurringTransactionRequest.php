<?php

namespace App\Http\Requests;

use App\Models\Ledger;
use App\Models\RecurringTransaction;
use App\Modules\Ledger\Validation\LedgerTransactionRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreRecurringTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $ledger = $this->route('ledger');

        return $ledger instanceof Ledger
            && $this->user()?->can('create', [RecurringTransaction::class, $ledger]) === true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $ledger = $this->route('ledger');
        assert($ledger instanceof Ledger);

        return LedgerTransactionRules::recurring($ledger, partial: false);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'payer_account_id.required' => 'The payer account is required.',
            'payer_account_id.exists' => 'The selected payer account does not exist in this ledger.',
            'destination_account_id.required' => 'The destination account is required.',
            'destination_account_id.exists' => 'The selected destination account must be a Space Expense account in this ledger.',
            'amount.required' => 'The amount is required.',
            'amount.min' => 'The amount must be greater than zero.',
            'start_date.required' => 'The start date is required.',
            'split_rule.required' => 'The split rule is required.',
            'split_rule.in' => 'Recurring transactions only support equal or proportional split rules.',
            'participants.*.user_id.exists' => 'One or more selected participants do not exist or are not members of this ledger.',
        ];
    }
}
