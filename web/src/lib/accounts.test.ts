import { describe, expect, it } from 'vitest';
import type { Account } from '@/api/types';
import { canPayFrom, payableAccounts } from './accounts';

const account = (id: number, type: Account['type'], owner_id: number | null): Account => ({
    id,
    ledger_id: 1,
    owner_id,
    name: `Account ${id}`,
    type,
    balance: 0,
});

const mine = account(1, 'user_funding', 7);
const theirs = account(2, 'user_funding', 8);
const pool = account(3, 'pool_asset', null);
const expense = account(4, 'space_expense', null);
const liability = account(5, 'user_liability', 7);

describe('canPayFrom', () => {
    it('allows own personal accounts and pools only', () => {
        expect(canPayFrom(mine, 7)).toBe(true);
        expect(canPayFrom(pool, 7)).toBe(true);
        expect(canPayFrom(theirs, 7)).toBe(false);
        expect(canPayFrom(expense, 7)).toBe(false);
        expect(canPayFrom(liability, 7)).toBe(false);
    });

    it('allows no personal account without a user', () => {
        expect(canPayFrom(mine, null)).toBe(false);
    });
});

describe('payableAccounts', () => {
    it('keeps the current payer of a record being edited', () => {
        const all = [mine, theirs, pool, expense];
        expect(payableAccounts(all, 7).map((a) => a.id)).toEqual([1, 3]);
        expect(payableAccounts(all, 7, 2).map((a) => a.id)).toEqual([1, 2, 3]);
    });
});
