<?php

namespace App\Http\Requests;

use App\Models\Ledger;
use App\Modules\Ledger\Validation\PendingTransactionReviewRules;
use Illuminate\Foundation\Http\FormRequest;

class BatchReviewPendingTransactionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $ledger = $this->route('ledger');

        return $ledger instanceof Ledger
            && $this->user()?->can('view', $ledger) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $ledger = $this->route('ledger');

        return PendingTransactionReviewRules::batch($ledger instanceof Ledger ? $ledger : null);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pending_transaction_ids.required' => 'Select at least one pending transaction.',
            'pending_transaction_ids.min' => 'Select at least one pending transaction.',
            'pending_transaction_ids.max' => 'No more than 100 transactions may be reviewed at once.',
            'pending_transaction_ids.*.exists' => 'One or more pending transactions do not belong to this ledger.',
        ];
    }
}
