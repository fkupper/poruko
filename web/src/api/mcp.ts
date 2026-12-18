import client from '@/api/client';

export type McpPostMode = 'direct' | 'approval_queue';

export interface McpSettings {
    enabled: boolean;
    allow_read: boolean;
    allow_write: boolean;
    allow_destructive: boolean;
    post_mode: McpPostMode;
}

export interface UpdateMcpSettingsPayload extends McpSettings {
    destructive_ack?: boolean;
}

export interface McpActionLog {
    id: number;
    user_id: number;
    user_name?: string | null;
    ledger_id: number | null;
    access_token_id?: number | null;
    tool_name: string;
    operation: 'read' | 'write' | 'destructive';
    request_payload: Record<string, unknown> | null;
    response_status: string;
    duration_ms: number;
    created_at: string | null;
}

export interface McpToken {
    id: number;
    name: string;
    last_used_at: string | null;
    created_at: string | null;
    expires_at: string | null;
}

export interface McpClientConfig {
    url: string;
    headers: {
        Authorization: string;
    };
    cursor: {
        mcpServers: {
            poruko: {
                url: string;
                headers: {
                    Authorization: string;
                };
            };
        };
    };
    claude: {
        mcpServers: {
            poruko: {
                type: 'http';
                url: string;
                headers: {
                    Authorization: string;
                };
            };
        };
    };
}

export interface McpTokenListResponse {
    data: McpToken[];
    meta: {
        mcp_url: string;
        authorization_header: string;
        max_active_keys?: number;
    };
}

export interface CreatedMcpTokenResponse {
    data: McpToken;
    meta: {
        token: string;
        mcp_url: string;
        authorization_header: string;
        client_config: McpClientConfig;
    };
}

export async function fetchMcpSettings(ledgerId: number): Promise<McpSettings> {
    const { data } = await client.get<{ data: McpSettings }>(`/ledgers/${ledgerId}/mcp-settings`);
    return data.data;
}

export async function updateMcpSettings(
    ledgerId: number,
    payload: UpdateMcpSettingsPayload,
): Promise<McpSettings> {
    const { data } = await client.put<{ data: McpSettings }>(`/ledgers/${ledgerId}/mcp-settings`, payload);
    return data.data;
}

export async function fetchMcpActionLogs(
    ledgerId: number,
    params?: { page?: number; per_page?: number },
): Promise<{ data: McpActionLog[]; meta?: { current_page: number; last_page: number; total: number } }> {
    const { data } = await client.get<{
        data: McpActionLog[];
        meta?: { current_page: number; last_page: number; total: number };
    }>(`/ledgers/${ledgerId}/mcp-action-logs`, { params });

    return data;
}

export async function fetchMcpTokens(): Promise<McpTokenListResponse> {
    const { data } = await client.get<McpTokenListResponse>('/mcp-tokens');
    return data;
}

export async function createMcpToken(
    name: string,
    expiresInDays = 90,
): Promise<CreatedMcpTokenResponse> {
    const { data } = await client.post<CreatedMcpTokenResponse>('/mcp-tokens', {
        name,
        expires_in_days: expiresInDays,
    });
    return data;
}

export async function revokeMcpToken(tokenId: number): Promise<void> {
    await client.delete(`/mcp-tokens/${tokenId}`);
}
