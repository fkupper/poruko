<?php

namespace App\Mcp\Tools;

use App\Enums\McpOperation;
use App\Mcp\Support\PorukoTool;
use App\Models\Ledger;
use App\Models\RecurringTransaction;
use App\Models\User;
use App\Modules\Ledger\Data\RecurringTransactionIndexFiltersData;
use App\Modules\Ledger\Queries\RecurringTransactionIndexQuery;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List recurring blueprints in the space.')]
#[IsReadOnly]
class ListRecurringBlueprintsTool extends PorukoTool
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
            'status' => $schema->string()->enum(['active', 'all'])->default('active'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function run(Request $request, User $user, ?Ledger $ledger): array
    {
        assert($ledger instanceof Ledger);

        if ($user->cannot('viewAny', RecurringTransaction::class)) {
            abort(403, 'You cannot view recurring blueprints.');
        }

        $status = $request->get('status', 'active') === 'all' ? 'all' : RecurringTransaction::STATUS_ACTIVE;

        return [
            'data' => $this->resourceCollection(app(RecurringTransactionIndexQuery::class)->execute($ledger, new RecurringTransactionIndexFiltersData(status: $status))),
        ];
    }
}
