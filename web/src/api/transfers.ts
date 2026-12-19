import client from '@/api/client';
import type { RecordTransferPayload, RecordTransferResult } from '@/api/types';

export async function recordTransfer(ledgerId: number, payload: RecordTransferPayload): Promise<RecordTransferResult> {
    const { data } = await client.post<{ data: RecordTransferResult }>(`/ledgers/${ledgerId}/transfers`, payload);
    return data.data;
}
