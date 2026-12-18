<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration {
    public function up(): void
    {
        Schema::table('ledgers', function (Blueprint $table): void {
            // Transfers into another member's personal account wait for that member to confirm.
            $table->boolean('transfers_require_confirmation')->default(true);
        });

        Schema::table('transactions', function (Blueprint $table): void {
            // Client-generated key, so a retried "record transfer" request never posts twice.
            $table->string('idempotency_key', 64)->nullable();
            $table->unique(['ledger_id', 'idempotency_key']);
        });

        Schema::table('pending_transactions', function (Blueprint $table): void {
            $table->string('kind', 20)->default('expense');
            $table->string('idempotency_key', 64)->nullable();
            $table->unique(['ledger_id', 'idempotency_key']);
        });
    }

    public function down(): void
    {
        Schema::table('pending_transactions', function (Blueprint $table): void {
            $table->dropUnique(['ledger_id', 'idempotency_key']);
            $table->dropColumn(['kind', 'idempotency_key']);
        });

        Schema::table('transactions', function (Blueprint $table): void {
            $table->dropUnique(['ledger_id', 'idempotency_key']);
            $table->dropColumn('idempotency_key');
        });

        Schema::table('ledgers', function (Blueprint $table): void {
            $table->dropColumn('transfers_require_confirmation');
        });
    }
};
