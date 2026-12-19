<?php

namespace App\Http\Requests;

use App\Models\Account;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        $account = $this->route('account');

        return $account instanceof Account
            && $this->user()?->can('update', $account) === true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $account = $this->route('account');
        $codeRules = ['sometimes', 'nullable', 'string', 'max:255'];

        if ($account instanceof Account) {
            $codeRules[] = Rule::unique('accounts', 'code')->ignore($account->id);
        }

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'base_budget' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'balance' => ['sometimes', 'nullable', 'integer', 'min:0'],
            // An account's type and owner decide how every posting on it counts in a
            // settlement, so they are fixed once the account exists.
            'type' => ['prohibited'],
            'owner_id' => ['prohibited'],
            'code' => $codeRules,
            'current_funds' => ['sometimes', 'nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'The account name is required.',
            'type.prohibited' => 'An account\'s type cannot be changed. Create a new account instead.',
            'owner_id.prohibited' => 'An account\'s owner cannot be changed. Create a new account instead.',
            'code.unique' => 'This account code is already in use.',
        ];
    }
}
