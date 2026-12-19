<?php

namespace App\Mcp\Tools;

use App\Enums\McpOperation;
use App\Mcp\Support\PorukoTool;
use App\Models\Ledger;
use App\Models\User;
use App\Modules\Ledger\Data\SettlementPreviewFiltersData;
use App\Modules\Ledger\Queries\SettlementPreviewQuery;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Preview the next or a specific settlement period. Does not confirm or execute settlement.')]
#[IsReadOnly]
class PreviewSettlementTool extends PorukoTool
{
    protected function operation(): McpOperation
    {
        return McpOperation::Read;
    }

    /**
     * @return array<string, \Illuminate\JsonSchema\Types\Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            ...$this->ledgerIdSchema($schema),
            'date' => $schema->string()->description('Optional date inside the period (YYYY-MM-DD).'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function run(Request $request, User $user, ?Ledger $ledger): array
    {
        assert($ledger instanceof Ledger);

        $validated = $request->validate([
            'date' => ['nullable', 'date'],
        ]);

        $date = $validated['date'] ?? null;

        return [
            'data' => app(SettlementPreviewQuery::class)->execute($ledger, new SettlementPreviewFiltersData($date === null ? null : (string) $date)),
        ];
    }
}
