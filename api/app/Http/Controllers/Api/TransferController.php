<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTransferRequest;
use App\Http\Resources\PendingTransactionResource;
use App\Http\Resources\TransactionResource;
use App\Models\Ledger;
use App\Models\User;
use App\Modules\Ledger\Actions\RecordTransferAction;
use App\Modules\Ledger\Data\RecordTransferData;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class TransferController extends Controller
{
    /**
     * 201 with the posted transfer, or 202 with the pending transfer when the recipient has to
     * confirm it first.
     */
    public function store(StoreTransferRequest $request, Ledger $ledger, RecordTransferAction $action): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $result = $action->execute($ledger, $actor, RecordTransferData::fromArray($request->validated()));

        if ($result['transaction'] !== null) {
            return response()->json([
                'data' => [
                    'status' => 'posted',
                    'transaction' => TransactionResource::make($result['transaction']),
                    'pending_transaction' => null,
                ],
            ], Response::HTTP_CREATED);
        }

        return response()->json([
            'data' => [
                'status' => 'awaiting_confirmation',
                'transaction' => null,
                'pending_transaction' => PendingTransactionResource::make($result['pending_transaction']),
            ],
        ], Response::HTTP_ACCEPTED);
    }
}
