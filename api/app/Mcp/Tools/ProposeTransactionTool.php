<?php

namespace App\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;

#[Description('Always submit a transaction to the shared pending approval queue with source MCP. Does not post ledger balances until a human approves it.')]
class ProposeTransactionTool extends PostTransactionTool
{
    protected function alwaysQueue(): bool
    {
        return true;
    }
}
