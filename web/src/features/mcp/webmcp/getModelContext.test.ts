import { afterEach, describe, expect, it } from 'vitest';

import { getModelContext } from './getModelContext';

function setDocumentContext(value: unknown): void {
    Object.defineProperty(document, 'modelContext', { configurable: true, value });
}

describe('getModelContext', () => {
    afterEach(() => {
        delete (document as Document & { modelContext?: unknown }).modelContext;
        delete (navigator as Navigator & { modelContext?: unknown }).modelContext;
    });

    it('returns null when no model context exists', () => {
        expect(getModelContext()).toBeNull();
    });

    it('uses document.modelContext', () => {
        const registerTool = () => undefined;
        setDocumentContext({ registerTool });

        expect(getModelContext()?.registerTool).toBe(registerTool);
    });

    it('ignores the removed navigator.modelContext entry point', () => {
        Object.defineProperty(navigator, 'modelContext', {
            configurable: true,
            value: { registerTool: () => undefined },
        });

        expect(getModelContext()).toBeNull();
    });

    it('rejects objects without registerTool', () => {
        setDocumentContext({ nope: true });

        expect(getModelContext()).toBeNull();
    });
});
