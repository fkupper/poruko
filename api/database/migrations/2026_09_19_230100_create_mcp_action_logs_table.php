<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('mcp_action_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ledger_id')->nullable()->constrained()->nullOnDelete();
            // Which MCP key acted. Not a foreign key: the log must outlive a revoked key.
            $table->unsignedBigInteger('access_token_id')->nullable()->index();
            $table->string('tool_name');
            $table->string('operation');
            $table->json('request_payload')->nullable();
            $table->string('response_status');
            $table->unsignedInteger('duration_ms')->default(0);
            $table->timestamp('created_at')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mcp_action_logs');
    }
};
