<?php

namespace App\Enums;

enum PendingTransactionKind: string
{
    /** A shared expense proposed for the approval queue (manual, AI import, MCP). */
    case Expense = 'expense';

    /** A transfer into another member's account, waiting for that member to confirm it. */
    case Transfer = 'transfer';
}
