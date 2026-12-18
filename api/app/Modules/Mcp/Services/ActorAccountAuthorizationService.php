<?php

namespace App\Modules\Mcp\Services;

use App\Enums\AccountType;
use App\Models\Account;
use App\Models\Ledger;
use App\Models\User;
use App\Modules\Ledger\Data\CreateAccountData;
use App\Modules\Mcp\Exceptions\McpAuthorizationException;

final class ActorAccountAuthorizationService
{
    public function assertMayUsePayerAccount(User $actor, Account $payer): void
    {
        if (!self::isOwnOrPool($actor, $payer)) {
            throw new McpAuthorizationException(
                'You can only spend from your own personal account or a shared pool account.',
            );
        }
    }

    /**
     * Loads a payer account of the space and checks the actor may spend from it.
     */
    public function payerAccountFor(User $actor, Ledger $ledger, int $accountId): Account
    {
        $payer = Account::query()
            ->where('ledger_id', $ledger->id)
            ->findOrFail($accountId);

        $this->assertMayUsePayerAccount($actor, $payer);

        return $payer;
    }

    /**
     * An agent may only change or delete a transaction or blueprint that is paid from
     * the actor's own personal account or a shared pool account. Records paid from
     * another member's personal account stay with that member, even when the actor
     * is a participant.
     */
    public function assertMayActOnExistingPayer(User $actor, ?Account $payer): void
    {
        if ($payer instanceof Account && self::isOwnOrPool($actor, $payer)) {
            return;
        }

        throw new McpAuthorizationException(
            'You can only change records paid from your own personal account or a shared pool account.',
        );
    }

    public function assertMayMutateAccount(User $actor, Account $account): void
    {
        if ($account->owner_id === null) {
            return;
        }

        if ($account->owner_id !== $actor->id) {
            throw new McpAuthorizationException(
                'You cannot change another member\'s personal account.',
            );
        }
    }

    public function assertMayCreateAccount(User $actor, CreateAccountData $data): void
    {
        if (
            in_array($data->type, [AccountType::UserFunding, AccountType::UserLiability], true)
            && $data->ownerId !== null
            && $data->ownerId !== $actor->id
        ) {
            throw new McpAuthorizationException(
                'You cannot create a personal account for another member.',
            );
        }
    }

    private static function isOwnOrPool(User $actor, Account $payer): bool
    {
        return $payer->type === AccountType::PoolAsset
            || ($payer->type === AccountType::UserFunding && $payer->owner_id === $actor->id);
    }
}
