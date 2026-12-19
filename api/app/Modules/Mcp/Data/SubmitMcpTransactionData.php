<?php

namespace App\Modules\Mcp\Data;

/**
 * An expense an agent submits: the validated tool arguments, and whether it must wait for review
 * regardless of the member's MCP post mode.
 */
final readonly class SubmitMcpTransactionData
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        public array $payload,
        public bool $forceQueue = false,
    ) {}
}
