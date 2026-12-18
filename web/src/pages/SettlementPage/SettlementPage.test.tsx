import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { useAuthStore } from '@/stores/authStore';
import { useLedgerStore } from '@/stores/ledgerStore';

import SettlementPage from './SettlementPage';

const fetchSettlementPreviewMock = vi.fn();
const fetchSettlementPeriodsMock = vi.fn();

vi.mock('@/api/settlements', () => ({
    fetchSettlementPreview: (...args: unknown[]) => fetchSettlementPreviewMock(...args),
    fetchSettlementPeriods: (...args: unknown[]) => fetchSettlementPeriodsMock(...args),
    executeSettlement: vi.fn(),
}));

vi.mock('@/hooks/use-ledger-currency', () => ({
    useLedgerCurrencySymbol: () => '€',
}));

vi.mock('@/api/ledgers', () => ({
    fetchLedgers: () => Promise.resolve([{ id: 1, can_manage_settlements: false, transfers_require_confirmation: true }]),
}));

vi.mock('@/features/transfers/TransferDialog/TransferDialog', () => ({
    TransferDialog: ({ open, draft }: { open: boolean; draft?: { fromAccountId?: number; amount?: number } }) =>
        open ? <div>Transfer dialog from {draft?.fromAccountId} for {draft?.amount}</div> : null,
}));

vi.mock('@/features/transactions/TransactionsTable/TransactionsTable', () => ({
    TransactionsTable: () => <div>Transactions table</div>,
}));

function createTestQueryClient() {
    return new QueryClient({
        defaultOptions: {
            queries: { retry: false },
            mutations: { retry: false },
        },
    });
}

function renderSettlementPage() {
    const queryClient = createTestQueryClient();
    return render(
        <QueryClientProvider client={queryClient}>
            <MemoryRouter>
                <SettlementPage />
            </MemoryRouter>
        </QueryClientProvider>,
    );
}

describe('SettlementPage', () => {
    beforeEach(() => {
        fetchSettlementPreviewMock.mockReset();
        fetchSettlementPeriodsMock.mockReset();
        useLedgerStore.setState({ activeLedgerId: 1 });
        useAuthStore.setState({
            user: { id: 10, name: 'Bob', email: 'bob@example.test', theme: 'poruko', color_mode: 'light' },
        });
    });

    afterEach(() => {
        cleanup();
    });

    it('shows loading skeletons while preview is pending', () => {
        fetchSettlementPeriodsMock.mockReturnValue(new Promise(() => undefined));
        fetchSettlementPreviewMock.mockReturnValue(new Promise(() => undefined));

        renderSettlementPage();

        expect(screen.getByText(/End-of-Month Settlement Engine/i)).toBeInTheDocument();
        expect(document.querySelectorAll('[data-slot="skeleton"]').length).toBeGreaterThan(0);
    });

    it('shows balanced empty state when there are no required transfers', async () => {
        fetchSettlementPeriodsMock.mockResolvedValueOnce([]);
        fetchSettlementPreviewMock.mockResolvedValueOnce({
            period_start: '2026-07-01',
            period_end: '2026-07-31',
            settlement_mode: 'direct_p2p',
            is_settled: false,
            executed_at: null,
            summary: {
                total_shared_spend: 0,
                pool_base_budget: 0,
                pool_current_balance: 0,
            },
            required_transfers: [],
            user_breakdowns: [],
        });

        renderSettlementPage();

        await waitFor(() => {
            expect(screen.getByText(/All members are completely balanced/i)).toBeInTheDocument();
        });
    });

    it('shows names and offers Pay now only for my own suggested transfers', async () => {
        const user = userEvent.setup();
        fetchSettlementPeriodsMock.mockResolvedValue([]);
        fetchSettlementPreviewMock.mockResolvedValue({
            period_start: '2026-07-01',
            period_end: '2026-07-31',
            settlement_mode: 'direct_p2p',
            is_settled: false,
            executed_at: null,
            summary: { total_shared_spend: 9_000, pool_base_budget: 0, pool_current_balance: 0 },
            required_transfers: [
                {
                    from_account_id: 1,
                    to_account_id: 2,
                    amount: 5_000,
                    instruction: 'Bob transfers to Clara',
                    from_account_name: 'Bob Checking',
                    to_account_name: 'Clara Savings',
                    from_account_owner_id: 10,
                    to_account_owner_id: 20,
                },
                {
                    from_account_id: 3,
                    to_account_id: 2,
                    amount: 4_000,
                    instruction: 'Dana transfers to Clara',
                    from_account_name: 'Dana Checking',
                    to_account_name: 'Clara Savings',
                    from_account_owner_id: 30,
                    to_account_owner_id: 20,
                },
            ],
            user_breakdowns: [],
        });

        renderSettlementPage();

        expect(await screen.findByText('From Bob Checking to Clara Savings')).toBeInTheDocument();
        expect(screen.getByText('From Dana Checking to Clara Savings')).toBeInTheDocument();
        const payButtons = screen.getAllByRole('button', { name: /pay now/i });
        expect(payButtons).toHaveLength(1);

        await user.click(payButtons[0]);

        expect(screen.getByText('Transfer dialog from 1 for 5000')).toBeInTheDocument();
    });
});
