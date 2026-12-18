<?php

namespace App\Http\Requests;

use App\Enums\AccountType;
use App\Models\Ledger;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        $ledger = $this->route('ledger');

        return $ledger instanceof Ledger && $this->user()?->can('view', $ledger) === true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $ledger = $this->route('ledger');
        $transferAccount = Rule::exists('accounts', 'id')
            ->where('ledger_id', $ledger instanceof Ledger ? $ledger->id : null)
            ->whereIn('type', [AccountType::UserFunding->value, AccountType::PoolAsset->value]);

        return [
            'from_account_id' => ['required', 'integer', $transferAccount],
            'to_account_id' => ['required', 'integer', 'different:from_account_id', $transferAccount],
            'amount' => ['required', 'integer', 'min:1'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'description' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['required', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'from_account_id.exists' => 'Choose a member or pool account in this space to send from.',
            'to_account_id.exists' => 'Choose a member or pool account in this space to send to.',
            'to_account_id.different' => 'The destination account must differ from the source account.',
            'amount.min' => 'The transfer amount must be greater than zero.',
            'idempotency_key.uuid' => 'The idempotency key must be a valid UUID.',
        ];
    }
}
