<?php

namespace App\Modules\Ledger\Actions;

use App\Enums\AccountType;
use App\Enums\SettlementMode;
use App\Models\Account;
use App\Models\Ledger;
use App\Models\LedgerUser;
use App\Models\User;
use App\Modules\Ledger\Data\CreateLedgerData;
use Illuminate\Support\Facades\DB;

final readonly class CreateLedgerAction
{
    public function __construct(
        private EnsureMainPersonalAccountForLedgerMemberAction $ensureAccountAction,
        private EnsureDefaultPermissionsAction $ensureDefaultPermissionsAction,
    ) {}

    public function execute(User $user, CreateLedgerData $data): Ledger
    {
        $currencyCode = $data->currency ?? config('currencies.default', 'EUR');
        $mode = $data->settlementMode ?? SettlementMode::JointClearinghouse->value;
        $cutoffDay = $data->settlementCutoffDay ?? 1;
        $timezone = $data->settlementTimezone ?? 'UTC';
        $autoExecute = $data->settlementAutoExecuteEnabled ?? false;

        return DB::transaction(function () use ($user, $data, $currencyCode, $mode, $cutoffDay, $timezone, $autoExecute): Ledger {
            $ledger = Ledger::query()->create([
                'name' => $data->name,
                'currency' => $currencyCode,
                'settlement_mode' => $mode,
                'settlement_timezone' => $timezone,
                'settlement_cutoff_day' => $cutoffDay,
                'settlement_cutoff_time' => '00:00:00',
                'settlement_auto_execute_enabled' => $autoExecute,
                'transfers_require_confirmation' => $data->transfersRequireConfirmation ?? true,
            ]);

            $ledger->users()->attach($user->id, ['role' => 'admin']);
            setPermissionsTeamId($ledger->id);
            $this->ensureDefaultPermissionsAction->execute();
            $user->assignRole('Admin');
            Account::query()->create([
                'ledger_id' => $ledger->id,
                'type' => AccountType::SpaceExpense,
                'name' => 'Space Expense Account',
                'base_budget' => 0,
            ]);

            Account::query()->create([
                'ledger_id' => $ledger->id,
                'type' => AccountType::SplitClearing,
                'name' => 'Split Clearing Account',
                'base_budget' => 0,
            ]);

            if ($mode === SettlementMode::JointClearinghouse->value) {
                Account::query()->create([
                    'ledger_id' => $ledger->id,
                    'type' => AccountType::PoolAsset,
                    'name' => 'House Joint Account',
                    'base_budget' => 0,
                ]);
            }

            $ledgerUser = LedgerUser::query()
                ->where('ledger_id', $ledger->id)
                ->where('user_id', $user->id)
                ->firstOrFail();

            $this->ensureAccountAction->execute($ledgerUser);

            return $ledger;
        });
    }
}
