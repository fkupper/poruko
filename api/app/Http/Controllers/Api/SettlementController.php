<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ConfirmSettlementCycleRequest;
use App\Http\Requests\PreviewSettlementRequest;
use App\Http\Requests\UpdateLedgerCycleConfigRequest;
use App\Http\Resources\LedgerResource;
use App\Http\Resources\SettlementResource;
use App\Models\Ledger;
use App\Modules\Ledger\Actions\ConfirmSettlementAction;
use App\Modules\Ledger\Data\SettlementIndexFiltersData;
use App\Modules\Ledger\Data\SettlementPeriodEndData;
use App\Modules\Ledger\Data\SettlementPreviewFiltersData;
use App\Modules\Ledger\Exceptions\CannotSettlePeriodWithEarlierOpenPeriodsException;
use App\Modules\Ledger\Queries\SettlementIndexQuery;
use App\Modules\Ledger\Queries\SettlementPreviewQuery;
use App\Modules\Ledger\Services\SettlementCycleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class SettlementController extends Controller
{
    public function preview(PreviewSettlementRequest $request, Ledger $ledger, SettlementPreviewQuery $query): Response
    {
        $date = $request->validated()['date'] ?? null;

        return response([
            'data' => $query->execute($ledger, new SettlementPreviewFiltersData($date === null ? null : (string) $date)),
        ]);
    }

    public function periods(Ledger $ledger, SettlementCycleService $cycleService): JsonResponse
    {
        return response()->json([
            'data' => $cycleService->getAvailablePeriods($ledger),
        ]);
    }

    public function index(Ledger $ledger, SettlementIndexQuery $query): AnonymousResourceCollection
    {
        return SettlementResource::collection($query->execute($ledger, new SettlementIndexFiltersData()));
    }

    public function updateCycleConfig(UpdateLedgerCycleConfigRequest $request, Ledger $ledger): LedgerResource
    {
        $ledger->update($request->validated());

        return new LedgerResource($ledger->fresh());
    }

    public function confirm(
        ConfirmSettlementCycleRequest $request,
        Ledger $ledger,
        string $cycle,
        ConfirmSettlementAction $action,
    ): SettlementResource|JsonResponse {
        $data = $request->validated();
        $periodEnd = (string) ($data['period_end'] ?? $cycle);

        try {
            return new SettlementResource($action->execute($ledger, new SettlementPeriodEndData($periodEnd)));
        } catch (CannotSettlePeriodWithEarlierOpenPeriodsException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }
}
