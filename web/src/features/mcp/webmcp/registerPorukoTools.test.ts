import { afterEach, describe, expect, it, vi } from 'vitest';

import type { McpSettings } from '@/api/mcp';

const get = vi.fn();
const post = vi.fn();

vi.mock('@/api/client', () => ({
    default: {
        get: (...args: unknown[]) => get(...args),
        post: (...args: unknown[]) => post(...args),
    },
}));

vi.mock('@/stores/authStore', () => ({
    useAuthStore: { getState: () => ({ user: { id: 42 } }) },
}));

import { buildPorukoTools, registerPorukoTools } from './registerPorukoTools';

const allOn: McpSettings = {
    enabled: true,
    allow_read: true,
    allow_write: true,
    allow_destructive: true,
    post_mode: 'direct',
};

function names(settings: McpSettings): string[] {
    return buildPorukoTools(7, settings).map((tool) => tool.name);
}

describe('buildPorukoTools', () => {
    afterEach(() => {
        get.mockReset();
        post.mockReset();
    });

    it('exposes nothing when MCP is disabled', () => {
        expect(names({ ...allOn, enabled: false })).toEqual([]);
    });

    it('exposes only the propose tool when reads are off', () => {
        expect(names({ ...allOn, allow_read: false })).toEqual(['poruko_propose_transaction']);
    });

    it('hides the propose tool when writes are off', () => {
        expect(names({ ...allOn, allow_write: false })).not.toContain('poruko_propose_transaction');
    });

    it('never exposes posting, approving, deleting or settings tools', () => {
        const all = names(allOn);
        expect(all).toHaveLength(9);
        for (const name of all) {
            expect(name).not.toMatch(/approve|delete|settings|post_transaction|reject|confirm/);
        }
    });

    it('marks reads as read-only and the proposal as consequential', () => {
        const tools = buildPorukoTools(7, allOn);
        const propose = tools.find((tool) => tool.name === 'poruko_propose_transaction');
        expect(propose?.annotations).toEqual({ consequentialHint: true });
        for (const tool of tools.filter((t) => t !== propose)) {
            expect(tool.annotations?.readOnlyHint).toBe(true);
        }
    });

    it('tags read calls so the server can gate and log them', async () => {
        get.mockResolvedValue({ data: { data: [] } });
        const tool = buildPorukoTools(7, allOn).find((t) => t.name === 'poruko_list_accounts')!;

        await tool.execute({});

        expect(get).toHaveBeenCalledWith('/ledgers/7/accounts', expect.objectContaining({
            headers: { 'X-Poruko-Agent': 'webmcp', 'X-Poruko-Agent-Tool': 'list_accounts' },
        }));
    });

    it('only reads the signed-in user financial profile', async () => {
        get.mockResolvedValue({ data: { data: {} } });
        const tool = buildPorukoTools(7, allOn).find((t) => t.name === 'poruko_get_my_financial_profile')!;

        await tool.execute({ user_id: 99 });

        expect(get.mock.calls[0][0]).toBe('/ledgers/7/users/42/financial-profile/active');
    });

    it('rejects a non-numeric transaction id before calling the API', async () => {
        const tool = buildPorukoTools(7, allOn).find((t) => t.name === 'poruko_show_transaction')!;

        await expect(tool.execute({ transaction_id: '../settings' })).rejects.toThrow('positive whole number');
        expect(get).not.toHaveBeenCalled();
    });

    it('sends proposals to the pending queue endpoint with agent headers', async () => {
        post.mockResolvedValue({ data: { data: { id: 1 } } });
        const tool = buildPorukoTools(7, allOn).find((t) => t.name === 'poruko_propose_transaction')!;

        await tool.execute({ amount: 100 });

        expect(post).toHaveBeenCalledWith(
            '/ledgers/7/pending-transactions',
            { amount: 100 },
            expect.objectContaining({
                headers: { 'X-Poruko-Agent': 'webmcp', 'X-Poruko-Agent-Tool': 'propose_transaction' },
            }),
        );
    });
});

describe('registerPorukoTools', () => {
    it('registers each tool with the abort signal', () => {
        const registerTool = vi.fn().mockResolvedValue(undefined);
        const controller = new AbortController();

        registerPorukoTools({ registerTool }, 7, allOn, controller.signal);

        expect(registerTool).toHaveBeenCalledTimes(9);
        expect(registerTool.mock.calls[0][1]).toEqual({ signal: controller.signal });
    });

    it('survives a registration that rejects', async () => {
        const registerTool = vi.fn().mockRejectedValue(new Error('duplicate'));

        expect(() => registerPorukoTools({ registerTool }, 7, allOn, new AbortController().signal)).not.toThrow();
        await Promise.resolve();
    });
});
