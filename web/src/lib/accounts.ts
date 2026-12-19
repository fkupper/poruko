import type { Account } from '@/api/types';

/**
 * Mirrors the server's payer rule: a member pays from their own personal account or a
 * shared pool account, never from another member's personal account.
 */
export function canPayFrom(account: Account, userId: number | null | undefined): boolean {
    if (account.type === 'pool_asset') return true;
    return account.type === 'user_funding' && userId != null && account.owner_id === userId;
}

/**
 * Accounts the user may pick as payer. When editing a record, its current payer stays
 * selectable even if it is another member's account, because the server keeps it allowed.
 */
export function payableAccounts(
    accounts: Account[] | undefined,
    userId: number | null | undefined,
    currentPayerAccountId: number | null = null,
): Account[] {
    return (accounts ?? []).filter(
        (account) => canPayFrom(account, userId) || account.id === currentPayerAccountId,
    );
}
