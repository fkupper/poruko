<?php

namespace App\Modules\Ledger\Queries;

use App\Models\Ledger;
use App\Models\RecurringTransaction;
use App\Modules\Ledger\Data\RecurringTransactionIndexFiltersData;
use Illuminate\Database\Eloquent\Collection;

/**
 * Recurring blueprints of a space, filtered by status. Shared by the REST API and MCP.
 */
final class RecurringTransactionIndexQuery
{
    /**
     * @return Collection<int, RecurringTransaction>
     */
    public function execute(Ledger $ledger, RecurringTransactionIndexFiltersData $filters): Collection
    {
        $status = $filters->status;
        $includeInactive = $filters->includeInactive;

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
