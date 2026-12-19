<?php

namespace App\Http\Requests;

use App\Models\Ledger;
use App\Models\RecurringTransaction;
use App\Models\User;
use App\Modules\Ledger\Validation\LedgerTransactionRules;
use Illuminate\Foundation\Http\FormRequest;

class UpdateRecurringTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $recurringTransaction = $this->route('recurringTransaction');

        return $this->user()?->can('update', $recurringTransaction) === true;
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
        $actor = $this->user();
        assert($actor instanceof User);

        $blueprint = $this->route('recurringTransaction');

        return LedgerTransactionRules::recurring(
            $ledger,
            $actor,
            partial: true,
            currentPayerAccountId: $blueprint instanceof RecurringTransaction ? $blueprint->payer_account_id : null,
        );
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'destination_account_id.exists' => 'The selected destination account must be a Space Expense account in this ledger.',
            'amount.min' => 'The amount must be greater than zero.',
            'split_rule.in' => 'Recurring transactions only support equal or proportional split rules.',
            'participants.*.user_id.exists' => 'One or more selected participants do not exist or are not members of this ledger.',
        ];
    }
}
