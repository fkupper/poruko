import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { fetchAccounts } from '@/api/accounts';
import { fetchLedgers } from '@/api/ledgers';
import { fetchLedgerMembers } from '@/api/members';
import { recordTransfer } from '@/api/transfers';
import type { Account, RecordTransferResult } from '@/api/types';
import { Button } from '@/components/ui/button';
import { CurrencyInput } from '@/components/ui/currency-input';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Field, FieldDescription, FieldError, FieldGroup, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { useLedgerCurrencySymbol } from '@/hooks/use-ledger-currency';
import { apiErrorMessage } from '@/lib/apiError';
import { centsToCurrency } from '@/lib/currency';
import { newIdempotencyKey } from '@/lib/idempotency';
import { useAuthStore } from '@/stores/authStore';
import { useLedgerStore } from '@/stores/ledgerStore';

export interface TransferDraft {
    fromAccountId?: number | null;
    toAccountId?: number | null;
    amount?: number | null;
    description?: string;
}

interface TransferDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Pre-filled values, for example a settlement suggestion. */
    draft?: TransferDraft;
    /** What the settlement suggests; recording more shows a warning but is allowed. */
    suggestedAmount?: number;
    onRecorded?: (result: RecordTransferResult) => void;
}

const isTransferAccount = (account: Account) => account.type === 'user_funding' || account.type === 'pool_asset';

function todayIso(): string {
    const now = new Date();
    const offset = now.getTimezoneOffset() * 60_000;
    return new Date(now.getTime() - offset).toISOString().slice(0, 10);
}

/**
 * Records money moving between members or into the pool. When the space asks for it, a
 * transfer into another member's personal account waits until that member confirms it.
 */
export function TransferDialog({ open, onOpenChange, draft, suggestedAmount, onRecorded }: TransferDialogProps) {
    const queryClient = useQueryClient();
    const activeLedgerId = useLedgerStore((s) => s.activeLedgerId);
    const currentUserId = useAuthStore((s) => s.user?.id ?? null);
    const currencySymbol = useLedgerCurrencySymbol();

    const { data: ledgers } = useQuery({ queryKey: ['ledgers'], queryFn: fetchLedgers });
    const ledger = ledgers?.find((l) => l.id === activeLedgerId) ?? null;

    const { data: accounts } = useQuery({
        queryKey: ['accounts', activeLedgerId],
        queryFn: () => fetchAccounts(activeLedgerId!),
        enabled: open && !!activeLedgerId,
    });
    const { data: members } = useQuery({
        queryKey: ['members', activeLedgerId],
        queryFn: () => fetchLedgerMembers(activeLedgerId!),
        enabled: open && !!activeLedgerId,
    });

    const [fromAccountId, setFromAccountId] = React.useState<number | null>(null);
    const [toAccountId, setToAccountId] = React.useState<number | null>(null);
    const [amount, setAmount] = React.useState<number | null>(null);
    const [date, setDate] = React.useState(todayIso);
    const [description, setDescription] = React.useState('');
    const [idempotencyKey, setIdempotencyKey] = React.useState(newIdempotencyKey);

    // Start from the draft each time the dialog opens (including when it mounts open).
    const [prevOpen, setPrevOpen] = React.useState(false);
    if (open !== prevOpen) {
        setPrevOpen(open);
        if (open) {
            setFromAccountId(draft?.fromAccountId ?? null);
            setToAccountId(draft?.toAccountId ?? null);
            setAmount(draft?.amount ?? null);
            setDate(todayIso());
            setDescription(draft?.description ?? '');
            setIdempotencyKey(newIdempotencyKey());
        }
    }

    const memberName = React.useCallback(
        (userId: number | null | undefined) => members?.find((m) => m.id === userId)?.name ?? null,
        [members],
    );

    const label = React.useCallback(
        (account: Account) => {
            if (account.type === 'pool_asset') return `${account.name} (pool)`;
            const owner = memberName(account.owner_id);
            return owner ? `${owner} · ${account.name}` : account.name;
        },
        [memberName],
    );

    const transferAccounts = React.useMemo(() => (accounts ?? []).filter(isTransferAccount), [accounts]);
    const canManage = ledger?.can_manage_settlements === true;
    const sourceAccounts = React.useMemo(
        () => transferAccounts.filter((a) => canManage || a.owner_id === currentUserId),
        [transferAccounts, canManage, currentUserId],
    );
    const destinationAccounts = React.useMemo(
        () => transferAccounts.filter((a) => a.id !== fromAccountId),
        [transferAccounts, fromAccountId],
    );

    const destination = transferAccounts.find((a) => a.id === toAccountId) ?? null;
    const needsConfirmation =
        ledger?.transfers_require_confirmation === true
        && destination?.owner_id != null
        && destination.owner_id !== currentUserId;

    const amountIsInvalid = amount == null || amount <= 0;
    const exceedsSuggestion = suggestedAmount != null && amount != null && amount > suggestedAmount;

    const mutation = useMutation({
        mutationFn: () =>
            recordTransfer(activeLedgerId!, {
                from_account_id: fromAccountId!,
                to_account_id: toAccountId!,
                amount: amount!,
                date,
                description: description.trim() || undefined,
                idempotency_key: idempotencyKey,
            }),
        onSuccess: (result) => {
            for (const key of ['settlement-preview', 'settlement-periods', 'transactions', 'accounts', 'pending-transactions']) {
                queryClient.invalidateQueries({ queryKey: [key, activeLedgerId] });
            }
            onRecorded?.(result);
            onOpenChange(false);
        },
    });

    const canSubmit =
        !!activeLedgerId && fromAccountId != null && toAccountId != null && !amountIsInvalid && !mutation.isPending;

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (!next) mutation.reset();
                onOpenChange(next);
            }}
        >
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Record a transfer</DialogTitle>
                    <DialogDescription>
                        Money you sent to another member or into the pool. It counts toward this cycle&apos;s
                        settlement.
                    </DialogDescription>
                </DialogHeader>

                <FieldGroup>
                    <Field>
                        <FieldLabel htmlFor="transfer-from">From</FieldLabel>
                        <Select
                            value={fromAccountId != null ? String(fromAccountId) : undefined}
                            onValueChange={(v) => {
                                const id = Number(v);
                                setFromAccountId(id);
                                if (toAccountId === id) setToAccountId(null);
                            }}
                        >
                            <SelectTrigger id="transfer-from" className="w-full">
                                <SelectValue placeholder="Choose an account" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectGroup>
                                    {sourceAccounts.map((a) => (
                                        <SelectItem key={a.id} value={String(a.id)}>
                                            {label(a)}
                                        </SelectItem>
                                    ))}
                                </SelectGroup>
                            </SelectContent>
                        </Select>
                    </Field>

                    <Field>
                        <FieldLabel htmlFor="transfer-to">To</FieldLabel>
                        <Select
                            value={toAccountId != null ? String(toAccountId) : undefined}
                            onValueChange={(v) => setToAccountId(Number(v))}
                        >
                            <SelectTrigger id="transfer-to" className="w-full">
                                <SelectValue placeholder="Choose an account" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectGroup>
                                    {destinationAccounts.map((a) => (
                                        <SelectItem key={a.id} value={String(a.id)}>
                                            {label(a)}
                                        </SelectItem>
                                    ))}
                                </SelectGroup>
                            </SelectContent>
                        </Select>
                        {needsConfirmation && (
                            <FieldDescription>
                                {memberName(destination?.owner_id) ?? 'The recipient'} will confirm this transfer
                                before it counts.
                            </FieldDescription>
                        )}
                    </Field>

                    <Field data-invalid={(amount != null && amountIsInvalid) || undefined}>
                        <FieldLabel htmlFor="transfer-amount">Amount</FieldLabel>
                        <CurrencyInput
                            id="transfer-amount"
                            value={amount}
                            onCentsChange={setAmount}
                            currencySymbol={currencySymbol}
                        />
                        {suggestedAmount != null && (
                            <FieldDescription>
                                Suggested {centsToCurrency(suggestedAmount, currencySymbol)}. You can send less now.
                                {exceedsSuggestion && ' Sending more means the extra is owed back next cycle.'}
                            </FieldDescription>
                        )}
                        {amount != null && amountIsInvalid && (
                            <FieldError>Enter an amount greater than zero.</FieldError>
                        )}
                    </Field>

                    <div className="grid grid-cols-2 gap-3">
                        <Field>
                            <FieldLabel htmlFor="transfer-date">Date</FieldLabel>
                            <Input
                                id="transfer-date"
                                type="date"
                                value={date}
                                max={todayIso()}
                                onChange={(e) => setDate(e.target.value)}
                            />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="transfer-description">Note</FieldLabel>
                            <Input
                                id="transfer-description"
                                value={description}
                                placeholder="Optional"
                                maxLength={255}
                                onChange={(e) => setDescription(e.target.value)}
                            />
                        </Field>
                    </div>
                </FieldGroup>

                {mutation.isError && (
                    <p className="text-xs text-destructive">
                        {apiErrorMessage(mutation.error, 'Failed to record the transfer.')}
                    </p>
                )}

                <DialogFooter>
                    <Button variant="ghost" onClick={() => onOpenChange(false)}>
                        Cancel
                    </Button>
                    <Button disabled={!canSubmit} onClick={() => mutation.mutate()}>
                        {mutation.isPending && <Spinner data-icon="inline-start" />}
                        {needsConfirmation ? 'Send for confirmation' : 'Record transfer'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
