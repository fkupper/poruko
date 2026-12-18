import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, renderHook, waitFor } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';

const registerTool = vi.fn();
let modelContext: { registerTool: typeof registerTool } | null = { registerTool };
const fetchMcpSettings = vi.fn();

vi.mock('./getModelContext', () => ({
    getModelContext: () => modelContext,
}));

vi.mock('@/api/mcp', () => ({
    fetchMcpSettings: (...args: unknown[]) => fetchMcpSettings(...args),
}));

import { useWebMcpTools } from './useWebMcpTools';

function wrapper({ children }: { children: ReactNode }) {
    const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    return <QueryClientProvider client={client}>{children}</QueryClientProvider>;
}

describe('useWebMcpTools', () => {
    afterEach(() => {
        cleanup();
        registerTool.mockReset();
        fetchMcpSettings.mockReset();
        modelContext = { registerTool };
    });

    it('registers tools for the active space and unregisters on unmount', async () => {
        fetchMcpSettings.mockResolvedValue({
            enabled: true,
            allow_read: true,
            allow_write: false,
            allow_destructive: false,
            post_mode: 'approval_queue',
        });

        const { unmount } = renderHook(() => useWebMcpTools(7), { wrapper });

        await waitFor(() => expect(registerTool).toHaveBeenCalled());
        expect(fetchMcpSettings).toHaveBeenCalledWith(7);
        const signal = registerTool.mock.calls[0][1].signal as AbortSignal;
        expect(signal.aborted).toBe(false);

        unmount();
        expect(signal.aborted).toBe(true);
    });

    it('does nothing when no space is selected', () => {
        renderHook(() => useWebMcpTools(null), { wrapper });
        expect(fetchMcpSettings).not.toHaveBeenCalled();
        expect(registerTool).not.toHaveBeenCalled();
    });

    it('does not fetch settings when the browser has no WebMCP', () => {
        modelContext = null;
        const { result } = renderHook(() => useWebMcpTools(7), { wrapper });
        expect(result.current.supported).toBe(false);
        expect(fetchMcpSettings).not.toHaveBeenCalled();
    });
});
