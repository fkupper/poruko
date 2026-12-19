<?php

namespace App\Http\Requests;

use App\Models\Ledger;
use App\Models\PendingTransaction;
use App\Models\User;
use App\Modules\Ledger\Validation\LedgerTransactionRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * An agent proposal submitted through the web app (WebMCP). Uses the same ledger-scoped
 * rules as the MCP server tools.
 */
class StorePendingTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $ledger = $this->route('ledger');

        return $ledger instanceof Ledger
            && $this->user()?->can('viewAny', [PendingTransaction::class, $ledger]) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $ledger = $this->route('ledger');
        assert($ledger instanceof Ledger);
        $actor = $this->user();
        assert($actor instanceof User);

        return [
            ...LedgerTransactionRules::transaction($ledger, $actor, $this->input('split_rule')),
            'rationale' => ['nullable', 'string', 'max:2000'],
            'confidence' => ['nullable', 'numeric', 'min:0', 'max:1'],
        ];
    }
}
