<?php

namespace App\Modules\Mcp\Validation;

use App\Enums\AccountType;
use App\Enums\RecurringFrequency;
use App\Enums\TransactionSplitRule;
use App\Models\Ledger;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\Exists;

/**
 * Validation rules for MCP tool input.
 *
 * MCP tools do not go through the REST FormRequests, so they must apply the same
 * ledger scoping: every account and participant id has to belong to the space the
 * tool acts in. These rules mirror StoreTransactionRequest, UpdateTransactionRequest,
 * StoreRecurringTransactionRequest and UpdateRecurringTransactionRequest.
 */
final class McpLedgerRules
{
    public static function payerAccount(Ledger $ledger): Exists
    {
        return Rule::exists('accounts', 'id')
            ->where('ledger_id', $ledger->id)
            ->whereIn('type', AccountType::publicTypes());
    }

    public static function destinationAccount(Ledger $ledger): Exists
    {
        return Rule::exists('accounts', 'id')
            ->where('ledger_id', $ledger->id)
            ->where('type', AccountType::SpaceExpense->value);
    }

    public static function activeMember(Ledger $ledger): Exists
    {
        return Rule::exists('ledger_user', 'user_id')
            ->where('ledger_id', $ledger->id)
            ->whereNull('deleted_at');
    }

    /**
     * Rules for posting or updating a ledger transaction.
     *
     * @return array<string, mixed>
     */
    public static function transaction(Ledger $ledger, mixed $splitRule): array
    {
        $participants = match ($splitRule) {
            TransactionSplitRule::Individual->value => ['required', 'array', 'size:1'],
            TransactionSplitRule::Manual->value => ['required', 'array', 'min:1'],
            default => ['nullable', 'array'],
        };

        return [
            'payer_account_id' => ['required', 'integer', self::payerAccount($ledger)],
            'destination_account_id' => ['required', 'integer', self::destinationAccount($ledger)],
            'amount' => ['required', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:255'],
            'date' => ['required', 'date'],
            'split_rule' => ['required', new Enum(TransactionSplitRule::class)],
            'participants' => $participants,
            'participants.*.user_id' => ['required', 'integer', self::activeMember($ledger)],
            'participants.*.share' => $splitRule === TransactionSplitRule::Manual->value
                ? ['required', 'numeric', 'gt:0']
                : ['nullable', 'numeric', 'min:0'],
        ];
    }

    /**
     * Rules for creating (all required) or updating (all optional) a recurring blueprint.
     *
     * @return array<string, mixed>
     */
    public static function recurring(Ledger $ledger, bool $partial): array
    {
        $presence = $partial ? ['sometimes', 'required'] : ['required'];

        return [
            'payer_account_id' => [...$presence, 'integer', self::payerAccount($ledger)],
            'destination_account_id' => [...$presence, 'integer', self::destinationAccount($ledger)],
            'amount' => [...$presence, 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:255'],
            'split_rule' => [
                ...$presence,
                Rule::in([
                    TransactionSplitRule::Equal->value,
                    TransactionSplitRule::Proportional->value,
                ]),
            ],
            'participants' => ['sometimes', 'nullable', 'array'],
            'participants.*.user_id' => ['required', 'integer', self::activeMember($ledger)],
            'participants.*.share' => ['nullable', 'numeric', 'min:0'],
            'start_date' => [...$presence, 'date'],
            'frequency' => ['sometimes', 'nullable', new Enum(RecurringFrequency::class)],
        ];
    }
}
