<?php

namespace App\Models;

use App\Enums\SettlementMode;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $currency
 * @property SettlementMode $settlement_mode
 * @property string|null $settlement_timezone
 * @property int|null $settlement_cutoff_day
 * @property string|null $settlement_cutoff_time
 * @property bool $settlement_auto_execute_enabled
 * @property bool $transfers_require_confirmation
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read LedgerUser|null $pivot
 */
class Ledger extends Model
{
    /** @use HasFactory<\Database\Factories\LedgerFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'name',
        'currency',
        'settlement_mode',
        'settlement_timezone',
        'settlement_cutoff_day',
        'settlement_cutoff_time',
        'settlement_auto_execute_enabled',
        'transfers_require_confirmation',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'settlement_auto_execute_enabled' => 'boolean',
            'transfers_require_confirmation' => 'boolean',
            'settlement_mode' => SettlementMode::class,
        ];
    }

    /** @return HasMany<Account, $this> */
    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    /** @return HasMany<Transaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /** @return HasMany<PendingTransaction, $this> */
    public function pendingTransactions(): HasMany
    {
        return $this->hasMany(PendingTransaction::class);
    }

    /** @return BelongsToMany<User, $this, LedgerUser> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(LedgerUser::class)
            ->withPivot(
                'role',
                'main_personal_account_id',
                'default_payment_account_id',
                'default_expense_account_id',
                'ai_import_auto_create_accounts',
                'mcp_enabled',
                'mcp_allow_read',
                'mcp_allow_write',
                'mcp_allow_destructive',
                'mcp_post_mode',
                'deleted_at',
            )
            ->wherePivotNull('deleted_at')
            ->withTimestamps();
    }

    /** @return BelongsToMany<User, $this, LedgerUser> */
    public function allUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(LedgerUser::class)
            ->withPivot(
                'role',
                'main_personal_account_id',
                'default_payment_account_id',
                'default_expense_account_id',
                'ai_import_auto_create_accounts',
                'mcp_enabled',
                'mcp_allow_read',
                'mcp_allow_write',
                'mcp_allow_destructive',
                'mcp_post_mode',
                'deleted_at',
            )
            ->withTimestamps();
    }

    /** @return HasMany<FinancialProfile, $this> */
    public function financialProfiles(): HasMany
    {
        return $this->hasMany(FinancialProfile::class);
    }

    /** @return HasMany<Settlement, $this> */
    public function settlements(): HasMany
    {
        return $this->hasMany(Settlement::class);
    }

    /** @return HasMany<RecurringTransaction, $this> */
    public function recurringTransactions(): HasMany
    {
        return $this->hasMany(RecurringTransaction::class);
    }

    /** @return HasMany<BankAccountMapping, $this> */
    public function bankAccountMappings(): HasMany
    {
        return $this->hasMany(BankAccountMapping::class);
    }

    /** @return HasMany<StatementImport, $this> */
    public function statementImports(): HasMany
    {
        return $this->hasMany(StatementImport::class);
    }
}
