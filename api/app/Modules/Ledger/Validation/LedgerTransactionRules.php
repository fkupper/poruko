<?php

namespace App\Modules\Ledger\Validation;

use App\Enums\AccountType;
use App\Enums\RecurringFrequency;
use App\Enums\TransactionSplitRule;
use App\Models\Ledger;
use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\Exists;

/**
 * Space-scoped validation rules for transactions and recurring blueprints.
 *
 * Shared by the REST FormRequests and the MCP tools so both entry points apply the
 * same checks: every account and participant id must belong to the space, and the
 * actor may only pay from their own personal account or a pool account.
 */
final class LedgerTransactionRules
{
    public static function payerAccount(Ledger $ledger, User $actor, ?int $currentPayerAccountId = null): PayerAccountRule
    {
        return new PayerAccountRule($ledger, $actor, $currentPayerAccountId);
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
    public static function transaction(Ledger $ledger, User $actor, mixed $splitRule, ?int $currentPayerAccountId = null): array
    {
        $participants = match ($splitRule) {
            TransactionSplitRule::Individual->value => ['required', 'array', 'size:1'],
            TransactionSplitRule::Manual->value => ['required', 'array', 'min:1'],
            default => ['nullable', 'array'],
        };

        return [
            'payer_account_id' => ['required', 'integer', self::payerAccount($ledger, $actor, $currentPayerAccountId)],
            'destination_account_id' => ['required', 'integer', self::destinationAccount($ledger)],
            'amount' => ['required', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:255'],
            'date' => ['required', 'date'],
            'split_rule' => ['required', new Enum(TransactionSplitRule::class)],
            'participants' => $participants,
            'participants.*.user_id' => ['required', 'integer', 'exists:users,id', self::activeMember($ledger)],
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
    public static function recurring(Ledger $ledger, User $actor, bool $partial, ?int $currentPayerAccountId = null): array
    {
        $presence = $partial ? ['sometimes', 'required'] : ['required'];

        return [
            'payer_account_id' => [...$presence, 'integer', self::payerAccount($ledger, $actor, $currentPayerAccountId)],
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
            'participants' => [...($partial ? ['sometimes'] : []), 'nullable', 'array'],
            'participants.*.user_id' => ['required', 'integer', 'exists:users,id', self::activeMember($ledger)],
            'participants.*.share' => ['nullable', 'numeric', 'min:0'],
            'start_date' => [...$presence, 'date'],
            'frequency' => [...($partial ? ['sometimes'] : []), 'nullable', new Enum(RecurringFrequency::class)],
        ];
    }
}
