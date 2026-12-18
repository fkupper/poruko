<?php

use App\Http\Middleware\AuthenticateMcp;
use App\Http\Middleware\EnforceTwoFactor;
use App\Mcp\Servers\PorukoLedgerServer;
use Laravel\Mcp\Facades\Mcp;

Mcp::web('/mcp/poruko', PorukoLedgerServer::class)
    ->middleware([
        'throttle:mcp-ip',
        AuthenticateMcp::class,
        EnforceTwoFactor::class,
        'throttle:mcp',
    ])
    ->name('mcp.poruko');
