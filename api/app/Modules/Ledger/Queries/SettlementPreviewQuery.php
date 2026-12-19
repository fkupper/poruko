<?php

namespace App\Modules\Ledger\Queries;

use App\Models\Ledger;
use App\Modules\Ledger\Actions\PreviewSettlementAction;
use App\Modules\Ledger\Data\SettlementPeriodData;
use App\Modules\Ledger\Data\SettlementPreviewFiltersData;
use App\Modules\Ledger\Services\SettlementCycleService;
use App\Modules\Ledger\Services\SettlementSafetyGateService;

/**
 * Settlement preview for the next pending period, or for the period containing a date,
 * together with the safety gate verdict. Shared by the REST API and MCP.
 */
final readonly class SettlementPreviewQuery
{
    public function __construct(
        private SettlementCycleService $cycleService,
        private PreviewSettlementAction $previewAction,
        private SettlementSafetyGateService $safetyGate,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(Ledger $ledger, SettlementPreviewFiltersData $filters): array
    {
        $date = $filters->date;
        $period = $date === null
            ? $this->cycleService->resolveNextPendingPeriod($ledger)
            : $this->cycleService->resolvePeriodForDate($ledger, $date);

        $preview = $this->previewAction->executeForPeriod($ledger, SettlementPeriodData::fromArray($period));
        $gate = $this->safetyGate->evaluate($ledger, $preview);

        return [
            ...$preview,
            'safety_gate' => [
                'auto_allowed' => $gate['auto_allowed'],
                'reason' => $gate['reason'],
            ],
        ];
    }
}
