<?php

namespace App\Mcp\Tools;

use App\Enums\McpOperation;
use App\Http\Resources\FinancialProfileResource;
use App\Mcp\Support\PorukoTool;
use App\Models\FinancialProfile;
use App\Models\Ledger;
use App\Models\User;
use App\Modules\Ledger\Services\FinancialProfileService;
use Carbon\Carbon;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Get your own My Finance profile (incomes and deductions) for a space. Other members\' profiles are not available over MCP.')]
#[IsReadOnly]
class GetFinancialProfileTool extends PorukoTool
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
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function run(Request $request, User $user, ?Ledger $ledger): array
    {
        assert($ledger instanceof Ledger);

        // Least privilege: an agent only ever sees the key owner's own income data.
        $target = $user;

        if ($user->cannot('view', [FinancialProfile::class, $ledger, $target])) {
            abort(403, 'You cannot view this financial profile.');
        }

        $profile = app(FinancialProfileService::class)->activeProfile(
            $ledger,
            $target,
            Carbon::now()->format('Y-m-d'),
        );

        if ($profile === null) {
            return [
                'data' => null,
                'message' => 'No active financial profile found.',
            ];
        }

        return [
            'data' => $this->resourceArray(FinancialProfileResource::make($profile)),
        ];
    }
}
