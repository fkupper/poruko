<?php

namespace App\Modules\Ledger\Actions;

use App\Enums\PostingDirection;
use App\Enums\TransactionSource;
use App\Enums\TransactionSplitRule;
use App\Enums\TransactionType;
use App\Models\Ledger;
use App\Models\Posting;
use App\Models\Settlement;
use App\Models\Transaction;
use App\Modules\Ledger\Data\SettlementPeriodData;
use App\Modules\Ledger\Data\SettlementPeriodEndData;
use App\Modules\Ledger\Exceptions\CannotSettlePeriodWithEarlierOpenPeriodsException;
use App\Modules\Ledger\Services\SettlementCycleService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

readonly class ExecuteSettlementAction
{
    public function __construct(
        private readonly PreviewSettlementAction $previewSettlementAction,
        private readonly SettlementCycleService $settlementCycleService,
    ) {}

    public function execute(Ledger $ledger, SettlementPeriodEndData $data): Settlement
    {
        $period = $this->settlementCycleService->resolvePeriodForPeriodEnd($ledger, $data->periodEnd);

        return DB::transaction(function () use ($ledger, $period): Settlement {
            // Lock the space first. Two confirms (a double click, or the scheduled job and
            // a member at the same time) then run one after the other: the second one sees
            // the executed settlement and returns it instead of posting the transfers again.
            // The checks and the preview below all run under this lock, so no transaction
            // can be added between computing and posting the settlement.
            Ledger::query()
                ->whereKey($ledger->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existingExecuted = Settlement::query()
                ->where('ledger_id', $ledger->id)
                ->where('period_start', $period['period_start'])
                ->where('period_end', $period['period_end'])
                ->whereNotNull('executed_at')
                ->first();

            if ($existingExecuted !== null) {
                return $existingExecuted;
            }

            $hasUnsettled = Transaction::query()
                ->where('ledger_id', $ledger->id)
                ->where('type', '!=', TransactionType::Settlement->value)
                ->whereNull('settlement_id')
                ->exists();

            if ($hasUnsettled) {
                $nextPending = $this->settlementCycleService->resolveNextPendingPeriod($ledger);

                if ($nextPending['period_end'] !== $period['period_end']) {
                    throw new CannotSettlePeriodWithEarlierOpenPeriodsException();
                }
            }

            /** @var Settlement $settlement */
            $settlement = Settlement::query()->firstOrCreate(
                [
                    'ledger_id' => $ledger->id,
                    'period_start' => $period['period_start'],
                    'period_end' => $period['period_end'],
                ],
                [
                    'executed_at' => null,
                ],
            );

            if ($settlement->executed_at !== null) {
                return $settlement;
            }

            $preview = $this->previewSettlementAction->executeForPeriod($ledger, SettlementPeriodData::fromArray($period));
            $transferInstructions = $preview['required_transfers'];

            foreach ($transferInstructions as $instruction) {
                $fromAccountId = (int) $instruction['from_account_id'];
                $toAccountId = (int) $instruction['to_account_id'];
                $amount = (int) $instruction['amount'];

                if ($fromAccountId <= 0 || $toAccountId <= 0 || $amount <= 0) {
                    continue;
                }

                $transaction = Transaction::query()->create([
                    'ledger_id' => $ledger->id,
                    'settlement_id' => $settlement->id,
                    'payer_account_id' => $fromAccountId,
                    'destination_account_id' => $toAccountId,
                    'amount' => $amount,
                    'type' => TransactionType::Settlement->value,
                    'source' => TransactionSource::System->value,
                    'source_metadata' => [
                        'operation' => 'settlement',
                        'period_end' => $period['period_end'],
                    ],
                    'split_rule' => TransactionSplitRule::Individual->value,
                    'participants' => [],
                    'description' => "Settlement transfer for {$period['period_end']}",
                    'date' => $period['period_end'],
                ]);

                Posting::query()->insert([
                    [
                        'transaction_id' => $transaction->id,
                        'account_id' => $fromAccountId,
                        'direction' => PostingDirection::Credit->value,
                        'amount' => $amount,
                        'created_at' => CarbonImmutable::now(),
                        'updated_at' => CarbonImmutable::now(),
                    ],
                    [
                        'transaction_id' => $transaction->id,
                        'account_id' => $toAccountId,
                        'direction' => PostingDirection::Debit->value,
                        'amount' => $amount,
                        'created_at' => CarbonImmutable::now(),
                        'updated_at' => CarbonImmutable::now(),
                    ],
                ]);
            }

            Transaction::query()
                ->where('ledger_id', $ledger->id)
                ->where('type', '!=', TransactionType::Settlement->value)
                ->whereNull('settlement_id')
                ->where('date', '>=', $period['period_start'])
                ->where('date', '<=', $period['period_end'])
                ->update(['settlement_id' => $settlement->id]);

            $settlement->update([
                'executed_at' => CarbonImmutable::now(),
            ]);

            return $settlement->refresh();
        });
    }
}
