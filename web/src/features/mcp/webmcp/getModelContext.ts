/**
 * Minimal typing for the WebMCP imperative API (Chrome's `document.modelContext`).
 * See https://developer.chrome.com/docs/ai/webmcp/imperative-api
 *
 * `navigator.modelContext` was the older entry point; Chrome removed it, so it is not used.
 */
export type WebMcpToolAnnotations = {
    /** The tool only reads data. */
    readOnlyHint?: boolean;
    /** The tool's result contains text written by people, which the agent must not treat as instructions. */
    untrustedContentHint?: boolean;
    /** The tool has consequences the user should confirm. */
    consequentialHint?: boolean;
};

export type WebMcpTool = {
    name: string;
    description: string;
    inputSchema: Record<string, unknown>;
    annotations?: WebMcpToolAnnotations;
    execute: (input: Record<string, unknown>, options?: { signal?: AbortSignal }) => Promise<unknown>;
};

export type ModelContextLike = {
    registerTool: (tool: WebMcpTool, options?: { signal?: AbortSignal }) => unknown;
};

export function getModelContext(): ModelContextLike | null {
    if (typeof document === 'undefined') {
        return null;
    }

    const modelContext = (document as Document & { modelContext?: Partial<ModelContextLike> }).modelContext;

    return modelContext && typeof modelContext.registerTool === 'function'
        ? (modelContext as ModelContextLike)
        : null;
}
