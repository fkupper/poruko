import client from '@/api/client';
import type { McpActionLog } from '@/api/mcp';
import type {
    Account,
    FinancialProfile,
    PendingTransaction,
    RecurringBlueprint,
    SettlementPreview,
    Transaction,
} from '@/api/types';

/**
 * API calls made on behalf of a browser (WebMCP) agent.
 *
 * Every call is tagged so the server applies the space's MCP flags, refuses endpoints
 * outside the agent allowlist and records the call in the MCP action log.
 */
export const AGENT_HEADER = 'X-Poruko-Agent';
export const AGENT_TOOL_HEADER = 'X-Poruko-Agent-Tool';

function agentHeaders(tool: string): Record<string, string> {
    return { [AGENT_HEADER]: 'webmcp', [AGENT_TOOL_HEADER]: tool };
}

async function agentGet<T>(tool: string, url: string, signal?: AbortSignal, params?: object): Promise<T> {
    const { data } = await client.get<{ data: T }>(url, { headers: agentHeaders(tool), signal, params });
    return data.data;
}

export const agentApi = {
    listAccounts: (ledgerId: number, signal?: AbortSignal) =>
        agentGet<Account[]>('list_accounts', `/ledgers/${ledgerId}/accounts`, signal),

    listTransactions: (ledgerId: number, signal?: AbortSignal) =>
        agentGet<Transaction[]>('list_transactions', `/ledgers/${ledgerId}/transactions`, signal),

    showTransaction: (ledgerId: number, transactionId: number, signal?: AbortSignal) =>
        agentGet<Transaction>('show_transaction', `/ledgers/${ledgerId}/transactions/${transactionId}`, signal),

    listPending: (ledgerId: number, signal?: AbortSignal) =>
        agentGet<PendingTransaction[]>('list_pending', `/ledgers/${ledgerId}/pending-transactions`, signal),

    listRecurring: (ledgerId: number, signal?: AbortSignal) =>
        agentGet<RecurringBlueprint[]>('list_recurring', `/ledgers/${ledgerId}/recurring-transactions`, signal, {
            status: 'all',
        }),

    ownFinancialProfile: (ledgerId: number, userId: number, signal?: AbortSignal) =>
        agentGet<FinancialProfile>(
            'get_financial_profile',
            `/ledgers/${ledgerId}/users/${userId}/financial-profile/active`,
            signal,
        ),

    previewSettlement: (ledgerId: number, signal?: AbortSignal) =>
        agentGet<SettlementPreview>('preview_settlement', `/ledgers/${ledgerId}/settlements/preview`, signal),

    listActionLogs: (ledgerId: number, signal?: AbortSignal) =>
        agentGet<McpActionLog[]>('list_mcp_action_logs', `/ledgers/${ledgerId}/mcp-action-logs`, signal),

    proposeTransaction: async (
        ledgerId: number,
        payload: Record<string, unknown>,
        signal?: AbortSignal,
    ): Promise<PendingTransaction> => {
        const { data } = await client.post<{ data: PendingTransaction }>(
            `/ledgers/${ledgerId}/pending-transactions`,
            payload,
            { headers: agentHeaders('propose_transaction'), signal },
        );
        return data.data;
    },
};
