import { useQuery } from '@tanstack/react-query';
import { useEffect } from 'react';

import { fetchMcpSettings } from '@/api/mcp';

import { getModelContext } from './getModelContext';
import { registerPorukoTools } from './registerPorukoTools';

/**
 * Exposes Poruko tools to a browser agent through WebMCP, when the browser supports it.
 * Tools follow the active space's MCP settings and re-register when those change.
 */
export function useWebMcpTools(activeLedgerId: number | null): { supported: boolean } {
    const modelContext = getModelContext();
    const supported = modelContext !== null;

    const { data: settings } = useQuery({
        queryKey: ['mcp-settings', activeLedgerId],
        queryFn: () => fetchMcpSettings(activeLedgerId!),
        enabled: supported && activeLedgerId !== null,
    });

    useEffect(() => {
        if (!modelContext || activeLedgerId === null || !settings) {
            return;
        }

        const controller = new AbortController();
        registerPorukoTools(modelContext, activeLedgerId, settings, controller.signal);

        return () => controller.abort();
    }, [modelContext, activeLedgerId, settings]);

    return { supported };
}
