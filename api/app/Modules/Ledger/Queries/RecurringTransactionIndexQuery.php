<?php

namespace App\Modules\Ledger\Queries;

use App\Models\Ledger;
use App\Models\RecurringTransaction;
use Illuminate\Database\Eloquent\Collection;

/**
 * Recurring blueprints of a space, filtered by status. Shared by the REST API and MCP.
 */
final class RecurringTransactionIndexQuery
{
    /**
     * @param string|null $status active, previous_version, deleted or all. Null falls back to $includeInactive.
     * @return Collection<int, RecurringTransaction>
     */
    public function execute(Ledger $ledger, ?string $status, bool $includeInactive = true): Collection
    {
        $query = RecurringTransaction::query()
            ->forLedger($ledger->id)
            ->with(['payerAccount', 'destinationAccount'])
            ->orderByDesc('valid_from');

        if ($status === RecurringTransaction::STATUS_ACTIVE) {
            $query->active();
        } elseif ($status === RecurringTransaction::STATUS_PREVIOUS_VERSION) {
            $query->previousVersion();
        } elseif ($status === RecurringTransaction::STATUS_DELETED) {
            $query->onlyTrashed();
        } elseif ($status === 'all' || $includeInactive) {
            $query->withTrashed();
        } else {
            $query->active();
        }

        return $query->get();
    }
}
