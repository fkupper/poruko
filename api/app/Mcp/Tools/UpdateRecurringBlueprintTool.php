<?php

namespace App\Mcp\Tools;

use App\Enums\McpOperation;
use App\Http\Resources\RecurringTransactionResource;
use App\Mcp\Support\PorukoTool;
use App\Models\Account;
use App\Models\Ledger;
use App\Models\RecurringTransaction;
use App\Models\User;
use App\Modules\Ledger\Actions\UpdateRecurringTransactionAction;
use App\Modules\Ledger\Data\UpdateRecurringTransactionData;
use App\Modules\Ledger\Validation\LedgerTransactionRules;
use App\Modules\Mcp\Services\ActorAccountAuthorizationService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Update a recurring blueprint the authenticated user is allowed to change.')]
class UpdateRecurringBlueprintTool extends PorukoTool
{
    protected function operation(): McpOperation
    {
        return McpOperation::Write;
    }

    /**
     * @return array<string, \Illuminate\JsonSchema\Types\Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            ...$this->ledgerIdSchema($schema),
            'blueprint_id' => $schema->integer()->required(),
            'payer_account_id' => $schema->integer(),
            'destination_account_id' => $schema->integer(),
            'amount' => $schema->integer(),
            'description' => $schema->string(),
            'split_rule' => $schema->string()->enum(['equal', 'proportional']),
            'start_date' => $schema->string(),
            'frequency' => $schema->string()->enum(['weekly', 'monthly', 'annually']),
            'participants' => $schema->array(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function run(Request $request, User $user, ?Ledger $ledger): array
    {
        assert($ledger instanceof Ledger);

        $validated = $request->validate([
            'blueprint_id' => ['required', 'integer'],
            ...LedgerTransactionRules::recurring($ledger, partial: true),
        ]);

        $blueprint = RecurringTransaction::query()
            ->forLedger($ledger->id)
            ->with('payerAccount')
            ->findOrFail((int) $validated['blueprint_id']);

        if ($user->cannot('update', $blueprint)) {
            abort(403, 'You cannot update this recurring blueprint.');
        }

        $accountAuthorization = app(ActorAccountAuthorizationService::class);
        $accountAuthorization->assertMayActOnExistingPayer($user, $blueprint->payerAccount);

        if (isset($validated['payer_account_id'])) {
            $payer = Account::query()
                ->where('ledger_id', $ledger->id)
                ->findOrFail((int) $validated['payer_account_id']);
            $accountAuthorization->assertMayUsePayerAccount($user, $payer);
        }

        unset($validated['blueprint_id']);

        $updated = app(UpdateRecurringTransactionAction::class)->execute(
            $blueprint,
            UpdateRecurringTransactionData::fromArray($validated),
        );

        return [
            'data' => $this->resourceArray(RecurringTransactionResource::make(
                $updated->load(['payerAccount', 'destinationAccount']),
            )),
        ];
    }
}
