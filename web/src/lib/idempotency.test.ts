import { afterEach, describe, expect, it } from 'vitest';

import { newIdempotencyKey } from './idempotency';

const UUID_V4 = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;

describe('newIdempotencyKey', () => {
    const randomUUID = globalThis.crypto.randomUUID;

    afterEach(() => {
        Object.defineProperty(globalThis.crypto, 'randomUUID', { value: randomUUID, configurable: true });
    });

    it('returns a UUID v4', () => {
        expect(newIdempotencyKey()).toMatch(UUID_V4);
    });

    it('works without crypto.randomUUID (plain HTTP installs)', () => {
        Object.defineProperty(globalThis.crypto, 'randomUUID', { value: undefined, configurable: true });

        const key = newIdempotencyKey();

        expect(key).toMatch(UUID_V4);
        expect(newIdempotencyKey()).not.toBe(key);
    });
});
