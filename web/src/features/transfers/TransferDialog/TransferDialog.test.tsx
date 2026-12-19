import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { AxiosError, AxiosHeaders } from 'axios';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import type { Account, Ledger, LedgerMember } from '@/api/types';
import { useAuthStore } from '@/stores/authStore';
import { useLedgerStore } from '@/stores/ledgerStore';

import { TransferDialog } from './TransferDialog';

// Radix Select uses pointer capture and scrollIntoView, which jsdom lacks.
Element.prototype.hasPointerCapture ??= () => false;
Element.prototype.releasePointerCapture ??= () => undefined;
Element.prototype.scrollIntoView ??= () => undefined;

const recordTransferMock = vi.fn();
const fetchLedgersMock = vi.fn();
const fetchAccountsMock = vi.fn();
const fetchLedgerMembersMock = vi.fn();

vi.mock('@/api/transfers', () => ({
    recordTransfer: (...args: unknown[]) => recordTransferMock(...args),
}));
vi.mock('@/api/ledgers', () => ({
    fetchLedgers: (...args: unknown[]) => fetchLedgersMock(...args),
}));
vi.mock('@/api/accounts', () => ({
    fetchAccounts: (...args: unknown[]) => fetchAccountsMock(...args),
}));
vi.mock('@/api/members', () => ({
    fetchLedgerMembers: (...args: unknown[]) => fetchLedgerMembersMock(...args),
}));
vi.mock('@/hooks/use-ledger-currency', () => ({
    useLedgerCurrencySymbol: () => '€',
}));

const ledger = (overrides: Partial<Ledger> = {}): Ledger => ({
    id: 7,
    name: 'Home',
    settlement_mode: 'direct_p2p',
    settlement_timezone: 'UTC',
    settlement_cutoff_day: 31,
    settlement_cutoff_time: '00:00:00',
    settlement_auto_execute_enabled: false,
    transfers_require_confirmation: true,
    can_manage_settlements: false,
    created_at: null,
    updated_at: null,
    ...overrides,
});

const accounts: Account[] = [
    { id: 1, ledger_id: 7, owner_id: 10, name: 'Checking', type: 'user_funding', balance: 0 },
    { id: 2, ledger_id: 7, owner_id: 20, name: 'Savings', type: 'user_funding', balance: 0 },
    { id: 3, ledger_id: 7, owner_id: null, name: 'House pot', type: 'pool_asset', balance: 0 },
    { id: 4, ledger_id: 7, owner_id: null, name: 'Space Expense Account', type: 'space_expense', balance: 0 },
];

const members: LedgerMember[] = [
    { id: 10, name: 'Bob', shareable_income: 0, is_active: true },
    { id: 20, name: 'Clara', shareable_income: 0, is_active: true },
];

function renderDialog(props: Partial<React.ComponentProps<typeof TransferDialog>> = {}) {
    const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false }, mutations: { retry: false } } });
    const onOpenChange = vi.fn();
    const onRecorded = vi.fn();

    render(
        <QueryClientProvider client={queryClient}>
            <TransferDialog open onOpenChange={onOpenChange} onRecorded={onRecorded} {...props} />
        </QueryClientProvider>,
    );

    return { onOpenChange, onRecorded };
}

describe('TransferDialog', () => {
    beforeEach(() => {
        recordTransferMock.mockReset();
        fetchLedgersMock.mockResolvedValue([ledger()]);
        fetchAccountsMock.mockResolvedValue(accounts);
        fetchLedgerMembersMock.mockResolvedValue(members);
        useLedgerStore.setState({ activeLedgerId: 7 });
        useAuthStore.setState({
            user: { id: 10, name: 'Bob', email: 'bob@example.test', theme: 'poruko', color_mode: 'light' },
        });
    });

    afterEach(() => cleanup());

    it('records a pre-filled transfer and says the recipient will confirm it', async () => {
        const user = userEvent.setup();
        recordTransferMock.mockResolvedValueOnce({ status: 'awaiting_confirmation', transaction: null, pending_transaction: { id: 5 } });
        const { onRecorded, onOpenChange } = renderDialog({
            draft: { fromAccountId: 1, toAccountId: 2, amount: 5_000, description: 'Bob transfers to Clara' },
            suggestedAmount: 5_000,
        });

        expect(await screen.findByText(/Clara will confirm this transfer/i)).toBeInTheDocument();
        expect(screen.getByLabelText(/^amount$/i)).toHaveValue('50.00');

        await user.click(screen.getByRole('button', { name: /send for confirmation/i }));

        await waitFor(() => {
            expect(recordTransferMock).toHaveBeenCalledWith(7, expect.objectContaining({
                from_account_id: 1,
                to_account_id: 2,
                amount: 5_000,
                description: 'Bob transfers to Clara',
                idempotency_key: expect.stringMatching(/^[0-9a-f-]{36}$/),
            }));
        });
        expect(onRecorded).toHaveBeenCalledWith(expect.objectContaining({ status: 'awaiting_confirmation' }));
        expect(onOpenChange).toHaveBeenCalledWith(false);
    });

    it('needs no confirmation into the pool or when the space turned it off', async () => {
        fetchLedgersMock.mockResolvedValue([ledger({ transfers_require_confirmation: false })]);
        renderDialog({ draft: { fromAccountId: 1, toAccountId: 2, amount: 1_000 } });

        expect(await screen.findByRole('button', { name: /^record transfer$/i })).toBeInTheDocument();
        expect(screen.queryByText(/will confirm this transfer/i)).not.toBeInTheDocument();
    });

    it('offers only my own accounts as the source unless I manage settlements', async () => {
        const user = userEvent.setup();
        renderDialog();

        await user.click(await screen.findByLabelText(/^from$/i));
        expect(await screen.findByRole('option', { name: 'Bob · Checking' })).toBeInTheDocument();
        expect(screen.queryByRole('option', { name: 'Clara · Savings' })).not.toBeInTheDocument();
        expect(screen.queryByRole('option', { name: 'House pot (pool)' })).not.toBeInTheDocument();
        expect(screen.queryByRole('option', { name: /space expense/i })).not.toBeInTheDocument();
    });

    it('shows the server message when recording fails', async () => {
        const user = userEvent.setup();
        recordTransferMock.mockRejectedValueOnce(
            new AxiosError('Request failed with status code 422', '422', undefined, undefined, {
                status: 422,
                statusText: 'Unprocessable Content',
                headers: {},
                config: { headers: new AxiosHeaders() },
                data: { message: 'Invalid.', errors: { date: ['That settlement cycle is already closed. Date the transfer in an open cycle.'] } },
            }),
        );
        renderDialog({ draft: { fromAccountId: 1, toAccountId: 3, amount: 1_000 } });

        await user.click(await screen.findByRole('button', { name: /^record transfer$/i }));

        expect(await screen.findByText(/already closed/i)).toBeInTheDocument();
    });
});
