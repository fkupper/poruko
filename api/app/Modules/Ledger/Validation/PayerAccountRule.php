<?php

namespace App\Modules\Ledger\Validation;

use App\Enums\AccountType;
use App\Models\Account;
use App\Models\Ledger;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Who may pay from which account. A member records spending from their own personal
 * account or from a shared pool account, never from another member's personal account.
 * The same rule applies to REST, WebMCP and MCP.
 *
 * When a record is edited, its current payer stays allowed, so an admin can fix an
 * expense a member paid without being able to move new spending onto that account.
 */
final readonly class PayerAccountRule implements ValidationRule
{
    public const MESSAGE = 'You can only pay from your own personal account or a shared pool account.';

    public function __construct(
        private Ledger $ledger,
        private User $actor,
        private ?int $currentPayerAccountId = null,
    ) {}

    public static function allows(User $actor, Account $payer): bool
    {
        return $payer->type === AccountType::PoolAsset
            || ($payer->type === AccountType::UserFunding && $payer->owner_id === $actor->id);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $account = is_numeric($value)
            ? Account::query()->where('ledger_id', $this->ledger->id)->find((int) $value)
            : null;

        if (!$account instanceof Account) {
            $fail('The selected payer account does not exist in this space.');

            return;
        }

        if ($this->currentPayerAccountId !== null && $account->id === $this->currentPayerAccountId) {
            return;
        }

        if (!self::allows($this->actor, $account)) {
            $fail(self::MESSAGE);
        }
    }
}
