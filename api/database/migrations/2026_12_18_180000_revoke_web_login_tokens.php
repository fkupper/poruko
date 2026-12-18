<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The web app now signs in with an HttpOnly session cookie. Login tokens issued before
 * that (full-access '*' tokens and pending two-factor tokens) never expired and may still
 * sit in browsers' localStorage, so they are revoked. MCP keys ('mcp' ability) are kept.
 */
return new class() extends Migration {
    public function up(): void
    {
        DB::table('personal_access_tokens')
            ->whereIn('abilities', ['["*"]', '["issue-2fa"]'])
            ->delete();
    }

    public function down(): void
    {
        // Revoked tokens cannot be restored. Users sign in again.
    }
};
