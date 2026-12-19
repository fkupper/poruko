/**
 * A random UUID v4, used as an idempotency key so a retried request is not recorded twice.
 * crypto.randomUUID only exists on HTTPS or localhost, and self-hosted installs are often
 * opened over plain HTTP on a LAN address, so fall back to getRandomValues, which works
 * everywhere.
 */
export function newIdempotencyKey(): string {
    if (typeof globalThis.crypto.randomUUID === 'function') {
        return globalThis.crypto.randomUUID();
    }

    const bytes = globalThis.crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');

    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}
