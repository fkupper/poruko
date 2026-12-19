<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRecurringTransactionRequest;
use App\Http\Requests\UpdateRecurringTransactionRequest;
use App\Http\Resources\RecurringTransactionResource;
use App\Models\Ledger;
use App\Models\RecurringTransaction;
use App\Modules\Ledger\Actions\CreateRecurringTransactionAction;
use App\Modules\Ledger\Actions\UpdateRecurringTransactionAction;
use App\Modules\Ledger\Data\CreateRecurringTransactionData;
use App\Modules\Ledger\Data\RecurringTransactionIndexFiltersData;
use App\Modules\Ledger\Data\UpdateRecurringTransactionData;
use App\Modules\Ledger\Queries\RecurringTransactionIndexQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class RecurringTransactionController extends Controller
{
    public function index(Ledger $ledger, RecurringTransactionIndexQuery $query): AnonymousResourceCollection
    {
        $this->authorize('viewAny', RecurringTransaction::class);

        $status = request()->query('status');

        return RecurringTransactionResource::collection($query->execute($ledger, new RecurringTransactionIndexFiltersData(
            status: is_string($status) ? $status : null,
            includeInactive: request()->boolean('include_inactive', true),
        )));
    }

    public function store(
        StoreRecurringTransactionRequest $request,
        Ledger $ledger,
        CreateRecurringTransactionAction $action
    ): JsonResponse {
        $data = CreateRecurringTransactionData::fromArray($request->validated());
        $blueprint = $action->execute($ledger, $data);

        return RecurringTransactionResource::make($blueprint->load(['payerAccount', 'destinationAccount']))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(
        UpdateRecurringTransactionRequest $request,
        Ledger $ledger,
        RecurringTransaction $recurringTransaction,
        UpdateRecurringTransactionAction $action
    ): RecurringTransactionResource {
        $this->authorize('update', $recurringTransaction);

        $data = UpdateRecurringTransactionData::fromArray($request->validated());

        $updated = $action->execute($recurringTransaction, $data);

        return RecurringTransactionResource::make(
            $updated->load(['payerAccount', 'destinationAccount']),
        );
    }

    public function destroy(Ledger $ledger, RecurringTransaction $recurringTransaction): JsonResponse
    {
        $this->authorize('delete', $recurringTransaction);

        $recurringTransaction->delete();

        return response()->json(null, Response::HTTP_NO_CONTENT);
    }
}
