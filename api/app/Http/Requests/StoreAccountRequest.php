<?php

namespace App\Http\Requests;

use App\Enums\AccountType;
use App\Models\Account;
use App\Models\Ledger;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        $ledger = $this->route('ledger');

        return $ledger instanceof Ledger
            && $this->user()?->can('create', [Account::class, $ledger]) === true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('type') === AccountType::UserFunding->value && empty($this->input('owner_id'))) {
            $this->merge([
                'owner_id' => $this->user()?->id,
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // Liability and clearing accounts are created by Poruko itself for each member.
            'type' => ['required', Rule::in(AccountType::publicTypes())],
            // A personal account always belongs to the member who creates it; shared
            // pool and expense accounts have no owner.
            'owner_id' => [
                'nullable',
                'integer',
                'prohibited_unless:type,' . AccountType::UserFunding->value,
                Rule::in([$this->user()?->id]),
            ],
            'base_budget' => ['nullable', 'integer', 'min:0'],
            'balance' => ['nullable', 'integer', 'min:0'],
            'code' => ['nullable', 'string', 'max:255', 'unique:accounts,code'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'The account name is required.',
            'type.required' => 'The account type is required.',
            'type.in' => 'Choose a pool, shared expense or personal account.',
            'owner_id.in' => 'You can only create personal accounts for yourself.',
            'owner_id.prohibited_unless' => 'Only personal accounts have an owner.',
            'code.unique' => 'This account code is already in use.',
        ];
    }
}
