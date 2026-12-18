<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ConfirmSettlementCycleRequest;
use App\Http\Requests\PreviewSettlementRequest;
use App\Http\Requests\RecordMidCycleSettlementTransferRequest;
use App\Http\Requests\UpdateLedgerCycleConfigRequest;
use App\Http\Resources\LedgerResource;
use App\Http\Resources\SettlementResource;
use App\Http\Resources\TransactionResource;
use App\Models\Ledger;
use App\Models\User;
use App\Modules\Ledger\Actions\ConfirmSettlementAction;
use App\Modules\Ledger\Actions\RecordMidCycleSettlementTransferAction;
use App\Modules\Ledger\Exceptions\CannotSettlePeriodWithEarlierOpenPeriodsException;
use App\Modules\Ledger\Queries\SettlementIndexQuery;
use App\Modules\Ledger\Queries\SettlementPreviewQuery;
use App\Modules\Ledger\Services\MidCycleTransferAuthorization;
use App\Modules\Ledger\Services\SettlementCycleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class SettlementController extends Controller
{
    public function __construct(
        private readonly MidCycleTransferAuthorization $midCycleTransferAuthorization,
    ) {}

    public function preview(PreviewSettlementRequest $request, Ledger $ledger, SettlementPreviewQuery $query): Response
    {
        $date = $request->validated()['date'] ?? null;
        $preview = $query->execute($ledger, $date === null ? null : (string) $date);
        $actor = $request->user();

        if ($actor instanceof User) {
            $preview['required_transfers'] = $this->midCycleTransferAuthorization->annotate(
                $actor,
                $ledger,
                $preview['required_transfers'],
            );
        }

        return response([
            'data' => $preview,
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
        return SettlementResource::collection($query->execute($ledger));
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
            return new SettlementResource($action->execute($ledger, $periodEnd));
        } catch (CannotSettlePeriodWithEarlierOpenPeriodsException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    public function recordTransfer(
        RecordMidCycleSettlementTransferRequest $request,
        Ledger $ledger,
        string $cycle,
        RecordMidCycleSettlementTransferAction $action,
    ): TransactionResource {
        $data = $request->validated();
        /** @var User $actor */
        $actor = $request->user();

        $transaction = $action->execute(
            $ledger,
            $actor,
            (string) ($data['period_end'] ?? $cycle),
            (int) $data['from_account_id'],
            (int) $data['to_account_id'],
            (int) $data['amount'],
            (string) $data['idempotency_key'],
        );

        return new TransactionResource($transaction);
    }
}
