<?php

namespace App\Http\Requests;

use App\Enums\TransactionType;
use App\Models\Ledger;
use App\Models\Transaction;
use App\Models\User;
use App\Modules\Ledger\Validation\LedgerTransactionRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $transaction = $this->route('transaction');

        return $transaction instanceof Transaction
            && $this->user()?->can('update', $transaction) === true;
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

        $transaction = $this->route('transaction');

        return [
            ...LedgerTransactionRules::transaction(
                $ledger,
                $actor,
                $this->input('split_rule'),
                $transaction instanceof Transaction ? $transaction->payer_account_id : null,
            ),
            'type' => ['nullable', Rule::in([TransactionType::Manual->value])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'payer_account_id.required' => 'The payer account is required.',
            'destination_account_id.required' => 'The destination account is required.',
            'destination_account_id.exists' => 'The selected destination account must be a Space Expense account in this ledger.',
            'amount.required' => 'The amount is required.',
            'amount.min' => 'The amount must be greater than zero.',
            'date.required' => 'The transaction date is required.',
            'split_rule.required' => 'The split rule is required.',
            'participants.required' => 'Participants are required for the selected split rule.',
            'participants.min' => 'Manual split requires at least one participant.',
            'participants.size' => 'Individual split requires exactly one participant.',
            'participants.*.share.gt' => 'Manual split shares are relative weights and must be greater than zero.',
            'participants.*.user_id.exists' => 'One or more selected participants do not exist or are not members of this ledger.',
        ];
    }
}
